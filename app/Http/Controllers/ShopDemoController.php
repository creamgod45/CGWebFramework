<?php

namespace App\Http\Controllers;

use App\Cluster\Cluster;
use App\Demo\Shop\ShopDemoCart;
use App\Demo\Shop\ShopDemoCatalog;
use App\Demo\Shop\ShopDemoPageFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ShopDemoController extends Controller
{
    public function index(Request $request, ShopDemoCatalog $catalog, ShopDemoCart $cart, ShopDemoPageFactory $pages): View
    {
        $this->guard();
        $category = $request->query('category', 'all');
        abort_unless(is_string($category) && $catalog->hasCategory($category), 404);

        return $this->page($pages->home($catalog->all($category), $category, $cart->count()));
    }

    public function product(Request $request, string $slug, ShopDemoCatalog $catalog, ShopDemoCart $cart, ShopDemoPageFactory $pages): View
    {
        $this->guard();
        $product = $catalog->find($slug);
        abort_if($product === null, 404);

        return $this->page($pages->product($product, $cart->count(), $request->user() !== null));
    }

    public function cart(ShopDemoCart $cart, ShopDemoPageFactory $pages): View
    {
        $this->guard();

        return $this->page($pages->cart($cart));
    }

    public function add(Request $request, string $slug, ShopDemoCatalog $catalog, ShopDemoCart $cart): RedirectResponse
    {
        $this->guard();
        abort_if($catalog->find($slug) === null, 404);
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:10']]);
        $cart->add($slug, (int) $validated['quantity']);

        return redirect()->route('shop-demo.cart')->with('shop_demo.notice', '商品已加入購物車。');
    }

    public function update(Request $request, string $slug, ShopDemoCatalog $catalog, ShopDemoCart $cart): RedirectResponse
    {
        $this->guard();
        abort_if($catalog->find($slug) === null, 404);
        $validated = $request->validate([
            'action' => ['required', 'in:update,remove'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        if ($validated['action'] === 'remove') {
            $cart->remove($slug);
        } else {
            $cart->update($slug, (int) ($validated['quantity'] ?? 1));
        }

        return redirect()->route('shop-demo.cart')->with(
            'shop_demo.notice',
            $validated['action'] === 'remove' ? '商品已移除。' : '購物車數量已更新。',
        );
    }

    public function checkout(ShopDemoCart $cart, ShopDemoPageFactory $pages): View|RedirectResponse
    {
        $this->guard();
        if ($cart->isEmpty()) {
            return redirect()->route('shop-demo.cart')->with('shop_demo.notice', '購物車目前是空的。');
        }

        return $this->page($pages->checkout($cart));
    }

    public function placeOrder(Request $request, ShopDemoCart $cart): RedirectResponse
    {
        $this->guard();
        if ($cart->isEmpty()) {
            return redirect()->route('shop-demo.cart');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:200'],
            'delivery' => ['required', 'in:home,store'],
            'payment' => ['required', 'in:demo-card,cash'],
            'terms' => ['accepted'],
        ]);

        $order = [
            'number' => 'DEMO-'.Str::upper(Str::random(8)),
            'customer' => ['name' => $validated['name'], 'email' => $validated['email']],
            'delivery' => $validated['delivery'],
            'payment' => $validated['payment'],
            'items' => $cart->items(),
            'subtotal' => $cart->subtotal(),
            'shipping' => $cart->shipping(),
            'total' => $cart->total(),
        ];

        $request->session()->put('shop_demo.last_order', $order);
        $cart->clear();

        return redirect()->route('shop-demo.complete');
    }

    public function complete(Request $request, ShopDemoPageFactory $pages): View|RedirectResponse
    {
        $this->guard();
        $order = $request->session()->get('shop_demo.last_order');
        if (! is_array($order)) {
            return redirect()->route('shop-demo.index');
        }

        return $this->page($pages->complete($order));
    }

    private function page(Cluster $cluster): View
    {
        return view('pages.shop-demo', ['cluster' => $cluster, 'hideApplicationMenu' => true]);
    }

    private function guard(): void
    {
        abort_unless(config('cg-components.showcase.enabled'), 404);
    }
}
