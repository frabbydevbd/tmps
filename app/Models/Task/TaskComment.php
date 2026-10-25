<?php

namespace App\Models\Task;

use App\Models\Employee\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskComment extends Model
{
    use HasFactory;

    /**
     * A mention is written as <@employee id> in the body.
     */
    public const MENTION_PATTERN = '/<@(\d+)>/';

    public const MAX_MENTIONS = 20;

    protected $guarded = ['id'];

    /**
     * What the current user may do with this comment, computed for responses only.
     *
     * @var array{edit: bool, delete: bool}|null
     */
    public ?array $abilities = null;

    /**
     * Whether each mentioned person can open the task, keyed by employee ID.
     * Computed after a write so the author learns who was not told.
     *
     * @var array<int, bool>|null
     */
    public ?array $mentionAccess = null;

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'parent_id' => 'integer',
            'user_id' => 'integer',
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mentions(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'task_comment_mentions')
            ->withoutGlobalScopes(['company', 'branch'])
            ->withTimestamps();
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    /**
     * Employee IDs mentioned in a comment body, in order of first appearance.
     *
     * @return array<int, int>
     */
    public static function mentionedIds(?string $body): array
    {
        preg_match_all(self::MENTION_PATTERN, (string) $body, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }
}
