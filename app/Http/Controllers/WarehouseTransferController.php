<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\WarehouseTransferService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseTransferController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'inventory.view');
        $businessId = (int) $context->businessId();
        $status = (string) $request->query('status', 'all');

        $transfers = WarehouseTransfer::query()
            ->where('business_id', $businessId)
            ->when($status !== 'all' && $status !== '', fn ($q) => $q->where('status', $status))
            ->with(['fromWarehouse', 'toWarehouse', 'user'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.warehouse-transfers.index', [
            'business' => $context->business(),
            'transfers' => $transfers,
            'status' => $status,
            'statuses' => [
                WarehouseTransfer::STATUS_DRAFT => 'Draft',
                WarehouseTransfer::STATUS_PENDING_APPROVAL => 'Pending approval',
                WarehouseTransfer::STATUS_APPROVED => 'Approved',
                WarehouseTransfer::STATUS_DISPATCHED => 'Dispatched',
                WarehouseTransfer::STATUS_RECEIVED => 'Received',
                WarehouseTransfer::STATUS_COMPLETED => 'Completed',
                WarehouseTransfer::STATUS_CANCELLED => 'Cancelled',
            ],
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'inventory.transfer');
        $businessId = (int) $context->businessId();

        return view('tenant.warehouse-transfers.form', [
            'business' => $context->business(),
            'warehouses' => $this->accessibleWarehouses($context),
            'products' => Product::query()->where('business_id', $businessId)->where('is_active', true)->orderBy('name')->get(),
            'settings' => $context->business()->settings()->withoutGlobalScope('business')->first(),
        ]);
    }

    public function store(Request $request, TenantContext $context, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');

        $rows = is_array($request->input('items')) ? $request->input('items') : [];
        $rows = array_values(array_filter($rows, fn ($row) => is_array($row) && (! empty($row['product_id']) || ! empty($row['quantity']))));
        $request->merge(['items' => $rows]);

        $data = $request->validate([
            'from_warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
        ]);

        $from = $this->findWarehouse($context, (int) $data['from_warehouse_id']);
        $to = $this->findWarehouse($context, (int) $data['to_warehouse_id']);
        $this->authorizeBranch($context, (int) $from->branch_id);
        $this->authorizeBranch($context, (int) $to->branch_id);

        $transfer = $service->create(
            $context->business(),
            $from,
            $to,
            $request->user(),
            $data['note'] ?? null,
            array_values($data['items'])
        );

        return redirect()->route('warehouse-transfers.show', $transfer)
            ->with('status', 'Transfer '.$transfer->transfer_number.' saved as draft.');
    }

    public function show(TenantContext $context, WarehouseTransfer $warehouseTransfer): View
    {
        $this->authorizeAction($context, 'inventory.view');
        $this->authorizeRecord($context, $warehouseTransfer->business_id);

        $canSee = $context->canAccessBranch((int) $warehouseTransfer->fromWarehouse?->branch_id)
            || $context->canAccessBranch((int) $warehouseTransfer->toWarehouse?->branch_id);
        abort_unless($canSee, 403);

        $warehouseTransfer->load(['items', 'fromWarehouse', 'toWarehouse', 'user', 'approver']);

        return view('tenant.warehouse-transfers.show', [
            'business' => $context->business(),
            'transfer' => $warehouseTransfer,
        ]);
    }

    public function submit(Request $request, TenantContext $context, WarehouseTransfer $warehouseTransfer, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');
        $this->authorizeTransfer($context, $warehouseTransfer);
        $service->submit($warehouseTransfer);

        return redirect()->route('warehouse-transfers.show', $warehouseTransfer)->with('status', 'Transfer submitted.');
    }

    public function approve(Request $request, TenantContext $context, WarehouseTransfer $warehouseTransfer, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.approve');
        $this->authorizeTransfer($context, $warehouseTransfer);
        $service->approve($warehouseTransfer, $request->user());

        return redirect()->route('warehouse-transfers.show', $warehouseTransfer)->with('status', 'Transfer approved.');
    }

    public function dispatch(Request $request, TenantContext $context, WarehouseTransfer $warehouseTransfer, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');
        $this->authorizeTransfer($context, $warehouseTransfer);
        $service->dispatch($warehouseTransfer, $request->user());

        return redirect()->route('warehouse-transfers.show', $warehouseTransfer)->with('status', 'Transfer stock dispatched.');
    }

    public function receive(Request $request, TenantContext $context, WarehouseTransfer $warehouseTransfer, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');
        $this->authorizeTransfer($context, $warehouseTransfer);

        $data = $request->validate([
            'received' => ['nullable', 'array'],
            'received.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'discrepancy_note' => ['nullable', 'array'],
        ]);

        $warehouseTransfer->load('items');
        foreach ($warehouseTransfer->items as $item) {
            if (! empty($data['discrepancy_note'][$item->id])) {
                $item->discrepancy_note = (string) $data['discrepancy_note'][$item->id];
                $item->save();
            }
        }

        $service->receive($warehouseTransfer, $request->user(), $data['received'] ?? []);

        return redirect()->route('warehouse-transfers.show', $warehouseTransfer)->with('status', 'Transfer stock received.');
    }

    public function complete(Request $request, TenantContext $context, WarehouseTransfer $warehouseTransfer, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');
        $this->authorizeTransfer($context, $warehouseTransfer);
        $service->complete($warehouseTransfer, $request->user());

        return redirect()->route('warehouse-transfers.show', $warehouseTransfer)->with('status', 'Transfer completed.');
    }

    public function cancel(Request $request, TenantContext $context, WarehouseTransfer $warehouseTransfer, WarehouseTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');
        $this->authorizeTransfer($context, $warehouseTransfer);
        $service->cancel($warehouseTransfer);

        return redirect()->route('warehouse-transfers.show', $warehouseTransfer)->with('status', 'Transfer cancelled.');
    }

    private function authorizeTransfer(TenantContext $context, WarehouseTransfer $transfer): void
    {
        $this->authorizeRecord($context, $transfer->business_id);
        $transfer->loadMissing(['fromWarehouse', 'toWarehouse']);
        $canSee = $context->canAccessBranch((int) $transfer->fromWarehouse?->branch_id)
            || $context->canAccessBranch((int) $transfer->toWarehouse?->branch_id);
        abort_unless($canSee, 403);
    }

    private function accessibleWarehouses(TenantContext $context)
    {
        return Warehouse::query()
            ->where('business_id', $context->businessId())
            ->where('is_active', true)
            ->when($context->hasBranchRestriction(), fn ($q) => $q->whereIn('branch_id', $context->branchIds() ?? []))
            ->with('branch')
            ->orderBy('name')
            ->get();
    }

    private function findWarehouse(TenantContext $context, int $id): Warehouse
    {
        $warehouse = Warehouse::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->whereKey($id)
            ->first();

        abort_if($warehouse === null, 404, 'Select a valid warehouse.');

        return $warehouse;
    }
}
