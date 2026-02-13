<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $fillable = [
        'type',
        'name',
        'last_message_id',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['last_read_message_id','unread_count'])
            ->withTimestamps();
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function lastMessage()
    {
        return $this->belongsTo(Message::class,'last_message_id');
    }

}
