<?php

namespace App\Domain\MarketPlace\Models;

use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Application\Marketplace\Enums\MerchantOrderMarks;
use App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses;
use App\Domain\AppBase\Models\CashBack;
use App\Domain\MarketPlace\Services\GatewayFees;
use App\Domain\MarketPlace\Services\MerchantCommission;
use App\Domain\AppBase\Models\Promocode;
use App\Domain\AppBase\Models\Offer;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserAddress;
use App\Support\Traits\Models\BelongsToMerchant;
use App\Support\Traits\Models\HasNewFactory;
use App\Support\Traits\Models\HasStatus;
use App\Support\Traits\Models\MerchantRelation;
use App\Support\Traits\Models\Payment\HasPayment;
use App\Domain\AppBase\Models\RefundPayment;
use Domain\AppBase\Models\Payment;
use Domain\Driver\Models\Driver;
use Domain\MarketPlace\Models\ElmOrder;
use Domain\MarketPlace\Models\Merchant;
use Domain\MarketPlace\Models\MerchantBranch;
use Domain\MarketPlace\Models\MerchantEmployee;
use Domain\MarketPlace\Models\MerchantOrderService;
use App\Domain\MarketPlace\Models\CollectionSetting;
use App\Domain\MarketPlace\Models\OrderSettlement;
use App\Domain\MarketPlace\Models\PaymentCorrectionRequest;
use App\Domain\MarketPlace\Services\OrderPaymentLedger;
use Domain\MarketPlace\Models\TempOrder;
use App\Domain\AppBase\Models\TypeService;
use Faker\Generator;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use tiagomichaelsousa\LaravelFilters\Traits\Filterable;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class MerchantOrder extends Model
{
    public const COD_COLLECTION_CONFIRMATION_MESSAGE = 'Collection confirmed by admin.';

    use HasNewFactory, BelongsToMerchant, MerchantRelation, HasStatus;
    use HasEvents, HasPayment;

    protected $fillable = [
        'subtotal',
        'vat',
        'total_after_vat',
        'total_addon',
        'total_service',
        'discount',
        'total_after_discount',
        'channel',
        'payment_type',
        "from_wallet",
        "from_merchant_balance",
        'payment_method',
        'client_name',
        'client_phone',
        'client_lat',
        'client_long',
        'merchant_name',
        'status',
        'dialcode',
        'schedulable',
        'date',
        'from',
        'to',
        'order_type',
        'merchant_id',
        'user_id',
        'address_id',
        'addressInOrder',
        'merchant_branch_id',
        'code',
        'employee_id',
        'driver_id',
        'has_assign_driver',
        'assign_driver_id',
        'elm_order_id',
        'gift',
        'gift_confidential',
        'ask_receipt',
        'promocode',
        'promocode_id',
        'offer_id',
        'cash_back',
        'cash_back_id',
        'service_type_id',
        'delivery_fee',
        'delivery_fee_discount',
        'delivery_distance',
        'commission_amount',
        'commission_rate',
        'package_id',
        'note',
        'rate',
        'driver_rate',
        'commission_from_driver',
        'sales_agent_commission',
        'admin_note',
        'mark',
        'expired_at',
        'collection_config',
    ];

    protected $casts = [
        'status' => MerchantOrderStatuses::class,
        'mark' => MerchantOrderMarks::class,
        'collection_config' => 'array',
        // 'addressInOrder' => 'json',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $order): void {
            if ($order->collection_config === null) {
                $order->collection_config = CollectionSetting::current()?->snapshot();
            }
        });
    }

    public function settlement(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderSettlement::class, 'order_id')->latestOfMany();
    }

    public function payoutItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MerchantPayoutItem::class, 'order_id');
    }

    public function pendingReturn(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DriverCollectionFailureReport::class, 'order_id')
            ->whereIn('status', DriverCollectionFailureReport::RETURN_BLOCKING_STATUSES);
    }

    public function collectionFailureReports(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DriverCollectionFailureReport::class, 'order_id')->latest('id');
    }


    public function type_service(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TypeService::class);
    }
    public function type_service_name(): string
    {
        $typeService = TypeService::where('id', $this->service_type_id)->first();
        $typeName = $typeService?->name;

        if ($typeName === 'default') {
            return 'with_delivery';
        }

        if ($typeName) {
            return $typeName;
        }

        return match ((string) $this->service_type_id) {
            '1', 'with_delivery' => 'with_delivery',
            '2', 'without_delivery' => 'without_delivery',
            default => '',
        };
    }
    public function services(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MerchantOrderService::class, 'order_id');
    }
    public function promocode(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Promocode::class, 'promocode_id', 'id');
    }

    public function offer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Offer::class, 'offer_id');
    }

    public function discountSourceLabel(): string
    {
        if ($this->offer_id) {
            return __('ecommerce::ecommerce.platform_offer_source', ['code' => $this->promocode ?: $this->offer?->customerCode()]);
        }

        if ($this->promocode_id) {
            $promo = $this->promocode()->first();
            $code = $this->promocode ?: $promo?->code;
            return ($promo?->source ?? 'Coupon') === 'Offer'
                ? __('ecommerce::ecommerce.platform_offer_source', ['code' => $code])
                : __('ecommerce::ecommerce.store_coupon_source', ['code' => $code]);
        }

        return (float) $this->discount > 0 ? __('ecommerce::ecommerce.manual_discount_source') : '—';
    }

    public function orderItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MerchantOrderItem::class, 'order_id');
    }

    public function displayStatus(): ?MerchantOrderStatuses
    {
        return MerchantOrderStatuses::tryFrom((string) ($this->attributes['status'] ?? ''));
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->displayStatus()?->trans() ?? __('marketplace::home.unknown_order_status');
    }

    public function displayOrderDate(string $format): string
    {
        $raw = $this->attributes['created_at'] ?? null;
        if (blank($raw) || str_starts_with((string) $raw, '0000-00-00')) {
            return '—';
        }

        try {
            return $this->asDateTime($raw)->format($format);
        } catch (\InvalidArgumentException $exception) {
            return '—';
        }
    }

    public function getOperationalStatusLabelAttribute(): string
    {
        if ($this->displayStatus() === MerchantOrderStatuses::UPCOMING && (string) $this->service_type_id !== '2') {
            return $this->driver_id
                ? __('marketplace::home.assigned_driver_awaiting_acceptance')
                : __('marketplace::home.awaiting_driver');
        }

        return $this->status_label;
    }

    public function getStatusColorAttribute()
    {
        return $this->displayStatus()?->color() ?? 'bg-secondary';
    }

    public function orderDiscounts(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MerchantOrderItem::class, 'order_id', 'id');
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id', 'id');
    }



    public function assign_driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'assign_driver_id', 'id');
    }


    public function merchant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_id');
    }

    public function employee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MerchantEmployee::class, 'employee_id', 'id');
    }

    public function address(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(UserAddress::class, 'address_id');
    }

    public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MerchantBranch::class, 'merchant_branch_id', 'id');
    }

    public function scopeForMerchantEmployee(Builder $query, MerchantEmployee $employee): Builder
    {
        return $query
            ->where('merchant_id', $employee->merchant_id)
            ->whereHas('branch', function (Builder $branchQuery) use ($employee): void {
                $branchQuery->where('manager_id', $employee->id)
                    ->orWhereHas('employees', fn (Builder $employeeQuery) => $employeeQuery->whereKey($employee->id));
            });
    }

    public function orderChoices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MerchantChoice::class, 'order_id', 'id');
    }

    public function temp_orders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TempOrder::class, 'order_id', 'id');
    }
    public function refundPayment(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RefundPayment::class, 'order_id', 'id');
    }

    public function orders_history(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MerchantOrderHistory::class, 'order_id', 'id');
    }

    public function isAcceptedByDriver(int $driverId): bool
    {
        $relevantActions = [
            MerchantOrderHistoryStatuses::DRIVER_ACCEPT->value,
            MerchantOrderHistoryStatuses::DRIVER_ASSIGNED_MANUALLY->value,
        ];

        $latestAction = $this->relationLoaded('orders_history')
            ? $this->orders_history
                ->whereIn('action', $relevantActions)
                ->sortByDesc('id')
                ->first()
            : $this->orders_history()
                ->whereIn('action', $relevantActions)
                ->orderByDesc('id')
                ->first();

        return $latestAction?->action === MerchantOrderHistoryStatuses::DRIVER_ACCEPT->value
            && (int) $latestAction->changeable_id === $driverId
            && $latestAction->changeable_type === 'Driver';
    }

    public function elmOrder(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ElmOrder::class, 'elm_order_id', 'id');
    }

    protected function subtotal(): Attribute
    {
        return new Attribute(
            get: fn() => $this->orderItems->reduce(function ($value, $item) {
                return $value + $item->subtotal;
            }, 0)
        );
    }
    public static function isCashOnDeliveryMethod(?string $paymentMethod): bool
    {
        $normalizedMethod = strtolower(trim((string) ($paymentMethod ?? '')));
        return in_array($normalizedMethod, ['cod', 'cash', 'cash_on_delivery', 'cashondelivery'], true);
    }

    public static function resolvePaymentStatus(?Payment $payment, ?string $fallback = 'unpaid', ?string $paymentMethod = null): ?string
    {
        $isCashOnDelivery = self::isCashOnDeliveryMethod($paymentMethod);
        $status = is_string($payment?->status ?? null)
            ? strtolower(trim($payment->status))
            : null;

        if ($isCashOnDelivery) {
            if (($status === 'paid' || $status === 'success')
                && $payment?->source_message === self::COD_COLLECTION_CONFIRMATION_MESSAGE) {
                return 'paid';
            }
            if ($status === 'failed') {
                return 'failed';
            }
            return 'pending';
        }

        if (!$payment) {
            return $fallback;
        }

        if ($status !== null && $status !== '') {
            return $status === 'success' ? 'paid' : $status;
        }

        return $fallback ?? 'unpaid';
    }

    public static function resolvePaymentLabel(?string $paymentStatus, ?string $paymentMethod): string
    {
        return match ($paymentStatus) {
            'paid' => __('ecommerce::ecommerce.paid'),
            'pending' => self::isCashOnDeliveryMethod($paymentMethod)
                ? __('ecommerce::ecommerce.cod_payment_selected')
                : __('ecommerce::ecommerce.payment_pending'),
            'unpaid' => __('ecommerce::ecommerce.unpaid'),
            'partially_paid' => __('ecommerce::ecommerce.payment_status_values.partially_paid'),
            'failed' => __('ecommerce::ecommerce.payment_failed'),
            default => $paymentStatus ?: __('ecommerce::ecommerce.unpaid'),
        };
    }

    protected function paymentStatus(): Attribute
    {
        $pay = Payment::Where('payable_id', $this->id)
            ->Where('payable_type', 'App\\Domain\\MarketPlace\\Models\\MerchantOrder')
            ->latest()->first();

        return new Attribute(
            get: function () use ($pay) {
                $status = self::resolvePaymentStatus($pay, 'unpaid', $this->payment_method);
                $hasApprovedCorrection = PaymentCorrectionRequest::query()
                    ->where('order_id', $this->id)
                    ->where('movement_type', 'collection')
                    ->where('status', 'approved')
                    ->exists();

                return $hasApprovedCorrection
                    ? app(OrderPaymentLedger::class)->forOrder($this)['payment_status']
                    : $status;
            }
        );
    }

    protected function paymentLabel(): Attribute
    {
        return new Attribute(
            get: function () {
                $status = $this->payment_status;
                if ($this->displayStatus() === MerchantOrderStatuses::CANCELLED
                    && in_array($status, ['pending', 'unpaid'], true)) {
                    return __('ecommerce::ecommerce.checkout_confirmation_state_cancelled');
                }

                return self::resolvePaymentLabel($status, $this->payment_method);
            }
        );
    }

    protected function paymentColor(): Attribute
    {
        return new Attribute(
            get: fn() => match($status = $this->payment_status) {
                'paid' => 'bg-success',
                'unpaid', 'pending' => $this->displayStatus() === MerchantOrderStatuses::CANCELLED
                    ? 'bg-secondary' : ($status === 'pending' ? 'bg-warning' : 'bg-danger'),
                'failed' => 'bg-danger',
                default => 'bg-secondary',
            }
        );
    }
    protected function     GetOrdersHistoryLastStatusChangeByAttribute() //: Attribute
    {
        $last_status_by = $this->orders_history()->latest()->first();
        $status = $last_status_by->action ?? '';
        return $status;
        // return new Attribute(
        // get: fn() =>$status
        // );
    }

    protected function tax(): Attribute
    {
        return new Attribute(
            get: fn() => $this->merchant?->country?->vat ?
                $this->subtotal * ($this->merchant?->country?->vat / 100) : 0
        );
    }

    protected function total(): Attribute
    {
        return new Attribute(
            get: fn() => $this->subtotal + $this->tax
        );
    }

    protected function commission(): Attribute
    {
        return new Attribute(
            get: fn() => round(($this->commission_rate * $this->total_after_vat) / 100, 2)
        );
    }

    protected function GetRefPromocodeAttribute(): ?Promocode
    {
        // $promo = null;
        if ($this->promocode_id) {
            return Promocode::with(['merchants'])->select(['*'])->where(['id' => $this->promocode_id])->first();
            //  $promo= Promocode::with(['merchants'])->select(['*'])->where(['id' => $this->promocode_id])->first();
            // $discount = $this->promocode?->hasMerchant() ? $this->discount : 0;

        }
        // return new Attribute(
        //     get: fn() => $promo
        // );
        return null;
    }
    protected function GetRefPaymentAttribute(): ?Payment
    {
        // $promo = null;
        // if($this->promocode_id)
        // {
        //  return Payment::Where('payable_id', $this->id)
        //  ->Where('payable_type', 'App\\Domain\\MarketPlace\\Models\\MerchantOrder')
        //  // ->orderByDesc('updatedAt')->first();
        // //  ->latest('updated_at')->first();
        //  ->latest('status')->first();
        return $this->payment()
            ->Where('payable_id', $this->id)
            ->Where('payable_type', 'App\\Domain\\MarketPlace\\Models\\MerchantOrder')
            ->latest()
            ->first();
        //  return $this->payment()->firstWhere('status', 'paid');
        //  $promo= Promocode::with(['merchants'])->select(['*'])->where(['id' => $this->promocode_id])->first();
        // $discount = $this->promocode?->hasMerchant() ? $this->discount : 0;

        // }
        // return new Attribute(
        //     get: fn() => $promo
        // );
        // return $this->payment()->firstWhere('status', 'paid');
    }

    protected function merchantFundedDiscount(): Attribute
    {
        return Attribute::get(function (): float {
            $promo = $this->promocode_id ? Promocode::query()->find($this->promocode_id) : null;

            return $promo && ($promo->source ?? 'Coupon') === 'Coupon'
                && $promo->merchant_id && (int) $promo->merchant_id === (int) $this->merchant_id
                ? (float) $this->discount : 0.0;
        });
    }

    protected function commissionFromSub(): Attribute
    {
        return Attribute::get(fn () => MerchantCommission::amount(
            $this->reportSubtotal, $this->merchantFundedDiscount, (float) $this->commission_rate
        ));
    }

    protected function driverCommission(): Attribute
    {
        return new Attribute(
            get: fn() => round(($this->delivery_fee * $this->commission_from_driver) / 100, 2)
        );
    }
    // protected function salesAgentCommission(): Attribute
    // {
    //     return new Attribute(
    //         get: fn() => $this->sales_agent_commission
    //     );
    // }
    // public function setSalesAgentCommissionAttribute()
    // {
    //     if($this->promocode_id && $this->promocode->sales_agent_id){
    //         $salesAgent = $this->promocode->sales_agent;
    //         $this->sales_agent_commission = round(($salesAgent->taken_commission * $this->total_after_vat) / 100, 2);
    //         $this->save();
    //     }
    // }
    protected function dueToMerchant(): Attribute
    {
        return new Attribute(
            get: fn() => round($this->total_after_vat - $this->commission, 2)
        );
    }

    protected function refundpaymentSum(): Attribute
    {

        $refundpaymentWithStore = 0;
        if ($this->refundpayment) {
            $refundpaymentWithStore = RefundPayment::where('order_id', $this->id)
                ->where(function ($query) {
                    $query->where('status', 'executed')
                        ->orWhereNull('status');
                })
                ->sum('amount');
        }
        return new Attribute(
            get: fn() => number_format($refundpaymentWithStore, 2)
        );
    }
    protected function merchantReportDue(): Attribute
    {
        return Attribute::get(function (): ?float {
            if ($this->displayStatus() === null) {
                return null;
            }
            if (in_array($this->displayStatus(), [MerchantOrderStatuses::CANCELLED, MerchantOrderStatuses::EXPIRED], true)) {
                return 0.0;
            }

            $ledger = app(OrderPaymentLedger::class)->forOrder($this);
            if ($ledger['remaining'] > 0 || $ledger['collected'] <= $ledger['refunded']) {
                return 0.0;
            }

            return $this->dueToMerchantFromSub;
        })->shouldCache();
    }

    public static function reportAmount(?float $amount): string
    {
        return $amount === null ? __('marketplace::home.merchant_due_undefined') : number_format($amount, 2);
    }

    public static function reportTotal($orders, string $field): string
    {
        $total = 0;
        foreach ($orders as $order) {
            if ($order->{$field} === null) {
                return self::reportAmount(null);
            }
            $total += $order->{$field};
        }

        return self::reportAmount($total);
    }

    protected function reportSubtotal(): Attribute
    {
        return Attribute::get(fn () => (float) ($this->attributes['subtotal'] ?? $this->subtotal));
    }

    protected function merchantGross(): Attribute
    {
        return Attribute::get(fn () => round($this->reportSubtotal + (float) $this->vat, 2));
    }

    protected function dueToMerchantFromSub(): Attribute
    {
        return Attribute::get(fn () => $this->reportPaymentCommission === null ? null : round(
            $this->merchantGross - $this->merchantFundedDiscount - $this->commissionFromSub
            - $this->reportPaymentCommission - $this->reportStoreRefund, 2
        ));
    }

    protected function reportStoreRefund(): Attribute
    {
        return Attribute::get(fn (): float => (float) RefundPayment::where('order_id', $this->id)
            ->where('calculated_on', 'store')
            ->where(function ($query) {
                $query->where('status', 'executed')->orWhereNull('status');
            })
            ->sum('amount'))->shouldCache();
    }

    protected function reportPaymentCommission(): Attribute
    {
        return Attribute::get(fn () => GatewayFees::forOrder($this))->shouldCache();
    }

    protected function PaymentCommission(): Attribute
    {
        return Attribute::get(fn () => $this->reportPaymentCommission === null
            ? __('marketplace::home.merchant_due_undefined') : number_format($this->reportPaymentCommission, 2));
    }

    public function paymentCommissionFromSub(): ?float
    {
        return $this->reportPaymentCommission;
    }

    protected function dueToDriver(): Attribute
    {
        return new Attribute(
            get: fn() => round($this->delivery_fee - $this->driverCommission, 2)
        );
    }

    protected function deliveryVat(): Attribute
    {
        return new Attribute(
            get: fn() => round($this->delivery_fee - ($this->delivery_fee / 1.15), 2)
        );
    }

    protected function deliveryExcludeVat(): Attribute
    {
        return new Attribute(
            get: fn() => round($this->delivery_fee - $this->deliveryVat, 2)
        );
    }

    protected function customerBranchDistance(): Attribute
    {
        $lat = $this?->address?->latitude ?? $this->client_lat;
        $lng = $this?->address?->longitude ?? $this->client_long;
        $regex = '/^[-]?((([0-8]?[0-9])(\.(\d{1,20}))?)|(90(\.0+)?))$/';
        if (!preg_match($regex, $lat) || !preg_match($regex, $lng)) {
            return new Attribute(
                get: fn() => 0 . " km"
            );
        }
        $distance = $this->branch?->getDistanceTo([$lat, $lng])->first()?->distance;
        return new Attribute(
            get: fn() => ($distance) ? round($distance / 1000000, 2) . " km" : 0 . " km"
        );
    }

    protected function driverBranchDistance(): Attribute
    {
        if (!$this->driver_id) {
            return new Attribute(
                get: fn() => 0 . " km"
            );
        }
        $lat = $this->driver?->location?->latitude;
        $lng = $this->driver?->location?->longitude;
        $regex = '/^[-]?((([0-8]?[0-9])(\.(\d{1,20}))?)|(90(\.0+)?))$/';
        if (!preg_match($regex, $lat) || !preg_match($regex, $lng)) {
            return new Attribute(
                get: fn() => 0 . " km"
            );
        }
        $distance = $this->branch?->getDistanceTo([$lat, $lng])->first()?->distance;
        return new Attribute(
            get: fn() => ($distance) ? round($distance / 1000000, 2) . " km" : 0 . " km"
        );
    }
}
