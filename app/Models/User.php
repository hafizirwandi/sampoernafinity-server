<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'provider_name',
        'provider_id',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(PackageSubscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(LoginLog::class);
    }

    /**
     * Subscriptions that are currently in force: active and not yet past
     * their end date (no cron needed — an expired one simply stops matching).
     */
    public function activeSubscriptions(): HasMany
    {
        return $this->subscriptions()
            ->where('status', 'active')
            ->where('started_at', '<=', now())
            ->where('ended_at', '>', now());
    }

    /**
     * Feature keys this user may use right now: every feature marked free,
     * plus the features of each package with an active subscription. Staff
     * accounts (admin panel access) get everything so they can test/support.
     *
     * @return list<string>
     */
    public function featureKeys(): array
    {
        if ($this->can('access admin')) {
            return Feature::query()->orderBy('sort_order')->pluck('key')->all();
        }

        $packageIds = $this->activeSubscriptions()->pluck('package_id');

        return Feature::query()
            ->where('is_free', true)
            ->orWhereHas('packages', fn ($query) => $query->whereIn('packages.id', $packageIds))
            ->orderBy('sort_order')
            ->pluck('key')
            ->all();
    }

    /**
     * What the desktop app needs to decide which menus/features to show.
     */
    public function entitlements(): array
    {
        $subscriptions = $this->activeSubscriptions()
            ->with('package:id,name,slug,duration_unit')
            ->orderBy('ended_at')
            ->get();

        return [
            'features' => $this->featureKeys(),
            'is_subscribed' => $subscriptions->isNotEmpty(),
            'subscriptions' => $subscriptions->map(fn (PackageSubscription $subscription) => [
                'id' => $subscription->id,
                'package' => $subscription->package?->only(['id', 'name', 'slug']),
                'started_at' => $subscription->started_at?->toIso8601String(),
                'ended_at' => $subscription->ended_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
