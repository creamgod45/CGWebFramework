<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Support\Linker\LinkerResponse;

/**
 * 商品頁的伺服器端庫存／配送試算。
 *
 * 商品與庫存保存在 Linker instance，瀏覽器只提交配送區域與數量；因此不能
 * 藉由修改 DOM 偷換商品或庫存。端點本身仍沿用 Linker 的登入、CSRF 與 rev 保護。
 */
final class ShopDemoLinker extends LinkerComponent
{
    public static string $alias = 'shopDemo';

    /** @var array<string, array{label: string, delivery: string}> */
    private const ZONES = [
        'north' => ['label' => '北部', 'delivery' => '1–2 個工作天'],
        'central' => ['label' => '中部', 'delivery' => '2–3 個工作天'],
        'south' => ['label' => '南部', 'delivery' => '2–3 個工作天'],
        'east' => ['label' => '東部', 'delivery' => '3–4 個工作天'],
        'islands' => ['label' => '離島', 'delivery' => '4–6 個工作天'],
    ];

    public function mount(array $params = []): void
    {
        $this->set('slug', (string) ($params['slug'] ?? ''))
            ->set('productName', (string) ($params['name'] ?? '商品'))
            ->set('stock', max(0, (int) ($params['stock'] ?? 0)));
    }

    /** @return array<int, string> */
    public function allowsRefererUrls(): array
    {
        return ['shop-demo.product'];
    }

    #[Computable]
    #[Validate([
        'delivery_zone' => ['required', 'string', 'in:north,central,south,east,islands'],
        'stock_quantity' => ['required', 'integer', 'min:1', 'max:10'],
    ])]
    public function estimate(array $args): LinkerResponse
    {
        $quantity = (int) $args['stock_quantity'];
        $stock = (int) $this->get('stock', 0);
        $zone = self::ZONES[$args['delivery_zone']];
        $available = $quantity <= $stock;

        $inventoryMessage = $available
            ? "庫存充足：可供應 {$quantity} 件，倉庫尚有 {$stock} 件。"
            : "目前僅剩 {$stock} 件，無法一次供應 {$quantity} 件。";
        $deliveryMessage = $available
            ? "配送至{$zone['label']}，預計 {$zone['delivery']} 送達。"
            : '請降低數量或聯絡客服安排到貨通知。';

        $this->set('lastEstimate', [
            'quantity' => $quantity,
            'zone' => $args['delivery_zone'],
            'available' => $available,
        ]);

        return $this->ok([
            'inventoryMessage' => $inventoryMessage,
            'deliveryMessage' => $deliveryMessage,
            'available' => $available,
        ])->then('ui.toast', [
            'level' => $available ? 'success' : 'warning',
            'message' => $available ? '庫存與配送時間已更新' : '需求數量超過目前庫存',
        ]);
    }
}
