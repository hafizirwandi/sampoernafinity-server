<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class LoginLog extends Model
{
    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    public const CHANNEL_LABELS = [
        'web' => 'Web',
        'admin' => 'Admin panel',
        'desktop' => 'Aplikasi desktop',
    ];

    public const METHOD_LABELS = [
        'password' => 'Email & kata sandi',
        'google' => 'Google',
        'discord' => 'Discord',
    ];

    protected $fillable = [
        'user_id',
        'channel',
        'method',
        'ip_address',
        'user_agent',
        'logged_in_at',
    ];

    protected function casts(): array
    {
        return [
            'logged_in_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Records a successful sign-in. Never lets a logging failure block the
     * login itself.
     */
    public static function record(User $user, string $channel, string $method, ?Request $request = null): void
    {
        $request ??= request();

        try {
            static::create([
                'user_id' => $user->id,
                'channel' => $channel,
                'method' => $method,
                'ip_address' => $request?->ip(),
                'user_agent' => Str::limit((string) $request?->userAgent(), 500, ''),
                'logged_in_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function channelLabel(): string
    {
        return self::CHANNEL_LABELS[$this->channel] ?? $this->channel;
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[$this->method] ?? Str::headline($this->method);
    }

    /**
     * Short human-readable device/browser summary from the user agent.
     */
    public function deviceLabel(): string
    {
        $ua = (string) $this->user_agent;
        if ($ua === '') {
            return '-';
        }

        if (str_contains($ua, 'Electron') || str_contains($ua, 'node') || str_contains($ua, 'undici')) {
            $app = 'Aplikasi desktop';
        } elseif (str_contains($ua, 'Edg/')) {
            $app = 'Edge';
        } elseif (str_contains($ua, 'Chrome/')) {
            $app = 'Chrome';
        } elseif (str_contains($ua, 'Firefox/')) {
            $app = 'Firefox';
        } elseif (str_contains($ua, 'Safari/')) {
            $app = 'Safari';
        } else {
            $app = Str::limit($ua, 40);
        }

        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') || str_contains($ua, 'Macintosh') || str_contains($ua, 'darwin') => 'macOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$app} · {$os}" : $app;
    }
}
