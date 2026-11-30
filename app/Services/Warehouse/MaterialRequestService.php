<?php

namespace App\Services\Warehouse;

use App\Models\MaterialRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaterialRequestService
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function submit(MaterialRequest $request): MaterialRequest
    {
        return DB::transaction(function () use ($request): MaterialRequest {
            $locked = $this->lock($request);
            $this->expect($locked, ['draft'], '只有草稿可以送審。');

            if (! $locked->items()->exists()) {
                throw ValidationException::withMessages(['items' => '申請單至少需要一項物料。']);
            }

            $locked->update(['status' => 'submitted', 'submitted_at' => now()]);

            return $locked->refresh();
        }, 3);
    }

    /** @param array<int|string, int|string|null> $approvedQuantities */
    public function approve(MaterialRequest $request, User $approver, array $approvedQuantities): MaterialRequest
    {
        return DB::transaction(function () use ($request, $approver, $approvedQuantities): MaterialRequest {
            $locked = $this->lock($request);
            $this->expect($locked, ['submitted'], '只有待審核申請可以核准。');
            $items = $locked->items()->lockForUpdate()->get();
            $approvedTotal = 0;

            foreach ($items as $item) {
                $quantity = (int) ($approvedQuantities[$item->id] ?? $item->requested_quantity);

                if ($quantity < 0 || $quantity > $item->requested_quantity) {
                    throw ValidationException::withMessages([
                        "approved_quantities.{$item->id}" => '核准數量必須介於 0 與申請數量之間。',
                    ]);
                }

                $item->update(['approved_quantity' => $quantity]);
                $approvedTotal += $quantity;
            }

            if ($approvedTotal < 1) {
                throw ValidationException::withMessages(['approved_quantities' => '至少需核准一項物料。']);
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function issue(MaterialRequest $request, User $issuer): MaterialRequest
    {
        return DB::transaction(function () use ($request, $issuer): MaterialRequest {
            $locked = $this->lock($request);
            $this->expect($locked, ['approved'], '只有已核准申請可以領料。');
            $locked->load(['warehouse', 'items.product']);

            foreach ($locked->items as $item) {
                if ($item->approved_quantity < 1) {
                    continue;
                }

                $this->inventory->issue(
                    $locked->warehouse,
                    $item->product,
                    $item->approved_quantity,
                    $issuer,
                    "物料申請 {$locked->number}",
                    $locked,
                    'material_issue',
                );
                $item->update(['issued_quantity' => $item->approved_quantity]);
            }

            $locked->update([
                'status' => 'issued',
                'issued_by' => $issuer->id,
                'issued_at' => now(),
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function reject(MaterialRequest $request, User $approver, string $note): MaterialRequest
    {
        return DB::transaction(function () use ($request, $approver, $note): MaterialRequest {
            $locked = $this->lock($request);
            $this->expect($locked, ['submitted'], '只有待審核申請可以駁回。');
            $locked->update([
                'status' => 'rejected',
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'decision_note' => $note,
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function cancel(MaterialRequest $request, User $user): MaterialRequest
    {
        return DB::transaction(function () use ($request, $user): MaterialRequest {
            $locked = $this->lock($request);

            if ($locked->requested_by !== $user->id) {
                abort(403);
            }

            $this->expect($locked, ['draft', 'submitted'], '此申請單目前無法取消。');
            $locked->update(['status' => 'cancelled']);

            return $locked->refresh();
        }, 3);
    }

    private function lock(MaterialRequest $request): MaterialRequest
    {
        return MaterialRequest::query()->lockForUpdate()->findOrFail($request->id);
    }

    private function expect(MaterialRequest $request, array $statuses, string $message): void
    {
        if (! in_array($request->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
