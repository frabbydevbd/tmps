<?php

namespace App\Console\Commands;

use App\Services\Meeting\MeetingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('meetings:send-reminders')]
#[Description('Email participants shortly before their meetings start (each meeting once)')]
class SendMeetingRemindersCommand extends Command
{
    public function handle(MeetingService $meetings): int
    {
        $sent = $meetings->sendReminders(config('meetings.reminder_minutes'));
        $this->info("Sent reminders for {$sent} meeting(s).");

        return self::SUCCESS;
    }
}
