<?php

namespace App\Models\Task;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAttachment extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * Storage details never leave the server.
     *
     * @var array<int, string>
     */
    protected $hidden = ['disk', 'path'];

    /**
     * What the current user may do with this file, computed for responses only.
     *
     * @var array{delete: bool}|null
     */
    public ?array $abilities = null;

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'size' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isInline(): bool
    {
        return in_array($this->extension, config('tasks.attachments.inline_extensions'), true);
    }
}
