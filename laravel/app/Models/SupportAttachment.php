<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 — private evidence file (storage/app/private/support/…); served only through short-lived signed URLs. */
class SupportAttachment extends Model
{
    protected $table = 'support_attachments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean', 'is_demo' => 'boolean', 'size' => 'integer', 'purged_at' => 'datetime'];
    }
}
