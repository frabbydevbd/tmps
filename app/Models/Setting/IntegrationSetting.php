<?php

namespace App\Models\Setting;

use App\Traits\TracksUserActions;
use Illuminate\Database\Eloquent\Model;

/**
 * One credential or option of a third-party integration, keyed "<group>.<field>"
 * as defined in config/integrations.php. The value is encrypted at rest.
 */
class IntegrationSetting extends Model
{
    use TracksUserActions;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }
}
