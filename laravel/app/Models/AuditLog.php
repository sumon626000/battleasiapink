<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only audit trail. Write through App\Support\Audit::log(); rows are never updated or deleted. */
class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'before' => 'array', 'after' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Audit log rows are append-only.');
        });
        static::deleting(function (): void {
            throw new LogicException('Audit log rows are append-only.');
        });
    }
}
