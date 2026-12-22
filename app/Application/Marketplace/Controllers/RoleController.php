<?php

namespace Application\Marketplace\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['show_roles']), 403);
        return view('marketplace::pages.roles.index');
    }
}
