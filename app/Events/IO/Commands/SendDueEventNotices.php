<?php

declare(strict_types=1);

namespace App\Events\IO\Commands;

use App\Events\UseCases\SendDueTaskNoticesInteractor;
use Illuminate\Console\Command;

/** php artisan events:send-due-notices   (scheduled daily in routes/console.php) */
class SendDueEventNotices extends Command
{
    protected $signature = 'events:send-due-notices';

    protected $description = 'Remind event committee members of tasks due tomorrow or overdue';

    public function handle(SendDueTaskNoticesInteractor $send): int
    {
        $result = $send->execute();
        $this->info("Tasks due tomorrow: {$result['due']}. Overdue: {$result['overdue']}.");

        return self::SUCCESS;
    }
}
