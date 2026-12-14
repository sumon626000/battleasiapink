<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — account_deletion_requests. */
class AccountDeletionRequest extends Model
{
    protected $table = 'account_deletion_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'completed_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
