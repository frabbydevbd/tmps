<?php

namespace App\Models\Project;

use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectCostEntry extends Model
{
    use HasFactory, TracksUserActions;

    public const CATEGORIES = [
        'labour' => 'Labour',
        'software' => 'Software & licences',
        'hardware' => 'Hardware',
        'services' => 'Services & contractors',
        'travel' => 'Travel',
        'other' => 'Other',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'amount' => 'decimal:2',
            'incurred_on' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
