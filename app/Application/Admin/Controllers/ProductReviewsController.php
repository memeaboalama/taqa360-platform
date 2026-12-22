<?php

namespace App\Application\Admin\Controllers;

use App\Domain\MarketPlace\Models\ProductReview;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ProductReviewsController extends Controller
{
    public function index(): View
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['show_product reviews', 'review_product reviews']), 403);
        return view('admin::pages.product-reviews.index', [
            'reviews' => ProductReview::query()
                ->with(['item', 'user'])
                ->orderByRaw("status = 'pending' DESC")
                ->latest()
                ->paginate(30),
        ]);
    }

    public function approve(ProductReview $review): RedirectResponse
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['review_product reviews']), 403);
        $this->moderate($review, 'approved');

        return back()->with('success', __('admin::lang.Product Review Approved'));
    }

    public function reject(ProductReview $review): RedirectResponse
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['review_product reviews']), 403);
        $this->moderate($review, 'rejected');

        return back()->with('success', __('admin::lang.Product Review Rejected'));
    }

    private function moderate(ProductReview $review, string $status): void
    {
        DB::transaction(function () use ($review, $status) {
            $current = ProductReview::lockForUpdate()->findOrFail($review->id);
            abort_unless(request('version') === $current->moderationToken(), 409);
            $current->update(['status' => $status]);
        });
        $review->clearRatingCache();
    }
}
