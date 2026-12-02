<?php

namespace App\Http\Controllers;

use App\Demo\TableDemo;
use Illuminate\Contracts\View\View;

final class TableDemoController extends Controller
{
    public function __invoke(TableDemo $demo): View
    {
        abort_unless(config('cg-components.showcase.enabled'), 404);

        return view('pages.table-demo', ['content' => $demo->make(), 'hideApplicationMenu' => true]);
    }
}
