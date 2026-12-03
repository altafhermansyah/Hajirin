<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\AuditLog;
use App\Support\Midtrans;
use App\Support\OrderSettlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController extends Controller
{
    /**
     * Terima notifikasi HTTP webhook dari Midtrans, verifikasi SHA-512 signature,
     * dan perbarui status pesanan secara atomik dan idempoten.
     */
    public function __invoke(Request $request): JsonResponse
    {
        if (! Midtrans::isConfigured()) {
            return response()->json(['status' => 'unconfigured'], 503);
        }

        $orderId = trim((string) $request->input('order_id', ''));
        $statusCode = (string) $request->input('status_code', '');
        $grossAmount = (string) $request->input('gross_amount', '');
        $receivedSignature = (string) $request->input('signature_key', '');
        $transactionStatus = trim((string) $request->input('transaction_status', ''));

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $receivedSignature === '' || $transactionStatus === '') {
            return response()->json(['status' => 'invalid_payload'], 400);
        }

        if (! Midtrans::verifyWebhookSignature($orderId, $statusCode, $grossAmount, $receivedSignature)) {
            Log::warning('Midtrans webhook rejected: invalid signature.', [
                'order_id' => $orderId,
                'ip' => $request->ip(),
            ]);

            return response()->json(['status' => 'invalid_signature'], 403);
        }

        $fraudStatus = $request->input('fraud_status');
        $transactionId = $request->input('transaction_id');
        $paymentType = $request->input('payment_type');
        $classification = Midtrans::classifyTransactionStatus(
            $transactionStatus,
            is_string($fraudStatus) ? $fraudStatus : null
        );

        $gatewayData = [
            'transaction_id' => is_string($transactionId) ? $transactionId : null,
            'payment_type' => is_string($paymentType) ? $paymentType : null,
            'transaction_status' => $transactionStatus,
        ];

        $outcome = DB::transaction(function () use ($orderId, $grossAmount, $classification, $gatewayData, $request): array {
            $order = Order::query()
                ->with(['event', 'user', 'items.ticketType', 'payment'])
                ->where('order_reference', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return ['code' => 200, 'status' => 'ignored_not_found'];
            }

            if ($order->status === 'PAID') {
                return ['code' => 200, 'status' => 'already_paid'];
            }

            if ($order->status !== 'PENDING') {
                if ($classification === 'paid') {
                    Log::critical('Midtrans settlement received for non-pending order.', [
                        'order_reference' => $order->order_reference,
                        'current_status' => $order->status,
                        'transaction_id' => $gatewayData['transaction_id'],
                    ]);

                    return ['code' => 200, 'status' => 'requires_review'];
                }

                return ['code' => 200, 'status' => 'ignored_terminal_state'];
            }

            if ($classification === 'paid') {
                $expectedAmount = (float) $order->total_amount;
                $receivedAmount = (float) $grossAmount;

                if (abs($expectedAmount - $receivedAmount) >= 1.0) {
                    Log::critical('Midtrans webhook rejected: gross amount mismatch.', [
                        'order_reference' => $order->order_reference,
                        'expected_amount' => $expectedAmount,
                        'received_amount' => $receivedAmount,
                    ]);

                    return ['code' => 422, 'status' => 'amount_mismatch'];
                }

                $mappedMethod = Midtrans::mapPaymentMethod($gatewayData['payment_type']);

                OrderSettlement::markLockedOrderPaid($order, $mappedMethod, $gatewayData);

                AuditLog::record(
                    action: 'payment.midtrans_settled',
                    actorId: $order->user_id,
                    subjectType: 'order',
                    subjectId: $order->id,
                    metadata: [
                        'order_reference' => $order->order_reference,
                        'transaction_id' => $gatewayData['transaction_id'],
                        'payment_type' => $gatewayData['payment_type'],
                        'gross_amount' => $grossAmount,
                    ],
                    ipAddress: $request->ip(),
                );

                return ['code' => 200, 'status' => 'settled'];
            }

            if ($classification === 'expired' || $classification === 'cancelled') {
                $targetStatus = $classification === 'expired' ? 'EXPIRED' : 'CANCELLED';

                OrderSettlement::failLockedOrderAndRestoreQuota($order, $targetStatus, $gatewayData);

                AuditLog::record(
                    action: 'payment.midtrans_'.strtolower($targetStatus),
                    actorId: $order->user_id,
                    subjectType: 'order',
                    subjectId: $order->id,
                    metadata: [
                        'order_reference' => $order->order_reference,
                        'transaction_id' => $gatewayData['transaction_id'],
                        'transaction_status' => $gatewayData['transaction_status'],
                    ],
                    ipAddress: $request->ip(),
                );

                return ['code' => 200, 'status' => strtolower($targetStatus)];
            }

            if ($classification === 'pending' && $order->payment) {
                $mappedMethod = Midtrans::mapPaymentMethod($gatewayData['payment_type']);
                $updates = [
                    'gateway_transaction_id' => $gatewayData['transaction_id'] ?: $order->payment->gateway_transaction_id,
                    'gateway_payment_type' => $gatewayData['payment_type'] ?: $order->payment->gateway_payment_type,
                    'gateway_status' => $gatewayData['transaction_status'],
                ];

                if ($mappedMethod !== null) {
                    $updates['method'] = $mappedMethod;
                }

                $order->payment->forceFill($updates)->save();
            }

            return ['code' => 200, 'status' => 'pending_recorded'];
        });

        return response()->json(['status' => $outcome['status']], $outcome['code']);
    }
}
