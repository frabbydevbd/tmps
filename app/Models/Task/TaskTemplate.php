<?php

namespace App\Models\Task;

use App\Models\Organization\Company;
use App\Traits\CompanyAccessScope;
use App\Traits\HasActiveScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskTemplate extends Model
{
    use CompanyAccessScope, HasActiveScope, HasFactory, TracksUserActions;

    public const ORIGIN = 'template';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'priority' => 'integer',
            'estimate_minutes' => 'integer',
            'due_in_days' => 'integer',
            'tags' => 'array',
            'checklist' => 'array',
            'subtasks' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeAvailableFor(Builder $query, ?int $companyId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('company_id')
            ->when($companyId, fn (Builder $sq) => $sq->orWhere('company_id', $companyId)));
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function (Builder $q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where(fn (Builder $sq) => $sq->where('name', 'like', '%'.$data['search_data'].'%')
                    ->orWhere('task_title', 'like', '%'.$data['search_data'].'%'));
            }
            if (! empty($data['company_id'])) {
                $q->availableFor((int) $data['company_id']);
            }
            if (! empty($data['is_active'])) {
                $q->where('is_active', $data['is_active'] == 1);
            }
        });
    }
}
