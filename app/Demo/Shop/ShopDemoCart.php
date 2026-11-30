<?php

namespace App\Demo\Shop;

use Illuminate\Contracts\Session\Session;

final class ShopDemoCart
{
    private const SESSION_KEY = 'shop_demo.cart';

    public function __construct(
        private readonly Session $session,
        private readonly ShopDemoCatalog $catalog,
    ) {}

    public function add(string $slug, int $quantity): void
    {
        $cart = $this->raw();
        $cart[$slug] = min(10, ($cart[$slug] ?? 0) + $quantity);
        $this->session->put(self::SESSION_KEY, $cart);
    }

    public function update(string $slug, int $quantity): void
    {
        $cart = $this->raw();
        if ($quantity < 1) {
            unset($cart[$slug]);
        } elseif (isset($cart[$slug])) {
            $cart[$slug] = min(10, $quantity);
        }
        $this->session->put(self::SESSION_KEY, $cart);
    }

    public function remove(string $slug): void
    {
        $cart = $this->raw();
        unset($cart[$slug]);
        $this->session->put(self::SESSION_KEY, $cart);
    }

    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        $items = [];
        foreach ($this->raw() as $slug => $quantity) {
            $product = $this->catalog->find($slug);
            if ($product !== null) {
                $items[] = $product + ['quantity' => $quantity, 'lineTotal' => $product['price'] * $quantity];
            }
        }

        return $items;
    }

    public function count(): int
    {
        return array_sum($this->raw());
    }

    public function subtotal(): int
    {
        return array_sum(array_column($this->items(), 'lineTotal'));
    }

    public function shipping(): int
    {
        $subtotal = $this->subtotal();

        return $subtotal === 0 || $subtotal >= 3000 ? 0 : 120;
    }

    public function total(): int
    {
        return $this->subtotal() + $this->shipping();
    }

    public function isEmpty(): bool
    {
        return $this->items() === [];
    }

    /** @return array<string, int> */
    private function raw(): array
    {
        $value = $this->session->get(self::SESSION_KEY, []);
        if (! is_array($value)) {
            return [];
        }

        $cart = [];
        foreach ($value as $slug => $quantity) {
            if (is_string($slug) && $this->catalog->find($slug) !== null && is_int($quantity) && $quantity > 0) {
                $cart[$slug] = min(10, $quantity);
            }
        }

        return $cart;
    }
}
