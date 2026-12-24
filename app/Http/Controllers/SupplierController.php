<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupplierController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'suppliers.view');

        $business = $context->business();
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $suppliers = Supplier::query()
            ->where('business_id', $business->id)
            ->withCount('purchaseOrders')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('mobile', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.suppliers.index', [
            'business' => $business,
            'suppliers' => $suppliers,
            'filters' => ['q' => $search, 'status' => $status],
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'suppliers.create');

        return view('tenant.suppliers.form', [
            'business' => $context->business(),
            'supplier' => null,
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'suppliers.create');

        $business = $context->business();
        $data = $this->validated($request, $business->id);

        $supplier = new Supplier([
            'name' => $data['name'],
            'contact_person' => $data['contact_person'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);
        $supplier->business_id = $business->id;
        $supplier->save();

        return redirect()->route('suppliers.index')->with('status', 'Supplier "'.$supplier->name.'" added.');
    }

    public function edit(TenantContext $context, Supplier $supplier): View
    {
        $this->authorizeAction($context, 'suppliers.edit');
        $this->authorizeRecord($context, $supplier->business_id);

        return view('tenant.suppliers.form', [
            'business' => $context->business(),
            'supplier' => $supplier,
        ]);
    }

    public function update(Request $request, TenantContext $context, Supplier $supplier): RedirectResponse
    {
        $this->authorizeAction($context, 'suppliers.edit');
        $this->authorizeRecord($context, $supplier->business_id);

        $business = $context->business();
        $data = $this->validated($request, $business->id, $supplier);

        $supplier->name = $data['name'];
        $supplier->contact_person = $data['contact_person'] ?? null;
        $supplier->mobile = $data['mobile'] ?? null;
        $supplier->email = $data['email'] ?? null;
        $supplier->address = $data['address'] ?? null;
        $supplier->notes = $data['notes'] ?? null;
        $supplier->is_active = $request->boolean('is_active');
        $supplier->save();

        return redirect()->route('suppliers.index')->with('status', 'Supplier "'.$supplier->name.'" updated.');
    }

    public function destroy(TenantContext $context, Supplier $supplier): RedirectResponse
    {
        $this->authorizeAction($context, 'suppliers.delete');
        $this->authorizeRecord($context, $supplier->business_id);

        $hasOrders = PurchaseOrder::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('supplier_id', $supplier->id)
            ->exists();

        if ($hasOrders) {
            throw ValidationException::withMessages([
                'supplier' => 'This supplier has purchase orders and cannot be deleted. Set it inactive instead.',
            ]);
        }

        $name = $supplier->name;
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('status', 'Supplier "'.$name.'" deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, int $businessId, ?Supplier $supplier = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('suppliers', 'name')
                    ->where(fn ($query) => $query->where('business_id', $businessId))
                    ->ignore($supplier?->id),
            ],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
