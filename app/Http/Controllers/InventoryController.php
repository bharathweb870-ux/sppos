<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\LowStockService;
use App\Services\StockService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context, LowStockService $lowStock): View
    {
        $this->authorizeAction($context, 'inventory.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $branchIds = $branches->pluck('id')->all();

        $search = trim((string) $request->query('q', ''));
        $branchId = $request->query('branch_id');
        $warehouseId = $request->query('warehouse_id');
        $lowOnly = $request->query('low') === '1';
        $selectedBranchId = is_string($branchId) && $branchId !== '' ? (int) $branchId : null;
        $selectedWarehouseId = is_string($warehouseId) && $warehouseId !== '' ? (int) $warehouseId : null;

        $balances = StockBalance::query()
            ->where('business_id', $business->id)
            ->whereIn('branch_id', $branchIds)
            ->when($selectedBranchId !== null, fn ($query) => $query->where('branch_id', $selectedBranchId))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->whereHas('product', function ($product) use ($like) {
                    $product->withoutGlobalScope('business')
                        ->where(function ($inner) use ($like) {
                            $inner->where('name', 'like', $like)
                                ->orWhere('sku', 'like', $like)
                                ->orWhere('barcode', 'like', $like);
                        });
                });
            })
            ->with(['product', 'branch'])
            ->orderBy('branch_id')
            ->orderBy('product_id')
            ->paginate(20)
            ->withQueryString();

        $warehouses = Warehouse::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($q) => $q->whereIn('branch_id', $context->branchIds() ?? []))
            ->with('branch')
            ->orderBy('name')
            ->get();

        $warehouseStocks = WarehouseStock::query()
            ->where('business_id', $business->id)
            ->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->when($selectedWarehouseId !== null, fn ($q) => $q->where('warehouse_id', $selectedWarehouseId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->whereHas('product', fn ($p) => $p->withoutGlobalScope('business')
                    ->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', 'like', $like));
            })
            ->with(['product', 'warehouse', 'location'])
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->paginate(20, ['*'], 'warehouse_page')
            ->withQueryString();

        $alerts = $lowStock->alerts(
            (int) $business->id,
            $branchIds,
            $selectedBranchId,
            $search
        );

        return view('tenant.inventory.index', [
            'business' => $business,
            'balances' => $balances,
            'warehouseStocks' => $warehouseStocks,
            'warehouses' => $warehouses,
            'branches' => $branches,
            'alerts' => $alerts,
            'lowOnly' => $lowOnly,
            'filters' => ['q' => $search, 'branch_id' => $branchId, 'warehouse_id' => $warehouseId, 'low' => $lowOnly],
            'canAdjust' => $context->hasPermission('inventory.adjust'),
            'products' => $context->hasPermission('inventory.adjust')
                ? Product::query()->where('business_id', $business->id)->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function movements(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'inventory.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $branchIds = $branches->pluck('id')->all();

        $search = trim((string) $request->query('q', ''));
        $branchId = $request->query('branch_id');
        $warehouseId = $request->query('warehouse_id');
        $type = (string) $request->query('type', 'all');
        $from = $request->query('from');
        $to = $request->query('to');

        $movements = StockMovement::query()
            ->where('business_id', $business->id)
            ->whereIn('branch_id', $branchIds)
            ->when(is_string($branchId) && $branchId !== '', fn ($query) => $query->where('branch_id', (int) $branchId))
            ->when(is_string($warehouseId) && $warehouseId !== '', fn ($query) => $query->where('warehouse_id', (int) $warehouseId))
            ->when($type !== 'all' && $type !== '', fn ($query) => $query->where('type', $type))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->whereHas('product', function ($product) use ($like) {
                    $product->withoutGlobalScope('business')
                        ->where(function ($inner) use ($like) {
                            $inner->where('name', 'like', $like)
                                ->orWhere('sku', 'like', $like);
                        });
                });
            })
            ->when(is_string($from) && $from !== '', fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when(is_string($to) && $to !== '', fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->with(['product', 'branch', 'warehouse', 'user'])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('tenant.inventory.movements', [
            'business' => $business,
            'movements' => $movements,
            'branches' => $branches,
            'warehouses' => Warehouse::query()->where('business_id', $business->id)->orderBy('name')->get(),
            'types' => StockMovement::TYPE_LABELS,
            'filters' => ['q' => $search, 'branch_id' => $branchId, 'warehouse_id' => $warehouseId, 'type' => $type, 'from' => $from, 'to' => $to],
        ]);
    }

    public function adjust(Request $request, TenantContext $context, StockService $stock): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.adjust');

        $businessId = (int) $context->businessId();

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
            'product_id' => ['required', 'integer'],
            'direction' => ['required', 'string', Rule::in(['add', 'remove'])],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:255'],
            'movement_type' => ['nullable', 'string', Rule::in(['adjustment', 'opening_stock', 'damaged', 'sale_return'])],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        if (! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => 'Stock cannot be changed at an inactive branch.',
            ]);
        }

        $product = Product::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->whereKey((int) $data['product_id'])
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => 'Select a valid product.',
            ]);
        }

        $movementType = $data['movement_type'] ?? 'adjustment';
        if ($movementType === 'damaged' && $data['direction'] === 'add') {
            throw ValidationException::withMessages([
                'movement_type' => 'Damaged stock must reduce stock.',
            ]);
        }

        $quantity = number_format((float) $data['quantity'], 3, '.', '');
        $delta = $data['direction'] === 'add' ? '+'.$quantity : '-'.$quantity;

        $meta = [
            'user_id' => $request->user()->id,
            'reason' => $data['reason'] ?? null,
            'product_name' => $product->name,
            'unit' => $product->unit,
        ];

        if (! empty($data['warehouse_id'])) {
            $warehouse = Warehouse::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereKey((int) $data['warehouse_id'])
                ->first();

            if ($warehouse === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'Select a valid warehouse.']);
            }
            if ((int) $warehouse->branch_id !== (int) $branch->id) {
                throw ValidationException::withMessages(['warehouse_id' => 'The warehouse does not belong to the selected branch.']);
            }

            $stock->changeWarehouse($businessId, $warehouse->id, $product->id, $delta, $movementType, $meta);
        } else {
            $stock->change($businessId, $branch->id, $product->id, $delta, $movementType, $meta);
        }

        return redirect()->route('inventory.index')
            ->with('status', 'Stock adjusted for "'.$product->name.'" at '.$branch->name.'.');
    }

    private function accessibleBranches(TenantContext $context)
    {
        return Branch::query()
            ->where('business_id', $context->businessId())
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }
}
