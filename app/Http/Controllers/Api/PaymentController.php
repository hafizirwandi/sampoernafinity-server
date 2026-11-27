<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Starts a Midtrans Snap checkout for a package. The desktop app opens
     * redirect_url in the user's browser and then polls show().
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:packages,id'],
        ]);

        $package = Package::query()->findOrFail($data['package_id']);

        try {
            $payment = $this->payments->createForPackage($request->user(), $package);
        } catch (RuntimeException $exception) {
            Log::error('Midtrans checkout failed', ['user_id' => $request->user()->id, 'error' => $exception->getMessage()]);

            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['payment' => $this->paymentPayload($payment)], 201);
    }

    /**
     * Current status of one of the caller's payments, refreshed from
     * Midtrans first. Includes updated entitlements once it's paid.
     */
    public function show(Request $request, string $orderId): JsonResponse
    {
        $payment = Payment::query()
            ->where('order_id', $orderId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        try {
            $payment = $this->payments->syncStatus($payment);
        } catch (RuntimeException $exception) {
            // Midtrans unreachable: report the last known state instead of failing.
            Log::warning('Midtrans status check failed', ['order_id' => $orderId, 'error' => $exception->getMessage()]);
        }

        return response()->json([
            'payment' => $this->paymentPayload($payment),
            'entitlements' => $request->user()->entitlements(),
        ]);
    }

    private function paymentPayload(Payment $payment): array
    {
        $payment->loadMissing('package:id,name');

        return [
            'order_id' => $payment->order_id,
            'status' => $payment->status,
            'status_label' => $payment->statusLabel(),
            'gross_amount' => $payment->gross_amount,
            'payment_type' => $payment->payment_type,
            'redirect_url' => $payment->status === 'pending' ? $payment->redirect_url : null,
            'package' => $payment->package?->only(['id', 'name']),
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];
    }
}
