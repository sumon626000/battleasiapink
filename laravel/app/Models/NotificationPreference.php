<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): per-user notification preference (category x channel; category "_global" holds quiet hours/timezone/locale). */
class NotificationPreference extends Model
{
    protected $table = 'notification_preferences';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
