<?php

namespace App\Http\Controllers;

use App\Http\Requests\DomTransportPosStreamRequest;
use App\Support\DomTransport\Pos\PosCatalogSource;
use App\Support\DomTransport\Pos\PosCatalogStream;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DomTransportPosController extends Controller
{
    public function index(PosCatalogSource $catalog): View
    {
        $this->guardDemo();

        return view('pages.test.dom-transport-pos', [
            'warehouses' => $catalog->warehouses(),
            'defaultWarehouse' => $catalog->defaultWarehouse(),
        ]);
    }

    public function stream(
        DomTransportPosStreamRequest $request,
        PosCatalogSource $catalog,
        PosCatalogStream $catalogStream,
    ): StreamedResponse {
        $this->guardDemo();

        $validated = $request->validated();
        $warehouseId = $validated['warehouse'];
        $products = $catalog->products($warehouseId, (string) ($validated['q'] ?? ''));

        return response()->stream(fn (): iterable => yield from $catalogStream->frames($products), headers: [
            'Content-Type' => 'application/vnd.cg-dom-stream',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function guardDemo(): void
    {
        abort_unless(
            app()->environment('local', 'testing') && config('dom_transport.demo.enabled'),
            404,
        );
    }
}
