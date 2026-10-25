<?php

use App\Mail\ScheduledReportMail;
use App\Models\Authorization\Permission;
use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Report\ReportSchedule;
use App\Services\Report\ReportScheduleService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TaskStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday 21 Oct 2026, 10:00 UTC = 16:00 in Dhaka.
    $this->travelTo('2026-10-21 10:00:00');
    $this->seed([PermissionSeeder::class, TaskStatusSeeder::class]);
    $company = Company::factory()->create();
    $this->user = createUser(['employee_id' => Employee::factory()->create(['company_id' => $company->id])->id, 'email' => 'owner@example.test']);
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['report.access', 'task.access', 'all.task.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");
    Passport::actingAs($this->user);
});

function scheduleReport(array $attributes = [])
{
    return test()->postJson(route('report-schedule.store'), [
        'name' => 'Monday tasks',
        'report' => 'tasks',
        'period' => 'last_week',
        'frequency' => 'weekly',
        'weekday' => 1,
        'send_time' => '09:00',
        'timezone' => 'Asia/Dhaka',
        ...$attributes,
    ]);
}

test('a weekly schedule runs next at its local time', function () {
    scheduleReport()->assertCreated()
        // Monday 26 Oct 09:00 in Dhaka is 03:00 UTC.
        ->assertJsonPath('data.next_run_at', '2026-10-26T03:00:00.000000Z')
        ->assertJsonPath('data.period_label', 'Last week');

    scheduleReport(['name' => 'Month end', 'frequency' => 'monthly', 'weekday' => null, 'month_day' => 1, 'period' => 'last_month'])
        ->assertCreated()
        ->assertJsonPath('data.next_run_at', '2026-11-01T03:00:00.000000Z');

    scheduleReport(['name' => 'Bad', 'weekday' => null])->assertJsonValidationErrors('weekday');
    scheduleReport(['name' => 'Bad', 'report' => 'salaries'])->assertJsonValidationErrors('report');
});

test('due schedules are emailed once to their owner with the report attached', function () {
    Mail::fake();
    scheduleReport()->assertCreated();
    $service = app(ReportScheduleService::class);

    expect($service->sendDue(CarbonImmutable::parse('2026-10-26 03:05:00')))->toBe(1)
        ->and($service->sendDue(CarbonImmutable::parse('2026-10-26 03:10:00')))->toBe(0);

    Mail::assertSent(ScheduledReportMail::class, 1);
    Mail::assertSent(ScheduledReportMail::class, function (ScheduledReportMail $mail) {
        return $mail->hasTo('owner@example.test')
            && $mail->data['filters'] === ['from' => '2026-10-17', 'to' => '2026-10-23']
            && str_contains($mail->csv, 'Project,Tasks,Open,Overdue')
            && count($mail->attachments()) === 1;
    });

    $schedule = ReportSchedule::first();
    expect($schedule->last_status)->toBe(ReportSchedule::STATUS_SENT)
        ->and($schedule->next_run_at->toIso8601String())->toBe('2026-11-02T03:00:00+00:00');
});

test('a schedule pauses itself when its owner loses report access', function () {
    Mail::fake();
    scheduleReport()->assertCreated();
    $this->user->role->permissions()->sync(Permission::whereIn('slug', ['task.access'])->pluck('id'));
    cache()->forget("role:{$this->user->role_id}:permissions");

    app(ReportScheduleService::class)->sendDue(CarbonImmutable::parse('2026-10-26 03:05:00'));

    Mail::assertNothingSent();
    expect(ReportSchedule::first())
        ->is_active->toBeFalse()
        ->last_status->toBe(ReportSchedule::STATUS_SKIPPED);
});

test('owners pause, resume, send now and delete; others cannot touch it', function () {
    Mail::fake();
    $id = scheduleReport()->json('data.id');

    $this->putJson(route('report-schedule.update', $id), ['is_active' => false])->assertOk()->assertJsonPath('data.next_run_at', null);
    $this->putJson(route('report-schedule.update', $id), ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
    $this->postJson(route('report-schedule.send', $id))->assertOk()->assertJsonPath('data.last_status', 'sent');
    Mail::assertSent(ScheduledReportMail::class, 1);

    $other = createUser();
    $other->role->permissions()->sync(Permission::whereIn('slug', ['report.access'])->pluck('id'));
    cache()->forget("role:{$other->role_id}:permissions");
    Passport::actingAs($other);
    $this->getJson(route('report-schedule.index'))->assertOk()->assertJsonCount(0, 'data');
    $this->putJson(route('report-schedule.update', $id), ['is_active' => false])->assertNotFound();
    $this->deleteJson(route('report-schedule.destroy', $id))->assertNotFound();

    Passport::actingAs($this->user);
    $this->deleteJson(route('report-schedule.destroy', $id))->assertOk();
    expect(ReportSchedule::count())->toBe(0);
});

test('relative periods resolve in the schedule timezone', function () {
    $schedule = new ReportSchedule(['period' => 'last_month', 'timezone' => 'Asia/Dhaka']);
    $moment = CarbonImmutable::parse('2026-10-31 19:00:00');

    expect($schedule->periodAt($moment))->toBe(['from' => '2026-10-01', 'to' => '2026-10-31']);

    $schedule->period = 'week_to_date';
    expect($schedule->periodAt(CarbonImmutable::parse('2026-10-21 10:00:00')))->toBe(['from' => '2026-10-17', 'to' => '2026-10-21']);
});
