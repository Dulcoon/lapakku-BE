<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class WalletController extends Controller
{
    // GET /v1/wallet
    public function index(Request $request)
    {
        $wallet = Wallet::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        return response()->json($wallet);
    }

    // POST /v1/wallet/top-up
    public function topUp(Request $request)
    {
        $request->validate([
            'amount' => 'required|integer|min:1000', // Minimum 1000
        ]);

        $wallet = Wallet::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        $wallet->balance += $request->amount;
        $wallet->save();

        // Log transaction
        WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'amount' => $request->amount,
            'balance_after' => $wallet->balance,
            'description' => 'Top-up wallet',
            'status' => 'completed',
        ]);

        return response()->json([
            'message' => 'Wallet topped up successfully',
            'balance' => $wallet->balance
        ]);
    }

    // GET /v1/wallet/transactions
    public function transactions(Request $request)
    {
        $wallet = Wallet::where('user_id', $request->user()->id)->first();
        
        if (!$wallet) {
            return response()->json(['message' => 'Wallet not found'], 404);
        }

        $transactions = $wallet->transactions()->orderBy('created_at', 'desc')->get();

        return response()->json($transactions);
    }
}
