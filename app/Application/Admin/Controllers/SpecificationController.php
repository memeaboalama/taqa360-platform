<?php

namespace Application\Admin\Controllers;

use App\Http\Controllers\Controller;

class SpecificationController extends Controller
{
    public function index()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['show_specifications']), 403);
        return view('admin::pages.specifications.index');
    }

    public function create()
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['create_specifications']), 403);
        return $this->editorPage(null, 'create');
    }

    public function edit(int $specification)
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['edit_specifications']), 403);
        return $this->editorPage($specification, 'edit');
    }

    public function copy(int $specification)
    {
        abort_unless(\Illuminate\Support\Facades\Blade::check('AdminHasRole', ['create_specifications']), 403);
        return $this->editorPage($specification, 'copy');
    }

    private function editorPage(?int $specificationId, string $mode)
    {
        return view('admin::pages.specifications.create', compact('specificationId', 'mode'));
    }
}
