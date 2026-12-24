<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockTransferController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'inventory.view');

        $business = $context->business();

        $transfers = StockTransfer::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), function ($query) use ($context) {
                $ids = $context->branchIds() ?? [];
                $query->where(fn ($inner) => $inner->whereIn('from_branch_id', $ids)->orWhereIn('to_branch_id', $ids));
            })
            ->with(['fromBranch', 'toBranch', 'user'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate(15);

        return view('tenant.transfers.index', [
            'business' => $business,
            'transfers' => $transfers,
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'inventory.transfer');

        return view('tenant.transfers.form', [
            'business' => $context->business(),
            'branches' => Branch::query()
                ->where('business_id', $context->businessId())
                ->where('is_active', true)
                ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
            'products' => Product::query()
                ->where('business_id', $context->businessId())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request, TenantContext $context, StockTransferService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.transfer');

        $businessId = $context->businessId();

        $data = $request->validate([
            'from_branch_id' => ['required', 'integer'],
            'to_branch_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
        ], [
            'items.required' => 'Add at least one product to transfer.',
        ]);

        $from = $this->findBranch($context, (int) $data['from_branch_id']);
        $to = $this->findBranch($context, (int) $data['to_branch_id']);
        $this->authorizeBranch($context, $from->id);
        $this->authorizeBranch($context, $to->id);

        $lines = [];
        $seen = [];

        foreach ($data['items'] as $row) {
            $productId = $row['product_id'] ?? null;
            $quantity = $row['quantity'] ?? null;

            if (($productId === null || $productId === '') && ($quantity === null || $quantity === '')) {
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
                ->where('is_active', true)
                ->whereKey((int) $productId)
                ->first();

            if ($product === null) {
                throw ValidationException::withMessages([
                    'items' => 'A selected product is not available in this business.',
                ]);
            }

            if (isset($seen[$product->id])) {
                throw ValidationException::withMessages([
                    'items' => 'Each product can appear only once in a transfer.',
                ]);
            }

            $seen[$product->id] = true;

            if ($quantity === null || $quantity === '' || (float) $quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Enter a quantity more than zero for '.$product->name.'.',
                ]);
            }

            $lines[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'quantity' => round((float) $quantity, 3),
            ];
        }

        if ($lines === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to transfer.',
            ]);
        }

        $transfer = $service->transfer(
            $businessId,
            $from,
            $to,
            $request->user(),
            $data['note'] ?? null,
            $lines
        );

        return redirect()->route('transfers.show', $transfer)
            ->with('status', 'Transfer '.$transfer->transfer_number.' completed.');
    }

    public function show(TenantContext $context, StockTransfer $stockTransfer): View
    {
        $this->authorizeAction($context, 'inventory.view');
        $this->authorizeRecord($context, $stockTransfer->business_id);

        $canSee = $context->canAccessBranch((int) $stockTransfer->from_branch_id)
            || $context->canAccessBranch((int) $stockTransfer->to_branch_id);

        abort_unless($canSee, 403);

        $stockTransfer->load(['items', 'fromBranch', 'toBranch', 'user']);

        return view('tenant.transfers.show', [
            'business' => $context->business(),
            'transfer' => $stockTransfer,
        ]);
    }
}
