<?php

namespace App\Support\DomTransport\Pos;

use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PosCatalogSource
{
    /** @var list<array{id: string, code: string, name: string, city: string, source: string}> */
    private const DEMO_WAREHOUSES = [
        ['id' => 'demo-tpe', 'code' => 'POP-TPE', 'name' => '台北快閃店', 'city' => '台北', 'source' => 'demo'],
        ['id' => 'demo-txg', 'code' => 'POP-TXG', 'name' => '台中概念店', 'city' => '台中', 'source' => 'demo'],
        ['id' => 'demo-khh', 'code' => 'POP-KHH', 'name' => '高雄港邊店', 'city' => '高雄', 'source' => 'demo'],
    ];

    /**
     * @return list<array{id: string, code: string, name: string, city: string, source: string}>
     */
    public function warehouses(): array
    {
        $databaseWarehouses = Warehouse::query()
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Warehouse $warehouse): array => [
                'id' => 'warehouse-'.$warehouse->getKey(),
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'city' => $warehouse->city,
                'source' => 'database',
            ])
            ->all();

        return [...$databaseWarehouses, ...self::DEMO_WAREHOUSES];
    }

    public function defaultWarehouse(): string
    {
        return $this->warehouses()[0]['id'];
    }

    /**
     * @return list<array{key: string, sku: string, name: string, category: string, unit: string, available: int, price_cents: int, origin: string, tone: string}>
     */
    public function products(string $warehouseId, string $query = ''): array
    {
        $warehouse = collect($this->warehouses())->firstWhere('id', $warehouseId);
        if (! is_array($warehouse)) {
            throw ValidationException::withMessages([
                'warehouse' => 'Unknown POS warehouse.',
            ]);
        }

        $limit = max(1, min(500, (int) config('dom_transport.demo.catalog_items', 240)));
        $query = trim($query);
        $products = str_starts_with($warehouseId, 'warehouse-')
            ? $this->databaseProducts((int) substr($warehouseId, 10), $query, $limit)
            : [];
        $existingSkus = array_fill_keys(array_column($products, 'sku'), true);

        foreach ($this->demoProducts($warehouseId, $query) as $product) {
            if (count($products) >= $limit) {
                break;
            }
            if (! isset($existingSkus[$product['sku']])) {
                $products[] = $product;
                $existingSkus[$product['sku']] = true;
            }
        }

        return $products;
    }

    /**
     * @return list<array{key: string, sku: string, name: string, category: string, unit: string, available: int, price_cents: int, origin: string, tone: string}>
     */
    private function databaseProducts(int $warehouseId, string $query, int $limit): array
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);
        $stocks = WarehouseStock::query()
            ->with('product')
            ->where('warehouse_id', $warehouseId)
            ->whereColumn('quantity', '>', 'reserved_quantity')
            ->whereHas('product', fn ($productQuery) => $productQuery
                ->where('active', true)
                ->when($query !== '', fn ($match) => $match->where(fn ($search) => $search
                    ->where('sku', 'like', "%{$escaped}%")
                    ->orWhere('name', 'like', "%{$escaped}%")
                    ->orWhere('category', 'like', "%{$escaped}%"))))
            ->orderBy('inventory_product_id')
            ->limit($limit * 2)
            ->get()
            ->groupBy('inventory_product_id');

        return $stocks
            ->map(function (Collection $batches): array {
                /** @var WarehouseStock $stock */
                $stock = $batches->first();
                $product = $stock->product;
                $available = $batches->sum(fn (WarehouseStock $batch): int => $batch->availableQuantity());

                return [
                    'key' => 'database-'.$product->getKey(),
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'category' => $product->category,
                    'unit' => $product->unit,
                    'available' => $available,
                    'price_cents' => $this->priceFor($product->sku),
                    'origin' => 'database',
                    'tone' => $this->toneFor($product->sku),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return iterable<array{key: string, sku: string, name: string, category: string, unit: string, available: int, price_cents: int, origin: string, tone: string}>
     */
    private function demoProducts(string $warehouseId, string $query): iterable
    {
        $templates = [
            ['晨霧手沖咖啡豆', '咖啡吧', '包', 42_000],
            ['海鹽焦糖燕麥餅', '烘焙', '盒', 18_000],
            ['山形奶油吐司', '烘焙', '袋', 12_000],
            ['柚香氣泡飲', '飲品', '瓶', 8_500],
            ['黑糖燕麥拿鐵', '飲品', '杯', 15_000],
            ['旅行折疊水壺', '生活選物', '個', 36_000],
            ['霧灰機械鍵盤', '桌面科技', '台', 289_000],
            ['透明藍牙喇叭', '桌面科技', '台', 169_000],
            ['黃銅書籤組', '文具', '組', 22_000],
            ['再生紙點陣筆記本', '文具', '本', 9_000],
            ['森林香氣蠟燭', '居家', '罐', 48_000],
            ['午夜琺瑯馬克杯', '居家', '個', 32_000],
        ];
        $tones = ['citrus', 'berry', 'ocean', 'clay'];

        for ($index = 0; $index < 720; $index++) {
            [$baseName, $category, $unit, $basePrice] = $templates[$index % count($templates)];
            $series = intdiv($index, count($templates)) + 1;
            $sku = sprintf('POP-%02d-%03d', ($index % count($templates)) + 1, $series);
            $name = $baseName.' · '.str_pad((string) $series, 2, '0', STR_PAD_LEFT);

            if (! $this->matches($query, $sku, $name, $category)) {
                continue;
            }

            $available = 4 + ($this->stableNumber($warehouseId.$sku) % 93);

            yield [
                'key' => 'demo-'.$sku,
                'sku' => $sku,
                'name' => $name,
                'category' => $category,
                'unit' => $unit,
                'available' => $available,
                'price_cents' => $basePrice + (($series - 1) * 300),
                'origin' => 'demo',
                'tone' => $tones[$index % count($tones)],
            ];
        }
    }

    private function matches(string $query, string ...$values): bool
    {
        if ($query === '') {
            return true;
        }

        foreach ($values as $value) {
            if (mb_stripos($value, $query) !== false) {
                return true;
            }
        }

        return false;
    }

    private function priceFor(string $sku): int
    {
        return 9_900 + (($this->stableNumber($sku) % 900) * 100);
    }

    private function toneFor(string $sku): string
    {
        return ['citrus', 'berry', 'ocean', 'clay'][$this->stableNumber($sku) % 4];
    }

    private function stableNumber(string $value): int
    {
        return (int) sprintf('%u', crc32($value));
    }
}
