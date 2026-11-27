<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PackageSubscription;
use App\Models\Payment;
use App\Services\FinanceReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The desktop "Saldo" page: what the user has left on their packages, what
 * they've paid in total, and their full transaction history.
 */
class BillingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_keys(Payment::STATUS_LABELS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $payments = $user->payments()
            ->with('package:id,name')
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(15);

        $paid = $user->payments()->where('status', 'paid');

        return response()->json([
            'summary' => [
                'total_paid' => (int) (clone $paid)->sum('gross_amount'),
                'paid_count' => (int) (clone $paid)->count(),
                'pending_count' => (int) $user->payments()->where('status', 'pending')->count(),
                'first_paid_at' => (clone $paid)->min('paid_at') ? \Illuminate\Support\Carbon::parse((clone $paid)->min('paid_at'))->toIso8601String() : null,
            ],
            'active' => $user->activeSubscriptions()
                ->with('package:id,name,duration_unit')
                ->orderBy('ended_at')
                ->get()
                ->map(fn (PackageSubscription $subscription) => [
                    'id' => $subscription->id,
                    'package' => $subscription->package?->only(['id', 'name']),
                    'started_at' => $subscription->started_at->toIso8601String(),
                    'ended_at' => $subscription->ended_at->toIso8601String(),
                    // Whole days left, rounded up so "ends later today" reads as 1.
                    'days_left' => (int) max(0, ceil(now()->diffInSeconds($subscription->ended_at, false) / 86400)),
                    'total_days' => (int) max(1, round($subscription->started_at->diffInDays($subscription->ended_at))),
                ])
                ->values(),
            'upcoming' => $user->subscriptions()
                ->where('status', 'active')
                ->where('started_at', '>', now())
                ->with('package:id,name')
                ->orderBy('started_at')
                ->get()
                ->map(fn (PackageSubscription $subscription) => [
                    'id' => $subscription->id,
                    'package' => $subscription->package?->only(['id', 'name']),
                    'started_at' => $subscription->started_at->toIso8601String(),
                    'ended_at' => $subscription->ended_at->toIso8601String(),
                ])
                ->values(),
            'payments' => [
                'data' => $payments->getCollection()->map(fn (Payment $payment) => [
                    'order_id' => $payment->order_id,
                    'status' => $payment->status,
                    'status_label' => $payment->statusLabel(),
                    'gross_amount' => $payment->gross_amount,
                    'payment_type' => $payment->payment_type,
                    'payment_method_label' => FinanceReport::methodLabel($payment->payment_type),
                    'package' => $payment->package?->only(['id', 'name']),
                    'created_at' => $payment->created_at->toIso8601String(),
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                    // Lets the user resume an unfinished checkout from history.
                    'redirect_url' => $payment->status === 'pending' ? $payment->redirect_url : null,
                ])->values(),
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'total' => $payments->total(),
            ],
        ]);
    }
}
