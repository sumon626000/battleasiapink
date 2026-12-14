<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DirectConversation extends Model
{
    protected $table = 'direct_conversations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }
}
