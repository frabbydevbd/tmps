<?php

namespace Database\Seeders;

use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Meeting\MeetingActionItem;
use App\Models\User;
use App\Services\Meeting\MeetingContentService;
use App\Services\Meeting\MeetingPreparationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Meeting preparation walk-through on top of the meeting demo: a sprint
 * review with a checklist and two agenda versions, and a standup series
 * whose last meeting left open action items (one already carried once).
 * Each part is added once. Needs MeetingDemoSeeder first.
 */
class MeetingPreparationDemoSeeder extends Seeder
{
    public function run(): void
    {
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $review = Meeting::where('title', 'Portal sprint review')->first();
        $standup = Meeting::where('title', 'Platform standup')->orderBy('starts_at')->first();
        if (! $manager || ! $review || ! $standup) {
            $this->command?->error('Run MeetingDemoSeeder first.');

            return;
        }

        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->value('id');

        DB::transaction(function () use ($manager, $review, $standup, $person) {
            $this->prepareReview($review, $manager, $person);
            $this->leaveStandupActions($standup, $manager, $person);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Meeting preparation demo data ready:');
        $this->command?->line('  "Portal sprint review" → Preparation card (readiness checks, checklist) and agenda history (v1, v2)');
        $this->command?->line('  Next "Platform standup" → Action items: review 2 open items from the previous standup and carry them forward');
    }

    private function prepareReview(Meeting $review, User $manager, \Closure $person): void
    {
        if ($review->preparationItems()->exists()) {
            return;
        }

        $preparation = app(MeetingPreparationService::class);
        $content = app(MeetingContentService::class);
        $this->actAs($manager, 1);

        $review = $preparation->storeItem($review, ['title' => 'Deploy the demo build to staging', 'owner_id' => $person('karim')]);
        $review = $preparation->storeItem($review, ['title' => 'Collect the UAT pass rate', 'owner_id' => $person('rahim')]);
        $review = $preparation->storeItem($review, ['title' => 'Book a bigger room if guests join', 'is_required' => false]);
        $items = $review->preparationItems()->get();
        $preparation->updateItem($review, $items[0], ['is_done' => true]);
        $preparation->updateItem($review, $items[2], ['is_done' => true]);

        // A second agenda version: release readiness moves first and is shortened to fit.
        $agenda = $review->agendaItems()->get();
        $content->saveAgenda($review->refresh(), [
            ['id' => $agenda[2]->id, 'title' => 'Release readiness', 'owner_id' => $agenda[2]->owner_id, 'duration_minutes' => 10],
            ['id' => $agenda[0]->id, 'title' => 'Demo: ticket tracking', 'owner_id' => $agenda[0]->owner_id, 'duration_minutes' => 15],
            ['id' => $agenda[1]->id, 'title' => 'Demo: login and SSO screens', 'owner_id' => $agenda[1]->owner_id, 'duration_minutes' => 10],
            ['id' => $agenda[3]->id, 'title' => 'Next sprint candidates', 'owner_id' => $agenda[3]->owner_id, 'duration_minutes' => 10],
        ], null, 'Release readiness first; demos can run long');
    }

    /**
     * The last two past standups: an item carried from the older one, and a
     * new one, both still open for the next standup to pick up.
     */
    private function leaveStandupActions(Meeting $first, User $manager, \Closure $person): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $past = Meeting::where('series_id', $first->series_id)
            ->where('ends_at', '<', now())
            ->where('status', '!=', Meeting::STATUS_CANCELLED)
            ->orderByDesc('starts_at')
            ->limit(2)
            ->get();
        if ($past->count() < 2 || MeetingActionItem::whereIn('meeting_id', $past->pluck('id'))->exists()) {
            return;
        }

        [$latest, $earlier] = [$past[0], $past[1]];
        $content = app(MeetingContentService::class);
        $preparation = app(MeetingPreparationService::class);

        $this->actAs($manager, 2);
        $content->storeActionItem($earlier, ['title' => 'Rotate the staging API keys', 'assignee_id' => $person('farhana'), 'due_date' => now()->subDay()->toDateString()]);

        $this->actAs($manager, 1);
        $rotate = $earlier->actionItems()->first();
        $preparation->carryForward($latest, [$rotate->id]);
        $content->storeActionItem($latest, ['title' => 'Unblock the staging deploy pipeline', 'assignee_id' => $person('karim'), 'due_date' => now()->addDay()->toDateString()]);
    }

    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = CarbonImmutable::now()->subDays($daysAgo)->setTime(10, 30);
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }
}
