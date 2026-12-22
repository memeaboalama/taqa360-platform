<?php

namespace App\Domain\MarketPlace\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantPayoutItem extends Model
{
    protected $fillable = ['batch_id', 'order_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function batch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MerchantPayoutBatch::class, 'batch_id');
    }

    public function order(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MerchantOrder::class, 'order_id');
    }
}
