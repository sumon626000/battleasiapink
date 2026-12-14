<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 17 — DB string override on top of a bundled locale file. */
class TranslationOverride extends Model
{
    protected $table = 'translation_overrides';

    protected $guarded = ['id'];
}
