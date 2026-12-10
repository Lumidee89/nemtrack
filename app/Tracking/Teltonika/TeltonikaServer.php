<?php

namespace App\Tracking\Teltonika;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * A single-process, non-blocking TCP server for Teltonika trackers.
 *
 * Each connection logs in with its IMEI. Only IMEIs registered as a vehicle's
 * tracking device are accepted. Packets are acknowledged only after they are stored,
 * so a database failure makes the device resend instead of losing data.
 */
class TeltonikaServer
{
    /** @var array<int, array{socket: resource, peer: string, buffer: string, imei: ?string, vehicle_id: ?int, last_activity: int}> */
    private array $clients = [];

    private bool $running = false;

    /** @var resource|null */
    private $server = null;

    public function __construct(
        private readonly TeltonikaIngestor $ingestor,
        private readonly string $host,
        private readonly int $port,
        private readonly int $maxConnections,
        private readonly int $idleTimeout,
        private readonly int $maxPacketBytes,
        private readonly Closure $log,
    ) {
    }

    public function run(): void
    {
        $this->server = @stream_socket_server("tcp://{$this->host}:{$this->port}", $errorCode, $errorMessage);
        if (! $this->server) {
            throw new RuntimeException("Could not listen on {$this->host}:{$this->port}: {$errorMessage} ({$errorCode})");
        }
        stream_set_blocking($this->server, false);
        $this->running = true;
        $this->trapSignals();
        ($this->log)('info', "Listening for Teltonika trackers on {$this->host}:{$this->port}");

        $lastSweep = 0;
        while ($this->running) {
            $read = [$this->server, ...array_column($this->clients, 'socket')];
            $write = $except = null;

            if (@stream_select($read, $write, $except, 1) === false) {
                // Interrupted by a signal; the handler decides whether to stop.
                $this->dispatchSignals();

                continue;
            }

            foreach ($read as $socket) {
                $socket === $this->server ? $this->accept() : $this->receive($socket);
            }

            $this->dispatchSignals();
            if (time() - $lastSweep >= 60) {
                $lastSweep = time();
                $this->closeIdleConnections();
                $this->markOffline();
            }
        }

        foreach (array_keys($this->clients) as $id) {
            $this->close($id, 'server stopping');
        }
        fclose($this->server);
        ($this->log)('info', 'Teltonika listener stopped.');
    }

    public function stop(): void
    {
        $this->running = false;
    }

    private function accept(): void
    {
        $socket = @stream_socket_accept($this->server, 0, $peer);
        if (! $socket) {
            return;
        }
        if (count($this->clients) >= $this->maxConnections) {
            fclose($socket);
            ($this->log)('warning', "Refused {$peer}: connection limit reached.");

            return;
        }

        stream_set_blocking($socket, false);
        $this->clients[(int) $socket] = [
            'socket' => $socket, 'peer' => (string) $peer, 'buffer' => '',
            'imei' => null, 'vehicle_id' => null, 'last_activity' => time(),
        ];
    }

    /** @param resource $socket */
    private function receive($socket): void
    {
        $id = (int) $socket;
        $chunk = @fread($socket, 8192);
        if ($chunk === false || ($chunk === '' && feof($socket))) {
            $this->close($id, 'disconnected');

            return;
        }

        $this->clients[$id]['buffer'] .= $chunk;
        $this->clients[$id]['last_activity'] = time();

        try {
            $this->process($id);
        } catch (ProtocolException $exception) {
            $this->close($id, 'protocol error: '.$exception->getMessage());
        }
    }

    private function process(int $id): void
    {
        $client = &$this->clients[$id];

        if ($client['imei'] === null) {
            $imei = Codec::readImei($client['buffer']);
            if ($imei === null) {
                return;
            }

            $vehicle = $this->withDatabase(fn () => $this->ingestor->vehicleForImei($imei));
            if (! $vehicle) {
                fwrite($client['socket'], Codec::REJECT);
                $this->close($id, "unknown IMEI {$imei}; register it as a vehicle's tracking device");

                return;
            }

            $client['imei'] = $imei;
            $client['vehicle_id'] = $vehicle->id;
            fwrite($client['socket'], Codec::ACCEPT);
            ($this->log)('info', "{$imei} connected from {$client['peer']} ({$vehicle->name})");
        }

        while (($packet = Codec::readPacket($client['buffer'], $this->maxPacketBytes)) !== null) {
            try {
                $records = Codec::decode($packet);
            } catch (ProtocolException $exception) {
                // Acknowledge nothing; the device will resend the packet.
                ($this->log)('warning', "{$client['imei']}: {$exception->getMessage()}");
                fwrite($client['socket'], Codec::acknowledge(0));

                continue;
            }

            try {
                $accepted = $this->withDatabase(function () use ($client, $records) {
                    $vehicle = $this->ingestor->vehicleForImei($client['imei']);

                    return $vehicle ? $this->ingestor->ingest($vehicle, $records) : null;
                });
            } catch (Throwable $exception) {
                // Close without acknowledging so the records stay on the device.
                report($exception);
                $this->close($id, 'could not store records: '.$exception->getMessage());

                return;
            }

            if ($accepted === null) {
                $this->close($id, "IMEI {$client['imei']} is no longer registered");

                return;
            }

            fwrite($client['socket'], Codec::acknowledge($accepted));
            ($this->log)('debug', "{$client['imei']}: stored {$accepted} record(s)");
        }
    }

    /**
     * Run a database call, reconnecting once if the long-lived connection dropped.
     */
    private function withDatabase(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            DB::reconnect();

            return $callback();
        }
    }

    private function close(int $id, string $reason): void
    {
        if (! isset($this->clients[$id])) {
            return;
        }

        $client = $this->clients[$id];
        @fclose($client['socket']);
        unset($this->clients[$id]);
        ($this->log)('info', ($client['imei'] ?? $client['peer']).": {$reason}");
    }

    private function closeIdleConnections(): void
    {
        foreach ($this->clients as $id => $client) {
            if (time() - $client['last_activity'] > $this->idleTimeout) {
                $this->close($id, 'idle timeout');
            }
        }
    }

    private function markOffline(): void
    {
        try {
            $this->withDatabase(fn () => TeltonikaIngestor::markStaleVehiclesOffline());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function trapSignals(): void
    {
        if (! function_exists('pcntl_signal')) {
            return;
        }
        foreach ([SIGINT, SIGTERM] as $signal) {
            pcntl_signal($signal, fn () => $this->stop());
        }
    }

    private function dispatchSignals(): void
    {
        if (function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }
    }
}
