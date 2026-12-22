<?php

namespace App\Domain\Ecommerce\Actions\Web\Coupon;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\AppBase\Models\Offer;
use App\Domain\AppBase\Models\Promocode;
use App\Domain\Ecommerce\Models\WebCart;
use App\Domain\MarketPlace\Models\MerchantOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ApplyWebPromocodeAction
{
    public function apply(array $data, WebCart $cart)
    {
        DB::beginTransaction();

        try {
            $code = trim((string) ($data['promocode'] ?? ''));
            $check = Offer::findActiveByCustomerCode($code);
            $isOffer = $check !== null;
            if (!$check) {
                $check = Promocode::query()
                ->where('status', '=', 'active')
                ->where('usages_left', '>', 0)
                ->where(function ($query) {
                    $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', now()->toDateString());
                })
                ->whereRaw('LOWER(code) = ?', [strtolower($code)])
                ->first();
            }

            if ($isOffer) {
                $check = Offer::query()->lockForUpdate()->find($check->id);
                if (!$check || $check->status?->value !== 'active' || $check->usages_left < 1 || ($check->expired_at && $check->expired_at->toDateString() < today()->toDateString())) {
                    DB::rollBack();
                    return ['status' => false, 'message' => __('ecommerce::ecommerce.promo_code_invalid')];
                }
            }

            if (!$check) {
                DB::rollBack();
                return ["status" => false, "message" => __('ecommerce::ecommerce.promo_code_invalid')];
            }

            $orders = MerchantOrder::query();
            $carts = WebCart::query()->where('id', '<>', $cart->id)->whereHas('cartItems');
            if ($isOffer) {
                $customerCode = $check->customerCode();
                $orders->where('offer_id', $check->id)
                    ->whereNotIn('status', [MerchantOrderStatuses::CANCELLED->value, MerchantOrderStatuses::EXPIRED->value])
                    ->where(fn ($query) => $query->whereNull('expired_at')->orWhere('expired_at', '>', now()));
                $carts->where('offer_id', $check->id);
            } else {
                $customerCode = $check->code;
                $orders->where('promocode_id', $check->id)->whereNotIn('status', [
                    MerchantOrderStatuses::CANCELLED->value,
                    MerchantOrderStatuses::DRAFT->value,
                ]);
                $carts->where('promocode_id', $check->id);
            }

            $totalUsageCount = (clone $orders)->count();
            $userUsageCount = (clone $orders)->where('user_id', $cart->user_id)->count();
            $totalUsageCartCount = (clone $carts)->count() + $totalUsageCount;
            $userUsageCartCount = (clone $carts)->where('user_id', $cart->user_id)->count() + $userUsageCount;

            if ($check->usages_left <= $totalUsageCount || $userUsageCount >= $check->limit_per_user) {
                DB::rollBack();
                return [
                    'status' => false,
                    'message' => $check->usages_left <= $totalUsageCount
                        ? __('ecommerce::ecommerce.promo_code_expired')
                        : __('ecommerce::ecommerce.promo_code_limit_reached')
                ];
            } else if ($check->usages_left <= $totalUsageCartCount || $userUsageCartCount >= $check->limit_per_user) {
                DB::rollBack();
                return [
                    'status' => false,
                    'message' => $check->usages_left <= $totalUsageCartCount
                        ? __('ecommerce::ecommerce.promo_code_expired')
                        : __('ecommerce::ecommerce.promo_code_limit_reached')
                ];
            }

            if ($cart->subtotal < $check->min_order_value) {
                DB::rollBack();
                return [
                    "status" => false,
                    "message" => __('ecommerce::ecommerce.min_order_value', ['value' => $check->min_order_value])
                ];
            }

            if (!$isOffer && $check->is_custom) {
                $merchantIds = $cart->cartItems()
                    ->with('item:id,merchant_id')
                    ->get()
                    ->pluck('item.merchant_id')
                    ->filter()
                    ->unique()
                    ->values();

                if ($merchantIds->count() !== 1 || !$check->appliesToMerchant($merchantIds->first())) {
                    DB::rollBack();
                    return [
                        'status' => false,
                        'message' => __('ecommerce::ecommerce.promo_code_not_for_merchant'),
                    ];
                }
            }

            $cart->update([
                'promocode' => $customerCode,
                'promocode_id' => $isOffer ? null : $check->id,
                'offer_id' => $isOffer ? $check->id : null,
            ]);

            DB::commit();

            return ["status" => true, "data" => $cart->fresh()];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Apply web promocode error: ' . $e->getMessage());
            return ["status" => false, "message" => __('ecommerce::ecommerce.promo_code_error')];
        }
    }
}
