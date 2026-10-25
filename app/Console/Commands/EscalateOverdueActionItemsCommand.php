<?php

namespace App\Console\Commands;

use App\Services\Meeting\MeetingFollowUpService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('meetings:escalate-overdue-actions')]
#[Description('Notify owners, then managers, about overdue meeting action items (each level once per due date)')]
class EscalateOverdueActionItemsCommand extends Command
{
    public function handle(MeetingFollowUpService $service): int
    {
        $sent = $service->escalateOverdue();
        $this->info("Sent {$sent} escalation notice(s).");

        return self::SUCCESS;
    }
}
