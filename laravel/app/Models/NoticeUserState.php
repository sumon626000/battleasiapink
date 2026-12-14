<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 08 — per-user seen/read/dismiss state for a notice (synced across devices). */
class NoticeUserState extends Model
{
    protected $table = 'notice_user_states';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'seen_at' => 'datetime',
            'last_shown_at' => 'datetime',
            'read_at' => 'datetime',
            'dismissed_at' => 'datetime',
            'show_count' => 'integer',
        ];
    }

    public function notice()
    {
        return $this->belongsTo(Notice::class, 'notice_id');
    }
}
