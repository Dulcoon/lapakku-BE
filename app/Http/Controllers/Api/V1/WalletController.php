<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Snap;

class WalletController extends Controller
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

    // GET /v1/wallet
    public function index(Request $request)
    {
        $wallet = Wallet::firstOrCreate(['user_id' => $request->user()->id]);

        return response()->json($wallet);
    }

    // POST /v1/wallet/top-up
    // Membuat transaksi PENDING + Snap token. Saldo tetap 0 sampai callback Midtrans masuk.
    public function topUp(Request $request)
    {
        $request->validate([
            'amount' => 'required|integer|min:10000|max:10000000',
        ]);

        $wallet = Wallet::firstOrCreate(['user_id' => $request->user()->id]);
        $user = $request->user();

        // 1. Catat transaksi pending (belum menambah saldo)
        $transaction = WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'amount' => $request->amount,
            'balance_after' => $wallet->balance,
            'description' => 'Top-up wallet (menunggu pembayaran)',
            'reference_type' => 'midtrans_topup',
            'reference_id' => null,
            'status' => 'pending',
        ]);

        // 2. order_id Midtrans meng-encode id transaksi -> dipakai untuk rekonsiliasi
        $orderId = 'TOPUP-' . $transaction->id . '_' . time() . '_' . bin2hex(random_bytes(4));

        try {
            $snapToken = Snap::getSnapToken([
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => (int) $request->amount,
                ],
                'customer_details' => [
                    'first_name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone ?? '',
                ],
                'item_details' => [[
                    'id' => 'TOPUP',
                    'price' => (int) $request->amount,
                    'quantity' => 1,
                    'name' => 'Wallet Top-up',
                ]],
            ]);
        } catch (\Exception $e) {
            Log::error('Midtrans topUp Error: ' . $e->getMessage());
            $transaction->update(['status' => 'failed']);

            return response()->json(['message' => 'Gagal membuat transaksi top-up.'], 500);
        }

        return response()->json([
            'message' => 'Transaksi top-up dibuat. Selesaikan pembayaran.',
            'transaction_id' => $transaction->id,
            'order_id' => $orderId,
            'amount' => (int) $request->amount,
            'snap_token' => $snapToken,
            'status' => 'pending',
        ]);
    }

    // GET /v1/wallet/transactions
    public function transactions(Request $request)
    {
        $wallet = Wallet::where('user_id', $request->user()->id)->first();

        if (! $wallet) {
            return response()->json(['message' => 'Wallet not found'], 404);
        }

        return response()->json(
            $wallet->transactions()->orderBy('created_at', 'desc')->get()
        );
    }
}
