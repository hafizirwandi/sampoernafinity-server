<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OverlayTemplate extends Model
{
    /** Feature that unlocks every non-free overlay style. */
    public const PRO_FEATURE = 'goal-overlay-pro';

    public const WIDGET_LABELS = [
        'goal-like' => 'Goal Overlay — Likes',
        'goal-share' => 'Goal Overlay — Shares',
        'goal-follow' => 'Goal Overlay — Follows',
        'top-likers' => 'Top Pemberi Like',
        'top-gifters' => 'Top Pengirim Gift',
        'chat' => 'Overlay Chat',
        'subathon' => 'Timer / Subathon',
        'gift-alert' => 'Animasi Gift LIVE',
        'voting' => 'Overlay Voting',
        'tts' => 'Overlay TTS (teks komentar)',
    ];

    protected $fillable = [
        'widget',
        'key',
        'name',
        'description',
        'is_free',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_free' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function widgetLabel(): string
    {
        return self::WIDGET_LABELS[$this->widget] ?? $this->widget;
    }
}
