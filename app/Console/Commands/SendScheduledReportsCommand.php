<?php

namespace App\Console\Commands;

use App\Services\Report\ReportScheduleService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reports:send-scheduled')]
#[Description('Email scheduled reports whose time has come (each run once)')]
class SendScheduledReportsCommand extends Command
{
    public function handle(ReportScheduleService $service): int
    {
        $sent = $service->sendDue();
        $this->info("Sent {$sent} scheduled report(s).");

        return self::SUCCESS;
    }
}
