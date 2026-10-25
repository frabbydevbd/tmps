<?php

namespace App\Console\Commands;

use App\Services\Task\TaskNotifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tasks:send-due-reminders')]
#[Description('Notify assignees about open tasks due tomorrow or past due (each reminder once)')]
class SendTaskDueRemindersCommand extends Command
{
    public function handle(TaskNotifier $notifier): int
    {
        $sent = $notifier->sendDueReminders();
        $this->info("Sent {$sent} task reminder(s).");

        return self::SUCCESS;
    }
}
