<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\RequiresAuth;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\WarehouseController;
use App\Models\InventoryProduct;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Warehouse\InventoryService;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * 倉儲頁的互動：篩選、入庫、盤點。
 *
 * 頁面先由 WarehouseController 回骨架、再用 @renderAuto 取資料片段；
 * 之後的每次互動走這裡 —— 驗證與業務規則在伺服器，回傳只有
 * 「重畫哪一塊」的 render.fragment，HTML 仍由 renderBlade 運輸。
 *
 * Stateless：篩選條件不存伺服器，每次呼叫都由頁面上的篩選欄位帶進來
 * （data-linker-args 具名參數會跨表單找同名欄位）。
 *
 * #[RequiresAuth] 標在類別上：每一支方法都要登入，不依賴 /linker 路由群組。
 * 誰可以入庫 / 盤點的權限規則還沒定，定了之後加 #[Authorize('…')]。
 */
#[RequiresAuth]
class WarehouseLinker extends LinkerComponent
{
    public static string $alias = 'warehouse';

    protected const INVENTORY_FILTERS = [
        'warehouse' => 'nullable|integer|exists:warehouses,id',
        'q' => 'nullable|string|max:80',
        'page' => 'nullable|integer|min:1',
    ];

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    public function allowsRefererUrls(): array
    {
        return ['warehouse.inventory', 'warehouse.movements'];
    }

    #[Computable]
    #[Validate(self::INVENTORY_FILTERS)]
    public function filterInventory(array $args): LinkerResponse
    {
        // 換條件一律回第一頁，不然停在第 3 頁可能整頁空白
        return $this->ok()->call('render.fragment', $this->inventoryResults(['page' => 1] + $args));
    }

    #[Computable]
    #[Validate([
        'warehouse' => 'nullable|integer|exists:warehouses,id',
        'product' => 'nullable|integer|exists:inventory_products,id',
        // 認不得的類型由 WarehouseController::movementFilters() 丟掉，清單只有 StockMovement::TYPES 一份
        'type' => 'nullable|string|max:32',
    ])]
    public function filterMovements(array $args): LinkerResponse
    {
        return $this->ok()->call('render.fragment', [
            'target' => '#warehouse-movements-results',
            'name' => WarehouseController::class,
            'params' => $this->compact([
                'mode' => 'movements-results',
                'warehouse' => $args['warehouse'] ?? null,
                'product' => $args['product'] ?? null,
                'type' => $args['type'] ?? null,
                'page' => 1,
            ]),
        ]);
    }

    #[Computable]
    #[Validate(WarehouseController::RECEIVE_RULES + self::INVENTORY_FILTERS)]
    public function receive(array $args): LinkerResponse
    {
        try {
            app(InventoryService::class)->receive(
                Warehouse::query()->findOrFail((int) $args['warehouse_id']),
                InventoryProduct::query()->findOrFail((int) $args['inventory_product_id']),
                // 留空的日期欄位送來的是 ""（linker 不經過 ConvertEmptyStringsToNull），
                // 直接寫進 date 欄位 PostgreSQL 會拒絕
                (int) $args['quantity'], trim($args['batch_number']), filled($args['expires_at'] ?? null) ? $args['expires_at'] : null,
                Auth::user(), (string) ($args['note'] ?? ''),
            );
        } catch (ValidationException $e) {
            // 服務層的業務規則（批號效期衝突等）畫回欄位，而不是變成 fatal
            return LinkerResponse::validation($e->errors());
        }

        return $this->ok()
            ->call('ui.toast', ['level' => 'success', 'message' => '入庫完成，庫存異動已記錄。'])
            ->then('form.reset', ['target' => '#warehouse-receive-form'])
            ->then('render.fragment', $this->inventoryResults(['page' => 1] + $args) + ['fresh' => true]);
    }

    #[Computable]
    #[Validate(['stock' => 'required|integer|exists:warehouse_stocks,id'] + WarehouseController::ADJUST_RULES + self::INVENTORY_FILTERS)]
    public function adjust(array $args): LinkerResponse
    {
        try {
            app(InventoryService::class)->adjustTo(
                WarehouseStock::query()->findOrFail((int) $args['stock']),
                (int) $args['new_quantity'], Auth::user(), $args['note'],
            );
        } catch (ValidationException $e) {
            return LinkerResponse::validation($e->errors());
        }

        // 停在原本那一頁：調整的那一列還在畫面上
        return $this->ok()
            ->call('ui.toast', ['level' => 'success', 'message' => '盤點調整完成。'])
            ->then('render.fragment', $this->inventoryResults($args) + ['fresh' => true]);
    }

    private function inventoryResults(array $args): array
    {
        return [
            'target' => '#warehouse-inventory-results',
            'name' => WarehouseController::class,
            'params' => $this->compact([
                'mode' => 'inventory-results',
                'warehouse' => $args['warehouse'] ?? null,
                'q' => trim((string) ($args['q'] ?? '')),
                'page' => $args['page'] ?? null,
            ]),
        ];
    }

    /** 空值不送：render-blade 的 params 只收字串，空的條件也不該出現在分頁連結上 */
    private function compact(array $params): array
    {
        return array_filter($params, fn ($value) => $value !== null && $value !== '');
    }
}
