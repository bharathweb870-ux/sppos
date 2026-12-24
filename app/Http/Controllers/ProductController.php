<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Brand;
use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeDefinition;
use App\Models\ProductAttributeValue;
use App\Models\ProductBundle;
use App\Models\ProductImportLog;
use App\Models\ProductRecipe;
use App\Models\ProductUnit;
use App\Models\SaleItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\IndustryProfileService;
use App\Services\PlanEntitlements;
use App\Services\StockService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    use UsesTenantAccess;

    public function __construct(
        private readonly PlanEntitlements $entitlements,
        private readonly IndustryProfileService $profiles,
    ) {
    }

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'products.view');

        $business = $context->business();
        $businessId = (int) $business->id;
        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->query('category_id');
        $brandId = $request->query('brand_id');
        $status = (string) $request->query('status', 'all');
        $productType = (string) $request->query('product_type', 'all');
        $stockStatus = (string) $request->query('stock_status', 'all');
        $businessTypeId = $request->query('business_type_id');

        $branchIds = Branch::query()
            ->where('business_id', $businessId)
            ->when($context->hasBranchRestriction(), fn ($q) => $q->whereIn('id', $context->branchIds() ?? []))
            ->pluck('id')
            ->all();

        $products = Product::query()
            ->where('business_id', $businessId)
            ->with(['category', 'brand', 'businessType', 'baseUnit'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('barcode', 'like', $like);
                });
            })
            ->when($categoryId !== null && $categoryId !== '', fn ($query) => $query->where('category_id', (int) $categoryId))
            ->when($brandId !== null && $brandId !== '', fn ($query) => $query->where('brand_id', (int) $brandId))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($productType !== 'all' && $productType !== '', fn ($query) => $query->where('product_type', $productType))
            ->when($businessTypeId !== null && $businessTypeId !== '', fn ($query) => $query->where('business_type_id', (int) $businessTypeId))
            ->when($stockStatus === 'in_stock', function ($query) use ($businessId, $branchIds) {
                $query->whereRaw(
                    'COALESCE((select SUM(sb.quantity) from stock_balances sb where sb.product_id = products.id and sb.business_id = ?'.($branchIds !== [] ? ' and sb.branch_id in ('.implode(',', array_map('intval', $branchIds)).')' : '').'), 0) > 0',
                    [$businessId]
                );
            })
            ->when($stockStatus === 'out_of_stock', function ($query) use ($businessId, $branchIds) {
                $query->whereRaw(
                    'COALESCE((select SUM(sb.quantity) from stock_balances sb where sb.product_id = products.id and sb.business_id = ?'.($branchIds !== [] ? ' and sb.branch_id in ('.implode(',', array_map('intval', $branchIds)).')' : '').'), 0) <= 0',
                    [$businessId]
                );
            })
            ->when($stockStatus === 'low_stock', function ($query) use ($businessId, $branchIds) {
                $query->where('low_stock_threshold', '>', 0)->whereRaw(
                    'COALESCE((select SUM(sb.quantity) from stock_balances sb where sb.product_id = products.id and sb.business_id = ?'.($branchIds !== [] ? ' and sb.branch_id in ('.implode(',', array_map('intval', $branchIds)).')' : '').'), 0) <= products.low_stock_threshold',
                    [$businessId]
                );
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.products.index', [
            'business' => $business,
            'products' => $products,
            'categories' => Category::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'brands' => Brand::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'businessTypes' => $business->business_type_id
                ? BusinessType::query()->whereKey($business->business_type_id)->get()
                : collect(),
            'productTypes' => $this->productTypesFor($business),
            'profile' => $this->profiles->forBusiness($business),
            'filters' => [
                'q' => $search, 'category_id' => $categoryId, 'brand_id' => $brandId,
                'status' => $status, 'product_type' => $productType, 'stock_status' => $stockStatus,
                'business_type_id' => $businessTypeId,
            ],
            'entitlements' => $this->entitlements,
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'products.create');

        return $this->formView($context, null);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'products.create');

        $business = $context->business();
        $data = $this->validated($request, $business);

        if (! $this->entitlements->canAddProduct($business)) {
            throw ValidationException::withMessages([
                'name' => 'Your current plan does not allow more products. Upgrade your plan to add more.',
            ]);
        }

        $profile = $this->profiles->forBusiness($business);
        $productType = $data['product_type'] ?? ($profile['default_product_type'] ?? 'standard');
        $trackStock = $request->has('track_stock')
            ? $request->boolean('track_stock')
            : ! (in_array($productType, ['service', 'prepared_food'], true) || ! empty($profile['features']['non_stock']));

        $product = DB::transaction(function () use ($data, $request, $business, $productType, $trackStock) {
            $product = new Product([
                'category_id' => $data['category_id'] ?? null,
                'brand_id' => $data['brand_id'] ?? null,
                'business_type_id' => $business->business_type_id,
                'supplier_id' => $data['supplier_id'] ?? null,
                'name' => $data['name'],
                'sku' => ($data['sku'] ?? null) ?: $this->nextSku($business),
                'barcode' => ($data['barcode'] ?? null) ?: null,
                'description' => $data['description'] ?? null,
                'unit' => ($data['unit'] ?? null) ?: 'pcs',
                'unit_id' => $data['unit_id'] ?? null,
                'purchase_unit_id' => $data['purchase_unit_id'] ?? null,
                'selling_unit_id' => $data['selling_unit_id'] ?? null,
                'product_type' => $productType,
                'cost_price' => $data['cost_price'] ?? 0,
                'selling_price' => $data['selling_price'],
                'wholesale_price' => $data['wholesale_price'] ?? null,
                'min_selling_price' => $data['min_selling_price'] ?? null,
                'tax_rate' => $data['tax_rate'] ?? 0,
                'is_discount_eligible' => $request->has('is_discount_eligible') ? $request->boolean('is_discount_eligible') : true,
                'is_tax_exempt' => $request->boolean('is_tax_exempt'),
                'track_stock' => $trackStock,
                'low_stock_threshold' => $data['low_stock_threshold'] ?? 0,
                'max_stock' => $data['max_stock'] ?? null,
                'warranty_months' => $data['warranty_months'] ?? null,
                'is_active' => $request->boolean('is_active', true),
            ]);
            $product->business_id = $business->id;
            $product->save();

            $this->saveImage($request, $product, (int) $business->id);
            $this->saveAttributes($request, $product, $business);
            $this->saveBundles($request, $product, $business);
            $this->saveProductUnits($request, $product, $business);

            return $product;
        });

        return redirect()->route('products.edit', $product)->with('status', 'Product "'.$product->name.'" added. Add stock so you can sell it.');
    }

    public function edit(TenantContext $context, Product $product): View
    {
        $this->authorizeAction($context, 'products.edit');
        $this->authorizeRecord($context, $product->business_id);

        return $this->formView($context, $product);
    }

    public function update(Request $request, TenantContext $context, Product $product): RedirectResponse
    {
        $this->authorizeAction($context, 'products.edit');
        $this->authorizeRecord($context, $product->business_id);

        $business = $context->business();
        $data = $this->validated($request, $business, $product);

        DB::transaction(function () use ($data, $request, $product, $business) {
            $product->category_id = $data['category_id'] ?? null;
            $product->brand_id = $data['brand_id'] ?? null;
            $product->business_type_id = $business->business_type_id;
            $product->supplier_id = $data['supplier_id'] ?? null;
            $product->name = $data['name'];
            $product->sku = ($data['sku'] ?? null) ?: $product->sku;
            $product->barcode = ($data['barcode'] ?? null) ?: null;
            $product->description = $data['description'] ?? null;
            $product->unit = ($data['unit'] ?? null) ?: 'pcs';
            $product->unit_id = $data['unit_id'] ?? null;
            $product->purchase_unit_id = $data['purchase_unit_id'] ?? null;
            $product->selling_unit_id = $data['selling_unit_id'] ?? null;
            $product->product_type = $data['product_type'] ?? $product->product_type;
            $product->cost_price = $data['cost_price'] ?? 0;
            $product->selling_price = $data['selling_price'];
            $product->wholesale_price = $data['wholesale_price'] ?? null;
            $product->min_selling_price = $data['min_selling_price'] ?? null;
            $product->tax_rate = $data['tax_rate'] ?? 0;
            $product->is_discount_eligible = $request->has('is_discount_eligible')
                ? $request->boolean('is_discount_eligible')
                : $product->is_discount_eligible;
            $product->is_tax_exempt = $request->boolean('is_tax_exempt');
            $product->track_stock = $request->has('track_stock')
                ? $request->boolean('track_stock')
                : (in_array($product->product_type, ['service', 'prepared_food'], true) ? false : $product->track_stock);
            $product->low_stock_threshold = $data['low_stock_threshold'] ?? 0;
            $product->max_stock = $data['max_stock'] ?? null;
            $product->warranty_months = $data['warranty_months'] ?? null;
            $product->is_active = $request->boolean('is_active');
            $product->save();

            $this->saveImage($request, $product, (int) $business->id);
            $this->saveAttributes($request, $product, $business);
            $this->saveBundles($request, $product, $business);
            $this->saveProductUnits($request, $product, $business);
        });

        return redirect()->route('products.edit', $product)->with('status', 'Product "'.$product->name.'" updated.');
    }

    public function destroy(TenantContext $context, Product $product): RedirectResponse
    {
        $this->authorizeAction($context, 'products.delete');
        $this->authorizeRecord($context, $product->business_id);

        $hasSales = SaleItem::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('product_id', $product->id)
            ->exists();

        $hasMovements = StockMovement::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('product_id', $product->id)
            ->exists();

        if ($hasSales || $hasMovements) {
            throw ValidationException::withMessages([
                'product' => 'This product has sales or stock history. Set it inactive instead of deleting it.',
            ]);
        }

        $name = $product->name;

        ProductAttributeValue::query()->withoutGlobalScope('business')->where('product_id', $product->id)->delete();
        ProductBundle::query()->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where(function ($q) use ($product) {
                $q->where('bundle_product_id', $product->id)->orWhere('component_product_id', $product->id);
            })->delete();
        ProductUnit::query()->withoutGlobalScope('business')->where('product_id', $product->id)->delete();

        StockBalance::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('product_id', $product->id)
            ->delete();

        if ($product->image_path) {
            Storage::disk('local')->delete($product->image_path);
        }

        $product->delete();

        return redirect()->route('products.index')->with('status', 'Product "'.$name.'" deleted.');
    }

    public function adjustStock(Request $request, TenantContext $context, Product $product, StockService $stock): RedirectResponse
    {
        $this->authorizeAction($context, 'inventory.adjust');
        $this->authorizeRecord($context, $product->business_id);

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:255'],
            'movement_type' => ['nullable', 'string', Rule::in(['adjustment', 'opening_stock', 'damaged', 'sale_return'])],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        if (! $branch->is_active) {
            throw ValidationException::withMessages(['branch_id' => 'Stock cannot be added to an inactive branch.']);
        }

        $stock->change(
            $context->businessId(),
            $branch->id,
            $product->id,
            '+'.number_format((float) $data['quantity'], 3, '.', ''),
            $data['movement_type'] ?? 'adjustment',
            [
                'user_id' => $request->user()->id,
                'reason' => $data['reason'] ?? null,
                'product_name' => $product->name,
                'unit' => $product->unit,
            ]
        );

        return redirect()->route('products.edit', $product)
            ->with('status', 'Stock added to "'.$product->name.'" at '.$branch->name.'.');
    }

    /**
     * Serve a product image from private storage to the business members.
     */
    public function image(TenantContext $context, Product $product): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeRecord($context, $product->business_id);
        abort_unless(
            $context->isSet() && ($context->hasPermission('sales.create') || $context->hasPermission('products.view')),
            403
        );

        abort_if(empty($product->image_path), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($product->image_path), 404);

        return $disk->response($product->image_path);
    }

    public function export(Request $request, TenantContext $context): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeAction($context, 'products.export');
        $businessId = (int) $context->businessId();

        $products = Product::query()
            ->where('business_id', $businessId)
            ->with(['category', 'brand', 'baseUnit'])
            ->orderBy('name')
            ->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="products-'.date('Y-m-d').'.csv"',
        ];

        return response()->streamDownload(function () use ($products) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $this->importHeaders());
            foreach ($products as $product) {
                fputcsv($out, [
                    $product->name,
                    $product->sku,
                    $product->barcode,
                    $product->description,
                    $product->category?->name,
                    $product->brand?->name,
                    $product->baseUnit?->abbreviation ?? $product->unit,
                    $product->product_type,
                    $product->cost_price,
                    $product->selling_price,
                    $product->wholesale_price,
                    $product->min_selling_price,
                    $product->tax_rate,
                    $product->low_stock_threshold,
                    $product->max_stock,
                    $product->track_stock ? '1' : '0',
                    $product->is_active ? '1' : '0',
                ]);
            }
            fclose($out);
        }, 'products-'.date('Y-m-d').'.csv', $headers);
    }

    public function importTemplate(TenantContext $context): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeAction($context, 'products.view');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, $this->importHeaders());
            fputcsv($out, [
                'Sample Product', 'SKU-1001', '1234567890123', 'Sample description', '', '',
                'pcs', 'standard', '100.00', '150.00', '', '120.00', '0', '5', '', '1', '1',
            ]);
            fclose($out);
        }, 'product-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importForm(TenantContext $context): View
    {
        $this->authorizeAction($context, 'products.create');

        return view('tenant.products.import', [
            'business' => $context->business(),
            'headers' => $this->importHeaders(),
        ]);
    }

    public function importPreview(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'products.create');
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
        ]);

        $business = $context->business();
        $businessId = (int) $business->id;
        $path = $request->file('file')->getRealPath();
        $rows = $this->parseCsv((string) $path);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The CSV file has no product rows.']);
        }

        $preview = $this->buildPreview($rows, $businessId, $business);
        $token = (string) Str::uuid();
        session(['product_import_'.$token => [
            'filename' => $request->file('file')->getClientOriginalName(),
            'rows' => $preview['rows'],
        ]]);

        return view('tenant.products.import-preview', [
            'business' => $business,
            'token' => $token,
            'filename' => $request->file('file')->getClientOriginalName(),
            'rows' => $preview['rows'],
            'summary' => $preview['summary'],
        ]);
    }

    public function importConfirm(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'products.create');
        $data = $request->validate(['token' => ['required', 'string', 'max:64']]);

        $sessionKey = 'product_import_'.$data['token'];
        $payload = session($sessionKey);
        if (! is_array($payload)) {
            throw ValidationException::withMessages(['file' => 'The import preview expired. Upload the CSV file again.']);
        }

        $business = $context->business();
        $businessId = (int) $business->id;
        $imported = 0;
        $updated = 0;
        $errors = [];
        $errorRows = 0;

        foreach ($payload['rows'] as $row) {
            if ($row['action'] === 'error') {
                $errorRows++;
                $errors[] = ['row' => $row['line'], 'errors' => $row['errors']];
                continue;
            }

            try {
                DB::transaction(function () use ($row, $business, $businessId, &$imported, &$updated) {
                    $existing = $row['product_id'] !== null
                        ? Product::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($row['product_id'])->first()
                        : null;

                    if ($existing !== null) {
                        $this->applyImportRow($existing, $row['data'], $businessId, true, $business);
                        $updated++;
                    } else {
                        $product = new Product();
                        $product->business_id = $businessId;
                        $this->applyImportRow($product, $row['data'], $businessId, false, $business);
                        $imported++;
                    }
                });
            } catch (\Throwable $e) {
                $errorRows++;
                $errors[] = ['row' => $row['line'], 'errors' => [$e->getMessage()]];
            }
        }

        $log = new ProductImportLog([
            'user_id' => $request->user()?->id,
            'filename' => $payload['filename'] ?? null,
            'total_rows' => count($payload['rows']),
            'imported_rows' => $imported,
            'updated_rows' => $updated,
            'error_rows' => $errorRows,
            'errors' => $errors,
        ]);
        $log->business_id = $businessId;
        $log->save();

        session()->forget($sessionKey);

        $message = 'Import finished: '.$imported.' created, '.$updated.' updated, '.$errorRows.' row(s) had errors.';
        if ($errors !== []) {
            $message .= ' Review the import report for invalid rows.';
        }

        return redirect()->route('products.index')->with('status', $message);
    }

    private function formView(TenantContext $context, ?Product $product): View
    {
        $business = $context->business();
        $businessId = (int) $business->id;

        $branches = Branch::query()
            ->where('business_id', $businessId)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $balances = $product !== null
            ? StockBalance::query()
                ->where('business_id', $businessId)
                ->where('product_id', $product->id)
                ->whereIn('branch_id', $branches->pluck('id'))
                ->get()
                ->keyBy('branch_id')
            : collect();

        $attributeDefinitions = ProductAttributeDefinition::query()
            ->withoutGlobalScope('business')
            ->where('is_active', true)
            ->where(function ($q) use ($businessId) {
                $q->where('business_id', $businessId)->orWhereNull('business_id');
            })
            ->orderBy('name')
            ->get();

        $attributeValues = $product !== null
            ? ProductAttributeValue::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('product_id', $product->id)
                ->pluck('value', 'attribute_definition_id')
            : collect();

        $productUnits = $product !== null
            ? ProductUnit::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('product_id', $product->id)
                ->with('unit')->get()
            : collect();

        $bundles = $product !== null
            ? ProductBundle::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('bundle_product_id', $product->id)
                ->with('component')->get()
            : collect();

        $recipe = $product !== null
            ? ProductRecipe::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('product_id', $product->id)
                ->withCount('items')->first()
            : null;

        return view('tenant.products.form', [
            'business' => $business,
            'product' => $product,
            'categories' => Category::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'brands' => Brand::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'businessType' => $business->business_type_id
                ? BusinessType::query()->find($business->business_type_id)
                : null,
            'recipe' => $recipe,
            'productTypes' => $this->productTypesFor($business),
            'units' => Unit::query()
                ->withoutGlobalScope('business')
                ->where('is_active', true)
                ->where(function ($q) use ($businessId) {
                    $q->where('business_id', $businessId)->orWhereNull('business_id');
                })
                ->orderBy('category')->orderBy('name')->get(),
            'attributeDefinitions' => $attributeDefinitions,
            'attributeValues' => $attributeValues,
            'productUnits' => $productUnits,
            'bundles' => $bundles,
            'otherProducts' => Product::query()->where('business_id', $businessId)
                ->when($product !== null, fn ($q) => $q->where('id', '!=', $product->id))
                ->orderBy('name')->get(),
            'profile' => $this->profiles->forBusiness($business),
            'settings' => BusinessSetting::query()->where('business_id', $businessId)->first(),
            'balances' => $balances,
            'branches' => $branches,
            'canAdjust' => $context->hasPermission('inventory.adjust'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Business $business, ?Product $product = null): array
    {
        $businessId = (int) $business->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'sku' => [
                'nullable', 'string', 'max:64',
                Rule::unique('products', 'sku')
                    ->where(fn ($query) => $query->where('business_id', $businessId))
                    ->ignore($product?->id),
            ],
            'barcode' => [
                'nullable', 'string', 'max:64',
                Rule::unique('products', 'barcode')
                    ->where(fn ($query) => $query->where('business_id', $businessId))
                    ->ignore($product?->id),
            ],
            'category_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query->where('business_id', $businessId)),
            ],
            'brand_id' => [
                'nullable', 'integer',
                Rule::exists('brands', 'id')->where(fn ($query) => $query->where('business_id', $businessId)),
            ],
            'supplier_id' => [
                'nullable', 'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('business_id', $businessId)),
            ],
            'business_type_id' => ['nullable', 'integer', Rule::exists('business_types', 'id')],
            'product_type' => ['nullable', 'string', Rule::in(array_keys($this->productTypesFor($business)))],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['nullable', 'string', 'max:20'],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'purchase_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'selling_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'min_selling_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_discount_eligible' => ['nullable', 'boolean'],
            'is_tax_exempt' => ['nullable', 'boolean'],
            'track_stock' => ['nullable', 'boolean'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'max_stock' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'attributes' => ['nullable', 'array'],
            'attributes.*' => ['nullable', 'string', 'max:500'],
            'bundles' => ['nullable', 'array'],
            'bundles.*.component_product_id' => ['nullable', 'integer'],
            'bundles.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'product_units' => ['nullable', 'array'],
            'product_units.*.unit_id' => ['nullable', 'integer'],
            'product_units.*.conversion_factor' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'product_units.*.is_purchase' => ['nullable', 'boolean'],
            'product_units.*.is_selling' => ['nullable', 'boolean'],
        ]);

        $submittedType = $data['business_type_id'] ?? null;
        if ($submittedType !== null && (int) $submittedType !== (int) $business->business_type_id) {
            throw ValidationException::withMessages([
                'business_type_id' => 'Products can only use your active business type.',
            ]);
        }

        if (! empty($data['min_selling_price']) && bccomp((string) $data['min_selling_price'], (string) $data['selling_price'], 2) > 0) {
            throw ValidationException::withMessages([
                'min_selling_price' => 'Minimum selling price cannot be more than the selling price.',
            ]);
        }

        if (! empty($data['wholesale_price']) && bccomp((string) $data['wholesale_price'], (string) $data['selling_price'], 2) > 0) {
            throw ValidationException::withMessages([
                'wholesale_price' => 'Wholesale price cannot be more than the selling price.',
            ]);
        }

        return $data;
    }

    /**
     * Product types offered for this business. Prepared Food is limited to
     * business profiles whose product_types list includes prepared_food.
     *
     * @return array<string, string>
     */
    private function productTypesFor(Business $business): array
    {
        $types = Product::TYPES;
        $profile = $this->profiles->forBusiness($business);

        if (! in_array('prepared_food', $profile['product_types'] ?? [], true)) {
            unset($types['prepared_food']);
        }

        return $types;
    }

    private function saveAttributes(Request $request, Product $product, Business $business): void
    {
        if (! $request->has('attributes')) {
            return;
        }

        $input = (array) $request->input('attributes', []);
        $businessId = (int) $business->id;

        $allowed = ProductAttributeDefinition::query()
            ->withoutGlobalScope('business')
            ->where('is_active', true)
            ->where(function ($q) use ($businessId) {
                $q->where('business_id', $businessId)->orWhereNull('business_id');
            })
            ->pluck('id')
            ->all();

        foreach ($input as $definitionId => $value) {
            $definitionId = (int) $definitionId;
            if (! in_array($definitionId, $allowed, true)) {
                continue;
            }

            $value = trim((string) $value);
            if ($value === '') {
                ProductAttributeValue::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('product_id', $product->id)
                    ->where('attribute_definition_id', $definitionId)
                    ->delete();
                continue;
            }

            ProductAttributeValue::query()->updateOrCreate(
                [
                    'business_id' => $businessId,
                    'product_id' => $product->id,
                    'attribute_definition_id' => $definitionId,
                ],
                ['value' => $value]
            );
        }
    }

    private function saveBundles(Request $request, Product $product, Business $business): void
    {
        if (! $request->has('bundles')) {
            return;
        }

        $businessId = (int) $business->id;
        $rows = (array) $request->input('bundles', []);

        ProductBundle::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('bundle_product_id', $product->id)
            ->delete();

        $seen = [];
        foreach ($rows as $row) {
            $componentId = isset($row['component_product_id']) ? (int) $row['component_product_id'] : 0;
            $quantity = $row['quantity'] ?? null;
            if ($componentId <= 0 && ($quantity === null || $quantity === '')) {
                continue;
            }
            if ($componentId <= 0) {
                throw ValidationException::withMessages(['bundles' => 'Select a component product for every bundle row.']);
            }
            if ($componentId === (int) $product->id) {
                throw ValidationException::withMessages(['bundles' => 'A bundle cannot contain itself.']);
            }
            if (isset($seen[$componentId])) {
                throw ValidationException::withMessages(['bundles' => 'Each component can appear only once in a bundle.']);
            }
            $seen[$componentId] = true;

            $component = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereKey($componentId)
                ->first();

            if ($component === null) {
                throw ValidationException::withMessages(['bundles' => 'A bundle component is not in this business.']);
            }

            $qty = number_format((float) ($quantity ?? 1), 3, '.', '');
            if (bccomp($qty, '0', 3) <= 0) {
                throw ValidationException::withMessages(['bundles' => 'Bundle component quantity must be more than zero.']);
            }

            $bundle = new ProductBundle([
                'bundle_product_id' => $product->id,
                'component_product_id' => $component->id,
                'quantity' => $qty,
            ]);
            $bundle->business_id = $businessId;
            $bundle->save();
        }
    }

    private function saveProductUnits(Request $request, Product $product, Business $business): void
    {
        if (! $request->has('product_units')) {
            return;
        }

        $businessId = (int) $business->id;
        $rows = (array) $request->input('product_units', []);

        ProductUnit::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('product_id', $product->id)
            ->delete();

        $seen = [];
        foreach ($rows as $row) {
            $unitId = isset($row['unit_id']) ? (int) $row['unit_id'] : 0;
            $factor = $row['conversion_factor'] ?? null;
            if ($unitId <= 0 && ($factor === null || $factor === '')) {
                continue;
            }
            if ($unitId <= 0) {
                throw ValidationException::withMessages(['product_units' => 'Select a unit for every conversion row.']);
            }
            if (isset($seen[$unitId])) {
                throw ValidationException::withMessages(['product_units' => 'Each unit can appear only once for a product.']);
            }
            $seen[$unitId] = true;

            $unit = Unit::query()->withoutGlobalScope('business')
                ->where('is_active', true)
                ->where(function ($q) use ($businessId) {
                    $q->where('business_id', $businessId)->orWhereNull('business_id');
                })
                ->whereKey($unitId)
                ->first();

            if ($unit === null) {
                throw ValidationException::withMessages(['product_units' => 'Select a valid unit for this business.']);
            }

            $factor = number_format((float) ($factor ?? 1), 6, '.', '');
            if (bccomp($factor, '0', 6) <= 0) {
                throw ValidationException::withMessages(['product_units' => 'Unit conversion factor must be more than zero.']);
            }

            $productUnit = new ProductUnit([
                'product_id' => $product->id,
                'unit_id' => $unit->id,
                'conversion_factor' => $factor,
                'is_purchase' => ! empty($row['is_purchase']),
                'is_selling' => ! empty($row['is_selling']),
                'is_base' => (int) $product->unit_id === (int) $unit->id,
            ]);
            $productUnit->business_id = $businessId;
            $productUnit->save();
        }
    }

    private function saveImage(Request $request, Product $product, int $businessId): void
    {
        if (! $request->hasFile('image')) {
            return;
        }

        $file = $request->file('image');
        $extension = $file->extension() ?: 'jpg';
        $path = $file->storeAs(
            'products/'.$businessId,
            'product_'.$product->id.'_'.Str::random(12).'.'.$extension,
            'local'
        );

        if ($product->image_path) {
            Storage::disk('local')->delete($product->image_path);
        }

        $product->image_path = $path;
        $product->save();
    }

    private function nextSku(Business $business): string
    {
        $number = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->count() + 1;

        do {
            $sku = 'SKU-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $exists = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('sku', $sku)
                ->exists();
            $number++;
        } while ($exists);

        return $sku;
    }

    /**
     * @return array<int, string>
     */
    private function importHeaders(): array
    {
        return [
            'name', 'sku', 'barcode', 'description', 'category', 'brand', 'unit', 'product_type',
            'cost_price', 'selling_price', 'wholesale_price', 'min_selling_price', 'tax_rate',
            'low_stock_threshold', 'max_stock', 'track_stock', 'is_active',
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        $headers = null;
        $rows = [];
        $line = 0;

        while (($data = fgetcsv($handle)) !== false) {
            $line++;
            if ($data === [null] || $data === false) {
                continue;
            }
            if ($line === 1) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]);
                $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $data);
                continue;
            }

            if ($headers === null) {
                continue;
            }

            if (implode('', array_map('trim', $data)) === '') {
                continue;
            }

            $row = ['__line' => (string) $line];
            foreach ($headers as $index => $header) {
                if ($header === '') {
                    continue;
                }
                $row[$header] = isset($data[$index]) ? trim((string) $data[$index]) : '';
            }
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, array<string, string>>  $rawRows
     * @return array{rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    private function buildPreview(array $rawRows, int $businessId, Business $business): array
    {
        $allowedTypes = $this->productTypesFor($business);
        $categories = Category::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)->get()->keyBy(fn ($c) => strtolower($c->name));
        $brands = Brand::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)->get()->keyBy(fn ($b) => strtolower($b->name));
        $existingBySku = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)->whereNotNull('sku')->get()->keyBy(fn ($p) => strtolower((string) $p->sku));
        $existingByBarcode = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)->whereNotNull('barcode')->where('barcode', '!=', '')
            ->get()->keyBy(fn ($p) => (string) $p->barcode);

        $rows = [];
        $seenSkus = [];
        $seenBarcodes = [];
        $summary = ['create' => 0, 'update' => 0, 'error' => 0];

        foreach ($rawRows as $raw) {
            $line = (int) ($raw['__line'] ?? 0);
            $errors = [];

            $name = trim((string) ($raw['name'] ?? ''));
            if ($name === '') {
                $errors[] = 'Product name is required.';
            }

            $selling = trim((string) ($raw['selling_price'] ?? ''));
            if ($selling === '' || ! is_numeric($selling) || (float) $selling < 0) {
                $errors[] = 'Selling price must be a number zero or more.';
            }

            foreach (['cost_price', 'wholesale_price', 'min_selling_price'] as $field) {
                $value = trim((string) ($raw[$field] ?? ''));
                if ($value !== '' && (! is_numeric($value) || (float) $value < 0)) {
                    $errors[] = ucfirst(str_replace('_', ' ', $field)).' must be a number zero or more.';
                }
            }

            $tax = trim((string) ($raw['tax_rate'] ?? ''));
            if ($tax !== '' && (! is_numeric($tax) || (float) $tax < 0 || (float) $tax > 100)) {
                $errors[] = 'Tax rate must be between 0 and 100.';
            }

            $low = trim((string) ($raw['low_stock_threshold'] ?? ''));
            if ($low !== '' && (! is_numeric($low) || (float) $low < 0)) {
                $errors[] = 'Low stock threshold must be a number zero or more.';
            }

            $max = trim((string) ($raw['max_stock'] ?? ''));
            if ($max !== '' && (! is_numeric($max) || (float) $max < 0)) {
                $errors[] = 'Maximum stock must be a number zero or more.';
            }

            $type = trim((string) ($raw['product_type'] ?? 'standard'));
            if ($type === '') {
                $type = 'standard';
            }
            if (! array_key_exists($type, Product::TYPES)) {
                $errors[] = 'Product type "'.$type.'" is not supported.';
            } elseif (! array_key_exists($type, $allowedTypes)) {
                $errors[] = 'Product type "'.$type.'" is not supported for this business type.';
            }

            $categoryId = null;
            $categoryName = trim((string) ($raw['category'] ?? ''));
            if ($categoryName !== '') {
                $category = $categories->get(strtolower($categoryName));
                if ($category === null) {
                    $errors[] = 'Category "'.$categoryName.'" was not found in this business.';
                } else {
                    $categoryId = $category->id;
                }
            }

            $brandId = null;
            $brandName = trim((string) ($raw['brand'] ?? ''));
            if ($brandName !== '') {
                $brand = $brands->get(strtolower($brandName));
                if ($brand === null) {
                    $errors[] = 'Brand "'.$brandName.'" was not found in this business.';
                } else {
                    $brandId = $brand->id;
                }
            }

            $sku = trim((string) ($raw['sku'] ?? ''));
            $barcode = trim((string) ($raw['barcode'] ?? ''));
            $productId = null;
            $action = 'create';

            if ($sku !== '') {
                $skuKey = strtolower($sku);
                if (isset($seenSkus[$skuKey])) {
                    $errors[] = 'Duplicate SKU in this file: '.$sku.'.';
                }
                $seenSkus[$skuKey] = true;

                $existing = $existingBySku->get($skuKey);
                if ($existing !== null) {
                    $productId = $existing->id;
                    $action = 'update';
                }
            }

            if ($barcode !== '') {
                if (isset($seenBarcodes[$barcode])) {
                    $errors[] = 'Duplicate barcode in this file: '.$barcode.'.';
                }
                $seenBarcodes[$barcode] = true;

                $existingBarcodeProduct = $existingByBarcode->get($barcode);
                if ($existingBarcodeProduct !== null && ($productId === null || (int) $existingBarcodeProduct->id !== (int) $productId)) {
                    $errors[] = 'Barcode '.$barcode.' is already used by another product.';
                }
            }

            if ($errors !== []) {
                $action = 'error';
            }

            $summary[$action]++;

            $rows[] = [
                'line' => $line,
                'action' => $action,
                'product_id' => $productId,
                'errors' => $errors,
                'data' => [
                    'name' => $name,
                    'sku' => $sku !== '' ? $sku : null,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'description' => trim((string) ($raw['description'] ?? '')) ?: null,
                    'category_id' => $categoryId,
                    'brand_id' => $brandId,
                    'unit' => trim((string) ($raw['unit'] ?? '')) ?: 'pcs',
                    'product_type' => $type,
                    'cost_price' => $this->decimalOrZero($raw['cost_price'] ?? ''),
                    'selling_price' => $this->decimalOrZero($raw['selling_price'] ?? ''),
                    'wholesale_price' => $this->nullableDecimal($raw['wholesale_price'] ?? ''),
                    'min_selling_price' => $this->nullableDecimal($raw['min_selling_price'] ?? ''),
                    'tax_rate' => $this->decimalOrZero($raw['tax_rate'] ?? ''),
                    'low_stock_threshold' => $this->decimalOrZero($raw['low_stock_threshold'] ?? ''),
                    'max_stock' => $this->nullableDecimal($raw['max_stock'] ?? ''),
                    'track_stock' => $this->parseBool($raw['track_stock'] ?? '1'),
                    'is_active' => $this->parseBool($raw['is_active'] ?? '1'),
                ],
            ];
        }

        return ['rows' => $rows, 'summary' => $summary];
    }

    private function applyImportRow(Product $product, array $data, int $businessId, bool $isUpdate, ?Business $business = null): void
    {
        $product->name = $data['name'];
        if ($data['sku'] !== null) {
            $product->sku = $data['sku'];
        } elseif (! $isUpdate) {
            $product->sku = $this->nextSkuForBusiness($businessId);
        }
        $product->barcode = $data['barcode'];
        $product->description = $data['description'];
        $product->category_id = $data['category_id'];
        $product->brand_id = $data['brand_id'];
        $product->unit = $data['unit'];
        $product->product_type = $data['product_type'];
        $product->cost_price = $data['cost_price'];
        $product->selling_price = $data['selling_price'];
        $product->wholesale_price = $data['wholesale_price'];
        $product->min_selling_price = $data['min_selling_price'];
        $product->tax_rate = $data['tax_rate'];
        $product->low_stock_threshold = $data['low_stock_threshold'];
        $product->max_stock = $data['max_stock'];
        $product->track_stock = $data['track_stock'] && ! in_array($data['product_type'], ['service', 'prepared_food'], true);
        $product->is_active = $data['is_active'];
        if ($business !== null) {
            $product->business_id = $businessId;
            $product->business_type_id = $business->business_type_id;
        }
        $product->save();
    }

    private function nextSkuForBusiness(int $businessId): string
    {
        $number = Product::query()->withoutGlobalScope('business')->where('business_id', $businessId)->count() + 1;

        do {
            $sku = 'SKU-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $exists = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('sku', $sku)->exists();
            $number++;
        } while ($exists);

        return $sku;
    }

    private function decimalOrZero(string $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : '0.00';
    }

    private function nullableDecimal(string $value): ?string
    {
        return $value !== '' && is_numeric($value) ? number_format((float) $value, 2, '.', '') : null;
    }

    private function parseBool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'y', 'active'], true);
    }
}
