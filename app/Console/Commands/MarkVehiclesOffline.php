<?php

namespace App\Console\Commands;

use App\Tracking\Teltonika\TeltonikaIngestor;
use Illuminate\Console\Command;

class MarkVehiclesOffline extends Command
{
    protected $signature = 'tracking:mark-offline';

    protected $description = 'Mark vehicles offline when their tracker has stopped reporting';

    public function handle(): int
    {
        $count = TeltonikaIngestor::markStaleVehiclesOffline();
        $this->info("{$count} vehicle(s) marked offline.");

        return self::SUCCESS;
    }
}
