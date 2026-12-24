<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Customer;
use App\Services\FinanceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'customers.view');

        $business = $context->business();
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $customers = Customer::query()
            ->where('business_id', $business->id)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.customers.index', [
            'business' => $business,
            'customers' => $customers,
            'filters' => ['q' => $search, 'status' => $status],
            'layout' => $this->usesPosLayout($context) ? 'layouts.pos' : 'layouts.app',
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'customers.create');

        return view('tenant.customers.form', [
            'business' => $context->business(),
            'customer' => null,
            'priceLists' => \App\Models\PriceList::query()->where('business_id', $context->businessId())->orderBy('name')->get(),
            'layout' => $this->usesPosLayout($context) ? 'layouts.pos' : 'layouts.app',
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'customers.create');

        $business = $context->business();
        $data = $this->validated($request, $business->id);

        $customer = new Customer([
            'name' => $data['name'],
            'mobile' => $data['mobile'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'customer_group' => $data['customer_group'] ?? null,
            'price_list_id' => $data['price_list_id'] ?? null,
            'credit_limit' => $data['credit_limit'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);
        $customer->business_id = $business->id;
        $customer->save();

        if ($request->boolean('select_for_pos')) {
            app(\App\Services\CartService::class)->setCustomer($customer->id);

            return back()->with('status', 'Customer "'.$customer->name.'" added.');
        }

        return redirect()->route('customers.index')->with('status', 'Customer "'.$customer->name.'" added.');
    }

    public function show(TenantContext $context, Customer $customer): View
    {
        $this->authorizeAction($context, 'customers.view');
        $this->authorizeRecord($context, $customer->business_id);

        $customer->load(['payments' => fn ($q) => $q->orderByDesc('paid_at')]);

        return view('tenant.customers.show', [
            'layout' => $this->usesPosLayout($context) ? 'layouts.pos' : 'layouts.app',
            'business' => $context->business(),
            'customer' => $customer,
        ]);
    }

    public function edit(TenantContext $context, Customer $customer): View
    {
        $this->authorizeAction($context, 'customers.edit');
        $this->authorizeRecord($context, $customer->business_id);

        return view('tenant.customers.form', [
            'business' => $context->business(),
            'customer' => $customer,
            'priceLists' => \App\Models\PriceList::query()->where('business_id', $context->businessId())->orderBy('name')->get(),
            'layout' => $this->usesPosLayout($context) ? 'layouts.pos' : 'layouts.app',
        ]);
    }

    private function usesPosLayout(TenantContext $context): bool
    {
        return $context->isPosInterface() || (bool) session('pos_mode', false);
    }

    public function update(Request $request, TenantContext $context, Customer $customer): RedirectResponse
    {
        $this->authorizeAction($context, 'customers.edit');
        $this->authorizeRecord($context, $customer->business_id);

        $business = $context->business();
        $data = $this->validated($request, $business->id, $customer);

        $customer->name = $data['name'];
        $customer->mobile = $data['mobile'] ?? null;
        $customer->email = $data['email'] ?? null;
        $customer->address = $data['address'] ?? null;
        $customer->customer_group = $data['customer_group'] ?? null;
        $customer->price_list_id = $data['price_list_id'] ?? null;
        $customer->credit_limit = $data['credit_limit'] ?? 0;
        $customer->is_active = $request->boolean('is_active');
        $customer->save();

        return redirect()->route('customers.index')->with('status', 'Customer "'.$customer->name.'" updated.');
    }

    public function destroy(TenantContext $context, Customer $customer): RedirectResponse
    {
        $this->authorizeAction($context, 'customers.delete');
        $this->authorizeRecord($context, $customer->business_id);

        $hasSales = \App\Models\Sale::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('customer_id', $customer->id)
            ->exists();

        if ($hasSales) {
            throw ValidationException::withMessages([
                'customer' => 'This customer has sales and cannot be deleted. Set it inactive instead.',
            ]);
        }

        $name = $customer->name;
        $customer->delete();

        return redirect()->route('customers.index')->with('status', 'Customer "'.$name.'" deleted.');
    }

    private function validated(Request $request, int $businessId, ?Customer $customer = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('customers', 'name')
                    ->where(fn ($query) => $query->where('business_id', $businessId))
                    ->ignore($customer?->id),
            ],
            'mobile' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'customer_group' => ['nullable', 'string', 'max:50'],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')->where(fn ($q) => $q->where('business_id', $businessId))],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
    }
}
