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
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskCustomField extends Model
{
    use CompanyAccessScope, HasActiveScope, HasFactory, TracksUserActions;

    public const TYPE_TEXT = 'text';

    public const TYPE_NUMBER = 'number';

    public const TYPE_DATE = 'date';

    public const TYPE_SELECT = 'select';

    public const TYPE_CHECKBOX = 'checkbox';

    public const TYPES = [
        self::TYPE_TEXT => 'Text',
        self::TYPE_NUMBER => 'Number',
        self::TYPE_DATE => 'Date',
        self::TYPE_SELECT => 'Dropdown',
        self::TYPE_CHECKBOX => 'Checkbox',
    ];

    public const MAX_OPTIONS = 50;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'options' => 'array',
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function values(): HasMany
    {
        return $this->hasMany(TaskCustomFieldValue::class);
    }

    /**
     * Fields shared with every company plus the given company's own.
     */
    public function scopeAvailableFor(Builder $query, ?int $companyId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('task_custom_fields.company_id')
            ->when($companyId, fn (Builder $sq) => $sq->orWhere('task_custom_fields.company_id', $companyId)));
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        $query->where(function (Builder $q) use ($data) {
            if (! empty($data['search_data'])) {
                $q->where('name', 'like', '%'.$data['search_data'].'%');
            }
            if (! empty($data['company_id'])) {
                $q->availableFor((int) $data['company_id']);
            }
            if (isset($data['is_active']) && $data['is_active'] !== '') {
                $q->where('is_active', (bool) $data['is_active']);
            }
        });
    }

    /**
     * How a stored value reads in history and lists.
     */
    public function display(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->type === self::TYPE_CHECKBOX ? ($value === '1' ? 'Yes' : 'No') : $value;
    }
}
