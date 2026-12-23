<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'type', 'discount_type', 'discount_value',
        'min_purchase', 'max_discount', 'is_free_shipping', 'usage_limit',
        'usage_count', 'usage_limit_per_user', 'applies_to_all', 'starts_at',
        'expires_at', 'is_active'
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'is_free_shipping' => 'boolean',
        'applies_to_all' => 'boolean',
    ];
}
