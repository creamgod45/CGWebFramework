<?php

namespace App\Http\Controllers;

use App\Models\InventoryProduct;
use App\Models\MaterialRequest;
use App\Models\Warehouse;
use App\Services\Warehouse\MaterialRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MaterialRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(MaterialRequest::STATUSES)]])['status'] ?? null;

        return view('pages.warehouse.material-requests.index', [
            'requests' => MaterialRequest::query()->with(['requester', 'warehouse'])->withCount('items')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest()->paginate(25)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('pages.warehouse.material-requests.create', [
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(),
            'products' => InventoryProduct::query()->where('active', true)
                ->whereIn('type', ['material', 'consumable'])->orderBy('sku')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'department' => ['required', 'string', 'max:80'],
            'purpose' => ['required', 'string', 'max:180'],
            'needed_at' => ['required', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array'],
            'items.*.inventory_product_id' => [
                'nullable',
                'integer',
                Rule::exists('inventory_products', 'id')->where(fn ($query) => $query
                    ->where('active', true)->whereIn('type', ['material', 'consumable'])),
            ],
            'items.*.requested_quantity' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'items.*.note' => ['nullable', 'string', 'max:180'],
        ]);
        $items = collect($data['items'])
            ->filter(fn (array $item): bool => filled($item['inventory_product_id'] ?? null))->values();

        if ($items->isEmpty() || $items->contains(fn (array $item): bool => blank($item['requested_quantity'] ?? null))) {
            throw ValidationException::withMessages(['items' => '請至少填寫一項物料與申請數量。']);
        }

        if ($items->pluck('inventory_product_id')->unique()->count() !== $items->count()) {
            throw ValidationException::withMessages(['items' => '同一物料不可重複申請。']);
        }

        $materialRequest = DB::transaction(function () use ($request, $data, $items): MaterialRequest {
            $record = MaterialRequest::query()->create([
                'number' => 'MR-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'requested_by' => $request->user()->id,
                'warehouse_id' => $data['warehouse_id'],
                'department' => $data['department'],
                'purpose' => $data['purpose'],
                'needed_at' => $data['needed_at'],
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
            ]);
            foreach ($items as $item) {
                $record->items()->create($item);
            }

            return $record;
        });

        return redirect()->route('warehouse.material-requests.show', $materialRequest)
            ->with('success', '物料申請草稿已建立。');
    }

    public function show(MaterialRequest $materialRequest): View
    {
        return view('pages.warehouse.material-requests.show', [
            'materialRequest' => $materialRequest->load(['items.product', 'requester', 'warehouse', 'approver', 'issuer']),
        ]);
    }

    public function submit(MaterialRequest $materialRequest, MaterialRequestService $service): RedirectResponse
    {
        $service->submit($materialRequest);

        return back()->with('success', '申請已送審。');
    }

    public function approve(Request $request, MaterialRequest $materialRequest, MaterialRequestService $service): RedirectResponse
    {
        $data = $request->validate([
            'approved_quantities' => ['required', 'array'],
            'approved_quantities.*' => ['required', 'integer', 'min:0'],
        ]);
        $service->approve($materialRequest, $request->user(), $data['approved_quantities']);

        return back()->with('success', '申請已核准，可由倉管執行領料。');
    }

    public function issue(Request $request, MaterialRequest $materialRequest, MaterialRequestService $service): RedirectResponse
    {
        $service->issue($materialRequest, $request->user());

        return back()->with('success', '領料完成，庫存已扣除並寫入異動帳。');
    }

    public function reject(Request $request, MaterialRequest $materialRequest, MaterialRequestService $service): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'max:1000']]);
        $service->reject($materialRequest, $request->user(), $data['decision_note']);

        return back()->with('success', '申請已駁回。');
    }

    public function cancel(Request $request, MaterialRequest $materialRequest, MaterialRequestService $service): RedirectResponse
    {
        $service->cancel($materialRequest, $request->user());

        return back()->with('success', '申請已取消。');
    }
}
