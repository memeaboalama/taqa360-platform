<?php

namespace Application\Admin\Controllers;

use App\Http\Controllers\Controller;

class EmployeesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['show_employees']), 403);
        return view('admin::pages.employees.index');
    }

}
