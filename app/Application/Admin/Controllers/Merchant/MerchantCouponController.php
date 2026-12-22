<?php

namespace App\Application\Admin\Controllers\Merchant;

use App\Http\Controllers\Controller;

class MerchantCouponController extends Controller
{
    public function index()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['show_merchant coupons']), 403);
        return view('admin::pages.promocodes.merchants.index');
    }

    public function selectmerchants(int $id): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        return view('admin::pages.promocodes.selectmerchants', get_defined_vars());
    }
}
