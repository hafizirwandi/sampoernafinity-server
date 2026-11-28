<?php

namespace App\Services;

use App\Models\Package;
use App\Models\PackageSubscription;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Subscription purchases via Midtrans Snap.
 *
 * Flow: createForPackage() → buyer pays on the Snap page → Midtrans tells us
 * via the HTTP notification webhook AND/OR the desktop app polls
 * syncStatus(). Both paths end in applyMidtransStatus(), which is idempotent,
 * so a payment is activated exactly once no matter how many times (or in
 * which order) those arrive. Polling matters in local dev, where Midtrans
 * can't reach a 127.0.0.1 webhook.
 */
class PaymentService
{
    public function __construct(private readonly MidtransClient $midtrans) {}

    public function createForPackage(User $user, Package $package): Payment
    {
        if (! $package->is_active) {
            throw new RuntimeException('Paket ini sudah tidak tersedia.');
        }

        $amount = (int) round((float) $package->price);
        if ($amount < 1) {
            throw new RuntimeException('Harga paket tidak valid untuk pembayaran.');
        }

        $payment = Payment::create([
            'order_id' => 'SF-'.now()->format('ymdHis').'-'.Str::upper(Str::random(6)),
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'package_id' => $package->id,
            'gross_amount' => $amount,
            'status' => 'pending',
        ]);

        $snap = $this->midtrans->createSnapTransaction([
            'transaction_details' => [
                'order_id' => $payment->order_id,
                'gross_amount' => $amount,
            ],
            'item_details' => [[
                'id' => 'PKG-'.$package->id,
                'price' => $amount,
                'quantity' => 1,
                // Midtrans caps item names at 50 characters.
                'name' => Str::limit('Paket '.$package->name.' ('.$package->durationLabel().')', 50, ''),
            ]],
            'customer_details' => [
                'first_name' => Str::limit($user->name ?: $user->username ?: 'Pelanggan', 50, ''),
                'email' => $user->email,
            ],
            'callbacks' => [
                'finish' => route('payments.finish'),
            ],
            // Unpaid Snap links stop working after a day.
            'expiry' => [
                'unit' => 'hours',
                'duration' => 24,
            ],
        ]);

        $payment->update([
            'snap_token' => $snap['token'],
            'redirect_url' => $snap['redirect_url'],
        ]);

        return $payment;
    }

    /**
     * Pulls the latest status from Midtrans and applies it. Safe to call
     * repeatedly (the desktop app polls this while the buyer is paying).
     */
    public function syncStatus(Payment $payment): Payment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }

        $status = $this->midtrans->getStatus($payment->order_id);

        // Buyer hasn't chosen a payment method yet — still pending.
        if ($status === null) {
            return $payment;
        }

        return $this->applyMidtransStatus($payment, $status);
    }

    /**
     * Applies a Midtrans status payload (from the status API or a verified
     * notification). Locks the row so a webhook and a poll arriving at the
     * same moment can't both create a subscription.
     */
    public function applyMidtransStatus(Payment $payment, array $data): Payment
    {
        return DB::transaction(function () use ($payment, $data) {
            /** @var Payment $locked */
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $transactionStatus = $data['transaction_status'] ?? null;
            $fraudStatus = $data['fraud_status'] ?? null;

            $locked->fill([
                'midtrans_transaction_id' => $data['transaction_id'] ?? $locked->midtrans_transaction_id,
                'midtrans_transaction_status' => $transactionStatus,
                'payment_type' => $data['payment_type'] ?? $locked->payment_type,
                'last_response' => $data,
            ]);

            // Never re-process a payment that already reached a final state.
            if ($locked->status !== 'pending') {
                $locked->save();

                return $locked;
            }

            $paidAmount = isset($data['gross_amount']) ? (int) round((float) $data['gross_amount']) : null;

            $newStatus = match ($transactionStatus) {
                'settlement' => 'paid',
                'capture' => $fraudStatus === 'accept' || $fraudStatus === null ? 'paid' : 'pending',
                'deny', 'failure' => 'failed',
                'cancel' => 'cancelled',
                'expire' => 'expired',
                default => 'pending',
            };

            if ($newStatus === 'paid' && $paidAmount !== null && $paidAmount !== $locked->gross_amount) {
                // Amount tampering / mismatch: don't activate, leave for admin review.
                Log::warning('Midtrans amount mismatch', ['order_id' => $locked->order_id, 'expected' => $locked->gross_amount, 'got' => $paidAmount]);
                $locked->save();

                return $locked;
            }

            $locked->status = $newStatus;

            if ($newStatus === 'paid') {
                $locked->paid_at = now();
                $locked->package_subscription_id = $this->activateSubscription($locked)->id;
            }

            $locked->save();

            return $locked;
        });
    }

    /**
     * Grants the package. Buying the same package again while it's still
     * active extends it from the current end date instead of overlapping.
     */
    private function activateSubscription(Payment $payment): PackageSubscription
    {
        $package = $payment->package;

        $currentEnd = PackageSubscription::query()
            ->where('user_id', $payment->user_id)
            ->where('package_id', $package->id)
            ->where('status', 'active')
            ->where('ended_at', '>', now())
            ->max('ended_at');

        $start = $currentEnd ? Carbon::parse($currentEnd) : now();

        return PackageSubscription::create([
            'user_id' => $payment->user_id,
            'package_id' => $package->id,
            'approved_by' => null,
            'started_at' => $start,
            'ended_at' => $package->calculateEndDate($start),
            'status' => 'active',
            'notes' => 'Pembayaran Midtrans '.$payment->order_id.($payment->payment_type ? ' ('.$payment->payment_type.')' : ''),
        ]);
    }
}
