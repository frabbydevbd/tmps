<?php

namespace App\Services\Insight;

use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Task\Task;
use App\Models\Task\TaskStatus;
use Carbon\CarbonImmutable;

/**
 * Turns a short English, Bangla or Banglish request ("my overdue tasks",
 * "আজকের জরুরি কাজ", "karim er kaj") into the task list's own filters. Only
 * the phrases listed here are recognised; whatever is left is searched as
 * plain text. The result is just filters, so the list's normal validation
 * and access rules still decide what is shown.
 */
final class TaskQueryInterpreter
{
    /**
     * Examples shown to people, grouped by what they set.
     */
    public const EXAMPLES = [
        ['label' => 'Whose', 'phrases' => ['my tasks', 'assigned to Karim', 'created by me', 'to review', 'unassigned', 'আমার কাজ', 'karim er kaj']],
        ['label' => 'When', 'phrases' => ['overdue', 'due today', 'tomorrow', 'this week', 'next week', 'this month', 'আজকের', 'আগামীকাল', 'এই সপ্তাহে', 'ওভারডিউ']],
        ['label' => 'Priority', 'phrases' => ['urgent', 'high priority', 'low priority', 'জরুরি', 'গুরুত্বপূর্ণ', 'joruri']],
        ['label' => 'State', 'phrases' => ['blocked', 'in progress', 'not started', 'in review', 'done', 'আটকে আছে', 'চলমান', 'সম্পন্ন']],
        ['label' => 'Where', 'phrases' => ['project PRJ-00001', 'in project portal', '#billing']],
    ];

    private const START = '(?<![\p{L}\p{M}\p{N}])';

    private const END = '(?![\p{L}\p{M}\p{N}])';

    /**
     * Words that carry no meaning once the rest is understood.
     */
    private const FILLER = [
        'show', 'me', 'all', 'the', 'list', 'find', 'get', 'with', 'of', 'that', 'are', 'is', 'which', 'and', 'or', 'tasks', 'task', 'work', 'items', 'please', 'in', 'for', 'due',
        'কাজ', 'কাজগুলো', 'টাস্ক', 'দেখাও', 'গুলো', 'সব', 'এর', 'যেগুলো', 'কি', 'কী', 'এবং', 'ও', 'আছে',
        'kaj', 'kajgulo', 'dekhao', 'gula', 'gulo', 'sob', 'er', 'ki', 'ar',
    ];

    /**
     * @return array{query: string, filters: array<string, mixed>, understood: array<int, array{key: string, label: string}>, keyword: ?string}
     */
    public function interpret(string $query, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $text = ' '.preg_replace('/\s+/u', ' ', mb_strtolower(trim($query))).' ';
        $filters = [];
        $understood = [];
        $note = function (string $key, string $label, array $set) use (&$filters, &$understood) {
            $filters = [...$filters, ...$set];
            $understood[] = ['key' => $key, 'label' => $label];
        };

        foreach ($this->rules($today) as [$key, $pattern, $apply]) {
            $text = preg_replace_callback($this->pattern($pattern), function (array $match) use ($key, $apply, $note) {
                $result = $apply($match);
                if ($result === null) {
                    return $match[0];
                }
                $note($key, $result[0], $result[1]);

                return ' ';
            }, $text, 1);
        }

        $keyword = $this->leftover($text);
        if ($keyword !== null) {
            $filters['search_data'] = $keyword;
        }

        return ['query' => $query, 'filters' => $filters, 'understood' => $understood, 'keyword' => $keyword];
    }

    /**
     * Each rule: a key, alternatives (regex) and what they set. Order matters:
     * longer, more specific phrases come first.
     *
     * @return array<int, array{0: string, 1: string, 2: \Closure}>
     */
    private function rules(CarbonImmutable $today): array
    {
        $weekStart = $today->subDays(($today->dayOfWeek - ((int) config('workload.week_starts_on')) % 7 + 7) % 7);
        $range = fn (CarbonImmutable $from, CarbonImmutable $to) => ['due_from' => $from->toDateString(), 'due_to' => $to->toDateString()];
        $fixed = fn (string $label, array $set) => fn () => [$label, $set];

        return [
            ['involvement', 'created by me|i created|আমার তৈরি|আমি তৈরি করেছি|amar toiri', $fixed('Created by me', ['involvement' => 'created'])],
            ['involvement', 'to review|for my review|waiting for my review|রিভিউ করতে হবে|আমার রিভিউ|review korte hobe', $fixed('Waiting for my review', ['involvement' => 'reviewing'])],
            ['involvement', 'i follow|i am following|ফলো করছি', $fixed('Following', ['involvement' => 'following'])],
            ['involvement', 'assigned to me|my tasks?|my work|mine|আমার কাজ|আমার টাস্ক|amar kaj|amar task', $fixed('Assigned to me', ['involvement' => 'assigned'])],
            ['assignee', "assigned to ([a-z][a-z.'-]*(?: [a-z][a-z.'-]*)?)|([a-z][a-z.-]+)'s (?:tasks?|work)|([a-z][a-z.-]+)[ -]?er (?:kaj|task)", fn (array $m) => $this->assignee($m[1] ?: ($m[2] ?? '') ?: ($m[3] ?? ''))],
            ['involvement', 'my|amar|আমার', $fixed('Assigned to me', ['involvement' => 'assigned'])],
            ['project', '(?:in |for )?project ([\p{L}\p{N}-]+)|(prj-\d+)', fn (array $m) => $this->project($m[1] ?: ($m[2] ?? ''))],
            ['due', 'overdue|past due|late|delayed|ওভারডিউ|মেয়াদোত্তীর্ণ|দেরি হওয়া|দেরিতে|বকেয়া|deri', $fixed('Overdue', ['overdue' => 1])],
            ['due', 'due today|today|todays|আজকের|আজ|ajker|aj', $fixed('Due today ('.$today->format('j M').')', $range($today, $today))],
            ['due', 'due tomorrow|tomorrow|আগামীকাল|কালকের|agamikal|kalke', $fixed('Due tomorrow ('.$today->addDay()->format('j M').')', $range($today->addDay(), $today->addDay()))],
            ['due', 'next week|আগামী সপ্তাহে|আগামী সপ্তাহের|আগামী সপ্তাহ|agami (?:shoptah|week)', $fixed('Due next week', $range($weekStart->addWeek(), $weekStart->addWeek()->addDays(6)))],
            ['due', 'this week|এই সপ্তাহে|এই সপ্তাহের|এই সপ্তাহ|ei (?:shoptah|week)', $fixed('Due this week', $range($weekStart, $weekStart->addDays(6)))],
            ['due', 'this month|এই মাসে|এই মাসের|ei mash', $fixed('Due this month', $range($today->startOfMonth(), $today->endOfMonth()))],
            ['priority', 'urgent|জরুরি|joruri', $fixed('Urgent priority', ['priority' => [Task::PRIORITY_URGENT]])],
            ['priority', 'low priority|কম গুরুত্বপূর্ণ', $fixed('Low priority', ['priority' => [Task::PRIORITY_LOW]])],
            ['priority', 'high priority|important|high|গুরুত্বপূর্ণ|উচ্চ অগ্রাধিকার', $fixed('High or urgent priority', ['priority' => [Task::PRIORITY_HIGH, Task::PRIORITY_URGENT]])],
            ['blocked', 'blocked|stuck|আটকে আছে|আটকে থাকা|আটকে|ব্লকড|atke ache|atke', $fixed('Blocked', ['blocked' => 1])],
            ['unassigned', 'unassigned|no owner|nobody|কারো নামে নেই|অনির্ধারিত|assign hoy ni', $fixed('Unassigned', ['unassigned' => 1])],
            ['status', 'not started|to ?do|শুরু হয়নি|shuru hoy ni', $fixed('Not started', ['category' => [TaskStatus::CATEGORY_TODO]])],
            ['status', 'in review|under review|রিভিউতে', $fixed('In review', ['category' => [TaskStatus::CATEGORY_REVIEW]])],
            ['status', 'in progress|ongoing|doing|working on|চলমান|চলছে|cholche|choloman', $fixed('In progress', ['category' => [TaskStatus::CATEGORY_IN_PROGRESS]])],
            ['status', 'done|completed|finished|closed|সম্পন্ন|শেষ হয়েছে|শেষ|shesh', $fixed('Done', ['category' => [TaskStatus::CATEGORY_DONE]])],
            ['tag', '#([\p{L}\p{N}_-]+)|tagged ([\p{L}\p{N}_-]+)', fn (array $m) => ['Tag #'.($m[1] ?: $m[2]), ['tag' => $m[1] ?: $m[2]]]],
        ];
    }

    private function pattern(string $alternatives): string
    {
        // A tag starts with "#", which is not a letter, so it needs no start boundary.
        $start = str_starts_with($alternatives, '#') ? '' : self::START;

        return '/'.$start.'(?:'.$alternatives.')'.self::END.'/u';
    }

    /**
     * An active person whose name matches; an unknown name stays plain text.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private function assignee(string $name): ?array
    {
        $name = trim($name);
        if ($name === '' || in_array($name, ['me', 'my', 'all'], true)) {
            return null;
        }
        $find = fn (string $term) => Employee::query()->where('is_active', true)->where('name', 'like', '%'.$term.'%')->orderBy('name')->limit(5)->get(['id', 'name']);
        $matches = $find($name);
        // "assigned to karim in …" captures two words; the first may be the name.
        if ($matches->isEmpty() && str_contains($name, ' ')) {
            $name = strtok($name, ' ');
            $matches = $find($name);
        }
        if ($matches->isEmpty()) {
            return null;
        }
        $person = $matches->first(fn (Employee $employee) => str_starts_with(mb_strtolower($employee->name), $name)) ?? $matches->first();
        $others = $matches->count() - 1;

        return ['Assigned to '.$person->name.($others ? " (also matches {$others} other".($others === 1 ? '' : 's').')' : ''), ['assignee_id' => [$person->id]]];
    }

    /**
     * A project the user can see, by code or a word of its name.
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private function project(string $term): ?array
    {
        $term = trim($term);
        if ($term === '') {
            return null;
        }
        $project = Project::query()->accessible()
            ->where(fn ($q) => $q->where('projects.code', $term)->orWhere('projects.name', 'like', '%'.$term.'%'))
            ->orderByRaw('CASE WHEN LOWER(projects.code) = ? THEN 0 ELSE 1 END', [$term])
            ->first(['projects.id', 'projects.code', 'projects.name']);

        return $project ? ["Project {$project->code} · {$project->name}", ['project_id' => $project->id]] : null;
    }

    private function leftover(string $text): ?string
    {
        $words = array_filter(preg_split('/[\s,.;:!?]+/u', $text) ?: [], fn (string $word) => $word !== '' && ! in_array($word, self::FILLER, true));
        $keyword = trim(implode(' ', $words));

        return $keyword === '' ? null : mb_substr($keyword, 0, 100);
    }
}
