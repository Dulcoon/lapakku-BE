<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Voucher;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class VoucherController extends Controller
{
    // GET /v1/vouchers
    public function index()
    {
        $vouchers = Voucher::where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where(function ($query) {
                $query->whereNull('expires_at')
                      ->orWhere('expires_at', '>', now());
            })
            ->get();

        return response()->json($vouchers);
    }

    // GET /v1/vouchers/{code}
    public function show($code)
    {
        $voucher = Voucher::where('code', $code)
            ->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where(function ($query) {
                $query->whereNull('expires_at')
                      ->orWhere('expires_at', '>', now());
            })
            ->first();

        if (!$voucher) {
            return response()->json(['message' => 'Voucher not found'], 404);
        }

        return response()->json($voucher);
    }

    // POST /v1/vouchers/apply
    public function apply(Request $request)
    {
        $request->validate([
            'code' => 'required|string|exists:vouchers,code',
        ]);

        $voucher = Voucher::where('code', $request->code)
            ->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where(function ($query) {
                $query->whereNull('expires_at')
                      ->orWhere('expires_at', '>', now());
            })
            ->first();

        if (!$voucher) {
            return response()->json(['message' => 'Invalid voucher'], 400);
        }

        // Check usage limits
        if ($voucher->usage_limit && $voucher->usage_count >= $voucher->usage_limit) {
            return response()->json(['message' => 'Voucher usage limit exceeded'], 400);
        }

        if ($voucher->usage_limit_per_user) {
            $usedCount = \DB::table('voucher_usages')
                ->where('voucher_id', $voucher->id)
                ->where('user_id', $request->user()->id)
                ->count();

            if ($usedCount >= $voucher->usage_limit_per_user) {
                return response()->json(['message' => 'User usage limit exceeded'], 400);
            }
        }

        // Return voucher details for frontend to calculate discount
        return response()->json([
            'voucher' => $voucher,
            'valid' => true
        ]);
    }
}
