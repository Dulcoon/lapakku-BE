<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    use HasFactory;

    // Tabel wallet_transactions hanya punya created_at (useCurrent), tanpa updated_at
    public $timestamps = false;

    protected $fillable = [
        'wallet_id', 'type', 'amount', 'balance_after', 'description', 'reference_type', 'reference_id', 'status'
    ];

    protected $casts = [
        'amount' => 'integer',
        'balance_after' => 'integer',
    ];

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
