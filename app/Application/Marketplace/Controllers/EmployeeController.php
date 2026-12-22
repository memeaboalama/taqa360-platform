<?php

namespace Application\Marketplace\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('MerchantHasRole', ['show_employees']), 403);
        return view('marketplace::pages.employees.index');
    }
}
