<?php

namespace App\Services;

use App\Models\Package;
use App\Models\PackageSubscription;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin grants a package without the customer paying online — e.g. they
 * paid by direct transfer or cash. Optionally records that payment so it
 * shows up in finance reports like any Midtrans payment.
 */
class ManualSubscriptionService
{
    public const METHODS = [
        'manual_transfer' => 'Transfer langsung',
        'manual_cash' => 'Tunai',
        'manual_other' => 'Lainnya',
        'manual_free' => 'Gratis / promo',
    ];

    /**
     * @param  array{amount?: int, method?: string}|null  $payment  null = not recorded as a payment
     */
    public function grant(User $user, Package $package, ?Carbon $startAt, ?string $notes, User $admin, ?array $payment = null): PackageSubscription
    {
        return DB::transaction(function () use ($user, $package, $startAt, $notes, $admin, $payment) {
            // Default start: right after the same package's current active
            // period (so it extends), otherwise now.
            if (! $startAt) {
                $currentEnd = PackageSubscription::query()
                    ->where('user_id', $user->id)
                    ->where('package_id', $package->id)
                    ->where('status', 'active')
                    ->where('ended_at', '>', now())
                    ->max('ended_at');
                $startAt = $currentEnd ? Carbon::parse($currentEnd) : now();
            }

            $method = $payment['method'] ?? null;
            $subscription = PackageSubscription::create([
                'user_id' => $user->id,
                'package_id' => $package->id,
                'approved_by' => $admin->id,
                'started_at' => $startAt,
                'ended_at' => $package->calculateEndDate($startAt),
                'status' => 'active',
                'notes' => trim(($notes ?: '').($payment ? ' · '.(self::METHODS[$method] ?? 'Manual') : '')) ?: null,
            ]);

            if ($payment !== null) {
                Payment::create([
                    'order_id' => 'MAN-'.now()->format('ymdHis').'-'.Str::upper(Str::random(5)),
                    'user_id' => $user->id,
                    'customer_name' => $user->name,
                    'customer_email' => $user->email,
                    'package_id' => $package->id,
                    'package_subscription_id' => $subscription->id,
                    'gross_amount' => max(0, (int) ($payment['amount'] ?? 0)),
                    'status' => 'paid',
                    'payment_type' => array_key_exists($method, self::METHODS) ? $method : 'manual_other',
                    'paid_at' => now(),
                    'recorded_by' => $admin->id,
                ]);
            }

            return $subscription;
        });
    }
}
