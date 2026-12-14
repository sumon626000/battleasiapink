<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 08 — admin-authored banner / modal / inbox notice. */
class Notice extends Model
{
    protected $table = 'notices';

    protected $guarded = ['id'];

    public const MODES = ['banner', 'modal', 'inbox'];

    public const TYPES = ['info', 'success', 'warning', 'danger', 'promo'];

    public const COLOURS = ['violet', 'blue', 'green', 'amber', 'red', 'pink', 'slate'];

    public const ICONS = ['megaphone', 'info', 'alert', 'check', 'gift', 'trophy', 'calendar', 'wrench', 'sparkles', 'bell', 'shield', 'gamepad'];

    public const AUDIENCES = ['all', 'logged_in', 'level', 'tier', 'game', 'match'];

    public const FREQUENCIES = ['once', 'every_hours', 'until_dismissed'];

    public const PLACEMENTS = ['landing', 'shell', 'shop'];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'start_at' => 'datetime',
            'expire_at' => 'datetime',
            'priority' => 'integer',
            'frequency_hours' => 'integer',
            'dismissible' => 'boolean',
            'active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    public function states()
    {
        return $this->hasMany(NoticeUserState::class, 'notice_id');
    }

    /** live | scheduled | expired | inactive */
    public function status(): string
    {
        if (! $this->active) {
            return 'inactive';
        }
        $now = now();
        if ($this->start_at && $this->start_at->gt($now)) {
            return 'scheduled';
        }
        if ($this->expire_at && $this->expire_at->lte($now)) {
            return 'expired';
        }

        return 'live';
    }
}
