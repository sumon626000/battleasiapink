<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): immutable Settings Hub history row (one per saved version). */
class ModuleSettingVersion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'module_settings_versions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'changed_keys' => 'array', 'version' => 'integer'];
    }
}
