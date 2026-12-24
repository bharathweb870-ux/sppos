<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\RecipeItem;
use App\Models\Unit;
use App\Services\RecipeService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecipeController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly RecipeService $recipes)
    {
    }

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'recipes.view');
        $businessId = (int) $context->businessId();

        $recipes = ProductRecipe::query()
            ->where('business_id', $businessId)
            ->with(['product', 'items.ingredient', 'items.unit', 'yieldUnit'])
            ->orderByDesc('id')
            ->get();

        $costs = [];
        foreach ($recipes as $recipe) {
            $costs[$recipe->id] = $this->recipes->cost($recipe);
        }

        return view('tenant.recipes.index', [
            'business' => $context->business(),
            'recipes' => $recipes,
            'costs' => $costs,
        ]);
    }

    public function create(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'recipes.manage');
        $selectedProductId = (int) $request->query('product_id');

        return $this->formView($context, null, $selectedProductId > 0 ? $selectedProductId : null);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'recipes.manage');
        $business = $context->business();
        $data = $this->validated($request, (int) $business->id);
        $rows = $this->validatedItems($request, (int) $business->id, (int) $data['product_id']);

        $recipe = DB::transaction(function () use ($data, $rows, $request, $business) {
            $recipe = new ProductRecipe([
                'product_id' => $data['product_id'],
                'name' => $data['name'] ?? null,
                'yield_quantity' => $data['yield_quantity'] ?? 1,
                'yield_unit_id' => $data['yield_unit_id'] ?? null,
                'deduct_timing' => $data['deduct_timing'] ?? 'at_sale',
                'is_active' => $request->boolean('is_active', true),
                'notes' => $data['notes'] ?? null,
            ]);
            $recipe->business_id = $business->id;
            $recipe->save();

            $this->saveItems($recipe, $rows);

            return $recipe;
        });

        return redirect()->route('recipes.index')->with('status', 'Recipe saved for '.$recipe->product->name.'.');
    }

    public function edit(TenantContext $context, ProductRecipe $recipe): View
    {
        $this->authorizeAction($context, 'recipes.manage');
        $this->authorizeRecord($context, $recipe->business_id);

        return $this->formView($context, $recipe);
    }

    public function update(Request $request, TenantContext $context, ProductRecipe $recipe): RedirectResponse
    {
        $this->authorizeAction($context, 'recipes.manage');
        $this->authorizeRecord($context, $recipe->business_id);
        $businessId = (int) $context->businessId();
        $data = $this->validated($request, $businessId, $recipe->id);
        $rows = $this->validatedItems($request, $businessId, (int) $data['product_id']);

        DB::transaction(function () use ($recipe, $data, $rows, $request, $businessId) {
            $recipe->product_id = $data['product_id'];
            $recipe->name = $data['name'] ?? null;
            $recipe->yield_quantity = $data['yield_quantity'] ?? 1;
            $recipe->yield_unit_id = $data['yield_unit_id'] ?? null;
            $recipe->deduct_timing = $data['deduct_timing'] ?? 'at_sale';
            $recipe->is_active = $request->boolean('is_active');
            $recipe->notes = $data['notes'] ?? null;
            $recipe->save();

            RecipeItem::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('product_recipe_id', $recipe->id)
                ->delete();

            $this->saveItems($recipe, $rows);
        });

        return redirect()->route('recipes.index')->with('status', 'Recipe updated.');
    }

    public function destroy(TenantContext $context, ProductRecipe $recipe): RedirectResponse
    {
        $this->authorizeAction($context, 'recipes.manage');
        $this->authorizeRecord($context, $recipe->business_id);

        RecipeItem::query()->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where('product_recipe_id', $recipe->id)
            ->delete();
        $recipe->delete();

        return redirect()->route('recipes.index')->with('status', 'Recipe deleted.');
    }

    private function formView(TenantContext $context, ?ProductRecipe $recipe, ?int $selectedProductId = null): View
    {
        $businessId = (int) $context->businessId();

        return view('tenant.recipes.form', [
            'business' => $context->business(),
            'recipe' => $recipe,
            'selectedProductId' => $selectedProductId,
            'items' => $recipe !== null
                ? RecipeItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->where('product_recipe_id', $recipe->id)
                    ->orderBy('id')
                    ->get()
                : collect(),
            'products' => Product::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'units' => Unit::query()
                ->withoutGlobalScope('business')
                ->where(function ($q) use ($businessId) {
                    $q->where('business_id', $businessId)->orWhereNull('business_id');
                })
                ->where('is_active', true)
                ->orderBy('category')->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('business_id', $businessId)),
                Rule::unique('product_recipes', 'product_id')->where(fn ($q) => $q->where('business_id', $businessId))->ignore($ignoreId),
            ],
            'name' => ['nullable', 'string', 'max:150'],
            'yield_quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'yield_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'deduct_timing' => ['nullable', 'string', Rule::in(['at_sale', 'on_kitchen_complete'])],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function validatedItems(Request $request, int $businessId, int $finishedProductId): array
    {
        $rows = is_array($request->input('items')) ? $request->input('items') : [];
        $rows = array_values(array_filter($rows, fn ($row) => is_array($row) && (! empty($row['ingredient_product_id']) || ! empty($row['quantity']))));
        $request->merge(['items' => $rows]);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Add at least one ingredient to the recipe.',
        ]);

        $rows = [];
        $seen = [];

        foreach ($data['items'] as $row) {
            $ingredient = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->whereKey((int) $row['ingredient_product_id'])
                ->first();

            if ($ingredient === null) {
                throw ValidationException::withMessages(['items' => 'An ingredient is not available in this business.']);
            }

            if ((int) $ingredient->id === $finishedProductId) {
                throw ValidationException::withMessages(['items' => 'A product cannot be its own recipe ingredient.']);
            }

            if (isset($seen[$ingredient->id])) {
                throw ValidationException::withMessages(['items' => 'Each ingredient can appear only once in a recipe.']);
            }
            $seen[$ingredient->id] = true;

            $unit = null;
            if (! empty($row['unit_id'])) {
                $unit = Unit::query()->withoutGlobalScope('business')
                    ->where('is_active', true)
                    ->where(function ($q) use ($businessId) {
                        $q->where('business_id', $businessId)->orWhereNull('business_id');
                    })
                    ->whereKey((int) $row['unit_id'])
                    ->first();

                if ($unit === null) {
                    throw ValidationException::withMessages(['items' => 'Select a valid ingredient unit.']);
                }
            }

            $quantity = number_format((float) $row['quantity'], 3, '.', '');
            $this->recipes->validateItem($ingredient, $quantity, $unit);

            $rows[] = [
                'ingredient_product_id' => $ingredient->id,
                'quantity' => $quantity,
                'unit_id' => $unit?->id,
                'notes' => $row['notes'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function saveItems(ProductRecipe $recipe, array $rows): void
    {
        foreach ($rows as $row) {
            $item = new RecipeItem([
                'product_recipe_id' => $recipe->id,
                'ingredient_product_id' => $row['ingredient_product_id'],
                'quantity' => $row['quantity'],
                'unit_id' => $row['unit_id'],
                'notes' => $row['notes'],
            ]);
            $item->business_id = $recipe->business_id;
            $item->save();
        }
    }
}
