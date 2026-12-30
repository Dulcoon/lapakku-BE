<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\UserAddress;
use App\Models\Voucher;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    /** Alias: GET /v1/orders */
    public function index(Request $request)
    {
        return $this->orders($request);
    }

    /** Alias: POST /v1/orders -> checkout */
    public function store(Request $request)
    {
        return $this->checkout($request);
    }

    public function checkout(Request $request)
    {
        $request->validate([
            'address_id' => 'required|uuid|exists:user_addresses,id',
            'shipping_option' => 'required|array',
            'shipping_option.courier_code' => 'required|string',
            'shipping_option.service' => 'required|string',
            'shipping_option.cost' => 'required|integer|min:0',
            'shipping_option.etd' => 'nullable|string',
            'voucher_code' => 'nullable|string|max:30',
            'use_wallet' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $user = $request->user();

        $address = UserAddress::where('user_id', $user->id)
            ->findOrFail($request->address_id);

        $cart = Cart::with('items.variant.product.images')
            ->where('user_id', $user->id)
            ->firstOrFail();

        if ($cart->items->isEmpty()) {
            return response()->json(['message' => 'Cart kosong'], 400);
        }

        $subtotal = (int) $cart->items->sum(fn ($item) => $item->variant->price * $item->quantity);
        $shipping = (int) $request->shipping_option['cost'];

        // VOUCHER: validasi + hitung diskon
        $voucher = null;
        $discount = 0;

        if ($request->filled('voucher_code')) {
            $voucher = Voucher::where('code', $request->voucher_code)->first();

            $error = $this->voucherError($voucher, $user, $subtotal);
            if ($error !== null) {
                return response()->json(['message' => $error], 422);
            }

            $discount = $this->calculateDiscount($voucher, $subtotal, $shipping);
        }

        $totalAfterDiscount = max(0, $subtotal + $shipping - $discount);

        // WALLET: potongan saldo (opsional)
        $walletUsed = 0;

        if ($request->boolean('use_wallet')) {
            $wallet = Wallet::firstOrCreate(['user_id' => $user->id]);
            $walletUsed = (int) min((int) $wallet->balance, $totalAfterDiscount);
        }

        $grandTotal = $totalAfterDiscount - $walletUsed;

        try {
            $order = DB::transaction(function () use (
                $request, $user, $address, $cart, $voucher,
                $subtotal, $shipping, $discount, $grandTotal, $walletUsed
            ) {
                // Lock baris voucher supaya kuota tidak balapan (race condition)
                if ($voucher) {
                    $voucher = Voucher::whereKey($voucher->id)->lockForUpdate()->first();

                    if ($this->voucherError($voucher, $user, $subtotal) !== null) {
                        throw new \RuntimeException('Voucher sudah tidak valid saat checkout.');
                    }
                }

                $order = Order::create([
                    'user_id' => $user->id,
                    'order_number' => 'ORD-' . now()->format('ymdHis') . strtoupper(Str::random(4)),
                    'status' => 'pending_payment',
                    'subtotal' => $subtotal,
                    'shipping_cost' => $shipping,
                    'discount_amount' => $discount,
                    'tax_amount' => 0,
                    'grand_total' => $grandTotal,
                    'voucher_id' => $voucher?->id,
                    'notes' => $request->notes,

                    'recipient_name' => $address->recipient_name,
                    'recipient_phone' => $address->phone,
                    'shipping_address' => $address->address_line,
                    'province' => $address->province,
                    'city' => $address->city,
                    'postal_code' => $address->postal_code,

                    'courier_code' => $request->shipping_option['courier_code'],
                    'courier_service' => $request->shipping_option['service'],
                    'courier_etd' => $request->shipping_option['etd'] ?? null,
                ]);

                foreach ($cart->items as $item) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'variant_id' => $item->variant->id,
                        'product_name' => $item->variant->product->name,
                        'sku' => $item->variant->sku,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->variant->price,
                        'subtotal' => $item->variant->price * $item->quantity,
                        'product_image_url' => $item->variant->product->images
                            ->where('is_primary', true)->first()?->url,
                    ]);
                }

                // Catat pemakaian voucher + naikkan usage_count
                if ($voucher) {
                    DB::table('voucher_usages')->insert([
                        'id' => (string) Str::uuid(),
                        'voucher_id' => $voucher->id,
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'discount_applied' => $discount,
                        'created_at' => now(),
                    ]);

                    $voucher->increment('usage_count');
                }

                // Potong saldo wallet kalau dipakai
                if ($walletUsed > 0) {
                    $walletRow = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

                    if (! $walletRow || $walletRow->balance < $walletUsed) {
                        throw new \RuntimeException('Saldo wallet tidak mencukupi.');
                    }

                    $walletRow->balance -= $walletUsed;
                    $walletRow->save();

                    WalletTransaction::create([
                        'wallet_id' => $walletRow->id,
                        'type' => 'debit',
                        'amount' => $walletUsed,
                        'balance_after' => $walletRow->balance,
                        'description' => 'Pembayaran order ' . $order->order_number,
                        'reference_type' => 'order',
                        'reference_id' => $order->id,
                        'status' => 'completed',
                    ]);
                }

                $cart->items()->delete();

                return $order;
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error('Checkout error: ' . $e->getMessage());
            return response()->json(['message' => 'Checkout gagal, coba lagi.'], 500);
        }

        return response()->json([
            'message' => 'Checkout berhasil',
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'shipping_cost' => $shipping,
            'wallet_paid' => $walletUsed,
            'grand_total' => $grandTotal,
            'needs_payment' => $grandTotal > 0,
        ]);
    }

    public function orders(Request $request)
    {
        return Order::with('items')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();
    }

    public function show($id, Request $request)
    {
        $order = Order::with('items')
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        return response()->json($order);
    }

    /** Mengembalikan pesan error bila voucher tidak bisa dipakai, null bila valid. */
    private function voucherError(?Voucher $voucher, $user, int $subtotal): ?string
    {
        if (! $voucher) {
            return 'Voucher tidak ditemukan.';
        }

        if (! $voucher->is_active) {
            return 'Voucher tidak aktif.';
        }

        if ($voucher->starts_at && $voucher->starts_at->isFuture()) {
            return 'Voucher belum berlaku.';
        }

        if ($voucher->expires_at && $voucher->expires_at->isPast()) {
            return 'Voucher sudah kedaluwarsa.';
        }

        if ($voucher->min_purchase > 0 && $subtotal < $voucher->min_purchase) {
            return 'Minimal belanja Rp' . number_format($voucher->min_purchase, 0, ',', '.') . ' belum terpenuhi.';
        }

        if ($voucher->usage_limit !== null && $voucher->usage_count >= $voucher->usage_limit) {
            return 'Kuota voucher sudah habis.';
        }

        if ($voucher->usage_limit_per_user !== null) {
            $used = DB::table('voucher_usages')
                ->where('voucher_id', $voucher->id)
                ->where('user_id', $user->id)
                ->count();

            if ($used >= $voucher->usage_limit_per_user) {
                return 'Kamu sudah mencapai batas pemakaian voucher ini.';
            }
        }

        return null;
    }

    private function calculateDiscount(Voucher $voucher, int $subtotal, int $shipping): int
    {
        $discount = $voucher->discount_type === 'percentage'
            ? (int) floor($subtotal * $voucher->discount_value / 100)
            : (int) $voucher->discount_value;

        if ($voucher->max_discount) {
            $discount = min($discount, (int) $voucher->max_discount);
        }

        // Diskon barang tidak boleh melebihi nilai barang
        $discount = min($discount, $subtotal);

        if ($voucher->is_free_shipping) {
            $discount += $shipping;
        }

        return max(0, $discount);
    }
}
