<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\User;
use App\Services\Meeting\MeetingContentService;
use App\Services\Meeting\MeetingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Meetings for the demo company, scheduled through MeetingService so series,
 * responses and history look real: a daily standup, a sprint review with an
 * agenda, a confidential 1:1, a past planning meeting with notes and action
 * items, and a meeting today still waiting for responses. When the admin
 * login has an employee, it also gets a walkthrough of every meeting step.
 * Needs ProjectDemoSeeder first. Re-running is a no-op.
 */
class MeetingDemoSeeder extends Seeder
{
    private const TIMEZONE = 'Asia/Dhaka';

    private MeetingService $meetings;

    private MeetingContentService $content;

    private CarbonImmutable $today;

    private CarbonImmutable $realNow;

    public function run(): void
    {
        $company = Company::where('name', TaskDemoSeeder::COMPANY_NAME)->first();
        $admin = User::whereHas('role.permissions', fn ($q) => $q->where('slug', 'all.project.access'))->first();
        if (! $company || ! $admin) {
            $this->command?->error('Run ProjectDemoSeeder and PermissionSeeder (with an admin role) first.');

            return;
        }

        $this->grantRoles($admin);

        // Demo invitations are not emailed.
        Notification::fake();
        $this->meetings = app(MeetingService::class);
        $this->content = app(MeetingContentService::class);
        $this->realNow = CarbonImmutable::now();
        $this->today = $this->realNow->setTimezone(self::TIMEZONE)->startOfDay();

        if (Meeting::where('company_id', $company->id)->exists()) {
            $this->command?->info('Meeting demo data already exists.');
        } else {
            DB::transaction(fn () => $this->createMeetings());
        }
        DB::transaction(fn () => $this->addMemberActionItem($company));
        DB::transaction(fn () => $this->addAdminWalkthrough($company, $admin));

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Meeting demo data ready: a daily standup, a sprint review, a 1:1 and a meeting today awaiting responses.');
    }

    /**
     * Admins run every non-confidential meeting; demo users schedule their own.
     */
    private function grantRoles(User $admin): void
    {
        $grants = [
            $admin->role->name => ['all.meeting.access', 'meeting.access', 'meeting.create', 'meeting.edit', 'meeting.destroy'],
            'Demo Task Manager' => ['meeting.access', 'meeting.create', 'meeting.edit', 'meeting.destroy'],
            'Demo Task Member' => ['meeting.access', 'meeting.create', 'meeting.edit', 'meeting.destroy'],
        ];

        foreach ($grants as $roleName => $slugs) {
            $role = Role::where('name', $roleName)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', $slugs)->pluck('id'));
                cache()->forget("role:{$role->id}:permissions");
            }
        }
        cache()->forget("role:{$admin->role_id}:permission_all_ids");
    }

    /**
     * Gives the demo developer an open action item, so My Work shows one.
     */
    private function addMemberActionItem(Company $company): void
    {
        $planning = Meeting::where('company_id', $company->id)->where('title', 'Portal release planning')->first();
        $title = 'Add CI failure alerts to the team channel';
        if (! $planning || $planning->actionItems()->where('title', $title)->exists()) {
            return;
        }

        $this->actAs(User::where('email', 'demo.manager@tmps.test')->firstOrFail(), 3);
        $this->content->storeActionItem($planning, [
            'title' => $title,
            'assignee_id' => Employee::where('code', 'DEMO-KARIM')->value('id'),
            'due_date' => $this->day(1),
        ]);
    }

    /**
     * Meetings the admin login takes part in, one for each step of a
     * meeting's life: scheduled with an agenda and mixed replies, an
     * invitation to answer, one today, rescheduled, cancelled, recurring,
     * confidential, held but not recorded, and fully recorded with notes,
     * attendance and action items (one already a task).
     */
    private function addAdminWalkthrough(Company $company, User $admin): void
    {
        if (! $admin->employee_id) {
            $this->command?->warn('The admin login has no employee, so the admin meeting walkthrough was skipped. Link it to an employee and run this seeder again.');

            return;
        }
        if (Meeting::where('company_id', $company->id)->where('title', 'Vendor selection review')->exists()) {
            $this->command?->info('Admin meeting walkthrough already exists.');

            return;
        }

        $me = $admin->employee_id;
        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->firstOrFail()->id;
        $invite = fn (array $required, array $optional = []) => [
            ...array_map(fn (string $key) => ['employee_id' => $person($key), 'is_required' => true], $required),
            ...array_map(fn (string $key) => ['employee_id' => $person($key), 'is_required' => false], $optional),
        ];
        $reply = function (Meeting $meeting, string $key, string $rsvp, ?string $note = null) use ($person) {
            $meeting->participants()->where('employee_id', $person($key))
                ->update(['rsvp' => $rsvp, 'rsvp_note' => $note, 'responded_at' => now()]);
        };
        $schedule = fn (array $details) => $this->meetings->storeMeeting([
            'type' => 'meeting',
            'timezone' => self::TIMEZONE,
            ...$details,
        ])['meeting'];
        $portal = Project::where('name', 'Customer self-service portal')->first();

        // 1. Held five days ago and fully recorded: attendance, notes, action items.
        $this->actAs($admin, 8);
        $vendor = $schedule([
            'title' => 'Vendor selection review',
            'type' => 'review',
            'purpose' => 'Pick the support-desk vendor for next year.',
            'objectives' => "Compare the three shortlisted vendors\nAgree on one to take to finance",
            'pre_reading' => 'Vendor comparison sheet (shared drive › Procurement › Support desk 2027).',
            'starts_at' => $this->at(-5, '11:00'),
            'ends_at' => $this->at(-5, '12:00'),
            'location' => 'Dhaka HQ · Board room',
            'participants' => $invite(['rahim', 'tanvir'], ['sadia']),
        ]);
        $this->content->saveAgenda($vendor, [
            ['title' => 'Scores from the trial', 'owner_id' => $person('tanvir'), 'duration_minutes' => 20],
            ['title' => 'Cost over three years', 'owner_id' => $me, 'duration_minutes' => 20],
            ['title' => 'Decision and next steps', 'owner_id' => $me, 'duration_minutes' => 20],
        ]);
        $reply($vendor, 'rahim', 'accepted');
        $reply($vendor, 'tanvir', 'accepted');
        $reply($vendor, 'sadia', 'tentative', 'May join late.');
        $this->actAs($admin, 5, '13:30');
        $this->meetings->recordAttendance($vendor, ['entries' => [
            ['employee_id' => $me, 'attendance' => 'attended'],
            ['employee_id' => $person('rahim'), 'attendance' => 'attended'],
            ['employee_id' => $person('tanvir'), 'attendance' => 'attended'],
            ['employee_id' => $person('sadia'), 'attendance' => 'apologies'],
        ]]);
        $this->meetings->updateMeeting([
            'notes' => "Decision: go with HelpPoint. Best trial scores and 18% cheaper over three years.\nRunner-up: DeskFlow, kept as the fallback.\nFinance needs the shortlist and the cost sheet before the budget review.",
            'lock_version' => $vendor->refresh()->lock_version,
        ], $vendor);
        $vendor = $this->content->storeActionItem($vendor, ['title' => 'Send the shortlist and cost sheet to finance', 'assignee_id' => $me, 'due_date' => $this->day(2)]);
        $vendor = $this->content->storeActionItem($vendor, ['title' => 'Book reference calls with two HelpPoint customers', 'assignee_id' => $person('tanvir'), 'due_date' => $this->day(3)]);
        $vendor = $this->content->storeActionItem($vendor, ['title' => 'Check the data-protection terms in the contract', 'assignee_id' => $person('sadia'), 'due_date' => $this->day(-1)]);
        $this->content->convertActionItem($vendor, $vendor->actionItems->firstWhere('assignee_id', $person('tanvir')), []);

        // 2. Held yesterday; attendance and notes are still to be recorded.
        $this->actAs($admin, 4);
        $move = $schedule([
            'title' => 'Office move planning',
            'purpose' => 'Plan the move to the new floor in December.',
            'starts_at' => $this->at(-1, '15:00'),
            'ends_at' => $this->at(-1, '15:45'),
            'location' => 'Dhaka HQ · Room 4B',
            'participants' => $invite(['tanvir', 'farhana']),
        ]);
        $this->content->saveAgenda($move, [
            ['title' => 'Seating plan', 'owner_id' => $person('farhana'), 'duration_minutes' => 20],
            ['title' => 'Moving day and IT setup', 'owner_id' => $person('tanvir'), 'duration_minutes' => 25],
        ]);
        $reply($move, 'tanvir', 'accepted');
        $reply($move, 'farhana', 'accepted');

        // 3. A weekly series that started three weeks ago, attendance on past ones.
        $this->actAs($admin, 22);
        $weekly = $schedule([
            'title' => 'Leadership weekly',
            'type' => 'ceremony',
            'purpose' => 'Numbers, risks and decisions that need the leadership team.',
            'starts_at' => $this->at(-21, '10:00'),
            'ends_at' => $this->at(-21, '10:45'),
            'online_url' => 'https://meet.example.com/leadership-weekly',
            'participants' => $invite(['rahim', 'sadia']),
            'recurrence' => ['frequency' => 'weekly', 'end_type' => 'never'],
        ]);
        $this->actAs($admin, 0);
        Meeting::where('series_id', $weekly->series_id)->where('ends_at', '<', now())->orderBy('starts_at')->get()
            ->each(function (Meeting $occurrence, int $index) use ($me, $person) {
                $occurrence->participants()->update(['rsvp' => 'accepted']);
                $this->meetings->recordAttendance($occurrence, ['entries' => [
                    ['employee_id' => $me, 'attendance' => 'attended'],
                    ['employee_id' => $person('rahim'), 'attendance' => 'attended'],
                    ['employee_id' => $person('sadia'), 'attendance' => $index === 1 ? 'no_show' : 'attended'],
                ]]);
            });

        // 4. A confidential weekly 1:1 only the two of them can see.
        $this->actAs($admin, 8);
        $schedule([
            'title' => '1:1 — Sadia Islam',
            'type' => 'one_on_one',
            'visibility' => Meeting::VISIBILITY_CONFIDENTIAL,
            'starts_at' => $this->at(-7, '16:00'),
            'ends_at' => $this->at(-7, '16:30'),
            'participants' => $invite(['sadia']),
            'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 6],
        ]);

        // 5. Tomorrow: organized by the admin with an agenda and mixed replies.
        $this->actAs($admin, 2);
        $kickoff = $schedule([
            'title' => 'Q4 roadmap kickoff',
            'purpose' => 'Agree the three things the portal team ships this quarter.',
            'objectives' => "Rank the candidate features\nAgree owners and rough dates\nName the risks we accept",
            'pre_reading' => 'Customer feedback summary for Q3 and the draft roadmap.',
            'project_id' => $portal?->id,
            'chair_id' => $person('rahim'),
            'starts_at' => $this->at(1, '10:00'),
            'ends_at' => $this->at(1, '11:30'),
            'location' => 'Dhaka HQ · Board room',
            'online_url' => 'https://meet.example.com/q4-kickoff',
            'participants' => $invite(['karim', 'tanvir'], ['nusrat']),
        ]);
        $this->content->saveAgenda($kickoff, [
            ['title' => 'What customers asked for in Q3', 'owner_id' => $person('rahim'), 'duration_minutes' => 20],
            ['title' => 'Candidate features and effort', 'owner_id' => $person('karim'), 'duration_minutes' => 30],
            ['title' => 'Ranking and owners', 'owner_id' => $me, 'duration_minutes' => 30],
            ['title' => 'Risks', 'duration_minutes' => 10],
        ]);
        $reply($kickoff, 'rahim', 'accepted');
        $reply($kickoff, 'karim', 'tentative', 'Might be 10 minutes late after the release call.');
        $reply($kickoff, 'nusrat', 'declined', 'On leave that day. Will read the notes.');

        // 6. Organized by Sadia; the admin has not answered yet.
        $this->actAs($admin, 1);
        $budget = $schedule([
            'title' => 'Budget review with finance',
            'organizer_id' => $person('sadia'),
            'purpose' => 'Approve next year\'s support-desk budget.',
            'starts_at' => $this->at(2, '14:00'),
            'ends_at' => $this->at(2, '15:00'),
            'location' => 'Finance room',
            'participants' => [['employee_id' => $me, 'is_required' => true]],
        ]);
        $budget->participants()->where('employee_id', $me)->update(['rsvp' => 'invited', 'responded_at' => null]);

        // 7. Later today, hosted by the admin.
        $soon = $this->realNow->setTimezone(self::TIMEZONE)->addHours(2)->startOfHour();
        $this->actAs($admin, 0);
        $schedule([
            'title' => 'Hiring sync',
            'purpose' => 'Go through this week\'s candidates for the support engineer role.',
            'starts_at' => $soon->format('Y-m-d H:i'),
            'ends_at' => $soon->addMinutes(30)->format('Y-m-d H:i'),
            'online_url' => 'https://meet.example.com/hiring-sync',
            'participants' => $invite(['farhana']),
        ]);

        // 8. Rescheduled to a later slot, with the reason in its history.
        $this->actAs($admin, 3);
        $advisory = $schedule([
            'title' => 'Customer advisory call',
            'type' => 'external',
            'purpose' => 'Hear from three key customers about the portal beta.',
            'starts_at' => $this->at(4, '10:00'),
            'ends_at' => $this->at(4, '11:00'),
            'online_url' => 'https://meet.example.com/advisory',
            'participants' => $invite(['rahim'], ['nusrat']),
        ]);
        $this->actAs($admin, 1);
        $this->meetings->updateMeeting([
            'starts_at' => $this->at(5, '16:00'),
            'ends_at' => $this->at(5, '17:00'),
            'timezone' => self::TIMEZONE,
            'reason' => 'The customers asked for a later slot.',
            'lock_version' => $advisory->refresh()->lock_version,
        ], $advisory);

        // 9. Cancelled, with the reason kept.
        $this->actAs($admin, 4);
        $offsite = $schedule([
            'title' => 'Team offsite logistics',
            'purpose' => 'Venue, travel and agenda for the December offsite.',
            'starts_at' => $this->at(3, '12:00'),
            'ends_at' => $this->at(3, '12:30'),
            'participants' => $invite(['tanvir', 'farhana']),
        ]);
        $this->actAs($admin, 1);
        $this->meetings->cancelMeeting($offsite->refresh(), ['reason' => 'Offsite moved to January; we will plan it after the holidays.']);
    }

    private function createMeetings(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->firstOrFail();
        $member = User::where('email', 'demo.member@tmps.test')->firstOrFail();
        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->firstOrFail()->id;
        $portal = Project::where('name', 'Customer self-service portal')->first();
        $ci = Project::where('name', 'CI reliability')->first();
        $people = fn (array $keys, array $optional = []) => [
            ...array_map(fn (string $key) => ['employee_id' => $person($key), 'is_required' => true], $keys),
            ...array_map(fn (string $key) => ['employee_id' => $person($key), 'is_required' => false], $optional),
        ];

        // A weekday standup that started two weeks ago, with attendance on the past ones.
        $this->actAs($manager, 15);
        $standup = $this->meetings->storeMeeting([
            'title' => 'Platform standup',
            'type' => 'ceremony',
            'purpose' => 'Yesterday, today, blockers. Keep it to fifteen minutes.',
            'project_id' => $portal?->id,
            'starts_at' => $this->at(-14, '09:30'),
            'ends_at' => $this->at(-14, '09:45'),
            'timezone' => self::TIMEZONE,
            'online_url' => 'https://meet.example.com/platform-standup',
            'participants' => $people(['karim', 'nusrat', 'farhana']),
            'recurrence' => ['frequency' => 'weekly', 'weekdays' => [1, 2, 3, 4, 7], 'end_type' => 'never'],
        ])['meeting'];
        Meeting::where('series_id', $standup->series_id)->where('ends_at', '<', $this->realNow)->get()
            ->each(function (Meeting $meeting) use ($person) {
                $meeting->participants()->update(['rsvp' => 'accepted', 'attendance' => 'attended']);
                if ($meeting->occurrence_date->day % 3 === 0) {
                    $meeting->participants()->where('employee_id', $person('farhana'))->update(['attendance' => 'apologies']);
                }
            });

        // A past planning meeting with notes and action items, one already a task.
        $this->actAs($manager, 4);
        $planning = $this->meetings->storeMeeting([
            'title' => 'Portal release planning',
            'type' => 'meeting',
            'purpose' => 'Agree the scope and date of the first public release.',
            'objectives' => "Freeze the release scope\nPick the release date",
            'project_id' => $portal?->id,
            'starts_at' => $this->at(-3, '11:00'),
            'ends_at' => $this->at(-3, '12:00'),
            'timezone' => self::TIMEZONE,
            'location' => 'Dhaka HQ · Room 4B',
            'participants' => $people(['karim', 'nusrat'], ['tanvir']),
        ])['meeting'];
        $this->content->saveAgenda($planning, [
            ['title' => 'Scope review', 'owner_id' => $person('karim'), 'duration_minutes' => 25],
            ['title' => 'Release date and comms', 'owner_id' => $person('rahim'), 'duration_minutes' => 20],
            ['title' => 'Risks', 'duration_minutes' => 15],
        ]);
        $planning->participants()->update(['rsvp' => 'accepted', 'attendance' => 'attended']);
        $planning->participants()->where('employee_id', $person('tanvir'))->update(['rsvp' => 'declined', 'attendance' => 'apologies']);
        $this->actAs($manager, 3);
        $this->meetings->updateMeeting([
            'notes' => "Scope frozen: login, ticket tracking and invoices. Invoice PDF export moves to the next release.\nRelease on the planned date if UAT passes.",
            'lock_version' => $planning->refresh()->lock_version,
        ], $planning);
        $planning = $this->content->storeActionItem($planning, ['title' => 'Share the frozen scope with support', 'assignee_id' => $person('nusrat'), 'due_date' => $this->day(2)]);
        $planning = $this->content->storeActionItem($planning, ['title' => 'Draft the release announcement', 'assignee_id' => $person('rahim'), 'due_date' => $this->day(5)]);
        $this->content->convertActionItem($planning, $planning->actionItems->first(), []);

        // The sprint review later this week, with an agenda.
        $this->actAs($manager, 1);
        $review = $this->meetings->storeMeeting([
            'title' => 'Portal sprint review',
            'type' => 'review',
            'purpose' => 'Demo what shipped this sprint and agree what is next.',
            'project_id' => $portal?->id,
            'starts_at' => $this->at(2, '11:00'),
            'ends_at' => $this->at(2, '11:45'),
            'timezone' => self::TIMEZONE,
            'location' => 'Dhaka HQ · Room 2A',
            'online_url' => 'https://meet.example.com/portal-review',
            'participants' => $people(['karim', 'nusrat', 'farhana'], ['sadia']),
        ])['meeting'];
        $this->content->saveAgenda($review, [
            ['title' => 'Demo: ticket tracking', 'owner_id' => $person('karim'), 'duration_minutes' => 15],
            ['title' => 'Demo: login and SSO screens', 'owner_id' => $person('nusrat'), 'duration_minutes' => 10],
            ['title' => 'Release readiness', 'owner_id' => $person('rahim'), 'duration_minutes' => 15],
            ['title' => 'Next sprint candidates', 'duration_minutes' => 10],
        ]);

        // A confidential weekly 1:1 only the two of them can see.
        $this->actAs($manager, 6);
        $this->meetings->storeMeeting([
            'title' => '1:1 — Karim Hasan',
            'type' => 'one_on_one',
            'visibility' => Meeting::VISIBILITY_CONFIDENTIAL,
            'starts_at' => $this->at(-2, '14:30'),
            'ends_at' => $this->at(-2, '15:00'),
            'timezone' => self::TIMEZONE,
            'participants' => $people(['karim']),
            'recurrence' => ['frequency' => 'weekly', 'end_type' => 'count', 'max_occurrences' => 8],
        ]);

        // Today: organized by the member, still waiting on the manager's answer.
        $this->actAs($member, 1);
        $this->meetings->storeMeeting([
            'title' => 'CI reliability check-in',
            'type' => 'meeting',
            'purpose' => 'Go through last week\'s flaky runs and decide what to quarantine.',
            'project_id' => $ci?->id,
            'starts_at' => $this->at(0, '15:00'),
            'ends_at' => $this->at(0, '15:30'),
            'timezone' => self::TIMEZONE,
            'online_url' => 'https://meet.example.com/ci-check-in',
            'participants' => $people(['rahim', 'farhana']),
        ]);
    }

    /**
     * Act as the user on a past day; $time is UTC and defaults to early morning.
     */
    private function actAs(User $user, int $daysAgo, string $time = '02:30'): void
    {
        auth('api')->setUser($user);
        [$hour, $minute] = array_map('intval', explode(':', $time));
        $moment = $daysAgo === 0 ? $this->realNow : $this->realNow->subDays($daysAgo)->setTime($hour, $minute);
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    /**
     * "Y-m-d H:i" in the demo timezone, $offset days from today.
     */
    private function at(int $offset, string $time): string
    {
        return $this->today->addDays($offset)->format('Y-m-d').' '.$time;
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
