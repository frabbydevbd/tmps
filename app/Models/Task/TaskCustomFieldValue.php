<?php

namespace App\Models\Task;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskCustomFieldValue extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'task_id' => 'integer',
            'task_custom_field_id' => 'integer',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(TaskCustomField::class, 'task_custom_field_id')->withoutGlobalScope('company');
    }
}
