<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\MidtransClient;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Midtrans HTTP notification (webhook). Set the Payment Notification URL in
 * the Midtrans dashboard to: {APP_URL}/api/midtrans/notification
 */
class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request, MidtransClient $midtrans, PaymentService $payments): JsonResponse
    {
        $notification = $request->all();

        if (! $midtrans->isValidSignature($notification)) {
            Log::warning('Midtrans notification with invalid signature', ['order_id' => $notification['order_id'] ?? null]);

            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $payment = Payment::query()->where('order_id', $notification['order_id'] ?? '')->first();

        // Unknown order (e.g. Midtrans dashboard "test notification"): ack so
        // Midtrans stops retrying.
        if (! $payment) {
            return response()->json(['message' => 'Order not found, ignored.']);
        }

        // Re-fetch from the status API rather than trusting the body alone.
        try {
            $status = $midtrans->getStatus($payment->order_id) ?? $notification;
        } catch (RuntimeException) {
            $status = $notification;
        }

        $payments->applyMidtransStatus($payment, $status);

        return response()->json(['message' => 'OK']);
    }
}
