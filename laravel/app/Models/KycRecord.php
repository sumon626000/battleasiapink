<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KycRecord extends Model
{
    protected $table = 'kyc_records';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date'];
    }
}
