<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Services\ModuleAccessService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SerialController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly ModuleAccessService $access) {}

    private function ensureModule(TenantContext $context, string $action = 'view', ?int $branchId = null): void
    {
        $this->access->authorize($context, 'mobile_shop', $action, $branchId);
    }

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'mobile_shop.view');
        $this->ensureModule($context);

        $business = $context->business();
        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));
        $branchId = $request->query('branch_id');

        $serials = ProductSerial::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->when(is_string($branchId) && $branchId !== '', fn ($q) => $q->where('branch_id', (int) $branchId))
            ->when($status !== 'all' && $status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('serial_number', 'like', $like)
                        ->orWhere('imei', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->withoutGlobalScope('business')->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                });
            })
            ->with(['product', 'branch', 'variant'])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('tenant.serials.index', [
            'business' => $business,
            'serials' => $serials,
            'status' => $status,
            'search' => $search,
            'branches' => Branch::query()->where('business_id', $business->id)->orderBy('name')->get(),
            'statuses' => ProductSerial::STATUSES,
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'mobile_shop.manage');
        $this->ensureModule($context, 'manage');

        return view('tenant.serials.form', [
            'business' => $context->business(),
            'serial' => null,
            'products' => Product::query()->where('business_id', $context->businessId())->where('is_active', true)->orderBy('name')->get(),
            'branches' => Branch::query()->where('business_id', $context->businessId())->orderBy('name')->get(),
            'variants' => ProductVariant::query()->where('business_id', $context->businessId())->with('product')->orderBy('product_id')->get(),
            'suppliers' => Supplier::query()->where('business_id', $context->businessId())->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'mobile_shop.manage');
        $this->ensureModule($context, 'manage');

        $business = $context->business();
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where(fn ($q) => $q->where('business_id', $business->id))],
            'variant_id' => ['nullable', 'integer'],
            'branch_id' => ['required', 'integer'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where(fn ($q) => $q->where('business_id', $business->id))],
            'serial_number' => [
                'required', 'string', 'max:120',
                Rule::unique('product_serials', 'serial_number')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'imei' => [
                'nullable', 'string', 'max:120',
                Rule::unique('product_serials', 'imei')->where(fn ($q) => $q->where('business_id', $business->id)),
            ],
            'purchase_reference' => ['nullable', 'string', 'max:60'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'warranty_start' => ['nullable', 'date'],
            'warranty_end' => ['nullable', 'date', 'after_or_equal:warranty_start'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);
        $this->ensureModule($context, 'manage', $branch->id);

        $variantId = null;
        if (! empty($data['variant_id'])) {
            $variant = ProductVariant::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('product_id', $data['product_id'])
                ->whereKey((int) $data['variant_id'])
                ->first();
            if ($variant === null) {
                throw ValidationException::withMessages(['variant_id' => 'Select a variant of the selected product.']);
            }
            $variantId = $variant->id;
        }

        $serial = new ProductSerial([
            'product_id' => $data['product_id'],
            'variant_id' => $variantId,
            'branch_id' => $branch->id,
            'supplier_id' => $data['supplier_id'] ?? null,
            'serial_number' => $data['serial_number'],
            'imei' => $data['imei'] ?? null,
            'status' => ProductSerial::STATUS_IN_STOCK,
            'purchase_reference' => $data['purchase_reference'] ?? null,
            'cost_price' => $data['cost_price'] ?? null,
            'selling_price' => $data['selling_price'] ?? null,
            'warranty_start' => $data['warranty_start'] ?? null,
            'warranty_end' => $data['warranty_end'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        $serial->business_id = $business->id;
        $serial->save();

        return redirect()->route('serials.index')->with('status', 'Serial '.$serial->serial_number.' registered.');
    }

    public function updateStatus(Request $request, TenantContext $context, ProductSerial $serial): RedirectResponse
    {
        $this->authorizeAction($context, 'mobile_shop.manage');
        $this->authorizeRecord($context, $serial->business_id);
        $this->authorizeBranch($context, (int) $serial->branch_id);
        $this->ensureModule($context, 'manage', (int) $serial->branch_id);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(ProductSerial::STATUSES))],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($serial->status === ProductSerial::STATUS_SOLD) {
            throw ValidationException::withMessages([
                'status' => 'A sold serial cannot change status. Process a sale return first.',
            ]);
        }

        if ($data['status'] === ProductSerial::STATUS_SOLD) {
            throw ValidationException::withMessages([
                'status' => 'Use POS checkout to sell a serial.',
            ]);
        }

        $serial->status = $data['status'];
        if (array_key_exists('notes', $data)) {
            $serial->notes = $data['notes'];
        }
        $serial->save();

        return redirect()->route('serials.index')->with('status', 'Serial '.$serial->serial_number.' status updated.');
    }

    public function destroy(TenantContext $context, ProductSerial $serial): RedirectResponse
    {
        $this->authorizeAction($context, 'mobile_shop.manage');
        $this->ensureModule($context, 'manage');
        $this->authorizeRecord($context, $serial->business_id);
        $this->authorizeBranch($context, (int) $serial->branch_id);
        $this->ensureModule($context, 'manage', (int) $serial->branch_id);

        if ($serial->status === ProductSerial::STATUS_SOLD) {
            return redirect()->route('serials.index')->withErrors(['serial' => 'Sold serials cannot be deleted.']);
        }

        $serial->delete();

        return redirect()->route('serials.index')->with('status', 'Serial deleted.');
    }
}
