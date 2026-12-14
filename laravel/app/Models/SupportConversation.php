<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportConversation extends Model
{
    protected $table = 'support_conversations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'user_read_at' => 'datetime',
        ];
    }

    public function messages()
    {
        return $this->hasMany(SupportMessage::class, 'conversation_id');
    }
}
