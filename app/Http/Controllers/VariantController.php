<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\StockMovement;
use App\Services\ModuleAccessService;
use App\Services\VariantGenerator;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VariantController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly ModuleAccessService $access, private readonly VariantGenerator $generator) {}

    private function ensure(TenantContext $c, string $action = 'view', ?int $branchId = null): void
    {
        $this->access->authorize($c, 'clothing', $action, $branchId);
    }

    public function index(Request $r, TenantContext $c): View
    {
        $this->authorizeAction($c, 'clothing.view');
        $this->ensure($c);
        $b = $c->business();
        $variants = ProductVariant::query()->where('business_id', $b->id)->with('product')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('tenant.variants.index', ['business' => $b, 'variants' => $variants]);
    }

    public function create(TenantContext $c): View
    {
        $this->authorizeAction($c, 'clothing.manage');
        $this->ensure($c, 'manage');

        return view('tenant.variants.form', [
            'business' => $c->business(),
            'variant' => null,
            'products' => Product::query()->where('business_id', $c->businessId())->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $r, TenantContext $c): RedirectResponse
    {
        $this->authorizeAction($c, 'clothing.manage');
        $this->ensure($c, 'manage');
        $b = $c->business();
        $d = $r->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where(fn ($q) => $q->where('business_id', $b->id))],
            'size' => ['nullable', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:40'],
            'attributes' => ['nullable', 'array'],
            'attributes.*' => ['nullable', 'string', 'max:120'],
            'sku' => [
                'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'sku')->where(fn ($q) => $q->where('business_id', $b->id)->whereNull('deleted_at')),
            ],
            'barcode' => [
                'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'barcode')->where(fn ($q) => $q->where('business_id', $b->id)->whereNull('deleted_at')),
            ],
            'price_adjustment' => ['nullable', 'numeric'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $attributes = $d['attributes'] ?? [];
        $size = (string) ($d['size'] ?? '');
        $color = (string) ($d['color'] ?? '');

        if ($attributes === [] && $size !== '' && ! isset($attributes['Size'])) {
            $attributes['Size'] = $size;
        }
        if ($attributes === [] && $color !== '' && ! isset($attributes['Color'])) {
            $attributes['Color'] = $color;
        }

        if ($size === '' && $color === '' && $attributes === []) {
            $size = '';
            $color = '';
        } elseif ($size === '' && $color === '') {
            $normalized = [];
            foreach ($attributes as $key => $value) {
                $normalized[(string) $key] = (string) $value;
            }
            $keyForCombo = ProductVariant::combinationKeyFor($normalized);
            [$size, $color] = $this->generator->deriveSizeAndColor($normalized, $keyForCombo);
        }

        $combinationKey = ProductVariant::combinationKeyFor($attributes, $size, $color);

        $duplicate = ProductVariant::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $b->id)
            ->where('product_id', $d['product_id'])
            ->where(function ($query) use ($combinationKey, $size, $color) {
                $query->where('combination_key', $combinationKey)
                    ->orWhere(function ($inner) use ($size, $color) {
                        $inner->where('size', $size)->where('color', $color);
                    });
            })
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'size' => 'This variant combination already exists for the product.',
            ]);
        }

        $v = new ProductVariant([
            'product_id' => $d['product_id'],
            'size' => $size,
            'color' => $color,
            'attributes' => $attributes !== [] ? $attributes : null,
            'combination_key' => $combinationKey,
            'sku' => $d['sku'] ?? null,
            'barcode' => $d['barcode'] ?? null,
            'price_adjustment' => $d['price_adjustment'] ?? 0,
            'selling_price' => $d['selling_price'] ?? null,
            'cost_price' => $d['cost_price'] ?? null,
            'stock_quantity' => $d['stock_quantity'] ?? 0,
            'reorder_level' => $d['reorder_level'] ?? null,
            'is_active' => $d['is_active'] ?? true,
        ]);
        $v->business_id = $b->id;
        $v->save();

        $branch = \App\Models\Branch::query()
            ->where('business_id', $b->id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        if ($branch !== null) {
            ProductVariantStock::query()->updateOrCreate(
                [
                    'branch_id' => $branch->id,
                    'product_variant_id' => $v->id,
                ],
                [
                    'business_id' => $b->id,
                    'quantity' => $d['stock_quantity'] ?? 0,
                ]
            );
        }

        return redirect()->route('variants.index')->with('status', 'Variant added.');
    }

    public function generateForm(TenantContext $context): View
    {
        $this->authorizeAction($context, 'clothing.manage');
        $this->ensure($context, 'manage');

        return view('tenant.variants.generate', [
            'business' => $context->business(),
            'products' => Product::query()->where('business_id', $context->businessId())->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function generate(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'clothing.manage');
        $this->ensure($context, 'manage');

        $business = $context->business();
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where(fn ($q) => $q->where('business_id', $business->id))],
            'attributes_json' => ['required', 'string'],
            'stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'price_adjustment' => ['nullable', 'numeric'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $attributes = json_decode($data['attributes_json'], true);
        if (! is_array($attributes) || $attributes === []) {
            throw ValidationException::withMessages([
                'attributes_json' => 'Enter valid JSON, for example {"Size":["S","M"],"Color":["Black","Blue"]}.',
            ]);
        }

        $product = Product::query()->where('business_id', $business->id)->findOrFail($data['product_id']);

        $this->generator->generate($product, $attributes, [
            'stock_quantity' => $data['stock_quantity'] ?? 0,
            'price_adjustment' => $data['price_adjustment'] ?? 0,
            'selling_price' => $data['selling_price'] ?? null,
            'cost_price' => $data['cost_price'] ?? null,
        ]);

        return redirect()->route('variants.index')->with('status', 'Variants generated. Duplicate combinations were kept unchanged.');
    }

    public function allocateStock(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'clothing.manage');
        $this->ensure($context, 'manage');

        $business = $context->business();

        $data = $request->validate([
            'variant_id' => ['nullable', 'integer'],
            'product_variant_id' => ['nullable', 'integer'],
            'branch_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'numeric'],
            'amount' => ['nullable', 'numeric'],
            'adjustment' => ['nullable', 'numeric'],
            'mode' => ['nullable', 'string', 'in:add,set'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $variantId = ProductVariant::canonicalId((int) ($data['variant_id'] ?? $data['product_variant_id'] ?? 0));
        $variant = ProductVariant::query()
            ->where('business_id', $business->id)
            ->whereKey($variantId)
            ->firstOrFail();

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        $mode = (string) ($data['mode'] ?? 'add');
        $quantity = (string) ($data['quantity'] ?? $data['amount'] ?? $data['adjustment'] ?? 0);
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($mode === 'set' && strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'A reason of at least 5 characters is required when setting stock.',
            ]);
        }

        if ($reason === '') {
            $reason = 'Variant stock allocation';
        }

        DB::transaction(function () use ($business, $branch, $variant, $mode, $quantity, $reason, $request) {
            $stock = ProductVariantStock::query()
                ->where('business_id', $business->id)
                ->where('branch_id', $branch->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                $stock = new ProductVariantStock([
                    'business_id' => $business->id,
                    'branch_id' => $branch->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => 0,
                ]);
                $stock->save();

                $stock = ProductVariantStock::query()
                    ->whereKey($stock->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $before = (string) $stock->quantity;

            if ($mode === 'add') {
                $after = bcadd($before, $quantity, 3);
            } else {
                $after = $quantity;
            }

            if (bccomp($after, '0', 3) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stock cannot be negative.',
                ]);
            }

            $change = bcsub($after, $before, 3);

            $stock->quantity = $after;
            $stock->save();

            $variant->stock_quantity = (string) ProductVariantStock::query()
                ->where('product_variant_id', $variant->id)
                ->sum('quantity');
            $variant->save();

            $movement = new StockMovement([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->id,
                'user_id' => $request->user()?->id,
                'type' => 'adjustment',
                'quantity_change' => $change,
                'reference_type' => 'product_variant',
                'reference_id' => $variant->id,
                'reason' => $reason,
            ]);
            $movement->save();
        });

        return redirect()->route('variants.index')->with('status', 'Variant stock updated.');
    }

    public function destroy(TenantContext $c, ProductVariant $variant): RedirectResponse
    {
        $this->authorizeAction($c, 'clothing.manage');
        $this->ensure($c, 'manage');
        $this->authorizeRecord($c, $variant->business_id);
        $variant->delete();

        return redirect()->route('variants.index')->with('status', 'Variant deleted.');
    }
}
