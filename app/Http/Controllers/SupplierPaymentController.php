<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\FinanceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupplierPaymentController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.view');

        $business = $context->business();
        $payments = SupplierPayment::query()
            ->where('business_id', $business->id)
            ->with(['supplier', 'purchaseOrder', 'branch', 'payer'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.supplier-payments.index', [
            'business' => $business,
            'payments' => $payments,
        ]);
    }

    public function create(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.create');

        $supplierId = $request->query('supplier_id');
        $supplier = null;
        if ($supplierId) {
            $supplier = Supplier::query()->where('business_id', $context->businessId())->find($supplierId);
        }

        $orders = PurchaseOrder::query()
            ->where('business_id', $context->businessId())
            ->when($supplier, fn ($q) => $q->where('supplier_id', $supplier->id))
            ->orderByDesc('id')
            ->get();

        return view('tenant.supplier-payments.form', [
            'business' => $context->business(),
            'supplier' => $supplier,
            'suppliers' => Supplier::query()->where('business_id', $context->businessId())->where('is_active', true)->orderBy('name')->get(),
            'orders' => $orders,
            'branches' => $this->accessibleBranches($context),
        ]);
    }

    public function store(Request $request, TenantContext $context, FinanceService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'finance.create');

        $business = $context->business();
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'purchase_order_id' => ['nullable', 'integer'],
            'branch_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'method' => ['required', 'string', 'in:cash,card,bank,mobile'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $supplier = Supplier::query()->where('business_id', $business->id)->find($data['supplier_id']);
        if ($supplier === null) {
            throw ValidationException::withMessages(['supplier_id' => 'Supplier not found.']);
        }

        $poId = $data['purchase_order_id'] ?? null;
        if ($poId) {
            $po = PurchaseOrder::query()
                ->where('business_id', $business->id)
                ->find($poId);
            if ($po === null || (int) $po->supplier_id !== (int) $supplier->id) {
                throw ValidationException::withMessages(['purchase_order_id' => 'Purchase order does not belong to this supplier.']);
            }
        }

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        $service->recordSupplierPayment(
            $business->id,
            $supplier->id,
            $poId ? (int) $poId : null,
            $branch->id,
            $request->user(),
            (float) $data['amount'],
            $data['method'],
            $data['reference'] ?? null,
            $data['note'] ?? null
        );

        return redirect()->route('supplier-payments.index')->with('status', 'Supplier payment recorded.');
    }

    private function accessibleBranches(TenantContext $context)
    {
        return \App\Models\Branch::query()
            ->where('business_id', $context->businessId())
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }
}
