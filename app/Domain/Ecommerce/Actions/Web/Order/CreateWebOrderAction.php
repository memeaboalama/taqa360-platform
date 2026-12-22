<?php

namespace App\Domain\Ecommerce\Actions\Web\Order;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Domain\AppBase\Models\Offer;
use App\Domain\AppBase\Models\Promocode;
use App\Domain\AppBase\Models\CashBack;
use App\Domain\AppBase\Models\GeneralSetting;
use App\Domain\AppBase\Models\CashBackMerchantsChoice;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Repositories\Branch\BranchRepository;
use App\Domain\MarketPlace\Repositories\Order\MerchantOrderRepository;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserAddress;
use App\Support\Services\Branch\BranchStatusService;
use App\Support\Services\Order\OrderHandleServiceV2;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CreateWebOrderAction
{
    private BranchRepository $merchantBranch;
    private MerchantOrderRepository $merchantOrderRepository;
    private OrderHandleServiceV2 $orderHandleService;

    public function __construct(
        BranchRepository $merchantBranch,
        MerchantOrderRepository $merchantOrderRepository,
        OrderHandleServiceV2 $orderHandleService
    ) {
        $this->merchantBranch = $merchantBranch;
        $this->merchantOrderRepository = $merchantOrderRepository;
        $this->orderHandleService = $orderHandleService;
    }

    public function handle(array $data, User $user)
    {
        $cart = $user->webCart;
        $date = $data["date"] ?? Carbon::now()->format('Y-m-d');
        $time = isset($data["time"]) && $data["time"] != "" ? \DateTime::createFromFormat('g:i a', $data["time"])->format('H:i:s') : Carbon::now()->format('h:i A');

        if (!$cart) return ["status" => false, "message" => "Error:NoCartData", "data" => null];

        $firstItem = $cart->cartItems()->first();
        if (!$firstItem) return ["status" => false, "message" => "Error:CartIsEmpty", "data" => null];

        $merchantId = $firstItem->item->merchant_id;

        $cart->merchant_id = $merchantId;

        $branch = $firstItem->item->merchant->branches()->first();

        if (!$branch) {
            return ["status" => false, "message" => "Error:Branchisnotfoundpleaseemptycart!", "data" => null];
        }

        $cart->merchant_branch_id = $branch->id;
        $cart->setAttribute('branch', $branch);

        if (!$branch->status) return ["status" => false, "message" => "Error:Restaurantisclosedatthistime!", "data" => null];

        $isOffer = false;
        if (isset($data["promocode"]) || $cart->promocode) {
            $couponCode = trim((string) $cart->promocode);
            if ($couponCode === '' || (isset($data['promocode']) && strtolower(trim((string) $data['promocode'])) !== strtolower($couponCode))) {
                return ["status" => false, "message" => "Promo Code Is Not Valid"];
            }
            $check = $cart->offer_id ? Offer::query()->whereKey($cart->offer_id)->where('status', 'active')
                ->where('usages_left', '>', 0)
                ->where(fn ($query) => $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', now()->toDateString()))
                ->first() : null;
            if (!$check) {
                $check = Promocode::query()
                ->where('status', '=', 'active')
                ->where('usages_left', '>', 0)
                ->where(function ($query) {
                    $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', now()->toDateString());
                })
                ->whereRaw('LOWER(code) = ?', [strtolower($couponCode)])->first();
            }
            if (!$check) {
                $check = Offer::findActiveByCustomerCode($couponCode);
            }
            $isOffer = $check instanceof Offer;

            if (!$check) return ["status" => false, "message" => "Promo Code Is Not Valid"];

            $couponOrders = MerchantOrder::query();
            if ($isOffer) {
                $couponOrders->where('offer_id', $check->id)
                    ->whereNotIn('status', [MerchantOrderStatuses::CANCELLED->value, MerchantOrderStatuses::EXPIRED->value])
                    ->where(fn ($query) => $query->whereNull('expired_at')->orWhere('expired_at', '>', now()));
            } else {
                $couponOrders->where('promocode_id', $check->id)->whereNotIn('status', [
                    MerchantOrderStatuses::CANCELLED->value,
                    MerchantOrderStatuses::DRAFT->value,
                ]);
            }
            $totalUsageCount = (clone $couponOrders)->count();
            $userUsageCount = (clone $couponOrders)->where('user_id', $cart->user_id)->count();


            if ($check->usages_left <= $totalUsageCount || $userUsageCount >= $check->limit_per_user) {
                return [
                    'status' => false,
                    'message' => $check->usages_left < $totalUsageCount ? 'Error:' . __('admin::home.Numberofuseshasexpired') : 'Error:' . __('admin::home.Youhavereachedthemaximumcodeusagelimit')
                ];
            }
            if ($cart->subtotal < $check->min_order_value)   return ["status" => false, "message" => "Error:minordervalueis", "data" => $check->min_order_value];

            if (!$isOffer && !$check->appliesToMerchant($merchantId)) {
                return [
                    'status' => false,
                    'message' => 'Error:thepromocodeisnotforthisrestaurant',
                ];
            }
            if ($isOffer && $check->is_custom && $check->merchant_id && (int) $check->merchant_id !== (int) $merchantId) {
                return [
                    'status' => false,
                    'message' => 'Error:thepromocodeisnotforthisrestaurant',
                ];
            }
        } else if (isset($data["cash_back_name"]) || $cart->cash_back) {
            $check = CashBack::query()
                ->where('status', '=', 'active')
                ->where('usages_left', '>', 0)
                ->where('expired_at', '>=', Carbon::now()->format('Y-m-d H:i:s'))
                ->where('name', '=', $data["cash_back_name"] ?? $cart->cash_back)->first();

            if (!$check) return ["status" => false, "message" => "Promo Code Is Not Valid"];

            $totalUsageCount = MerchantOrder::where('cash_back_id', $check->id)
                ->whereNotIn(
                    'status',
                    [
                        MerchantOrderStatuses::CANCELLED->value,
                        MerchantOrderStatuses::DRAFT->value
                    ]
                )->count();

            $userUsageCount = MerchantOrder::where('cash_back_id', $check->id)
                ->whereNotIn(
                    'status',
                    [
                        MerchantOrderStatuses::CANCELLED->value,
                        MerchantOrderStatuses::DRAFT->value
                    ]
                )
                ->where('user_id', $cart->user_id)
                ->count();


            if ($check->usages_left <= $totalUsageCount || $userUsageCount >= $check->limit_per_user) {
                return [
                    'status' => false,
                    'message' => $check->usages_left < $totalUsageCount ? 'Error:' . __('admin::home.Numberofuseshasexpired') : 'Error:' . __('admin::home.Youhavereachedthemaximumcodeusagelimit')
                ];
            }
            if ($cart->subtotal < $check->min_order_value)   return ["status" => false, "message" => "Error:minordervalueis", "data" => $check->min_order_value];

            if ($check->is_custom && !CashBackMerchantsChoice::where(['cash_back_id' => $check->id, 'merchant_id' => $cart->merchant_id])->exists()) {
                return [
                    'status' => false,
                    'message' => 'Error:thecashbackisnotforthisrestaurant',
                ];
            }

            if ($cart->subtotal < $check->min_order_value) return ["status" => false, "message" => "Error:minordervalueis", "data" => $check->min_order_value];
            $cart->update([
                "cash_back" => $check->name,
                "cash_back_id" => $check->id,
            ]);
        }

        $generalSetting = GeneralSetting::first();
        if ($cart->subtotal < $generalSetting?->min_order_price) return ["status" => false, "message" => 'Error:' . __('admin::home.theorderislessthantheminimumprice'), "data" => $generalSetting->min_order_price];

        foreach ($cart->cartItems as $cartItem) {
            if ($cartItem->item && !is_null($cartItem->item->stock) && $cartItem->item->stock < $cartItem->qty) {
                $itemName = $cartItem->item->getTranslation('title', app()->getLocale());
                return ["status" => false, "message" => "Error:" . __('ecommerce::ecommerce.out_of_stock') . " ({$itemName})", "data" => null];
            }
        }

        $payload = $this->orderHandleService->handle(
            $cart,
            $branch,
            $user,
            $date,
            $time,
            $data,
            (float) $cart->total_after_vat
        );
        $payload["code"] = $this->generateUniqueCode();
        $payload["order_type"] = "fixed";

        try {
            DB::beginTransaction();
            if ($isOffer) {
                $lockedOffer = Offer::query()->lockForUpdate()->find($check->id);
                $valid = $lockedOffer
                    && $lockedOffer->status?->value === 'active'
                    && (int) $lockedOffer->usages_left > 0
                    && (!$lockedOffer->expired_at || $lockedOffer->expired_at->toDateString() >= today()->toDateString());
                $reservedOrders = $lockedOffer ? MerchantOrder::query()->where('offer_id', $lockedOffer->id)
                    ->whereNotIn('status', [MerchantOrderStatuses::CANCELLED->value, MerchantOrderStatuses::EXPIRED->value])
                    ->where(fn ($query) => $query->whereNull('expired_at')->orWhere('expired_at', '>', now())) : MerchantOrder::query()->whereRaw('1 = 0');
                $reservedCarts = $lockedOffer ? WebCart::query()->where('offer_id', $lockedOffer->id)->where('id', '<>', $cart->id)->whereHas('cartItems') : WebCart::query()->whereRaw('1 = 0');
                $totalReserved = (clone $reservedOrders)->count() + (clone $reservedCarts)->count();
                $userReserved = (clone $reservedOrders)->where('user_id', $user->id)->count() + (clone $reservedCarts)->where('user_id', $user->id)->count();
                if (!$valid || $totalReserved >= $lockedOffer->usages_left || $userReserved >= $lockedOffer->limit_per_user) {
                    DB::rollBack();
                    return ['status' => false, 'message' => !$valid || $totalReserved >= ($lockedOffer?->usages_left ?? 0)
                        ? 'Error:' . __('ecommerce::ecommerce.promo_code_expired')
                        : 'Error:' . __('ecommerce::ecommerce.promo_code_limit_reached')];
                }
            }
            $order = $this->merchantOrderRepository->store($payload);
            foreach ($cart->cartItems as $cartItem) {
                $orderItem = $order->orderItems()->create([
                    'item_name' => $cartItem->item?->getTranslations('title'),
                    'item_total' => $cartItem?->subtotal,
                    'price' => $cartItem->item_price,
                    'qty' => $cartItem->qty,
                    'merchant_id' => $order->merchant_id,
                    'user_id' => $order->user_id,
                    'merchant_branch_id' => $order->merchant_branch_id,
                    'item_id' => $cartItem->item_id,
                ]);

                if ($cartItem->item && !is_null($cartItem->item->stock)) {
                    $cartItem->item->decrement('stock', $cartItem->qty);
                }

                foreach ($cartItem->cartChoices as $choice) {
                    $orderItem->orderChoices()->create([
                        'qty' => $choice->qty,
                        'order_id' => $order->id,
                        'item_id' => $choice->item_id,
                        'addition_group_id' => $choice->addition_group_id,
                        'choice_id' => $choice->choice_id,
                        'price' => $choice->price,
                    ]);
                }
            }

            if (isset($data['address_id']) && $data['address_id'] === 'new') {
                $newAddress = UserAddress::create([
                    'user_id' => $user->id,
                    'title' => $data['new_address_title'],
                    'phone' => $data['new_address_phone'],
                    'city_id' => $data['new_address_city_id'],
                    'district_id' => $data['new_address_district_id'] ?? null,
                    'address' => $data['new_address_address'],
                ]);

                $order->update(['address_id' => $newAddress->id]);
            }

            DB::commit();
            return ["status" => true, "message" => "", "data" => $order];
        } catch (\Exception $exception) {
            Log::error($exception);
            DB::rollBack();
            return ["status" => false, "message" => "Error:On Store Order in Order Action", "data" => $exception->getMessage()];
        }
    }

    public function generateUniqueCode(): int
    {
        $maxCode = $this->merchantOrderRepository->builder()
            ->where('code', 'regexp', '^[0-9]+$')
            ->max('code');

        $code = $maxCode === null ? 10000 : ((int) $maxCode) + 1;

        while ($this->merchantOrderRepository->builder()->where('code', (string) $code)->exists()) {
            $code++;
        }

        return $code;
    }
}
