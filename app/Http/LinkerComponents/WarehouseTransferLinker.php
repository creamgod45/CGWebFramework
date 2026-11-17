<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\TestWarehouseTransferController;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class WarehouseTransferLinker extends LinkerComponent
{
    public static string $alias = 'warehouseTransfer';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    public function allowsRefererUrls(): array
    {
        return ['test.stateless-transfer'];
    }

    #[Computable]
    #[Validate(['source_warehouse_id' => 'required|integer|exists:warehouses,id'])]
    public function changeSource(array $args): LinkerResponse
    {
        $sourceWarehouseId = (int) $args['source_warehouse_id'];

        return $this->ok([
            'sourceWarehouseId' => $sourceWarehouseId,
            'destinationWarehouseId' => null,
            'productQuery' => '',
            'warehouseStockId' => null,
            'selectedSku' => '',
            'selectedProduct' => '',
            'availableQuantity' => 0,
            'quoteReady' => false,
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-destination',
            'name' => TestWarehouseTransferController::class,
            'params' => [
                'mode' => 'destinations',
                'source_warehouse_id' => $sourceWarehouseId,
            ],
            'fresh' => true,
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-products',
            'name' => TestWarehouseTransferController::class,
            'params' => [
                'mode' => 'products',
                'source_warehouse_id' => $sourceWarehouseId,
                'query' => '',
            ],
            'fresh' => true,
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-selected-stock',
            'name' => TestWarehouseTransferController::class,
            'params' => [
                'mode' => 'selected-stock',
                'warehouse_stock_id' => 0,
            ],
            'fresh' => true,
        ]);
    }

    #[Computable]
    #[Validate([
        'source_warehouse_id' => 'required|integer|exists:warehouses,id',
        'product_query' => 'nullable|string|max:64',
    ])]
    public function searchProducts(array $args): LinkerResponse
    {
        $query = trim((string) ($args['product_query'] ?? ''));

        return $this->ok([
            'productQuery' => $query,
            'searchHint' => mb_strlen($query) < 2 ? '請輸入至少 2 個字元' : '',
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-products',
            'name' => TestWarehouseTransferController::class,
            'params' => [
                'mode' => 'products',
                'source_warehouse_id' => (int) $args['source_warehouse_id'],
                'query' => $query,
            ],
        ]);
    }

    #[Computable]
    #[Validate([
        'source_warehouse_id' => 'required|integer|exists:warehouses,id',
        'warehouse_stock_id' => 'required|integer|exists:warehouse_stocks,id',
    ])]
    public function chooseStock(array $args): LinkerResponse
    {
        $stock = WarehouseStock::query()
            ->with('product')
            ->whereKey($args['warehouse_stock_id'])
            ->where('warehouse_id', $args['source_warehouse_id'])
            ->first();

        if ($stock === null || ! $stock->product->active || $stock->availableQuantity() < 1) {
            return LinkerResponse::validation([
                'product_query' => ['此來源倉沒有可調撥的商品庫存。'],
            ]);
        }

        return $this->ok([
            'warehouseStockId' => $stock->id,
            'productQuery' => $stock->product->sku.' · '.$stock->product->name,
            'selectedSku' => $stock->product->sku,
            'selectedProduct' => $stock->product->name,
            'availableQuantity' => $stock->availableQuantity(),
            'selectedBatch' => $stock->batch_number,
            'selectedUnit' => $stock->product->unit,
            'quoteReady' => false,
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-products',
            'name' => TestWarehouseTransferController::class,
            'params' => [
                'mode' => 'products',
                'source_warehouse_id' => (int) $args['source_warehouse_id'],
                'query' => '',
            ],
            'fresh' => true,
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-selected-stock',
            'name' => TestWarehouseTransferController::class,
            'params' => [
                'mode' => 'selected-stock',
                'warehouse_stock_id' => $stock->id,
            ],
            'fresh' => true,
        ]);
    }

    #[Computable]
    #[Validate([
        'source_warehouse_id' => 'required|integer|exists:warehouses,id',
        'destination_warehouse_id' => 'required|integer|exists:warehouses,id|different:source_warehouse_id',
        'warehouse_stock_id' => 'required|integer|exists:warehouse_stocks,id',
        'quantity' => 'required|integer|min:1|max:100000',
        'shipping_method' => 'required|string|in:standard,express,cold_chain',
    ])]
    public function quote(array $args): LinkerResponse
    {
        $stock = WarehouseStock::query()->with('product')->find((int) $args['warehouse_stock_id']);
        $quote = $this->buildQuote($stock, $args);

        return $quote instanceof LinkerResponse ? $quote : $this->ok($quote);
    }

    #[Computable]
    #[Validate([
        'request_id' => 'required|uuid',
        'source_warehouse_id' => 'required|integer|exists:warehouses,id',
        'destination_warehouse_id' => 'required|integer|exists:warehouses,id|different:source_warehouse_id',
        'warehouse_stock_id' => 'required|integer|exists:warehouse_stocks,id',
        'quantity' => 'required|integer|min:1|max:100000',
        'shipping_method' => 'required|string|in:standard,express,cold_chain',
        'reason' => 'required|string|max:160',
        'notes' => 'nullable|string|max:1000',
    ])]
    public function submit(array $args): LinkerResponse
    {
        if (! Gate::allows('create', StockTransfer::class)) {
            return LinkerResponse::policy();
        }

        $result = DB::transaction(function () use ($args): array|LinkerResponse {
            $stock = WarehouseStock::query()
                ->with('product')
                ->lockForUpdate()
                ->find((int) $args['warehouse_stock_id']);

            $existing = StockTransfer::query()
                ->where('request_id', $args['request_id'])
                ->where('requested_by', Auth::id())
                ->first();

            if ($existing !== null) {
                return ['transfer' => $existing, 'duplicate' => true];
            }

            $quote = $this->buildQuote($stock, $args);

            // buildQuote() 已對 null 回傳驗證錯誤；這裡再寫一次讓不變式在交易內一目了然
            if ($quote instanceof LinkerResponse || $stock === null) {
                return $quote instanceof LinkerResponse ? $quote : LinkerResponse::validation([
                    'warehouse_stock_id' => ['商品庫存不屬於指定來源倉。'],
                ]);
            }

            $stock->increment('reserved_quantity', (int) $args['quantity']);

            $transfer = StockTransfer::query()->create([
                'request_id' => $args['request_id'],
                'number' => $this->nextTransferNumber(),
                'requested_by' => Auth::id(),
                'source_warehouse_id' => (int) $args['source_warehouse_id'],
                'destination_warehouse_id' => (int) $args['destination_warehouse_id'],
                'status' => 'pending',
                'shipping_method' => $args['shipping_method'],
                'reason' => trim($args['reason']),
                'notes' => filled($args['notes'] ?? null) ? trim($args['notes']) : null,
                'total_quantity' => (int) $args['quantity'],
                'total_weight_grams' => $quote['totalWeightGrams'],
                'estimated_shipping_cost' => $quote['estimatedShippingCost'],
                'expected_arrival_date' => $quote['expectedArrivalDate'],
            ]);

            $transfer->items()->create([
                'warehouse_stock_id' => $stock->id,
                'inventory_product_id' => $stock->product->id,
                'sku' => $stock->product->sku,
                'product_name' => $stock->product->name,
                'batch_number' => $stock->batch_number,
                'unit' => $stock->product->unit,
                'quantity' => (int) $args['quantity'],
                'unit_weight_grams' => $stock->product->unit_weight_grams,
            ]);

            return ['transfer' => $transfer, 'duplicate' => false];
        }, 3);

        if ($result instanceof LinkerResponse) {
            return $result;
        }

        /** @var StockTransfer $transfer */
        $transfer = $result['transfer'];

        return $this->ok([
            'submitted' => true,
            'transferId' => $transfer->id,
            'transferNumber' => $transfer->number,
        ])->call('ui.toast', [
            'level' => 'success',
            'message' => $result['duplicate']
                ? "申請 {$transfer->number} 已存在，未重複建立。"
                : "調貨申請 {$transfer->number} 已建立。",
        ])->then('render.fragment', [
            'target' => '#warehouse-transfer-result',
            'name' => TestWarehouseTransferController::class,
            'params' => ['mode' => 'receipt', 'transfer_id' => $transfer->id],
            'fresh' => true,
        ]);
    }

    private function buildQuote(?WarehouseStock $stock, array $args): array|LinkerResponse
    {
        $sourceExists = Warehouse::query()
            ->whereKey($args['source_warehouse_id'])
            ->where('active', true)
            ->exists();

        if ($stock === null
            || (int) $stock->warehouse_id !== (int) $args['source_warehouse_id']
            || ! $sourceExists
            || ! $stock->product->active) {
            return LinkerResponse::validation([
                'warehouse_stock_id' => ['商品庫存不屬於指定來源倉。'],
            ]);
        }

        $destinationExists = Warehouse::query()
            ->whereKey($args['destination_warehouse_id'])
            ->where('active', true)
            ->exists();

        if (! $destinationExists) {
            return LinkerResponse::validation([
                'destination_warehouse_id' => ['目的倉目前不可使用。'],
            ]);
        }

        $quantity = (int) $args['quantity'];

        if ($quantity > $stock->availableQuantity()) {
            return LinkerResponse::validation([
                'quantity' => ["可調撥庫存僅剩 {$stock->availableQuantity()} {$stock->product->unit}。"],
            ]);
        }

        $shippingMethod = (string) $args['shipping_method'];
        $factor = ['standard' => 1, 'express' => 1.65, 'cold_chain' => 2.2][$shippingMethod];
        $arrivalDays = ['standard' => 3, 'express' => 1, 'cold_chain' => 2][$shippingMethod];
        $totalWeightGrams = $stock->product->unit_weight_grams * $quantity;
        $estimatedShippingCost = round((80 + ($totalWeightGrams / 1000 * 12)) * $factor, 2);
        $expectedArrivalDate = now()->addDays($arrivalDays)->toDateString();

        return [
            'quoteReady' => true,
            'quoteQuantity' => $quantity.' '.$stock->product->unit,
            'quoteWeight' => Number::format($totalWeightGrams / 1000, 2).' kg',
            'quoteCost' => Number::currency($estimatedShippingCost, 'TWD', 'zh_TW'),
            'quoteArrival' => $expectedArrivalDate,
            'totalWeightGrams' => $totalWeightGrams,
            'estimatedShippingCost' => $estimatedShippingCost,
            'expectedArrivalDate' => $expectedArrivalDate,
        ];
    }

    private function nextTransferNumber(): string
    {
        return 'TR-'.Str::ulid();
    }
}
