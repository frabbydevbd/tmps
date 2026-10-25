<?php

namespace App\Console\Commands;

use App\Services\Meeting\MeetingRequestService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('meetings:process-requests')]
#[Description('Close meeting requests that reached their start unconfirmed and remind organizers a day before')]
class ProcessMeetingRequestsCommand extends Command
{
    public function handle(MeetingRequestService $service): int
    {
        $result = $service->processDue();
        $this->info("Closed {$result['closed']} and reminded {$result['reminded']} meeting request(s).");

        return self::SUCCESS;
    }
}
