<?php

namespace App\Http\Controllers;

use App\Demo\Shop\ShopDemoCatalog;
use App\Demo\Shop\ShopDemoPageFactory;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

/** renderBlade 專用的商品推薦片段；只接受白名單情境與既有商品。 */
final class ShopDemoFragmentController extends Controller
{
    use CanRenderCallSafely;

    public function __construct(
        private readonly ShopDemoCatalog $catalog,
        private readonly ShopDemoPageFactory $pages,
    ) {}

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_unless(config('cg-components.showcase.enabled') && $method === 'components', 404);

        $current = (string) ($params['current'] ?? '');
        $intent = (string) ($params['intent'] ?? 'focus');

        abort_if($this->catalog->find($current) === null, 404);
        abort_unless(in_array($intent, ['focus', 'unwind', 'discover'], true), 404);

        return view('partials.shop-demo.recommendations', [
            'components' => $this->pages->recommendationComponents($current, $intent),
        ]);
    }
}
