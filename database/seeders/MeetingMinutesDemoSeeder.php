<?php

namespace Database\Seeders;

use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Task\Task;
use App\Models\User;
use App\Services\Meeting\MeetingMinutesService;
use App\Services\Meeting\MeetingOutcomeService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Minutes walk-through on top of the meeting demos: the release planning
 * meeting with discussion, decisions and risks, its minutes approved; and
 * the latest standup's minutes waiting for approval. Each part is added
 * once. Needs MeetingPreparationDemoSeeder first.
 */
class MeetingMinutesDemoSeeder extends Seeder
{
    private CarbonImmutable $today;

    public function run(): void
    {
        $this->today = CarbonImmutable::today();
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $planning = Meeting::where('title', 'Portal release planning')->first();
        $standup = Meeting::where('title', 'Platform standup')->where('ends_at', '<', now())
            ->where('status', '!=', Meeting::STATUS_CANCELLED)->orderByDesc('starts_at')->first();
        if (! $manager || ! $planning || ! $standup) {
            $this->command?->error('Run MeetingDemoSeeder and MeetingPreparationDemoSeeder first.');

            return;
        }

        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->value('id');

        DB::transaction(function () use ($manager, $planning, $standup, $person) {
            $this->recordPlanning($planning, $manager, $person);
            $this->submitStandup($standup, $manager);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Meeting minutes demo data ready:');
        $this->command?->line('  "Portal release planning" → approved minutes (v1) with discussion, 2 decisions and 2 risks');
        $this->command?->line('  Latest "Platform standup" → minutes waiting for approval');
        $this->command?->line('  Decision Log (menu): every decision across meetings');
    }

    private function recordPlanning(Meeting $planning, User $manager, \Closure $person): void
    {
        if ($planning->decisions()->exists()) {
            return;
        }

        $outcomes = app(MeetingOutcomeService::class);
        $minutes = app(MeetingMinutesService::class);
        $this->actAs($manager, 3);
        $agenda = $planning->agendaItems()->get();

        $invoiceTask = Task::where('title', 'Invoice PDF export')->first();
        $outcomes->storeDecision($planning, [
            'statement' => 'Invoice PDF export moves to the next release',
            'rationale' => 'It needs a new PDF library and there is not enough time to test it.',
            'owner_id' => $person('karim'),
            'agenda_item_id' => $agenda[0]->id ?? null,
            'task_id' => $invoiceTask?->id,
        ]);
        $outcomes->storeDecision($planning, [
            'statement' => 'Release on the planned date if UAT passes',
            'owner_id' => $person('rahim'),
            'agenda_item_id' => $agenda[1]->id ?? null,
        ]);
        $outcomes->storeRisk($planning, [
            'kind' => 'risk', 'title' => 'UAT may not finish before the release date', 'severity' => 'high',
            'owner_id' => $person('karim'), 'agenda_item_id' => $agenda[2]->id ?? null,
        ]);
        $outcomes->storeRisk($planning, ['kind' => 'question', 'title' => 'Who signs off for the support team?', 'severity' => 'medium']);

        $state = $minutes->getMinutes($planning->refresh());
        $minutes->saveDraft($planning, [
            'discussion' => $agenda->count() >= 2 ? [
                $agenda[0]->id => 'Login, ticket tracking and invoices stay in. Invoice export needs a new PDF library.',
                $agenda[1]->id => 'Keep the planned date; announce a week ahead.',
            ] : [],
            'lock_version' => $state['lock_version'],
        ]);
        $minutes->submit($planning->refresh(), 'Ready for sign-off');
        $this->actAs($manager, 2);
        $minutes->approve($planning->refresh());
    }

    private function submitStandup(Meeting $standup, User $manager): void
    {
        if ($standup->minutes()->exists()) {
            return;
        }

        $minutes = app(MeetingMinutesService::class);
        $this->actAs($manager, 0);
        $state = $minutes->getMinutes($standup);
        $minutes->saveDraft($standup, [
            'notes' => "Staging deploys are blocked by the expired API keys.\nKarim takes the pipeline; Farhana rotates the keys today.",
            'lock_version' => $state['lock_version'],
        ]);
        $minutes->submit($standup->refresh(), null);
    }

    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        if ($daysAgo === 0) {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();

            return;
        }
        $moment = $this->today->subDays($daysAgo)->setTime(16, 0);
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }
}
