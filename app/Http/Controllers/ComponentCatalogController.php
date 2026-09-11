<?php

namespace App\Http\Controllers;

use App\Component\Catalog\ComponentShowcase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class ComponentCatalogController extends Controller
{
    public function __invoke(Request $request, ComponentShowcase $showcase): View
    {
        abort_unless(config('cg-components.showcase.enabled'), 404);

        $activePage = $request->query('page', 'overview');
        abort_unless(
            is_string($activePage) && preg_match('/^[a-z][a-z0-9-]*$/', $activePage),
            404,
        );

        $cluster = $showcase->make($activePage, route('component-catalog'));
        abort_if($cluster->page($activePage) === null, 404);

        return view('pages.component-catalog', ['cluster' => $cluster]);
    }
}
