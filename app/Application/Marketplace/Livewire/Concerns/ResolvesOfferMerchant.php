<?php

namespace Application\Marketplace\Livewire\Concerns;

trait ResolvesOfferMerchant
{
    protected function offerMerchantId(): int
    {
        $id = auth('merchant')->id() ?? auth('merchant_employee')->user()?->merchant_id;
        abort_unless($id, 403);

        return (int) $id;
    }
}
