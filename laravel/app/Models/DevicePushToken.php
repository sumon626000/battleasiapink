<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevicePushToken extends Model
{
    protected $table = 'device_push_tokens';

    protected $guarded = ['id'];
}
