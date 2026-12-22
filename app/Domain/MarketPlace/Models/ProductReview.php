<?php

namespace App\Domain\MarketPlace\Models;

use Domain\MarketPlace\Models\Item;
use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductReview extends Model
{
    protected $fillable = [
        'item_id',
        'user_id',
        'merchant_order_item_id',
        'rating',
        'title',
        'comment',
        'status',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\User\Models\User::class, 'user_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(MerchantOrderItem::class, 'merchant_order_item_id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    public static function purchase(int $itemId, int $userId): ?MerchantOrderItem
    {
        return MerchantOrderItem::query()->where('item_id', $itemId)
            ->whereHas('order', fn ($order) => $order->where('user_id', $userId)
                ->where('status', MerchantOrderStatuses::PREVIOUS->value))
            ->latest('id')->first();
    }

    public static function formData(int $itemId): array
    {
        $userId = auth()->id();
        $canReview = $userId && self::purchase($itemId, $userId);
        $existingReview = $canReview ? self::where('item_id', $itemId)->where('user_id', $userId)->first() : null;

        return compact('canReview', 'existingReview');
    }

    public function moderationToken(): string
    {
        return hash('sha256', json_encode($this->only(['id', 'rating', 'title', 'comment', 'status', 'updated_at'])));
    }

    public function clearRatingCache(): void
    {
        $item = $this->item;
        foreach (['ar', 'en', app()->getLocale()] as $locale) {
            Cache::forget("home_page_data_storefront_v7_{$locale}");
            Cache::forget("storefront_featured_products_v3_{$locale}_8");
            Cache::forget("storefront_new_products_v3_{$locale}_6");
            Cache::forget("storefront_best_sellers_v3_{$locale}_6");
            Cache::forget("storefront_exclusive_products_v3_{$locale}_6");
            Cache::forget("storefront_sidebar_new_products_v3_{$locale}_9");
            Cache::forget("storefront_sidebar_recently_viewed_v3_{$locale}_9");
            Cache::forget("storefront_sidebar_suggested_products_v3_{$locale}_6");
        }

        if (! $item) {
            return;
        }

        Cache::forget("storefront_product_details_{$item->id}_v5");

        if ($item->main_category_id) {
            Item::query()
                ->where('main_category_id', $item->main_category_id)
                ->pluck('id')
                ->each(fn ($itemId) => Cache::forget("storefront_related_products_{$itemId}_v3"));
        }
    }
}
