<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): admin override of an event template (event + channel + locale). */
class NotificationTemplate extends Model
{
    protected $table = 'notification_templates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'version' => 'integer'];
    }
}
