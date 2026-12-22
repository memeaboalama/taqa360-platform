<?php

namespace Application\Admin\Controllers;

use App\Http\Controllers\Controller;

class CashBackController extends Controller
{
    public function index()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['show_cashbacks']), 403);
        return view('admin::pages.cashbacks.index');
    }

    public function selectmerchants(int $id): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        return view('admin::pages.cashbacks.selectmerchants', get_defined_vars());
    }
}
