<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Ask AI chat of a Super Admin panel login (App\Livewire\Components\GeminiAssistant):
 * its messages as the panel shows them, whether it has a tab, and since when
 * its last question is being answered.
 */
class AssistantChat extends Model
{
    protected $fillable = ['user_id', 'title', 'messages', 'is_open', 'answering_at'];

    protected $casts = [
        'messages'     => 'array',
        'is_open'      => 'boolean',
        'answering_at' => 'datetime',
    ];
}
