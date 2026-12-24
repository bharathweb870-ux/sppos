<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\PurchaseOrderService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'purchases.view');

        $business = $context->business();
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $branchId = $request->query('branch_id');

        $orders = PurchaseOrder::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->when(is_string($branchId) && $branchId !== '', fn ($query) => $query->where('branch_id', (int) $branchId))
            ->when($status !== 'all' && $status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('po_number', 'like', $like)
                        ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', $like));
                });
            })
            ->with(['supplier', 'branch', 'user'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.purchase-orders.index', [
            'business' => $business,
            'orders' => $orders,
            'branches' => $this->accessibleBranches($context),
            'filters' => ['q' => $search, 'status' => $status, 'branch_id' => $branchId],
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'purchases.create');

        return view('tenant.purchase-orders.form', [
            'business' => $context->business(),
            'order' => null,
            'branches' => $this->accessibleBranches($context),
            'suppliers' => Supplier::query()
                ->where('business_id', $context->businessId())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'products' => Product::query()
                ->where('business_id', $context->businessId())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request, TenantContext $context, PurchaseOrderService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'purchases.create');

        $business = $context->business();

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'supplier_id' => [
                'nullable', 'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.batch_number' => ['nullable', 'string', 'max:100'],
            'items.*.expiry_date' => ['nullable', 'date'],
        ], [
            'items.required' => 'Add at least one item to the purchase order.',
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        if (! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => 'Goods cannot be received into an inactive branch.',
            ]);
        }

        $lines = $this->buildLines($context->businessId(), $data['items'], false);

        $order = $service->create(
            $context->businessId(),
            $branch->id,
            $request->user(),
            isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            $data['note'] ?? null,
            $lines
        );

        return redirect()->route('purchase-orders.show', $order)
            ->with('status', 'Purchase order '.$order->po_number.' saved as draft. Receive it to add the stock.');
    }

    public function show(TenantContext $context, PurchaseOrder $purchaseOrder): View
    {
        $this->authorizeAction($context, 'purchases.view');
        $this->authorizeRecord($context, $purchaseOrder->business_id);
        $this->authorizeBranch($context, (int) $purchaseOrder->branch_id);

        $purchaseOrder->load(['items', 'supplier', 'branch', 'user', 'receiver']);

        return view('tenant.purchase-orders.show', [
            'business' => $context->business(),
            'order' => $purchaseOrder,
        ]);
    }

    public function edit(TenantContext $context, PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        $this->authorizeAction($context, 'purchases.edit');
        $this->authorizeRecord($context, $purchaseOrder->business_id);
        $this->authorizeBranch($context, (int) $purchaseOrder->branch_id);

        if (! $purchaseOrder->isDraft()) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->withErrors(['order' => 'Only draft purchase orders can be changed.']);
        }

        $purchaseOrder->load('items');

        return view('tenant.purchase-orders.form', [
            'business' => $context->business(),
            'order' => $purchaseOrder,
            'branches' => $this->accessibleBranches($context),
            'suppliers' => Supplier::query()
                ->where('business_id', $context->businessId())
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $purchaseOrder->supplier_id))
                ->orderBy('name')
                ->get(),
            'products' => Product::query()
                ->where('business_id', $context->businessId())
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $purchaseOrder->items->pluck('product_id')))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(Request $request, TenantContext $context, PurchaseOrder $purchaseOrder, PurchaseOrderService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'purchases.edit');
        $this->authorizeRecord($context, $purchaseOrder->business_id);
        $this->authorizeBranch($context, (int) $purchaseOrder->branch_id);

        $data = $this->validateLines($request, $context->businessId());
        $lines = $this->buildLines($context->businessId(), $data['items'], true);

        $service->update(
            $purchaseOrder,
            isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            $data['note'] ?? null,
            $lines
        );

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('status', 'Purchase order '.$purchaseOrder->po_number.' updated.');
    }

    public function receive(Request $request, TenantContext $context, PurchaseOrder $purchaseOrder, PurchaseOrderService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'purchases.edit');
        $this->authorizeRecord($context, $purchaseOrder->business_id);
        $this->authorizeBranch($context, (int) $purchaseOrder->branch_id);

        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $quantities = [];

        foreach (($data['items'] ?? []) as $itemId => $quantity) {
            $quantities[(int) $itemId] = $quantity;
        }

        $service->receive($purchaseOrder, $request->user(), $quantities);
        $purchaseOrder->refresh();

        $message = $purchaseOrder->isFullyReceived()
            ? 'Purchase order '.$purchaseOrder->po_number.' received. Stock added to the branch.'
            : 'Purchase order '.$purchaseOrder->po_number.' partially received. Stock added for the received quantities.';

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('status', $message);
    }

    public function cancel(TenantContext $context, PurchaseOrder $purchaseOrder, PurchaseOrderService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'purchases.edit');
        $this->authorizeRecord($context, $purchaseOrder->business_id);
        $this->authorizeBranch($context, (int) $purchaseOrder->branch_id);

        $service->cancel($purchaseOrder);

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('status', 'Purchase order '.$purchaseOrder->po_number.' cancelled.');
    }

    public function destroy(TenantContext $context, PurchaseOrder $purchaseOrder, PurchaseOrderService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'purchases.delete');
        $this->authorizeRecord($context, $purchaseOrder->business_id);
        $this->authorizeBranch($context, (int) $purchaseOrder->branch_id);

        $number = $purchaseOrder->po_number;
        $service->delete($purchaseOrder);

        return redirect()->route('purchase-orders.index')
            ->with('status', 'Draft purchase order '.$number.' deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateLines(Request $request, int $businessId): array
    {
        return $request->validate([
            'supplier_id' => [
                'nullable', 'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('business_id', $businessId)),
            ],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.batch_number' => ['nullable', 'string', 'max:100'],
            'items.*.expiry_date' => ['nullable', 'date'],
        ], [
            'items.required' => 'Add at least one item to the purchase order.',
        ]);
    }

    /**
     * @param  array<int, array{product_id?: mixed, quantity?: mixed, unit_cost?: mixed}>  $rows
     * @return array<int, array{product_id: int, product_name: string, sku: string, unit: string, quantity: float, unit_cost: float}>
     */
    private function buildLines(int $businessId, array $rows, bool $allowInactive): array
    {
        $prepared = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $productId = $row['product_id'] ?? null;
            $quantity = $row['quantity'] ?? null;
            $unitCost = $row['unit_cost'] ?? null;

            if (($productId === null || $productId === '') && ($quantity === null || $quantity === '') && ($unitCost === null || $unitCost === '')) {
                continue;
            }

            if ($productId === null || $productId === '') {
                throw ValidationException::withMessages([
                    'items' => 'Select a product for every item row. Remove empty rows.',
                ]);
            }

            $product = Product::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereKey((int) $productId)
                ->first();

            if ($product === null || (! $allowInactive && ! $product->is_active)) {
                throw ValidationException::withMessages([
                    'items' => 'A selected product is not available in this business.',
                ]);
            }

            if (isset($seen[$product->id])) {
                throw ValidationException::withMessages([
                    'items' => 'Each product can appear only once in a purchase order.',
                ]);
            }

            $seen[$product->id] = true;

            if ($quantity === null || $quantity === '' || (float) $quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Enter a quantity more than zero for '.$product->name.'.',
                ]);
            }

            if ($unitCost === null || $unitCost === '') {
                throw ValidationException::withMessages([
                    'items' => 'Enter a unit cost for '.$product->name.'.',
                ]);
            }

            $prepared[] = [
                'product_id' => $product->id,
                'variant_id' => isset($row['variant_id']) && $row['variant_id'] !== '' ? (int) $row['variant_id'] : null,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'quantity' => round((float) $quantity, 3),
                'unit_cost' => round((float) $unitCost, 2),
                'batch_number' => $row['batch_number'] ?? null,
                'expiry_date' => $row['expiry_date'] ?? null,
            ];
        }

        if ($prepared === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one item to the purchase order.',
            ]);
        }

        return $prepared;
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
