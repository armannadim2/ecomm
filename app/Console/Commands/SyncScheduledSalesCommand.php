<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Actions\SyncScheduledSales;
use Illuminate\Console\Command;

/** Starts and ends the scheduled sale prices (MKT-03). Runs every minute from the scheduler. */
class SyncScheduledSalesCommand extends Command
{
    protected $signature = 'catalog:sync-sales';

    protected $description = 'Start and end scheduled sale prices';

    public function handle(SyncScheduledSales $sync): int
    {
        $result = $sync->handle();
        $this->info("Sales started: {$result['started']} · ended: {$result['ended']}");

        return self::SUCCESS;
    }
}
