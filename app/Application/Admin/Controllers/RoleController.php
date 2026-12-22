<?php

namespace Application\Admin\Controllers;

use App\Http\Controllers\Controller;

class RoleController extends Controller
{
    public function index()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['show_roles']), 403);
        return view('admin::pages.roles.index');
    }

    public function create()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['create_roles']), 403);
        return view('admin::pages.roles.create');
    }

    public function update($roleId)
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['edit_roles']), 403);
        return view('admin::pages.roles.update', get_defined_vars());
    }
}
