<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): saved Settings Hub values for one module. Use App\Support\Settings, not this model directly. */
class ModuleSetting extends Model
{
    protected $table = 'module_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer'];
    }
}
