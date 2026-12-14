<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dispute extends Model
{
    protected $table = 'disputes';

    protected $guarded = ['id'];

    /** Module 18: every dispute (also the ones Module 01 opens) gets a case number, a generic link, deadlines and an "opened" history row. */
    protected static function booted(): void
    {
        static::creating(function (Dispute $d): void {
            if (! $d->linked_type && $d->match_id) {
                $d->linked_type = 'match';
                $d->linked_id = (string) $d->match_id;
            }
            \App\Support\M18\Disputes::applyDeadlines($d);
        });
        static::created(function (Dispute $d): void {
            if (! $d->case_number) {
                $d->case_number = 'D-'.$d->id;
                $d->saveQuietly();
            }
            \App\Support\M18\Disputes::recordOpened($d);
        });
    }

    protected function casts(): array
    {
        return [
            'deadline_at' => 'datetime', 'decision_due_at' => 'datetime', 'decided_at' => 'datetime',
            'appealed_at' => 'datetime', 'appeal_deadline_at' => 'datetime', 'appeal_decided_at' => 'datetime',
            'closed_at' => 'datetime', 'legal_hold' => 'boolean', 'is_demo' => 'boolean',
        ];
    }
}
