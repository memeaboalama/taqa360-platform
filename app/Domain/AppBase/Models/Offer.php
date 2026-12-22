<?php

namespace App\Domain\AppBase\Models;

use App\Support\Enum\Offer\OfferStatus;
use Domain\MarketPlace\Models\Merchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;

class Offer extends Model
{
    use HasFactory;
    protected $fillable=[
        'name',
        'code',
        'usages_left',
        'limit_per_user',
        'min_order_value',
        'max_discount',
        'period',
        'type',
        'type_discount',
        'discount_value',
        'status',
        "note",
        "merchant_id",
        "is_custom",
        'expired_at',
    ];

    protected $casts = [
        'expired_at' => 'datetime',
        'usages_left' => 'integer',
        'limit_per_user' => 'integer',
        'period' => 'integer',
        'status' => OfferStatus::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $offer): void {
            $offer->code = strtoupper(trim((string) $offer->code));
            if ($offer->code !== '' && Schema::hasTable('promocodes') && \App\Domain\AppBase\Models\Promocode::query()
                ->whereRaw('UPPER(code) = ?', [$offer->code])->exists()) {
                throw ValidationException::withMessages([
                    'code' => __('admin::home.discount_code_conflict'),
                ]);
            }
        });
    }
    public function merchants(): \Illuminate\Database\Eloquent\Relations\belongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_id', 'id');
    }

    public function customerCode(): string
    {
        return strtoupper(trim((string) ($this->code ?: $this->name)));
    }

    public static function findActiveByCustomerCode(string $code): ?self
    {
        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '') {
            return null;
        }

        return static::query()
            ->where('status', 'active')
            ->where('usages_left', '>', 0)
            ->where(function ($query): void {
                $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', now()->toDateString());
            })
            ->whereRaw('UPPER(code) = ?', [$normalizedCode])
            ->first();
    }
    
}
