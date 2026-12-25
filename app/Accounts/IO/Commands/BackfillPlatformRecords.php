<?php

declare(strict_types=1);

namespace App\Accounts\IO\Commands;

use App\Accounts\UseCases\PlatformBackfill;
use Illuminate\Console\Command;

/** php artisan accounts:backfill   (the same as the button on Accounts → Setup; safe to run again) */
class BackfillPlatformRecords extends Command
{
    protected $signature = 'accounts:backfill';

    protected $description = 'Post membership fees, contributions, ticket sales and verified event expenses that are not in the books yet';

    public function handle(PlatformBackfill $backfill): int
    {
        $pending = $backfill->pending();
        $this->info("Waiting: {$pending['fees']} fees, {$pending['contributions']} contributions, {$pending['ticket_sales']} ticket sales, {$pending['expenses']} expenses.");

        $result = $backfill->run(null);
        $this->info("Posted {$result['posted']}.");
        foreach ($result['skipped'] as $line) {
            $this->warn("Skipped: {$line}");
        }

        return self::SUCCESS;
    }
}
