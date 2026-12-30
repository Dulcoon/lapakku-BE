<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class PaymentController extends Controller
{
    public function __construct()
    {
        Config::$serverKey = SettingsService::get('midtrans_server_key')
            ?? config('midtrans.server_key')
            ?? env('MIDTRANS_SERVER_KEY');
        Config::$isProduction = SettingsService::get('midtrans_is_production')
            ?: config('midtrans.is_production')
            ?? env('MIDTRANS_IS_PRODUCTION', false);
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public function getToken(Request $request)
    {
        $request->validate([
            'order_id' => 'required|string',
        ]);

        try {
            $order = Order::with(['items', 'user'])
                ->where('user_id', $request->user()->id)
                ->where('id', $request->order_id)
                ->firstOrFail();

            if ($order->status !== 'pending_payment') {
                return response()->json([
                    'message' => 'Order sudah dibayar atau tidak valid',
                    'status' => $order->status,
                ], 400);
            }

            if ($order->items->isEmpty()) {
                return response()->json(['message' => 'Order tidak memiliki item'], 400);
            }

            if (! $order->user) {
                return response()->json(['message' => 'User tidak ditemukan'], 400);
            }

            if ((int) $order->grand_total <= 0) {
                return response()->json(['message' => 'Order ini tidak memerlukan pembayaran'], 400);
            }

            // Unique order_id for Midtrans to avoid "order_id already used" error
            $uniqueOrderId = $order->order_number . '_' . time() . '_' . bin2hex(random_bytes(4));

            $params = [
                'transaction_details' => [
                    'order_id' => $uniqueOrderId,
                    'gross_amount' => (int) $order->grand_total,
                ],
                'customer_details' => [
                    'first_name' => $order->user->name,
                    'email' => $order->user->email,
                    'phone' => $order->recipient_phone ?? '',
                ],
                'item_details' => $order->items->map(function ($item) {
                    return [
                        'id' => $item->variant_id ?? 'item',
                        'price' => (int) $item->unit_price,
                        'quantity' => $item->quantity,
                        'name' => $item->product_name ?? 'Product',
                    ];
                })->toArray(),
            ];

            $snapToken = Snap::getSnapToken($params);

            return response()->json(['snap_token' => $snapToken]);
        } catch (\Exception $e) {
            Log::error('Midtrans getToken Error: ' . $e->getMessage());
            return response()->json(['message' => 'Gagal membuat token pembayaran: ' . $e->getMessage()], 500);
        }
    }

    /**
     * POST /v1/payments/callback  (PUBLIC - no auth middleware)
     * signature_key = sha512(order_id + status_code + gross_amount + server_key)
     */
    public function callback(Request $request)
    {
        Log::info('Midtrans Callback Received:', $request->all());

        $orderId = (string) $request->input('order_id', '');
        $statusCode = (string) $request->input('status_code', '');
        $grossAmount = (string) $request->input('gross_amount', '');
        $signatureKey = (string) $request->input('signature_key', '');

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            return response()->json(['message' => 'Malformed notification payload'], 400);
        }

        // Test notification button from Midtrans dashboard
        if (str_contains($orderId, 'payment_notif_test')) {
            return response()->json(['message' => 'Test notification success'], 200);
        }

        $serverKey = SettingsService::get('midtrans_server_key')
            ?? config('midtrans.server_key')
            ?? env('MIDTRANS_SERVER_KEY');

        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);

        if (! hash_equals($expected, $signatureKey)) {
            Log::warning('Midtrans Invalid Signature', [
                'order_id' => $orderId,
                'received' => $signatureKey,
            ]);

            return response()->json(['message' => 'Invalid signature'], 403);
        }

        // Strip timestamp + random suffix -> base identifier
        $baseId = preg_replace('/_\d+_[a-f0-9]+$/', '', $orderId);
        $transactionStatus = (string) $request->input('transaction_status', '');

        // --------------------------------------------- WALLET TOP-UP branch ---
        if (str_starts_with($baseId, 'TOPUP-')) {
            return $this->handleTopUp($baseId, $transactionStatus);
        }

        // ---------------------------------------------------- ORDER branch ---
        $order = Order::where('order_number', $baseId)->first();

        if (! $order) {
            Log::warning('Midtrans Order not found', ['order_id' => $orderId]);
            return response()->json(['message' => 'Order not found'], 404);
        }

        $type = (string) $request->input('payment_type', '');
        $fraud = (string) $request->input('fraud_status', '');

        try {
            if ($transactionStatus === 'capture') {
                $order->update([
                    'status' => ($type === 'credit_card' && $fraud === 'challenge')
                        ? 'pending_payment'
                        : 'paid',
                ]);
            } elseif ($transactionStatus === 'settlement') {
                $order->update(['status' => 'paid', 'paid_at' => now()]);
            } elseif ($transactionStatus === 'pending') {
                $order->update(['status' => 'pending_payment']);
            } elseif (in_array($transactionStatus, ['deny', 'expire', 'cancel'], true)) {
                $order->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            }

            return response()->json(['message' => 'Callback handled']);
        } catch (\Exception $e) {
            Log::error('Midtrans Callback Error: ' . $e->getMessage());
            return response()->json(['message' => 'Callback error: ' . $e->getMessage()], 500);
        }
    }

    /** Kredit saldo wallet hanya sekali, saat status settlement/capture. */
    private function handleTopUp(string $baseId, string $transactionStatus)
    {
        $transactionId = substr($baseId, strlen('TOPUP-'));
        $transaction = WalletTransaction::find($transactionId);

        if (! $transaction) {
            Log::warning('Midtrans TOPUP transaction not found', ['transaction_id' => $transactionId]);
            return response()->json(['message' => 'Top-up transaction not found'], 404);
        }

        // Idempotent: kalau sudah completed, jangan kredit dua kali
        if ($transaction->status === 'completed') {
            return response()->json(['message' => 'Top-up already completed']);
        }

        try {
            DB::transaction(function () use ($transaction, $transactionStatus) {
                if (in_array($transactionStatus, ['settlement', 'capture'], true)) {
                    $wallet = Wallet::whereKey($transaction->wallet_id)->lockForUpdate()->firstOrFail();

                    $wallet->balance += $transaction->amount;
                    $wallet->save();

                    $transaction->update([
                        'status' => 'completed',
                        'balance_after' => $wallet->balance,
                        'description' => 'Top-up wallet berhasil',
                    ]);
                } elseif (in_array($transactionStatus, ['deny', 'expire', 'cancel'], true)) {
                    $transaction->update([
                        'status' => 'failed',
                        'description' => 'Top-up wallet gagal / kedaluwarsa',
                    ]);
                }
                // 'pending' -> biarkan tetap pending
            });

            return response()->json(['message' => 'Top-up callback handled']);
        } catch (\Exception $e) {
            Log::error('Midtrans TOPUP Callback Error: ' . $e->getMessage());
            return response()->json(['message' => 'Callback error: ' . $e->getMessage()], 500);
        }
    }
}
