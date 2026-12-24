<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Supplier;
use App\Services\ModuleAccessService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BatchController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly ModuleAccessService $access) {}

    private function ensure(TenantContext $c, string $action = 'view', ?int $branchId = null): void
    {
        $this->access->authorize($c, 'grocery', $action, $branchId);
    }

    public function index(Request $r, TenantContext $c): View
    {
        $this->authorizeAction($c, 'grocery.view');
        $this->ensure($c);
        $b = $c->business();
        $branchIds = $c->hasBranchRestriction() ? ($c->branchIds() ?? []) : null;
        $search = trim((string) $r->query('q', ''));
        $status = (string) $r->query('status', 'all');
        $branchId = $r->query('branch_id');

        $base = ProductBatch::query()->where('business_id', $b->id)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when(is_string($branchId) && $branchId !== '', fn ($q) => $q->where('branch_id', (int) $branchId));

        $expiredCount = (clone $base)->whereDate('expiry_date', '<', now()->toDateString())->where('quantity', '>', 0)->count();
        $nearCount = (clone $base)->whereDate('expiry_date', '>=', now()->toDateString())
            ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString())->where('quantity', '>', 0)->count();

        $batches = $base
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('batch_number', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->withoutGlobalScope('business')
                            ->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                });
            })
            ->when($status === 'expired', fn ($q) => $q->whereDate('expiry_date', '<', now()->toDateString()))
            ->when($status === 'near_expiry', fn ($q) => $q->whereDate('expiry_date', '>=', now()->toDateString())
                ->whereDate('expiry_date', '<=', now()->addDays(30)->toDateString()))
            ->when($status === 'ok', fn ($q) => $q->where(function ($inner) {
                $inner->whereNull('expiry_date')->orWhereDate('expiry_date', '>', now()->addDays(30)->toDateString());
            }))
            ->with(['product', 'branch', 'supplier', 'warehouse'])
            ->orderByDesc('expiry_date')
            ->paginate(20)
            ->withQueryString();

        return view('tenant.batches.index', [
            'business' => $b,
            'batches' => $batches,
            'expiredCount' => $expiredCount,
            'nearCount' => $nearCount,
            'filters' => ['q' => $search, 'status' => $status, 'branch_id' => $branchId],
            'branches' => Branch::query()->where('business_id', $b->id)->orderBy('name')->get(),
        ]);
    }

    public function create(TenantContext $c): View
    {
        $this->authorizeAction($c, 'grocery.manage');
        $this->ensure($c, 'manage');

        return view('tenant.batches.form', [
            'business' => $c->business(),
            'batch' => null,
            'products' => Product::query()->where('business_id', $c->businessId())->where('is_active', true)->orderBy('name')->get(),
            'branches' => Branch::query()->where('business_id', $c->businessId())->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('business_id', $c->businessId())->orderBy('name')->get(),
        ]);
    }

    public function store(Request $r, TenantContext $c): RedirectResponse
    {
        $this->authorizeAction($c, 'grocery.manage');
        $this->ensure($c, 'manage');
        $b = $c->business();
        $d = $r->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where(fn ($q) => $q->where('business_id', $b->id))],
            'branch_id' => ['required', 'integer'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where(fn ($q) => $q->where('business_id', $b->id))],
            'batch_number' => ['nullable', 'string', 'max:60'],
            'manufacturing_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'purchase_reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($d['manufacturing_date']) && ! empty($d['expiry_date']) && $d['manufacturing_date'] > $d['expiry_date']) {
            throw ValidationException::withMessages([
                'expiry_date' => 'Expiry date must be on or after the manufacturing date.',
            ]);
        }

        $branch = $this->findBranch($c, (int) $d['branch_id']);
        $this->authorizeBranch($c, $branch->id);
        $this->ensure($c, 'manage', $branch->id);

        $quantity = number_format((float) $d['quantity'], 3, '.', '');

        $batch = new ProductBatch([
            'product_id' => $d['product_id'],
            'branch_id' => $branch->id,
            'supplier_id' => $d['supplier_id'] ?? null,
            'batch_number' => $d['batch_number'] ?? null,
            'manufacturing_date' => $d['manufacturing_date'] ?? null,
            'expiry_date' => $d['expiry_date'] ?? null,
            'quantity' => $quantity,
            'received_quantity' => $quantity,
            'cost_price' => $d['cost_price'] ?? 0,
            'purchase_reference' => $d['purchase_reference'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);
        $batch->business_id = $b->id;
        $batch->save();

        return redirect()->route('batches.index')->with('status', 'Batch registered.');
    }

    public function destroy(TenantContext $c, ProductBatch $batch): RedirectResponse
    {
        $this->authorizeAction($c, 'grocery.manage');
        $this->ensure($c, 'manage');
        $this->authorizeRecord($c, $batch->business_id);
        $this->authorizeBranch($c, (int) $batch->branch_id);
        $this->ensure($c, 'manage', (int) $batch->branch_id);
        $batch->delete();

        return redirect()->route('batches.index')->with('status', 'Batch deleted.');
    }
}
