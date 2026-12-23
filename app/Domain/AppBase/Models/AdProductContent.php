<?php

namespace App\Domain\AppBase\Models;

use App\Domain\User\Models\User;
use App\Support\Enum\ProductContentStatusEnum;
use Domain\MarketPlace\Models\Item;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class AdProductContent extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'ad_product_contents';

    protected $fillable = [
        'placement_id',
        'product_id',
        'group_key',
        'start_date',
        'end_date',
        'status',
        'priority',
        'created_by',
    ];

    protected $casts = [
        'status' => ProductContentStatusEnum::class,
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'priority' => 'integer',
    ];

    protected static function booted(): void
    {
        $forgetStorefrontCaches = static function (AdProductContent $content): void {
            $placementIds = array_filter([
                $content->getOriginal('placement_id'),
                $content->placement_id,
            ]);

            foreach (array_unique($placementIds) as $placementId) {
                self::forgetStorefrontCachesForPlacement((int) $placementId);
            }
        };

        static::saved($forgetStorefrontCaches);
        static::deleted($forgetStorefrontCaches);
        static::restored($forgetStorefrontCaches);
    }

    public static function forgetStorefrontCachesForPlacement(int $placementId): void
    {
        foreach (array_unique(['ar', 'en', app()->getLocale()]) as $locale) {
            Cache::forget("home_page_data_{$locale}");
            Cache::forget("home_page_data_storefront_v7_{$locale}");
            Cache::forget("ecommerce_home_product_sections_storefront_v2_{$locale}");
        }

        $pageId = AdPlacement::query()->whereKey($placementId)->value('page_id');
        if ($pageId !== null) {
            Cache::forget("ecommerce_sections_{$pageId}");
        }
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(AdPlacement::class, 'placement_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'product_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ProductContentStatusEnum::ACTIVE);
    }

    public function scopeWithinSchedule($query)
    {
        $now = now();

        return $query->where(function ($q) use ($now) {
            $q->where(function ($subQ) use ($now) {
                $subQ->whereNotNull('start_date')
                    ->where('start_date', '<=', $now);
            })->orWhereNull('start_date');
        })->where(function ($q) use ($now) {
            $q->where(function ($subQ) use ($now) {
                $subQ->whereNotNull('end_date')
                    ->where('end_date', '>=', $now->copy()->startOfDay());
            })->orWhereNull('end_date');
        });
    }

    public function scopeForPlacement($query, int $placementId)
    {
        return $query->where('placement_id', $placementId);
    }

    public function scopeForGroup($query, ?string $groupKey)
    {
        if ($groupKey === null) {
            return $query->whereNull('group_key');
        }

        return $query->where('group_key', $groupKey);
    }

    public function scopePrioritized($query)
    {
        return $query->orderBy('priority', 'asc')->orderBy('id', 'asc');
    }


    public function isDisplayable(): bool
    {
        if ($this->status !== ProductContentStatusEnum::ACTIVE) {
            return false;
        }

        $now = now();

        if ($this->start_date && $this->start_date->isFuture()) {
            return false;
        }

        if ($this->end_date && $this->end_date->isPast()) {
            return false;
        }

        return true;
    }

    public function isScheduled(): bool
    {
        return $this->status === ProductContentStatusEnum::SCHEDULED || ($this->start_date && $this->start_date->isFuture());
    }

    public function isExpired(): bool
    {
        return $this->status === ProductContentStatusEnum::EXPIRED || ($this->end_date && $this->end_date->isPast());
    }
}
