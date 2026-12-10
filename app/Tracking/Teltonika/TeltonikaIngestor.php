<?php

namespace App\Tracking\Teltonika;

use App\Models\Vehicle;
use App\Models\VehicleEvent;
use App\Models\VehicleTelemetry;
use Illuminate\Support\Facades\DB;

/**
 * Stores decoded AVL records for a vehicle and raises safety alerts.
 */
class TeltonikaIngestor
{
    /**
     * Event id => [type, severity, title, does this value mean the event started?].
     * Critical alerts are pushed to the mobile app as an emergency dialog.
     */
    private const EVENTS = [
        IoElement::CRASH => ['crash', 'critical', 'Possible crash detected'],
        IoElement::TOWING => ['towing', 'critical', 'Vehicle is being towed'],
        IoElement::UNPLUG => ['tracker_unplugged', 'critical', 'Tracker power disconnected'],
        IoElement::JAMMING => ['gsm_jamming', 'critical', 'GSM signal jamming detected'],
        IoElement::GNSS_JAMMING => ['gps_jamming', 'critical', 'GPS signal jamming detected'],
        IoElement::OVER_SPEEDING => ['overspeed', 'warning', 'Speed limit exceeded'],
    ];

    public function vehicleForImei(string $imei): ?Vehicle
    {
        return Vehicle::where('device_uid', $imei)->first();
    }

    /**
     * @param  list<AvlRecord>  $records
     * @return int the number of records accepted (always all of them, duplicates included)
     */
    public function ingest(Vehicle $vehicle, array $records): int
    {
        if ($records === []) {
            return 0;
        }

        usort($records, fn (AvlRecord $a, AvlRecord $b) => $a->timestampMs <=> $b->timestampMs);

        DB::transaction(function () use ($vehicle, $records) {
            // A device resends a packet when our acknowledgement was lost; skip what we already have.
            $known = VehicleTelemetry::where('vehicle_id', $vehicle->id)
                ->where('source', 'teltonika')
                ->whereBetween('recorded_at', [$records[0]->recordedAt(), end($records)->recordedAt()])
                ->pluck('recorded_at')
                ->map(fn ($time) => $time->getTimestamp())
                ->flip();

            $now = now();
            $rows = [];
            foreach ($records as $record) {
                if (isset($known[$record->recordedAt()->getTimestamp()])) {
                    continue;
                }
                $known[$record->recordedAt()->getTimestamp()] = true;

                if ($record->hasPosition()) {
                    $rows[] = $this->telemetryRow($vehicle, $record) + ['created_at' => $now, 'updated_at' => $now];
                }
                $this->raiseEvent($vehicle, $record);
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                VehicleTelemetry::insert($chunk);
            }

            $vehicle->forceFill(['status' => 'online', 'last_seen_at' => $now])->save();
        });

        return count($records);
    }

    /** Vehicles with no data within the configured window become offline. */
    public static function markStaleVehiclesOffline(): int
    {
        return Vehicle::where('status', 'online')
            ->where(fn ($query) => $query->whereNull('last_seen_at')
                ->orWhere('last_seen_at', '<', now()->subMinutes(config('tracking.offline_after_minutes'))))
            ->update(['status' => 'offline']);
    }

    private function telemetryRow(Vehicle $vehicle, AvlRecord $record): array
    {
        $millivolts = fn (int $id) => is_int($record->io($id)) ? round($record->io($id) / 1000, 3) : null;
        $flag = fn (int $id) => is_int($record->io($id)) ? $record->io($id) > 0 : null;

        return [
            'organization_id' => $vehicle->organization_id,
            'vehicle_id' => $vehicle->id,
            'latitude' => $record->latitude,
            'longitude' => $record->longitude,
            'speed' => $record->speed,
            'heading' => $record->angle,
            'altitude' => $record->altitude,
            'satellites' => $record->satellites,
            'ignition' => $flag(IoElement::IGNITION) ? 'on' : 'off',
            'movement' => $flag(IoElement::MOVEMENT),
            'battery_level' => is_int($record->io(IoElement::BATTERY_LEVEL)) ? min(100, $record->io(IoElement::BATTERY_LEVEL)) : null,
            'external_voltage' => $millivolts(IoElement::EXTERNAL_VOLTAGE),
            'backup_battery_voltage' => $millivolts(IoElement::BATTERY_VOLTAGE),
            'gsm_signal' => is_int($record->io(IoElement::GSM_SIGNAL)) ? $record->io(IoElement::GSM_SIGNAL) : null,
            'odometer' => is_int($record->io(IoElement::TOTAL_ODOMETER)) ? $record->io(IoElement::TOTAL_ODOMETER) : null,
            'event_io_id' => $record->eventIoId ?: null,
            'io' => json_encode($record->io),
            'source' => 'teltonika',
            'recorded_at' => $record->recordedAt(),
        ];
    }

    private function raiseEvent(Vehicle $vehicle, AvlRecord $record): void
    {
        $definition = self::EVENTS[$record->eventIoId] ?? null;
        $value = $record->io($record->eventIoId);
        if (! $definition || ! is_int($value) || ! $this->eventStarted($record->eventIoId, $value)) {
            return;
        }

        [$type, $severity, $title] = $definition;
        $cooldown = config("tracking.alert_cooldown_minutes.{$type}", config('tracking.alert_cooldown_minutes.default'));
        $recent = VehicleEvent::where('vehicle_id', $vehicle->id)->where('type', $type)
            ->where('occurred_at', '>', $record->recordedAt()->subMinutes($cooldown))
            ->exists();
        if ($recent) {
            return;
        }

        $event = VehicleEvent::create([
            'organization_id' => $vehicle->organization_id,
            'vehicle_id' => $vehicle->id,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'latitude' => $record->hasPosition() ? $record->latitude : null,
            'longitude' => $record->hasPosition() ? $record->longitude : null,
            'speed' => $record->speed,
            'value' => $value,
            'occurred_at' => $record->recordedAt(),
        ]);

        $this->notify($vehicle, $event);
    }

    private function eventStarted(int $eventIoId, int $value): bool
    {
        return match ($eventIoId) {
            IoElement::GNSS_JAMMING => $value >= 2,
            IoElement::TOWING, IoElement::UNPLUG, IoElement::JAMMING => $value === 1,
            default => $value > 0,
        };
    }

    private function notify(Vehicle $vehicle, VehicleEvent $event): void
    {
        $recipients = DB::table('users')
            ->where(fn ($query) => $query->where('role', 'super_admin')
                ->orWhere(fn ($query) => $query->where('organization_id', $vehicle->organization_id)
                    ->whereIn('role', ['organization_admin', 'security_officer'])))
            ->pluck('id');

        $speed = $event->type === 'overspeed' ? " at {$event->value} km/h" : '';
        $message = "{$vehicle->name} ({$vehicle->registration_number}){$speed}. Open vehicle tracking to see its location.";
        $now = now();

        DB::table('app_notifications')->insert($recipients->map(fn ($userId) => [
            'user_id' => $userId,
            'organization_id' => $vehicle->organization_id,
            'type' => $event->severity === 'critical' ? 'critical' : 'activity',
            'title' => $event->title,
            'message' => $message,
            'action_url' => '/portal/vts',
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }
}
