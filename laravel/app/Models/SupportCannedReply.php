<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 — staff canned reply template. */
class SupportCannedReply extends Model
{
    protected $table = 'support_canned_replies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_demo' => 'boolean'];
    }
}
