<?php

namespace Tests\Feature\Api;

use App\Models\Module;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Tracking\Teltonika\AvlRecord;
use App\Tracking\Teltonika\Codec;
use App\Tracking\Teltonika\Encoder;
use App\Tracking\Teltonika\IoElement;
use App\Tracking\Teltonika\TeltonikaIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Safety School', 'slug' => 'safety-school']);
        $org->modules()->attach(Module::create(['code' => 'VTS', 'name' => 'VTS', 'available' => true]), ['enabled' => true]);
        $this->admin = User::factory()->create(['organization_id' => $org->id, 'role' => 'organization_admin']);
        $this->vehicle = Vehicle::create(['organization_id' => $org->id, 'name' => 'Bus 1', 'registration_number' => 'BUS-01', 'device_uid' => '356307042441013']);
    }

    /** @param list<array> $records */
    private function decode(array $records): array
    {
        return Codec::decode(Encoder::packet($records));
    }

    private function fix(int $secondsAgo, array $io = [], int $event = 0, int $speed = 40): array
    {
        return ['timestamp_ms' => (now()->getTimestamp() - $secondsAgo) * 1000, 'latitude' => 6.5244, 'longitude' => 3.3792,
            'angle' => 90, 'satellites' => 10, 'speed' => $speed, 'event_io_id' => $event, 'io' => $io];
    }

    public function test_records_are_stored_with_tracker_readings_and_duplicates_are_skipped(): void
    {
        $ingestor = app(TeltonikaIngestor::class);
        $records = $this->decode([
            $this->fix(20, [[IoElement::IGNITION, 1, 1], [IoElement::MOVEMENT, 1, 1], [IoElement::EXTERNAL_VOLTAGE, 2, 12650], [IoElement::TOTAL_ODOMETER, 4, 150000]]),
            $this->fix(10),
        ]);

        $this->assertSame(2, $ingestor->ingest($this->vehicle, $records));
        // The device resends when an acknowledgement is lost: accept, but do not store twice.
        $this->assertSame(2, $ingestor->ingest($this->vehicle, $records));

        $this->assertDatabaseCount('vehicle_telemetry', 2);
        $this->assertDatabaseHas('vehicle_telemetry', ['vehicle_id' => $this->vehicle->id, 'ignition' => 'on', 'external_voltage' => 12.65, 'odometer' => 150000, 'source' => 'teltonika']);
        $this->assertSame('online', $this->vehicle->fresh()->status);
    }

    public function test_records_without_a_gps_fix_update_the_vehicle_but_store_no_position(): void
    {
        $noFix = new AvlRecord(now()->getTimestampMs(), 0, 0.0, 0.0, 0, 0, 0, 0, 0, []);

        app(TeltonikaIngestor::class)->ingest($this->vehicle, [$noFix]);

        $this->assertDatabaseCount('vehicle_telemetry', 0);
        $this->assertNotNull($this->vehicle->fresh()->last_seen_at);
    }

    public function test_a_crash_raises_one_critical_alert_for_the_organization_security_team(): void
    {
        $security = User::factory()->create(['organization_id' => $this->admin->organization_id, 'role' => 'security_officer']);
        $outsider = User::factory()->create(['role' => 'organization_admin']);
        $ingestor = app(TeltonikaIngestor::class);

        $ingestor->ingest($this->vehicle, $this->decode([$this->fix(30, [[IoElement::CRASH, 1, 1]], IoElement::CRASH)]));
        // A second crash record inside the cooldown is the same incident.
        $ingestor->ingest($this->vehicle, $this->decode([$this->fix(25, [[IoElement::CRASH, 1, 2]], IoElement::CRASH)]));

        $this->assertDatabaseCount('vehicle_events', 1);
        $this->assertDatabaseHas('vehicle_events', ['vehicle_id' => $this->vehicle->id, 'type' => 'crash', 'severity' => 'critical']);
        foreach ([$this->admin, $security] as $user) {
            $this->assertDatabaseHas('app_notifications', ['user_id' => $user->id, 'type' => 'critical', 'title' => 'Possible crash detected']);
        }
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $outsider->id]);
    }

    public function test_event_end_records_do_not_raise_alerts(): void
    {
        app(TeltonikaIngestor::class)->ingest($this->vehicle, $this->decode([
            $this->fix(30, [[IoElement::TOWING, 1, 0]], IoElement::TOWING),
            $this->fix(20, [[IoElement::IGNITION, 1, 1]], IoElement::IGNITION),
        ]));

        $this->assertDatabaseCount('vehicle_events', 0);
    }

    public function test_overspeed_is_a_warning_with_the_recorded_speed(): void
    {
        app(TeltonikaIngestor::class)->ingest($this->vehicle, $this->decode([$this->fix(5, [[IoElement::OVER_SPEEDING, 2, 112]], IoElement::OVER_SPEEDING, 112)]));

        $this->assertDatabaseHas('vehicle_events', ['type' => 'overspeed', 'severity' => 'warning', 'value' => 112]);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->admin->id, 'type' => 'activity', 'title' => 'Speed limit exceeded']);
    }

    public function test_silent_vehicles_are_marked_offline(): void
    {
        $this->vehicle->update(['status' => 'online', 'last_seen_at' => now()->subMinutes(config('tracking.offline_after_minutes') + 1)]);

        $this->artisan('tracking:mark-offline')->assertSuccessful();

        $this->assertSame('offline', $this->vehicle->fresh()->status);
    }

    public function test_trail_and_alerts_are_available_to_the_organization_only(): void
    {
        app(TeltonikaIngestor::class)->ingest($this->vehicle, $this->decode([
            $this->fix(7200), $this->fix(60), $this->fix(30, [[IoElement::TOWING, 1, 1]], IoElement::TOWING),
        ]));

        $this->actingAs($this->admin)->getJson('/api/v1/vehicles')
            ->assertOk()->assertJsonPath('data.0.latest_telemetry.latitude', 6.5244);
        $this->getJson("/api/v1/vehicles/{$this->vehicle->id}/trail?hours=1")
            ->assertOk()->assertJsonCount(2, 'data.points')->assertJsonPath('data.points.0.speed', 40);
        $this->getJson("/api/v1/vehicles/{$this->vehicle->id}/events")
            ->assertOk()->assertJsonPath('data.0.type', 'towing');

        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $other->modules()->attach(Module::where('code', 'VTS')->first(), ['enabled' => true]);
        $outsider = User::factory()->create(['organization_id' => $other->id, 'role' => 'organization_admin']);
        $this->actingAs($outsider)->getJson("/api/v1/vehicles/{$this->vehicle->id}/trail")->assertForbidden();
        $this->actingAs($outsider)->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_vehicle_imei_is_stored_without_spaces(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/vehicles', ['name' => 'Van', 'registration_number' => 'VAN-1', 'device_uid' => '356 307 042 441 014', 'device_model' => 'FMB920'])
            ->assertCreated()->assertJsonPath('data.vehicle.device_uid', '356307042441014');
    }
}
