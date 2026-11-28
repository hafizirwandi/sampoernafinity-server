<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedEmail extends Model
{
    protected $fillable = ['email', 'email_normalized', 'reason', 'blocked_by'];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /**
     * Canonical form for matching, so trivial variants can't dodge a block:
     * lowercase, and for Gmail/Googlemail drop dots and "+tag" from the
     * local part (Google delivers all of those to the same inbox).
     */
    public static function normalize(?string $email): string
    {
        $email = strtolower(trim((string) $email));
        if (! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', explode('+', $local, 2)[0]);
            $domain = 'gmail.com';
        }

        return "{$local}@{$domain}";
    }

    public static function isBlocked(?string $email): bool
    {
        if (! $email) {
            return false;
        }

        return static::query()->where('email_normalized', static::normalize($email))->exists();
    }

    public static function block(string $email, ?string $reason = null, ?int $by = null): self
    {
        return static::updateOrCreate(
            ['email_normalized' => static::normalize($email)],
            ['email' => strtolower(trim($email)), 'reason' => $reason ?: null, 'blocked_by' => $by]
        );
    }

    public static function unblock(string $email): void
    {
        static::query()->where('email_normalized', static::normalize($email))->delete();
    }
}
