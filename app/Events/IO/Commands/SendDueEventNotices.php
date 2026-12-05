<?php

declare(strict_types=1);

namespace App\Events\IO\Commands;

use App\Events\UseCases\SendDueTaskNoticesInteractor;
use App\Events\UseCases\SendEventRemindersInteractor;
use Illuminate\Console\Command;

/** php artisan events:send-due-notices   (scheduled daily at 07:00 in routes/console.php, so "on the day" reminders arrive in the morning) */
class SendDueEventNotices extends Command
{
    protected $signature = 'events:send-due-notices';

    protected $description = 'Remind ticket holders of events in two days or today, and committee members of tasks due tomorrow or overdue';

    public function handle(SendDueTaskNoticesInteractor $tasks, SendEventRemindersInteractor $reminders): int
    {
        $sent = $reminders->execute();
        $this->info("Event reminders: {$sent['two_days']} for two days' time, {$sent['today']} for today.");

        $result = $tasks->execute();
        $this->info("Tasks due tomorrow: {$result['due']}. Overdue: {$result['overdue']}.");

        return self::SUCCESS;
    }
}
