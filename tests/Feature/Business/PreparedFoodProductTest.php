<?php

namespace Tests\Feature\Business;

use App\Models\Brand;
use App\Models\Branch;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Category;
use App\Models\KitchenOrder;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Services\ModuleManager;
use App\Services\RecipeService;
use Illuminate\Http\UploadedFile;

class PreparedFoodProductTest extends PosTestCase
{
    private function balance(Branch $branch, Product $product): string
    {
        $value = StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $branch->id)
            ->where('product_id', $product->id)
            ->value('quantity');

        return number_format((float) ($value ?? 0), 3, '.', '');
    }

    private function makeCashier(): \App\Models\User
    {
        $cashier = $this->addStaff('prepared-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        return $cashier;
    }

    private function makeRawIngredient(string $name, float $stock, ?string $unitAbbreviation = null): Product
    {
        $ingredient = $this->makeProduct($name, 100);
        $ingredient->track_stock = true;
        $ingredient->save();
        if ($unitAbbreviation !== null) {
            $unit = Unit::query()->withoutGlobalScope('business')
                ->whereNull('business_id')->where('abbreviation', $unitAbbreviation)->firstOrFail();
            $ingredient->unit = $unitAbbreviation;
            $ingredient->unit_id = $unit->id;
            $ingredient->save();
        }
        $this->addStock($ingredient, $stock);

        return $ingredient;
    }

    private function createPreparedFood(array $overrides = []): Product
    {
        $category = new Category(['name' => 'Kothu', 'slug' => 'kothu', 'is_active' => true]);
        $category->business_id = $this->business->id;
        $category->save();

        $brand = new Brand(['name' => 'House Kitchen', 'slug' => 'house-kitchen', 'is_active' => true]);
        $brand->business_id = $this->business->id;
        $brand->save();

        $name = $overrides['name'] ?? 'Chicken Kothu';

        $this->actingAs($this->owner)->post('/products', array_merge([
            'name' => $name,
            'sku' => 'CK-001',
            'barcode' => '5449000000123',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'selling_price' => '750.00',
            'cost_price' => '300.00',
            'product_type' => 'prepared_food',
            'is_active' => '1',
        ], $overrides))->assertRedirect();

        return Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('name', $name)
            ->firstOrFail();
    }

    private function attachRecipe(Product $dish, Product $chicken, Product $roti): void
    {
        $gram = Unit::query()->withoutGlobalScope('business')
            ->whereNull('business_id')->where('abbreviation', 'g')->firstOrFail();

        $this->actingAs($this->owner)->post('/recipes', [
            'product_id' => $dish->id,
            'name' => 'House Kothu',
            'yield_quantity' => 1,
            'deduct_timing' => 'at_sale',
            'is_active' => '1',
            'items' => [
                ['ingredient_product_id' => $chicken->id, 'quantity' => 150, 'unit_id' => $gram->id],
                ['ingredient_product_id' => $roti->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('recipes.index'));
    }

    public function test_restaurant_prepared_food_supports_recipe_and_pos_deducts_raw_ingredients_once(): void
    {
        $this->switchBusinessType('restaurant');
        $this->business->refresh();
        $restaurant = BusinessType::query()->where('slug', 'restaurant')->firstOrFail();

        $this->actingAs($this->owner)->get('/products/create')
            ->assertOk()
            ->assertSee('Prepared Food')
            ->assertSee('Standard product');

        // Create a Prepared Food product with image. No track_stock field is posted.
        $dish = $this->createPreparedFood([
            'image' => UploadedFile::fake()->create('kothu.jpg', 10, 'image/jpeg'),
        ]);

        $this->assertSame('prepared_food', $dish->product_type);
        $this->assertFalse((bool) $dish->track_stock);
        $this->assertSame((int) $restaurant->id, (int) $dish->business_type_id);
        $this->assertSame('CK-001', $dish->sku);
        $this->assertSame('5449000000123', $dish->barcode);
        $this->assertNotNull($dish->category_id);
        $this->assertNotNull($dish->brand_id);
        $this->assertNotNull($dish->image_path);
        $this->assertSame('750.00', (string) $dish->selling_price);
        $this->assertSame('300.00', (string) $dish->cost_price);

        $this->actingAs($this->owner)->get('/products/'.$dish->id.'/edit')
            ->assertOk()
            ->assertSee('Prepared Food')
            ->assertSee('No recipe linked yet.');

        // The recipe form can be opened with the prepared food preselected.
        $this->actingAs($this->owner)->get('/recipes/create?product_id='.$dish->id)
            ->assertOk()
            ->assertViewHas('selectedProductId', $dish->id);

        $chicken = $this->makeRawIngredient('Chicken', 20, 'kg');
        $roti = $this->makeRawIngredient('Godamba Roti', 20);
        $this->assertTrue((bool) $chicken->track_stock);
        $this->assertTrue((bool) $roti->track_stock);

        $this->attachRecipe($dish, $chicken, $roti);
        $this->assertNotNull(ProductRecipe::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('product_id', $dish->id)->first());

        $this->actingAs($this->owner)->get('/products/'.$dish->id.'/edit')
            ->assertOk()
            ->assertSee('Linked recipe')
            ->assertSee('House Kothu');

        // Prepared food sells without any finished-product stock.
        $cashier = $this->makeCashier();
        $this->addToCart($cashier, $dish, 2);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 1500]])->assertRedirect();

        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());

        // 2 dishes = 300 g chicken = 0.300 kg, and 4 roti pieces.
        $this->assertSame('19.700', $this->balance($this->mainBranch, $chicken));
        $this->assertSame('16.000', $this->balance($this->mainBranch, $roti));

        // No finished-product stock movement for the prepared food itself.
        $this->assertSame(0, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $dish->id)
            ->where('type', 'sale')
            ->count());

        $this->assertSame(2, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('type', 'recipe_consumption')
            ->where('reference_type', 'sale')
            ->count());

        // Calling recipe deduction again for the same sale must not deduct twice.
        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame(0, app(RecipeService::class)->deductForSale($this->business, $this->mainBranch, $sale, $this->owner));
        $this->assertSame('19.700', $this->balance($this->mainBranch, $chicken));
        $this->assertSame('16.000', $this->balance($this->mainBranch, $roti));
    }

    public function test_kitchen_complete_deducts_prepared_food_ingredients_once(): void
    {
        $this->switchBusinessType('restaurant');
        $this->business->refresh();
        app(ModuleManager::class)->enable((int) $this->business->id, 'restaurant');

        BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->update(['recipe_deduction_timing' => 'on_kitchen_complete']);

        $dish = $this->createPreparedFood();
        $chicken = $this->makeRawIngredient('Chicken', 20, 'kg');
        $roti = $this->makeRawIngredient('Godamba Roti', 20);
        $this->attachRecipe($dish, $chicken, $roti);

        $cashier = $this->makeCashier();
        $this->addToCart($cashier, $dish, 1);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 750]])->assertRedirect();

        // Sale is created and a kitchen order exists, but ingredient stock is untouched yet.
        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $order = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('sale_id', $sale->id)->firstOrFail();

        $this->assertSame('20.000', $this->balance($this->mainBranch, $chicken));
        $this->assertSame('20.000', $this->balance($this->mainBranch, $roti));
        $this->assertSame(0, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'recipe_consumption')->count());

        // Marking the kitchen order served deducts the raw ingredients once.
        $this->actingAs($this->owner)->put('/restaurant/orders/'.$order->id, ['status' => 'served'])
            ->assertRedirect(route('restaurant.index'));

        $this->assertSame('19.850', $this->balance($this->mainBranch, $chicken));
        $this->assertSame('18.000', $this->balance($this->mainBranch, $roti));
        $this->assertSame(2, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('type', 'recipe_consumption')
            ->where('reference_type', 'kitchen_order')
            ->where('reference_id', $order->id)
            ->count());

        // Repeating the serve action and payment deduction must not deduct twice.
        $this->actingAs($this->owner)->put('/restaurant/orders/'.$order->id, ['status' => 'served'])
            ->assertRedirect(route('restaurant.index'));
        $this->assertSame(0, app(RecipeService::class)->deductForKitchenOrder($order->fresh(), $this->owner));
        $this->assertSame(0, app(RecipeService::class)->deductForSale($this->business, $this->mainBranch, $sale, $this->owner));

        $this->assertSame('19.850', $this->balance($this->mainBranch, $chicken));
        $this->assertSame('18.000', $this->balance($this->mainBranch, $roti));
    }

    public function test_non_restaurant_business_cannot_see_or_create_prepared_food(): void
    {
        $this->switchBusinessType('retail-store');
        $this->business->refresh();

        $this->actingAs($this->owner)->get('/products/create')
            ->assertOk()
            ->assertSee('Standard product')
            ->assertDontSee('Prepared Food');
        $this->actingAs($this->owner)->get('/products')->assertOk()->assertDontSee('Prepared Food');

        $this->actingAs($this->owner)->from('/products/create')->post('/products', [
            'name' => 'Hidden Kothu',
            'selling_price' => '750.00',
            'product_type' => 'prepared_food',
        ])->assertSessionHasErrors('product_type');

        $this->assertSame(0, Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Hidden Kothu')->count());

        // Existing product types still work for non-restaurant businesses.
        $this->actingAs($this->owner)->post('/products', [
            'name' => 'Retail Item',
            'selling_price' => '50.00',
            'product_type' => 'standard',
        ])->assertRedirect();
        $this->assertSame(1, Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Retail Item')->count());

        // CSV import also rejects Prepared Food for this business type.
        $csv = "name,sku,barcode,category,brand,unit,product_type,cost_price,selling_price,wholesale_price,min_selling_price,tax_rate,low_stock_threshold,max_stock,track_stock,is_active\n"
            ."CSV Kothu,CSV-K1,, , ,pcs,prepared_food,100,500,,,0,,,0,1\n";
        $this->actingAs($this->owner)->post('/products/import/preview', [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $csv),
        ])->assertOk()->assertSee('Product type "prepared_food" is not supported for this business type.');
    }
}
