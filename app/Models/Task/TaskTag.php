<?php

namespace App\Models\Task;

use App\Traits\CompanyAccessScope;
use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class TaskTag extends Model
{
    use CompanyAccessScope, TracksUserActions;

    /**
     * Colors are derived from the name so a tag looks the same everywhere.
     */
    public const PALETTE = ['#7367F0', '#00BAD1', '#28C76F', '#FF9F43', '#FF4C51', '#E83E8C', '#0D6EFD', '#808390'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
        ];
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_tag');
    }

    public static function normalizeName(string $name): string
    {
        return Str::of($name)->squish()->lower()->limit(50, '')->toString();
    }

    public static function colorFor(string $name): string
    {
        return self::PALETTE[crc32($name) % count(self::PALETTE)];
    }
}
