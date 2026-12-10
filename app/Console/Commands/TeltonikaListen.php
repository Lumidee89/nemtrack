<?php

namespace App\Console\Commands;

use App\Tracking\Teltonika\TeltonikaIngestor;
use App\Tracking\Teltonika\TeltonikaServer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class TeltonikaListen extends Command
{
    protected $signature = 'tracking:teltonika-listen
        {--host= : Address to bind (default TELTONIKA_HOST or 0.0.0.0)}
        {--port= : TCP port (default TELTONIKA_PORT or 5027)}';

    protected $description = 'Receive GPS data from Teltonika trackers (FMB920) over TCP';

    public function handle(TeltonikaIngestor $ingestor): int
    {
        $config = config('tracking.teltonika');
        $verbose = $this->output->isVerbose();

        $server = new TeltonikaServer(
            $ingestor,
            (string) ($this->option('host') ?: $config['host']),
            (int) ($this->option('port') ?: $config['port']),
            $config['max_connections'],
            $config['idle_timeout'],
            $config['max_packet_bytes'],
            function (string $level, string $message) use ($verbose) {
                if ($level === 'debug' && ! $verbose) {
                    return;
                }
                Log::log($level, "[teltonika] {$message}");
                $this->line(sprintf('[%s] %s', now()->format('H:i:s'), $message));
            },
        );

        $server->run();

        return self::SUCCESS;
    }
}
