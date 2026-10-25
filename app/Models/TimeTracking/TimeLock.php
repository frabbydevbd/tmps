<?php

namespace App\Models\TimeTracking;

use App\Models\Organization\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's lock date. Rows are only added; the newest one applies.
 */
class TimeLock extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'locked_until' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withoutGlobalScopes();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The date up to which the company's time is locked, or null.
     */
    public static function lockedUntil(?int $companyId): ?string
    {
        if (! $companyId) {
            return null;
        }

        $date = self::query()->where('company_id', $companyId)->orderByDesc('id')->value('locked_until');

        return $date ? substr((string) $date, 0, 10) : null;
    }
}
