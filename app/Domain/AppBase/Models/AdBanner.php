<?php

namespace App\Domain\AppBase\Models;

use App\Domain\User\Models\User;
use App\Support\Enum\BannerStatusEnum;
use App\Support\Enum\ClickActionTypeEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Spatie\Translatable\HasTranslations;

class AdBanner extends Model
{
    use HasFactory, HasTranslations, SoftDeletes;

    protected $table = 'ad_banners';

    protected $fillable = [
        'placement_id',
        'name',
        'title',
        'subtitle',
        'content',
        'click_action',
        'start_date',
        'end_date',
        'status',
        'priority',
        'views_count',
        'clicks_count',
        'meta',
        'created_by',
    ];

    public array $translatable = [
        'title',
        'subtitle',
    ];

    protected $casts = [
        'title' => 'array',
        'subtitle' => 'array',
        'content' => 'array',
        'click_action' => 'array',
        'status' => BannerStatusEnum::class,
        'meta' => 'array',
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'priority' => 'integer',
        'views_count' => 'integer',
        'clicks_count' => 'integer',
    ];

    protected $appends = [
        'desktop_image_url',
        'tablet_image_url',
        'mobile_image_url',
        'localized_title',
        'localized_subtitle',
        'click_url'
    ];

    public function placement(): BelongsTo
    {
        return $this->belongsTo(AdPlacement::class, 'placement_id');
    }

    public static function forgetStorefrontCacheForPlacement(int $placementId): void
    {
        $placementKey = AdPlacement::whereKey($placementId)->value('key');
        $locales = array_unique(['en', 'ar', app()->getLocale()]);

        foreach ($locales as $locale) {
            Cache::forget("home_page_data_storefront_v7_{$locale}");
            Cache::forget("home_page_data_{$locale}");
            Cache::forget("ecommerce_home_product_sections_storefront_v2_{$locale}");

            if ($placementKey) {
                Cache::forget("ecommerce_banners_{$placementKey}_{$locale}");
            }
        }

        $pageId = AdPlacement::whereKey($placementId)->value('page_id');
        if ($pageId !== null) {
            Cache::forget("ecommerce_sections_{$pageId}");
        }
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getProductAttribute()
    {
        if (($this->click_action['type'] ?? null) === 'product') {
            $productId = $this->click_action['id'] ?? null;
            if ($productId) {
                return \Domain\MarketPlace\Models\Item::find($productId);
            }
        }
        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('status', BannerStatusEnum::ACTIVE);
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

    public function scopePrioritized($query)
    {
        return $query->orderBy('priority', 'asc')->orderBy('id', 'asc');
    }

    public function getImageUrl(string $device = 'desktop'): ?string
    {
        return $this->imageUrlForDevice($device);
    }

    public function getAltText(?string $locale = null): ?string
    {
        $locale = $locale ?? app()->getLocale();

        return $this->content['alt_text'][$locale] ?? null;
    }

    public function getClickActionTypeAttribute(): ?ClickActionTypeEnum
    {
        $type = $this->click_action['type'] ?? null;

        if (!$type) {
            return null;
        }

        return ClickActionTypeEnum::from($type);
    }

    public function getClickUrlAttribute(): ?string
    {
        $type = $this->click_action['type'] ?? null;
        $id = $this->click_action['id'] ?? null;

        return match ($type) {
            'url' => $this->click_action['url'] ?? null,
            'product' => $id ? url(app()->getLocale() . "/product/{$id}") : null,
            'merchant' => $id ? url(app()->getLocale() . "/ecommerce/merchant/{$id}") : null,
            'category' => $id ? $this->categoryClickUrl((int) $id) : null,
            default => null,
        };
    }

    private function categoryClickUrl(int $id): string
    {
        $savedUrl = $this->click_action['url'] ?? null;
        $query = is_string($savedUrl) ? parse_url($savedUrl, PHP_URL_QUERY) : null;
        $baseUrl = url(app()->getLocale() . '/categories');

        return is_string($query) && $query !== ''
            ? "{$baseUrl}?{$query}"
            : url(app()->getLocale() . "/categories/{$id}");
    }

    public function getCtrAttribute(): float
    {
        if ($this->views_count === 0) {
            return 0.0;
        }

        return round(($this->clicks_count / $this->views_count) * 100, 2);
    }

    public function incrementViews(): bool
    {
        return $this->increment('views_count');
    }

    public function incrementClicks(): bool
    {
        return $this->increment('clicks_count');
    }

    public function isDisplayable(): bool
    {
        if ($this->status !== BannerStatusEnum::ACTIVE) {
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

    public function getDesktopImageUrlAttribute(): ?string
    {
        return $this->imageUrlForDevice('desktop');
    }

    public function getTabletImageUrlAttribute(): ?string
    {
        return $this->imageUrlForDevice('tablet');
    }

    public function getMobileImageUrlAttribute(): ?string
    {
        return $this->imageUrlForDevice('mobile');
    }

    private function imageUrlForDevice(string $device): ?string
    {
        $path = $this->content['images'][$device]
            ?? $this->content['images']['desktop']
            ?? $this->content['image']
            ?? $this->content['image_desktop']
            ?? $this->image_desktop
            ?? $this->image
            ?? null;

        if (!$path) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $urlPath = parse_url($path, PHP_URL_PATH);
            $sourceHost = parse_url($path, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $storagePrefix = '/storage/';

            if (
                is_string($urlPath)
                && str_starts_with($urlPath, $storagePrefix)
                && is_string($sourceHost)
                && is_string($appHost)
                && strcasecmp($sourceHost, $appHost) === 0
            ) {
                $storedPath = substr($urlPath, strlen($storagePrefix));

                if ($storedPath !== '') {
                    return Storage::disk('fileDisk')->url($storedPath);
                }
            }

            return $path;
        }

        if (file_exists(public_path($path))) {
            return asset($path);
        }

        $cleanPath = preg_replace('#^/?storage/#', '', $path);

        if (Storage::disk('fileDisk')->exists($cleanPath)) {
            return Storage::disk('fileDisk')->url($cleanPath);
        }

        if (Storage::disk('fileDisk')->exists($path)) {
            return Storage::disk('fileDisk')->url($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        return null;
    }

    public function getLocalizedTitleAttribute(): string
    {
        $locale = app()->getLocale();
        return $this->getTranslation('title', $locale)
            ?? $this->title[$locale]
            ?? $this->title['en']
            ?? $this->title['ar']
            ?? '';
    }

    public function getLocalizedSubtitleAttribute(): string
    {
        $locale = app()->getLocale();
        return $this->getTranslation('subtitle', $locale)
            ?? $this->subtitle[$locale]
            ?? $this->subtitle['en']
            ?? $this->subtitle['ar']
            ?? '';
    }

    public function isScheduled(): bool
    {
        return $this->status === BannerStatusEnum::SCHEDULED || ($this->start_date && $this->start_date->isFuture());
    }

    public function isExpired(): bool
    {
        return $this->status === BannerStatusEnum::EXPIRED || ($this->end_date && $this->end_date->isPast());
    }
}
