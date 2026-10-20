<?php

namespace App\Console\Commands;

use App\Services\Meeting\MeetingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('meetings:extend-series')]
#[Description('Generate open-ended meeting series up to the scheduling horizon (safe to run repeatedly)')]
class ExtendMeetingSeriesCommand extends Command
{
    public function handle(MeetingService $meetings): int
    {
        $created = $meetings->extendOpenSeries();
        $this->info("Created {$created} meeting occurrence(s).");

        return self::SUCCESS;
    }
}
