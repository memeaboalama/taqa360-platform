<?php

namespace App\Application\Ecommerce\Controllers;

use Illuminate\Support\Facades\DB;
use App\Domain\MarketPlace\Models\ProductReview;
use App\Http\Controllers\Controller;
use Domain\MarketPlace\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    public function store(Request $request, int $itemId): RedirectResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [
            'rating.*' => __('ecommerce::reviews.choose'),
            'comment.*' => __('ecommerce::reviews.limit'),
        ]);

        $userId = $request->user()->getKey();
        $review = DB::transaction(function () use ($itemId, $userId, $validated) {
            Item::query()->whereKey($itemId)->where('status', 'active')
                ->availableForStorefront(false)->lockForUpdate()->firstOrFail();
            $purchase = ProductReview::purchase($itemId, $userId);
            if (!$purchase) {
                return null;
            }

            $review = ProductReview::firstOrNew(['item_id' => $itemId, 'user_id' => $userId]);
            $review->fill([
                'merchant_order_item_id' => $purchase->id,
                'rating' => $validated['rating'],
                'comment' => trim($validated['comment'] ?? ''),
            ]);
            if (!$review->exists || $review->isDirty(['rating', 'comment'])) {
                $review->title = '';
                $review->status = 'pending';
                $review->save();
            }

            return $review;
        });

        if (!$review) {
            return back()->withErrors(['purchase' => __('ecommerce::ecommerce.product_review_purchase_required')]);
        }

        if ($review->wasChanged('status')) {
            $review->clearRatingCache();
        }

        return redirect()->to(route('product.show', $itemId).'#product-reviews');
    }
}
