<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSettings extends Model
{
    protected $table = 'app_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /** Fetch (or lazily create) the single global settings row. */
    public static function global(): self
    {
        return static::firstOrCreate(['key' => 'global'], ['data' => []]);
    }

    /** Read a dotted key from the global settings data, e.g. get('liveChat.enabled'). */
    public static function get(string $path, $default = null)
    {
        $data = static::global()->data ?? [];

        return data_get($data, $path, $default);
    }
}
