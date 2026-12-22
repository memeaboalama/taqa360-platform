@php
    $access = \App\Domain\MarketPlace\Models\ProductReview::formData($product->id);
    $mine = $access['existingReview'];
    $published = $product->reviews->where('status', 'approved')->sortByDesc('updated_at');
    $count = $published->count();
    $average = $published->avg('rating') ?? 0;
    $distribution = $published->countBy('rating');
    $inputRating = old('rating', $mine?->rating ?? 0);
    $chosen = is_numeric($inputRating) ? (int) $inputRating : 0;
    $comment = old('comment', $mine?->comment ?? '');
    $comment = is_string($comment) ? $comment : '';
@endphp
<link rel="stylesheet" href="{{ asset('assets/ecommerce/css/customer-reviews.css') }}?v=2">
<section class="cr-wrap" id="product-reviews" aria-labelledby="cr-heading">
    @guest
        <aside class="cr-login-note" style="--cr-button-text:{{ config('app.brand') === 'taqa360' ? '#fff' : '#192b3d' }}">
            <span class="cr-login-star" aria-hidden="true">★</span>
            <span>@lang('ecommerce::ecommerce.product_review_login_required')</span>
            <a href="{{ route('auth.login', ['redirect' => route('product.show', $product->id).'#review-form']) }}">@lang('ecommerce::ecommerce.login')</a>
        </aside>
    @endguest
    <div class="cr-card" @if(!$access['canReview']) style="grid-column:1/-1" @endif>
        <h2 id="cr-heading">@lang('ecommerce::reviews.heading')</h2>
        @if($mine?->status === 'pending')
            <p class="cr-saved" role="status">{{ __('ecommerce::reviews.saved_pending', ['rating' => $mine->rating]) }}</p>
        @endif
        @if(auth()->check() && !$access['canReview'])
            <div class="cr-login-note mb-3" id="review-form">
                <span class="cr-login-star" aria-hidden="true">☆</span>
                <span>@error('purchase'){{ $message }}@else @lang('ecommerce::ecommerce.product_review_purchase_required') @enderror</span>
            </div>
        @endif
        @if($count)
            <div class="cr-summary">
                <div class="cr-score">
                    <strong>{{ number_format($average, 1) }}</strong>
                    <span class="cr-stars" aria-hidden="true" style="--score:{{ $average * 20 }}%">★★★★★</span>
                    <span>{{ $count }} @lang('ecommerce::reviews.count')</span>
                </div>
                <div>
                    @for($n=5; $n>=1; $n--)
                        <div class="cr-bar">
                            <span>{{ $n }} <b aria-hidden="true">★</b></span>
                            <progress value="{{ $distribution[$n] ?? 0 }}" max="{{ $count }}" aria-label="{{ $n }} {{ __('ecommerce::reviews.out_of') }}"></progress>
                            <span>{{ $distribution[$n] ?? 0 }}</span>
                        </div>
                    @endfor
                </div>
            </div>
            @foreach($published as $entry)
                <article class="cr-entry">
                    <div class="cr-row">
                        <strong>{{ $entry->user?->name ?: __('ecommerce::ecommerce.anonymous') }}</strong>
                        <time dir="ltr">{{ ($entry->updated_at ?? $entry->created_at)?->format('d/m/Y') }}</time>
                    </div>
                    @if($entry->merchant_order_item_id)
                        <small class="cr-verified">✓ @lang('ecommerce::reviews.verified')</small>
                    @endif
                    <div><span class="cr-stars" role="img" aria-label="{{ $entry->rating }} {{ __('ecommerce::reviews.out_of') }}" style="--score:{{ $entry->rating * 20 }}%">★★★★★</span></div>
                    @if($entry->title)<strong>{{ $entry->title }}</strong>@endif
                    @if(filled($entry->comment))<p dir="auto">{{ $entry->comment }}</p>@endif
                </article>
            @endforeach
        @elseif($mine?->status !== 'pending')
            <p>@lang('ecommerce::ecommerce.no_reviews_yet')</p>
        @endif
    </div>
    @if($access['canReview'])
    <div class="cr-card" id="review-form">
        @error('purchase')<p role="alert">{{ $message }}</p>@enderror
            <div class="cr-intro">
                <img width="56" height="56" loading="lazy" src="{{ $product->image_path }}" alt="">
                <div>
                    <h2>{{ __('ecommerce::reviews.'.($mine ? 'edit' : 'rate')) }}</h2>
                    <div>{{ $product->title }}</div>
                    <small class="cr-verified">✓ @lang('ecommerce::reviews.verified')</small>
                </div>
            </div>
            @if($mine && $mine->status !== 'pending')
                <p role="status">{{ __('ecommerce::reviews.'.($mine->status === 'rejected' ? 'rejected' : 'moderation')) }}</p>
            @endif
            <form method="post" action="{{ route('products.reviews.store', $product->id) }}">
                @csrf
                <fieldset class="cr-choice">
                    <legend>@lang('ecommerce::reviews.question')</legend>
                    <div class="cr-options">
                        @for($n=1; $n<=5; $n++)
                            <label>
                                <input type="radio" name="rating" required value="{{ $n }}" @checked($chosen === $n)
                                    aria-label="{{ $n }} {{ __('ecommerce::reviews.out_of') }} — {{ __('ecommerce::reviews.star'.$n) }}">
                                <span aria-hidden="true">★</span>
                                <b>{{ __('ecommerce::reviews.star'.$n) }}</b>
                            </label>
                        @endfor
                    </div>
                </fieldset>
                @error('rating')<p role="alert">{{ $message }}</p>@enderror
                <div class="cr-row">
                    <label for="cr-comment">@lang('ecommerce::reviews.comment')</label>
                    <small>@lang('ecommerce::reviews.optional')</small>
                </div>
                <textarea id="cr-comment" name="comment" rows="3" maxlength="500" placeholder="{{ __('ecommerce::reviews.placeholder') }}"
                    oninput="this.nextElementSibling.textContent=this.value.length+' / 500'">{{ $comment }}</textarea>
                <output for="cr-comment" dir="ltr">{{ mb_strlen($comment) }} / 500</output>
                @error('comment')<p role="alert">{{ $message }}</p>@enderror
                <button type="submit">{{ $mine ? __('ecommerce::reviews.save') : __('ecommerce::ecommerce.submit_review') }}</button>
            </form>
    </div>
    @endif
</section>
