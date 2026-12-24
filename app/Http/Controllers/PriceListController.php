<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PriceListController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'price_lists.view');
        $business = $context->business();

        return view('tenant.price-lists.index', [
            'business' => $business,
            'lists' => PriceList::query()
                ->where('business_id', $business->id)
                ->withCount('items')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'price_lists.manage');

        return $this->formView($context, null);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'price_lists.manage');
        $business = $context->business();
        $data = $this->validated($request, (int) $business->id);
        $items = $this->validatedItems($request, (int) $business->id);

        $list = DB::transaction(function () use ($data, $items, $request, $business) {
            $list = new PriceList([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_default' => $request->boolean('is_default'),
                'is_active' => $request->boolean('is_active', true),
                'effective_from' => $data['effective_from'] ?? null,
                'effective_to' => $data['effective_to'] ?? null,
            ]);
            $list->business_id = $business->id;
            $list->save();

            $this->saveItems($list, $items);

            if ($list->is_default) {
                PriceList::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
                    ->where('id', '!=', $list->id)
                    ->update(['is_default' => false]);
            }

            return $list;
        });

        return redirect()->route('price-lists.index')->with('status', 'Price list "'.$list->name.'" created.');
    }

    public function edit(TenantContext $context, PriceList $priceList): View
    {
        $this->authorizeAction($context, 'price_lists.manage');
        $this->authorizeRecord($context, $priceList->business_id);

        return $this->formView($context, $priceList);
    }

    public function update(Request $request, TenantContext $context, PriceList $priceList): RedirectResponse
    {
        $this->authorizeAction($context, 'price_lists.manage');
        $this->authorizeRecord($context, $priceList->business_id);
        $businessId = (int) $context->businessId();
        $data = $this->validated($request, $businessId, $priceList->id);
        $items = $this->validatedItems($request, $businessId);

        DB::transaction(function () use ($priceList, $data, $items, $request, $businessId) {
            $priceList->name = $data['name'];
            $priceList->description = $data['description'] ?? null;
            $priceList->is_default = $request->boolean('is_default');
            $priceList->is_active = $request->boolean('is_active');
            $priceList->effective_from = $data['effective_from'] ?? null;
            $priceList->effective_to = $data['effective_to'] ?? null;
            $priceList->save();

            PriceListItem::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('price_list_id', $priceList->id)
                ->delete();

            $this->saveItems($priceList, $items);

            if ($priceList->is_default) {
                PriceList::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('id', '!=', $priceList->id)
                    ->update(['is_default' => false]);
            }
        });

        return redirect()->route('price-lists.index')->with('status', 'Price list "'.$priceList->name.'" updated.');
    }

    public function destroy(TenantContext $context, PriceList $priceList): RedirectResponse
    {
        $this->authorizeAction($context, 'price_lists.manage');
        $this->authorizeRecord($context, $priceList->business_id);

        $inUse = Customer::query()->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('price_list_id', $priceList->id)
            ->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'price_list' => 'Customers are assigned to this price list. Change those customers first.',
            ]);
        }

        $name = $priceList->name;
        PriceListItem::query()->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('price_list_id', $priceList->id)
            ->delete();
        $priceList->delete();

        return redirect()->route('price-lists.index')->with('status', 'Price list "'.$name.'" deleted.');
    }

    private function formView(TenantContext $context, ?PriceList $list): View
    {
        $businessId = (int) $context->businessId();

        return view('tenant.price-lists.form', [
            'business' => $context->business(),
            'priceList' => $list,
            'items' => $list !== null
                ? PriceListItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('price_list_id', $list->id)
                    ->orderBy('product_id')
                    ->orderBy('min_quantity')
                    ->get()
                : collect(),
            'products' => Product::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'variants' => ProductVariant::query()->where('business_id', $businessId)->with('product')->orderBy('product_id')->get(),
        ]);
    }

    private function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('price_lists', 'name')->where(fn ($q) => $q->where('business_id', $businessId))->ignore($ignoreId),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function validatedItems(Request $request, int $businessId): array
    {
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.min_quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'items.*.max_quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $rows = [];
        $seen = [];

        foreach ($data['items'] ?? [] as $index => $row) {
            $productId = $row['product_id'] ?? null;
            $price = $row['price'] ?? null;

            if (($productId === null || $productId === '') && ($price === null || $price === '')) {
                continue;
            }

            if ($productId === null || $productId === '') {
                throw ValidationException::withMessages(['items' => 'Select a product for every price row.']);
            }

            $product = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereKey((int) $productId)
                ->first();

            if ($product === null) {
                throw ValidationException::withMessages(['items' => 'A selected product is not in this business.']);
            }

            if ($price === null || $price === '') {
                throw ValidationException::withMessages(['items' => 'Enter a price for '.$product->name.'.']);
            }

            $variantId = isset($row['variant_id']) && $row['variant_id'] !== '' ? (int) $row['variant_id'] : null;
            if ($variantId !== null) {
                $variantOk = ProductVariant::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('product_id', $product->id)
                    ->whereKey($variantId)
                    ->exists();
                if (! $variantOk) {
                    throw ValidationException::withMessages(['items' => 'A selected variant does not belong to its product.']);
                }
            }

            $min = number_format((float) ($row['min_quantity'] ?? 1), 3, '.', '');
            $max = isset($row['max_quantity']) && $row['max_quantity'] !== '' ? number_format((float) $row['max_quantity'], 3, '.', '') : null;

            if ($max !== null && bccomp($max, $min, 3) < 0) {
                throw ValidationException::withMessages(['items' => 'Maximum quantity must be more than or equal to minimum quantity for '.$product->name.'.']);
            }

            $key = $product->id.'|'.($variantId ?? 0).'|'.$min.'|'.($max ?? '');
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['items' => 'Duplicate quantity tier for '.$product->name.'.']);
            }
            $seen[$key] = true;

            $rows[] = [
                'product_id' => $product->id,
                'variant_id' => $variantId,
                'min_quantity' => $min,
                'max_quantity' => $max,
                'price' => number_format((float) $price, 2, '.', ''),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function saveItems(PriceList $list, array $items): void
    {
        foreach ($items as $row) {
            $item = new PriceListItem([
                'price_list_id' => $list->id,
                'product_id' => $row['product_id'],
                'variant_id' => $row['variant_id'],
                'min_quantity' => $row['min_quantity'],
                'max_quantity' => $row['max_quantity'],
                'price' => $row['price'],
            ]);
            $item->business_id = $list->business_id;
            $item->save();
        }
    }
}
