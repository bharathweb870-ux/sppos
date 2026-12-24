<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Services\FinanceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerPaymentController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.view');

        $business = $context->business();
        $payments = CustomerPayment::query()
            ->where('business_id', $business->id)
            ->with(['customer', 'branch', 'receiver'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.customer-payments.index', [
            'business' => $business,
            'payments' => $payments,
        ]);
    }

    public function create(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.create');

        $customerId = $request->query('customer_id');
        $customer = null;
        if ($customerId) {
            $customer = Customer::query()
                ->where('business_id', $context->businessId())
                ->find($customerId);
        }

        return view('tenant.customer-payments.form', [
            'business' => $context->business(),
            'customer' => $customer,
            'customers' => Customer::query()->where('business_id', $context->businessId())->where('is_active', true)->orderBy('name')->get(),
            'branches' => $this->accessibleBranches($context),
        ]);
    }

    public function store(Request $request, TenantContext $context, FinanceService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'finance.create');

        $business = $context->business();
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'method' => ['required', 'string', 'in:cash,card,bank,mobile'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $customer = Customer::query()
            ->where('business_id', $business->id)
            ->find($data['customer_id']);
        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => 'Customer not found.']);
        }

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        $service->recordCustomerPayment(
            $business->id,
            $customer->id,
            $branch->id,
            $request->user(),
            (float) $data['amount'],
            $data['method'],
            $data['reference'] ?? null,
            $data['note'] ?? null
        );

        return redirect()->route('customer-payments.index')->with('status', 'Customer payment recorded.');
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
