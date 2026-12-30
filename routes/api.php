<?php
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\BannerController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\LoyaltyController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\ShippingController;
use App\Http\Controllers\Api\V1\VoucherController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\Api\V1\WishlistController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    });
});

Route::prefix('v1')->group(function () {
    // ------------------------------------------------------------- PUBLIK ---
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{slug}', [ProductController::class, 'show']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/banners', [BannerController::class, 'active']);

    // Midtrans payment notification (webhook).
    // MUST stay public: Midtrans calls it without a Sanctum token.
    // Authenticity is verified in the controller with the SHA-512 signature_key.
    Route::post('/payments/callback', [PaymentController::class, 'callback']);

    // -------------------------------------------------------------- ADMIN ---
    Route::middleware(['auth:sanctum', 'admin'])->group(function () {
        // Categories Management
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{id}', [CategoryController::class, 'update']);
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);

        // Products Management
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{id}', [ProductController::class, 'update']);
        Route::delete('/products/{id}', [ProductController::class, 'destroy']);

        // Banners Management
        Route::get('/admin/banners', [BannerController::class, 'index']);
        Route::post('/admin/banners', [BannerController::class, 'store']);
        Route::put('/admin/banners/{id}', [BannerController::class, 'update']);
        Route::delete('/admin/banners/{id}', [BannerController::class, 'destroy']);
        Route::post('/admin/banners/reorder', [BannerController::class, 'reorder']);

        // Site settings (write)
        Route::put('/settings', [SettingController::class, 'update']);
    });

    // ----------------------------------------------------------- CUSTOMER ---
    Route::middleware('auth:sanctum')->group(function () {
        // Cart
        Route::get('/cart', [CartController::class, 'index']);
        Route::post('/cart/add', [CartController::class, 'add']);
        Route::put('/cart/item/{id}', [CartController::class, 'update']);
        Route::delete('/cart/item/{id}', [CartController::class, 'remove']);

        // Addresses
        Route::get('/addresses', [AddressController::class, 'index']);
        Route::post('/addresses', [AddressController::class, 'store']);
        Route::get('/addresses/{id}', [AddressController::class, 'show']);
        Route::put('/addresses/{id}', [AddressController::class, 'update']);
        Route::delete('/addresses/{id}', [AddressController::class, 'destroy']);
        Route::post('/addresses/{id}/set-default', [AddressController::class, 'setDefault']);

        // Shipping
        Route::get('/shipping/cities', [ShippingController::class, 'cities']);
        Route::post('/shipping/cost', [ShippingController::class, 'cost']);

        // Voucher
        Route::get('/vouchers', [VoucherController::class, 'index']);
        Route::get('/vouchers/{code}', [VoucherController::class, 'show']);
        Route::post('/vouchers/apply', [VoucherController::class, 'apply']);

        // Wallet & Loyalty
        Route::get('/wallet', [WalletController::class, 'index']);
        Route::post('/wallet/top-up', [WalletController::class, 'topUp']);
        Route::get('/wallet/transactions', [WalletController::class, 'transactions']);

        Route::get('/loyalty-points', [LoyaltyController::class, 'index']);
        Route::get('/loyalty-points/history', [LoyaltyController::class, 'history']);
        Route::post('/loyalty-points/redeem', [LoyaltyController::class, 'redeem']);

        // Orders
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{id}', [OrderController::class, 'show']);
        Route::post('/orders', [OrderController::class, 'store']);
        Route::post('/checkout', [OrderController::class, 'checkout']);

        // Payments
        Route::post('/payments/token', [PaymentController::class, 'getToken']);

        // Wishlist
        Route::get('/wishlist', [WishlistController::class, 'index']);
        Route::post('/wishlist/toggle', [WishlistController::class, 'toggle']);
        Route::post('/wishlist/check', [WishlistController::class, 'check']);
        Route::delete('/wishlist/{id}', [WishlistController::class, 'destroy']);
        Route::delete('/wishlist/clear', [WishlistController::class, 'clear']);

        // User Profile
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::put('/profile', [ProfileController::class, 'update']);

        // Site settings (read)
        Route::get('/settings', [SettingController::class, 'index']);
    });
});
