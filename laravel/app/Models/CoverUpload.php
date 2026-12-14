<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — custom cover upload (moderated) */
class CoverUpload extends Model
{
    protected $table = 'cover_uploads';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'crop' => 'array', 'apply_on_approve' => 'boolean', 'moderated_at' => 'datetime', 'is_demo' => 'boolean',
            'width' => 'integer', 'height' => 'integer', 'bytes' => 'integer', 'frames' => 'integer', 'duration_ms' => 'integer', 'report_count' => 'integer',
        ];
    }
}
