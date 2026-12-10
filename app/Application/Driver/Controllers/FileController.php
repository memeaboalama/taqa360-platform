<?php

namespace Application\Driver\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Providers\RouteServiceProvider;

class FileController extends Controller
{
//    public $id=1;
    public function getFilePage()
    {
        $driver = Auth::guard('driver')->user();
        $id = $driver?->id ?? session('idRegisterDriver');

        if (!$id) {
            return redirect()->route('driver:register');
        }

        return view('driver::pages.auth.file', get_defined_vars());
    }


}
