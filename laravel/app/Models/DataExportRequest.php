<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — data_export_requests. */
class DataExportRequest extends Model
{
    protected $table = 'data_export_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
