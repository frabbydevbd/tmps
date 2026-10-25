<?php

namespace Database\Seeders;

use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingFeedback;
use App\Models\User;
use App\Services\Meeting\MeetingFollowUpService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\NotificationFake;

/**
 * Meeting follow-up walk-through on top of the meeting demos: deferral
 * history on the standup's overdue action items, feedback on past meetings,
 * and today's overdue escalations in the bell. Each part is added once.
 * Needs MeetingMinutesDemoSeeder first.
 */
class FollowUpDemoSeeder extends Seeder
{
    private const COMMENTS = [
        'Clear outcomes, good pace.',
        'We could skip the status round and read it before.',
        'Ran over; the last item was rushed.',
        'Useful, the decisions were written down right away.',
    ];

    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        if (! $manager || ! Meeting::where('title', 'Platform standup')->exists()) {
            $this->command?->error('Run MeetingDemoSeeder and MeetingMinutesDemoSeeder first.');

            return;
        }

        // MeetingDemoSeeder fakes notifications for its emails; escalations are in-app.
        if (Notification::getFacadeRoot() instanceof NotificationFake) {
            Notification::swap(new ChannelManager(app()));
        }

        // Only the demo meetings, so other data in the database is left alone.
        $demoMeetingIds = Meeting::where('company_id', $manager->employee?->company_id)->pluck('id')->all();
        $this->recordDeferrals($manager);
        $this->addFeedback($demoMeetingIds);
        $sent = $demoMeetingIds ? app(MeetingFollowUpService::class)->escalateOverdue(null, $demoMeetingIds) : 0;

        $this->command?->info('Meeting follow-up demo data ready:');
        $this->command?->line('  "Platform standup" action items: deferral history (one deferred twice) and overdue escalations');
        $this->command?->line("  Bell: {$sent} overdue notice(s) for the owners and the manager");
        $this->command?->line('  Past meetings: participant feedback; Reports → Meetings shows the trend and the follow-up list');
    }

    /**
     * Earlier deferrals, written as history: the item's current date stays.
     */
    private function recordDeferrals(User $manager): void
    {
        $standupItems = MeetingActionItem::query()->whereHas('meeting', fn ($query) => $query->where('title', 'Platform standup'));
        if ((clone $standupItems)->where('deferral_count', '>', 0)->exists()) {
            return;
        }
        $items = $standupItems->whereNull('task_id')->whereNotNull('due_date')->orderByDesc('id')->get()->unique('title');

        $reasons = [
            ['Waiting for DevOps access to the runners', 'The pipeline vendor had an outage'],
            ['Key rotation needs the security team to sign off'],
        ];
        foreach ($items->values()->take(count($reasons)) as $index => $item) {
            $steps = $reasons[$index];
            $due = CarbonImmutable::parse($item->due_date);
            foreach ($steps as $step => $reason) {
                $back = (count($steps) - $step) * 2;
                $item->deferrals()->create([
                    'from_date' => $due->subDays($back)->toDateString(),
                    'to_date' => $due->subDays($back - 2)->toDateString(),
                    'reason' => $reason,
                    'user_id' => $manager->id,
                    'created_at' => now()->subDays($back + 1),
                ]);
            }
            $item->forceFill(['deferral_count' => count($steps)])->saveQuietly();
        }
    }

    /**
     * A spread of answers from participants of meetings that are over.
     *
     * @param  array<int, int>  $meetingIds
     */
    private function addFeedback(array $meetingIds): void
    {
        Meeting::query()->whereIn('id', $meetingIds)->where('status', '!=', Meeting::STATUS_CANCELLED)->where('ends_at', '<', now())
            ->whereDoesntHave('feedback')->with('participants')->get()
            ->each(function (Meeting $meeting) {
                foreach ($meeting->participants->take(4)->values() as $index => $participant) {
                    if (($meeting->id + $index) % 5 === 4) {
                        continue;
                    }
                    MeetingFeedback::create([
                        'meeting_id' => $meeting->id,
                        'employee_id' => $participant->employee_id,
                        'rating' => 3 + (($meeting->id + $participant->employee_id) % 3),
                        'clear_outcomes' => ($meeting->id + $index) % 4 !== 1,
                        'comment' => $index === 0 ? self::COMMENTS[$meeting->id % count(self::COMMENTS)] : null,
                    ]);
                }
            });
    }
}
