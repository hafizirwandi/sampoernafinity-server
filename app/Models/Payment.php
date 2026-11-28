<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'Menunggu pembayaran',
        'paid' => 'Lunas',
        'failed' => 'Gagal',
        'expired' => 'Kedaluwarsa',
        'cancelled' => 'Dibatalkan',
    ];

    protected $fillable = [
        'order_id',
        'user_id',
        'customer_name',
        'customer_email',
        'package_id',
        'package_subscription_id',
        'gross_amount',
        'status',
        'snap_token',
        'redirect_url',
        'midtrans_transaction_id',
        'midtrans_transaction_status',
        'payment_type',
        'last_response',
        'paid_at',
        'recorded_by',
    ];

    protected $hidden = [
        'last_response',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'last_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(PackageSubscription::class, 'package_subscription_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Buyer's name even after their account was deleted. */
    public function customerName(): string
    {
        return $this->user?->name ?? $this->customer_name ?? '(akun dihapus)';
    }

    public function customerEmail(): string
    {
        return $this->user?->email ?? $this->customer_email ?? '-';
    }

    public function isManual(): bool
    {
        return str_starts_with((string) $this->payment_type, 'manual_');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
