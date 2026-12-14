<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 01 — result proof uploaded by a participant (pending_review → verified → credited, or rejected). */
class MatchProof extends Model
{
    public const STATUSES = ['pending_review', 'verified', 'rejected', 'credited'];

    protected $table = 'match_proofs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'files' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'credited_at' => 'datetime',
            'credited_amount' => 'float',
            'submit_count' => 'integer',
            'is_demo' => 'boolean',
        ];
    }

    public function events()
    {
        return $this->hasMany(MatchProofEvent::class, 'proof_id')->orderBy('id');
    }
}
