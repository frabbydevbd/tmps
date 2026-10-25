<?php

namespace Database\Seeders;

use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingParticipant;
use App\Models\User;
use App\Notifications\Meeting\MeetingRequestNotification;
use App\Services\Meeting\MeetingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;

/**
 * Meeting requests on top of the meeting demos: a 1:1 the member has to
 * answer, a team review where some people answered, and a request the member
 * sent the manager. Emails are not sent; the bell gets the in-app notices.
 * Each request is added once. Needs TaskDemoSeeder first.
 */
class MeetingRequestDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->whereNotNull('employee_id')->first();
        $member = User::where('email', 'demo.member@tmps.test')->whereNotNull('employee_id')->first();
        if (! $manager || ! $member) {
            $this->command?->error('Run TaskDemoSeeder first.');

            return;
        }
        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->value('id');
        $day = fn (int $days, string $time) => CarbonImmutable::today('Asia/Dhaka')->addDays($days)->format('Y-m-d')." {$time}";

        // No emails from demo data; in-app notices are added below with the real channel.
        Notification::fake();
        $oneToOne = $this->request($manager, '1:1 — career check-in', 'one_on_one', $day(1, '15:00'), $day(1, '15:30'), [$member->employee_id]);
        $review = $this->request($manager, 'Q4 roadmap review', 'review', $day(2, '11:00'), $day(2, '12:00'), array_filter([$member->employee_id, $person('nusrat'), $person('farhana')]));
        $pairing = $this->request($member, 'Pairing on the SSO redirect fix', 'one_on_one', $day(1, '11:00'), $day(1, '12:00'), [$manager->employee_id]);
        Notification::swap(new ChannelManager(app()));

        if ($review && $review->wasRecentlyCreated) {
            $review->participants()->where('employee_id', $person('nusrat'))->update(['rsvp' => MeetingParticipant::RSVP_ACCEPTED, 'responded_at' => now()]);
            $review->participants()->where('employee_id', $person('farhana'))->update(['rsvp' => MeetingParticipant::RSVP_DECLINED, 'rsvp_note' => 'On leave that day', 'responded_at' => now()]);
            $manager->notify(new MeetingRequestNotification($review, MeetingRequestNotification::ANSWERED, null, ['response' => 'declined', 'note' => 'On leave that day', 'by' => 'Farhana Akter']));
        }
        if ($oneToOne?->wasRecentlyCreated) {
            $member->notify(new MeetingRequestNotification($oneToOne, MeetingRequestNotification::REQUESTED, $manager, ['mode' => Meeting::CONFIRM_AUTO]));
        }
        if ($review?->wasRecentlyCreated) {
            $member->notify(new MeetingRequestNotification($review, MeetingRequestNotification::REQUESTED, $manager, ['mode' => Meeting::CONFIRM_ORGANIZER]));
        }
        if ($pairing?->wasRecentlyCreated) {
            $manager->notify(new MeetingRequestNotification($pairing, MeetingRequestNotification::REQUESTED, $member, ['mode' => Meeting::CONFIRM_AUTO]));
        }

        $this->command?->info('Meeting request demo data ready:');
        $this->command?->line('  demo.member@tmps.test → Meetings: "Asked to you" has a 1:1 (accepting confirms it) and the Q4 roadmap review');
        $this->command?->line('  demo.manager@tmps.test → Meetings: "Your requests" shows the review with 1 accepted, 1 declined, 1 not answered; the member asked for a pairing session');
    }

    /**
     * @param  array<int, int>  $employeeIds
     */
    private function request(User $organizer, string $title, string $type, string $startsAt, string $endsAt, array $employeeIds): ?Meeting
    {
        $existing = Meeting::where('title', $title)->where('status', Meeting::STATUS_REQUESTED)->first();
        if ($existing) {
            return $existing;
        }

        auth('api')->setUser($organizer);
        $meeting = app(MeetingService::class)->storeMeeting([
            'title' => $title,
            'type' => $type,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => 'Asia/Dhaka',
            'request' => true,
            'participants' => array_map(fn (int $id) => ['employee_id' => $id], array_values($employeeIds)),
        ])['meeting'];
        auth('api')->forgetUser();
        $meeting->wasRecentlyCreated = true;

        return $meeting;
    }
}
