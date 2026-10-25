<?php

namespace App\Models\Insight;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One response to a detected risk. The latest row for a key is its state.
 */
class RiskAcknowledgement extends Model
{
    public const UPDATED_AT = null;

    public const ACKNOWLEDGED = 'acknowledged';

    public const DISMISSED = 'dismissed';

    public const REOPENED = 'reopened';

    public const ACTIONS = [self::ACKNOWLEDGED, self::DISMISSED, self::REOPENED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'until' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
