<?php

namespace App\Console\Commands;

use App\Actions\RemindEndingShops;
use Illuminate\Console\Command;

class RemindEndingShopsCommand extends Command
{
    protected $signature = 'merchants:remind-ending';

    protected $description = 'Email the owners of shops whose trial or paid period ends soon';

    public function handle(RemindEndingShops $remindEndingShops): int
    {
        $count = $remindEndingShops->handle();

        $this->info("Sent {$count} reminder(s).");

        return self::SUCCESS;
    }
}
