<?php

use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\Meeting\MeetingActivity;
use App\Models\Organization\Company;
use App\Services\Meeting\MeetingPreparationService;
use Database\Seeders\AccessSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\MeetingDemoSeeder;
use Database\Seeders\TaskDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(AccessSeeder::class);
    $this->admin = createUser(['role_id' => 1]);
});

/**
 * Seed the demo data with the admin linked to an employee, as on a real install.
 */
function seedWithAdminEmployee(): Employee
{
    test()->seed(DemoDataSeeder::class);
    $company = Company::where('name', TaskDemoSeeder::COMPANY_NAME)->firstOrFail();
    $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => 'System', 'last_name' => 'Admin']);
    test()->admin->forceFill(['employee_id' => $employee->id])->save();
    test()->seed(MeetingDemoSeeder::class);

    return $employee;
}

test('without an employee the admin walkthrough is skipped', function () {
    $this->seed(DemoDataSeeder::class);

    expect(Meeting::where('title', 'Vendor selection review')->exists())->toBeFalse();
});

test('the admin walkthrough covers every step of a meeting', function () {
    $employee = seedWithAdminEmployee();
    Passport::actingAs($this->admin->fresh());

    $record = $this->getJson(route('my-work.meetings', ['timezone' => 'Asia/Dhaka']))->assertOk()->json('data');
    $upcoming = collect($record['upcoming'])->keyBy('title');
    $past = collect($record['past'])->keyBy('title');

    expect($upcoming->keys())->toContain('Q4 roadmap kickoff', 'Budget review with finance', 'Hiring sync', 'Customer advisory call', 'Team offsite logistics', 'Leadership weekly', '1:1 — Sadia Islam')
        ->and($upcoming['Team offsite logistics']['status'])->toBe('cancelled')
        ->and($upcoming['Budget review with finance']['my_rsvp'])->toBe('invited')
        ->and($past['Vendor selection review']['my_attendance'])->toBe('attended')
        ->and($past['Office move planning']['my_attendance'])->toBeNull()
        ->and($past->keys())->toContain('Leadership weekly')
        ->and(collect($record['action_items'])->pluck('title'))->toContain('Send the shortlist and cost sheet to finance');

    $kickoff = Meeting::where('title', 'Q4 roadmap kickoff')->firstOrFail();
    expect($kickoff->participants()->pluck('rsvp')->sort()->values()->all())->toBe(['accepted', 'accepted', 'declined', 'invited', 'tentative'])
        ->and($kickoff->agendaItems()->count())->toBe(4)
        ->and($kickoff->organizer_id)->toBe($employee->id);

    $vendor = Meeting::where('title', 'Vendor selection review')->firstOrFail();
    expect($vendor->notes)->toContain('HelpPoint')
        ->and($vendor->actionItems()->whereNotNull('task_id')->count())->toBe(1)
        ->and(MeetingActivity::where('meeting_id', Meeting::where('title', 'Customer advisory call')->value('id'))->where('event', 'rescheduled')->value('reason'))
        ->toBe('The customers asked for a later slot.');
});

test('running the walkthrough again adds nothing', function () {
    seedWithAdminEmployee();
    $count = Meeting::count();

    $this->seed(MeetingDemoSeeder::class);

    expect(Meeting::count())->toBe($count);
});

test('demo data prepares the sprint review and leaves standup items to carry forward', function () {
    $this->seed(DemoDataSeeder::class);

    $review = Meeting::where('title', 'Portal sprint review')->first();
    expect($review->preparationItems()->count())->toBe(3)
        ->and($review->agenda_version)->toBe(2)
        ->and($review->agendaItems()->first()->title)->toBe('Release readiness');

    $next = Meeting::where('title', 'Platform standup')->where('starts_at', '>', now())->orderBy('starts_at')->first();
    expect(app(MeetingPreparationService::class)->carryForwardCount($next))->toBe(2)
        ->and(MeetingActionItem::whereNotNull('carried_from_id')->count())->toBe(1);
});

test('demo data leaves approved minutes, minutes in review and a decision log', function () {
    $this->seed(DemoDataSeeder::class);

    $planning = Meeting::where('title', 'Portal release planning')->first();
    expect($planning->minutesStatus())->toBe('approved')
        ->and($planning->decisions()->count())->toBe(2)
        ->and($planning->risks()->count())->toBe(2)
        ->and($planning->minutes->versions()->first()->content['decisions'])->toHaveCount(2);

    $standup = Meeting::where('title', 'Platform standup')->where('ends_at', '<', now())->orderByDesc('starts_at')->first();
    expect($standup->minutesStatus())->toBe('in_review');
});
