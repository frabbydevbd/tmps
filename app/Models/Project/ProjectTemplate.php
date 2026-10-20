<?php

namespace App\Models\Project;

use App\Models\Organization\Company;
use App\Traits\CompanyAccessScope;
use App\Traits\HasActiveScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectTemplate extends Model
{
    use CompanyAccessScope, HasActiveScope, HasFactory, TracksUserActions;

    public const ORIGIN = 'template';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'structure' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function sourceProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'source_project_id');
    }

    public function scopeAvailableFor(Builder $query, ?int $companyId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('project_templates.company_id')
            ->when($companyId, fn (Builder $sq) => $sq->orWhere('project_templates.company_id', $companyId)));
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function (Builder $q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where('name', 'like', '%'.$data['search_data'].'%');
            }
            if (isset($data['is_active']) && $data['is_active'] !== '') {
                $q->where('is_active', (bool) $data['is_active']);
            }
        });
    }

    /**
     * @return array{milestones: int, deliverables: int, tasks: int, subtasks: int, duration_days: int|null}
     */
    public function counts(): array
    {
        $tasks = collect($this->structure['tasks'] ?? []);

        return [
            'milestones' => count($this->structure['milestones'] ?? []),
            'deliverables' => count($this->structure['deliverables'] ?? []),
            'tasks' => $tasks->count(),
            'subtasks' => $tasks->sum(fn (array $task) => count($task['subtasks'] ?? [])),
            'duration_days' => $this->structure['duration_days'] ?? null,
        ];
    }
}
