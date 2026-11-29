<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveSession extends Model
{
    protected $fillable = [
        'user_id', 'client_id', 'username', 'started_at', 'ended_at',
        'diamonds', 'new_followers', 'new_subscribers', 'shares',
        'gifters', 'gifts', 'sharers', 'followers',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'diamonds' => 'integer',
            'new_followers' => 'integer',
            'new_subscribers' => 'integer',
            'shares' => 'integer',
            'gifters' => 'array',
            'gifts' => 'array',
            'sharers' => 'array',
            'followers' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
