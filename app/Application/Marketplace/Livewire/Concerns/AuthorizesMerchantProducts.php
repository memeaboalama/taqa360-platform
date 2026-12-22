<?php

namespace Application\Marketplace\Livewire\Concerns;

use Illuminate\Support\Facades\Blade;

trait AuthorizesMerchantProducts
{
    protected function productMerchantId(string $action, ?int $adminMerchantId = null): int
    {
        $id = auth('merchant')->id() ?? auth('merchant_employee')->user()?->merchant_id;
        if ($id) {
            abort_unless(Blade::check('MerchantHasRole', [$action.'_products']), 403);

            return (int) $id;
        }

        // The administration merchant profile shares these product components.
        abort_unless($adminMerchantId && Blade::check('AdminHasRole', ['show_merchants']), 403);

        return $adminMerchantId;
    }
}
