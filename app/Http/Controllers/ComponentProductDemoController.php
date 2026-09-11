<?php

namespace App\Http\Controllers;

use App\Demo\ComponentProductDemo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class ComponentProductDemoController extends Controller
{
    public function __invoke(Request $request, ComponentProductDemo $demo): View
    {
        abort_unless(config('cg-components.showcase.enabled'), 404);

        $activePage = $request->query('page', 'overview');
        abort_unless(
            is_string($activePage) && preg_match('/^[a-z][a-z0-9-]*$/', $activePage),
            404,
        );

        $cluster = $demo->make($activePage, route('component-product-demo'));
        abort_if($cluster->page($activePage) === null, 404);

        return view('pages.component-product-demo', [
            'cluster' => $cluster,
            'hideApplicationMenu' => true,
        ]);
    }
}
