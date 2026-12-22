<?php

namespace App\Domain\MarketPlace\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantPayoutBatch extends Model
{
    protected $fillable = [
        'merchant_id', 'amount', 'method', 'beneficiary_name', 'beneficiary_account',
        'payout_date', 'reference', 'proof_path', 'status', 'created_by', 'approved_by', 'approved_at',
    ];

    protected $casts = ['amount' => 'decimal:2', 'payout_date' => 'date', 'approved_at' => 'datetime'];

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MerchantPayoutItem::class, 'batch_id');
    }

    public function merchant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
