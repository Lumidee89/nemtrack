<?php

namespace App\Console\Commands;

use App\Tracking\Teltonika\Codec;
use App\Tracking\Teltonika\Encoder;
use App\Tracking\Teltonika\IoElement;
use Illuminate\Console\Command;

/**
 * Pretends to be an FMB920 so the listener can be tested without hardware.
 */
class TeltonikaSimulate extends Command
{
    protected $signature = 'tracking:teltonika-simulate
        {imei : IMEI registered as a vehicle\'s tracking device}
        {--host=127.0.0.1 : Listener address}
        {--port= : Listener port (default TELTONIKA_PORT or 5027)}
        {--packets=5 : Number of packets to send}
        {--interval=2 : Seconds between packets}
        {--lat=6.5244 : Starting latitude}
        {--lng=3.3792 : Starting longitude}
        {--event= : Send one alert: crash, towing, unplug, jamming or overspeed}';

    protected $description = 'Simulate a Teltonika FMB920 sending GPS data to the listener';

    private const EVENTS = [
        'crash' => [IoElement::CRASH, 1, 1],
        'towing' => [IoElement::TOWING, 1, 1],
        'unplug' => [IoElement::UNPLUG, 1, 1],
        'jamming' => [IoElement::JAMMING, 1, 1],
        'overspeed' => [IoElement::OVER_SPEEDING, 2, 112],
    ];

    public function handle(): int
    {
        $event = $this->option('event');
        if ($event !== null && ! isset(self::EVENTS[$event])) {
            $this->error('Unknown event. Use one of: '.implode(', ', array_keys(self::EVENTS)));

            return self::INVALID;
        }

        $address = sprintf('tcp://%s:%d', $this->option('host'), $this->option('port') ?: config('tracking.teltonika.port'));
        $socket = @stream_socket_client($address, $errorCode, $errorMessage, 5);
        if (! $socket) {
            $this->error("Could not connect to {$address}: {$errorMessage}");

            return self::FAILURE;
        }
        stream_set_timeout($socket, 10);

        fwrite($socket, Encoder::imei($this->argument('imei')));
        if (fread($socket, 1) !== Codec::ACCEPT) {
            $this->error('The listener rejected this IMEI. Register it as a vehicle\'s tracking device first.');

            return self::FAILURE;
        }
        $this->info('IMEI accepted.');

        $lat = (float) $this->option('lat');
        $lng = (float) $this->option('lng');
        $heading = random_int(0, 359);
        $packets = max(1, (int) $this->option('packets'));

        for ($i = 0; $i < $packets; $i++) {
            $heading = ($heading + random_int(-25, 25) + 360) % 360;
            $speed = random_int(18, 55);
            // Move roughly speed km/h for the interval along the heading.
            $distanceKm = $speed * max(1, (int) $this->option('interval')) / 3600 * 20;
            $lat += $distanceKm / 111 * cos(deg2rad($heading));
            $lng += $distanceKm / 111 * sin(deg2rad($heading));

            $io = [
                [IoElement::IGNITION, 1, 1], [IoElement::MOVEMENT, 1, 1], [IoElement::GSM_SIGNAL, 1, 4],
                [IoElement::EXTERNAL_VOLTAGE, 2, 12650], [IoElement::BATTERY_VOLTAGE, 2, 4100],
                [IoElement::TOTAL_ODOMETER, 4, 152000 + $i * 300],
            ];
            $eventId = 0;
            if ($event && $i === $packets - 1) {
                [$eventId, $size, $value] = self::EVENTS[$event];
                $io[] = [$eventId, $size, $value];
                if ($event === 'overspeed') {
                    $speed = $value;
                }
            }

            $packet = Encoder::packet([[
                'timestamp_ms' => (int) (microtime(true) * 1000),
                'latitude' => $lat, 'longitude' => $lng, 'altitude' => 40,
                'angle' => $heading, 'satellites' => 11, 'speed' => $speed,
                'priority' => $eventId ? 2 : 0, 'event_io_id' => $eventId, 'io' => $io,
            ]]);
            fwrite($socket, $packet);

            $reply = fread($socket, 4);
            $accepted = strlen($reply) === 4 ? unpack('N', $reply)[1] : 0;
            $this->line(sprintf('Packet %d: %.5f, %.5f at %d km/h%s → %d record(s) accepted',
                $i + 1, $lat, $lng, $speed, $eventId ? " with {$event} alert" : '', $accepted));

            if ($i < $packets - 1) {
                sleep(max(1, (int) $this->option('interval')));
            }
        }

        fclose($socket);

        return self::SUCCESS;
    }
}
