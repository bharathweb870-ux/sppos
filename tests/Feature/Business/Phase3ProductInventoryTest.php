<?php

namespace Tests\Feature\Business;

use App\Models\Brand;
use App\Models\Branch;
use App\Models\BusinessType;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PlatformAdmin;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductAttributeDefinition;
use App\Models\ProductBatch;
use App\Models\ProductRecipe;
use App\Models\ProductSerial;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseTransfer;
use App\Services\BusinessProvisioner;
use App\Services\IndustryProfileService;
use App\Services\PricingService;
use App\Services\RecipeService;
use App\Services\StockService;
use App\Services\UnitConversionService;
use App\Services\WarehouseTransferService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Phase3ProductInventoryTest extends PosTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $plan = SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = $plan->id;
        $subscription->save();
    }

    private function enableModule(string $module): void
    {
        app(\App\Services\ModuleManager::class)->enable((int) $this->business->id, $module);
    }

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
        $cashier = $this->addStaff('cashier-p3@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        return $cashier;
    }

    public function test_product_brand_category_attribute_and_duplicate_barcode_rules(): void
    {
        $this->actingAs($this->owner)->post('/brands', ['name' => 'Acme', 'description' => 'Brand', 'is_active' => '1'])
            ->assertRedirect(route('brands.index'));
        $brand = Brand::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();

        $this->actingAs($this->owner)->post('/categories', ['name' => 'Shirts', 'is_active' => '1'])
            ->assertRedirect(route('categories.index'));
        $category = Category::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();

        $this->actingAs($this->owner)->post('/attributes', ['name' => 'Fabric', 'input_type' => 'select', 'options' => 'Cotton, Linen', 'is_active' => '1'])
            ->assertRedirect(route('attributes.index'));
        $attribute = ProductAttributeDefinition::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();

        $this->actingAs($this->owner)->post('/products', [
            'name' => 'Oxford Shirt',
            'sku' => 'SHIRT-OX-1',
            'barcode' => 'BC-1001',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'product_type' => 'variable',
            'selling_price' => 1200,
            'wholesale_price' => 1050,
            'min_selling_price' => 900,
            'cost_price' => 700,
            'track_stock' => '1',
            'is_active' => '1',
            'attributes' => [$attribute->id => 'Cotton'],
        ])->assertRedirect();

        $product = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('sku', 'SHIRT-OX-1')->firstOrFail();
        $this->assertSame($brand->id, (int) $product->brand_id);
        $this->assertSame($category->id, (int) $product->category_id);
        $this->assertSame('variable', $product->product_type);
        $this->assertDatabaseHas('product_attribute_values', [
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'attribute_definition_id' => $attribute->id,
            'value' => 'Cotton',
        ]);

        // Same barcode cannot be used by another product in the business.
        $this->actingAs($this->owner)->from('/products/create')->post('/products', [
            'name' => 'Duplicate Barcode Item',
            'barcode' => 'BC-1001',
            'selling_price' => 10,
        ])->assertSessionHasErrors('barcode');

        // Cannot delete a brand that still has products.
        $this->actingAs($this->owner)->from('/brands/'.$brand->id.'/edit')
            ->delete('/brands/'.$brand->id)->assertSessionHasErrors('brand');

        $this->actingAs($this->owner)->get('/products/'.$product->id.'/edit')->assertOk()->assertSee('Basic information');

        // Inactive product is hidden from POS sale additions.
        $this->actingAs($this->owner)->put('/products/'.$product->id, [
            'name' => 'Oxford Shirt',
            'sku' => 'SHIRT-OX-1',
            'barcode' => 'BC-1001',
            'selling_price' => 1200,
            'is_active' => '0',
        ])->assertRedirect();
        $this->assertFalse((bool) $product->fresh()->is_active);
    }

    public function test_categories_prevent_cycles_and_block_delete_with_children(): void
    {
        $this->actingAs($this->owner)->post('/categories', ['name' => 'Parent Cat', 'is_active' => '1']);
        $parent = Category::query()->withoutGlobalScope('business')->where('name', 'Parent Cat')->firstOrFail();

        $this->actingAs($this->owner)->post('/categories', ['name' => 'Child Cat', 'parent_id' => $parent->id, 'is_active' => '1']);
        $child = Category::query()->withoutGlobalScope('business')->where('name', 'Child Cat')->firstOrFail();

        $this->actingAs($this->owner)->from('/categories/'.$parent->id.'/edit')->put('/categories/'.$parent->id, [
            'name' => 'Parent Cat', 'parent_id' => $child->id, 'is_active' => '1',
        ])->assertSessionHasErrors('parent_id');

        $this->actingAs($this->owner)->from('/categories/'.$parent->id.'/edit')
            ->delete('/categories/'.$parent->id)->assertSessionHasErrors('category');

        $this->actingAs($this->owner)->delete('/categories/'.$child->id)->assertRedirect(route('categories.index'));
        $this->actingAs($this->owner)->delete('/categories/'.$parent->id)->assertRedirect(route('categories.index'));
    }

    public function test_unit_conversion_carton_to_pieces_decimal_and_incompatible_units(): void
    {
        $converter = app(UnitConversionService::class);
        $carton = Unit::query()->withoutGlobalScope('business')->whereNull('business_id')->where('abbreviation', 'ctn')->firstOrFail();
        $piece = Unit::query()->withoutGlobalScope('business')->whereNull('business_id')->where('abbreviation', 'pcs')->firstOrFail();
        $gram = Unit::query()->withoutGlobalScope('business')->whereNull('business_id')->where('abbreviation', 'g')->firstOrFail();

        $this->assertSame('60', $converter->convert('5', $carton, $piece));
        $this->assertSame('1.5', $converter->convert('1.5', $piece, $piece));

        // Product with carton factor 12: 5 cartons in base units = 60 pcs.
        $product = $this->makeProduct('Sugar', 10);
        $product->unit = 'pcs';
        $product->unit_id = $piece->id;
        $product->save();
        $pu = new ProductUnit(['product_id' => $product->id, 'unit_id' => $carton->id, 'conversion_factor' => '12', 'is_purchase' => true, 'is_selling' => false, 'is_base' => false]);
        $pu->business_id = $this->business->id;
        $pu->save();

        $this->assertSame('60', $converter->convertToProductBase('5', $carton, $product));

        // Incompatible conversion grams -> pieces is rejected.
        $this->expectException(ValidationException::class);
        $converter->convert('100', $gram, $piece, $product);
    }

    public function test_inventory_opening_stock_sale_adjustment_and_negative_stock_guard(): void
    {
        $product = $this->makeProduct('Soap', 50);
        $stock = app(StockService::class);

        $stock->change($this->business->id, $this->mainBranch->id, $product->id, '+10', 'opening_stock', ['user_id' => $this->owner->id]);
        $this->assertSame('10.000', $this->balance($this->mainBranch, $product));

        $cashier = $this->makeCashier();
        $this->addToCart($cashier, $product, 2);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 100]])->assertRedirect();
        $this->assertSame('8.000', $this->balance($this->mainBranch, $product));

        $this->actingAs($this->owner)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id, 'product_id' => $product->id,
            'direction' => 'remove', 'quantity' => 1.5, 'reason' => 'Damaged', 'movement_type' => 'damaged',
        ])->assertRedirect(route('inventory.index'));
        $this->assertSame('6.500', $this->balance($this->mainBranch, $product));

        // Removing more than available is rejected (negative stock not allowed by default).
        $this->actingAs($this->owner)->from('/inventory')->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id, 'product_id' => $product->id,
            'direction' => 'remove', 'quantity' => 999,
        ])->assertSessionHasErrors('stock');
        $this->assertSame('6.500', $this->balance($this->mainBranch, $product));

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id, 'product_id' => $product->id,
            'type' => 'opening_stock', 'quantity_change' => '10.000', 'balance_after' => '10.000',
        ]);

        // Explicit business setting allows negative stock.
        DB::table('business_settings')->where('business_id', $this->business->id)->update(['allow_negative_stock' => true]);
        $stock->change($this->business->id, $this->mainBranch->id, $product->id, '-100', 'adjustment', ['user_id' => $this->owner->id]);
        $this->assertSame('-93.500', $this->balance($this->mainBranch, $product));
    }

    public function test_purchase_order_receipt_increases_stock(): void
    {
        $product = $this->makeProduct('Flour', 20);
        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 10]],
        ])->assertRedirect();
        $order = \App\Models\PurchaseOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();

        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')->assertRedirect();
        $this->assertSame('5.000', $this->balance($this->mainBranch, $product));

        // Receiving again is rejected and does not double stock.
        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)
            ->post('/purchase-orders/'.$order->id.'/receive')->assertSessionHasErrors('order');
        $this->assertSame('5.000', $this->balance($this->mainBranch, $product));
    }

    public function test_warehouse_transfer_approval_dispatch_discrepancy_and_receipt(): void
    {
        $product = $this->makeProduct('Cement', 100);
        $this->actingAs($this->owner)->post('/warehouses', [
            'branch_id' => $this->mainBranch->id, 'name' => 'Main Warehouse', 'code' => 'WH-MAIN', 'is_active' => '1',
        ])->assertRedirect(route('warehouses.index'));
        $this->actingAs($this->owner)->post('/warehouses', [
            'branch_id' => $this->secondBranch->id, 'name' => 'Second Warehouse', 'code' => 'WH-2', 'is_active' => '1',
        ])->assertRedirect(route('warehouses.index'));

        $from = Warehouse::query()->withoutGlobalScope('business')->where('code', 'WH-MAIN')->firstOrFail();
        $to = Warehouse::query()->withoutGlobalScope('business')->where('code', 'WH-2')->firstOrFail();

        app(StockService::class)->changeWarehouse($this->business->id, $from->id, $product->id, '+10', 'opening_stock', ['user_id' => $this->owner->id]);

        $service = app(WarehouseTransferService::class);
        $transfer = $service->create($this->business, $from, $to, $this->owner, 'Rebalance stock', [
            ['product_id' => $product->id, 'quantity' => '4'],
        ], true);

        $service->submit($transfer);
        $this->assertSame(WarehouseTransfer::STATUS_PENDING_APPROVAL, $transfer->fresh()->status);

        // Cannot dispatch before approval.
        try {
            $service->dispatch($transfer->fresh(), $this->owner);
            $this->fail('Dispatch should require approval.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transfer', $e->errors());
        }

        $service->approve($transfer->fresh(), $this->owner);
        $service->dispatch($transfer->fresh(), $this->owner);

        $sourceStock = WarehouseStock::query()->withoutGlobalScope('business')
            ->where('warehouse_id', $from->id)->where('product_id', $product->id)->value('quantity');
        $destBeforeReceive = WarehouseStock::query()->withoutGlobalScope('business')
            ->where('warehouse_id', $to->id)->where('product_id', $product->id)->value('quantity');
        $this->assertSame('6.000', number_format((float) $sourceStock, 3, '.', ''));
        $this->assertEquals(0, (float) $destBeforeReceive);

        $service->receive($transfer->fresh(), $this->owner);
        $service->complete($transfer->fresh(), $this->owner);

        $destStock = WarehouseStock::query()->withoutGlobalScope('business')
            ->where('warehouse_id', $to->id)->where('product_id', $product->id)->value('quantity');
        $this->assertSame('4.000', number_format((float) $destStock, 3, '.', ''));
        $this->assertSame(WarehouseTransfer::STATUS_COMPLETED, $transfer->fresh()->status);
        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id, 'warehouse_id' => $to->id, 'type' => 'warehouse_transfer_in',
        ]);
    }

    public function test_fefo_batch_deduction_and_expired_batch_rules(): void
    {
        $this->switchBusinessType('grocery-store');
        $this->enableModule('grocery');
        $product = $this->makeProduct('Yogurt', 20);
        $this->addStock($product, 20);

        foreach ([
            ['B-EARLY', now()->addDays(5)->toDateString(), '10'],
            ['B-LATE', now()->addDays(60)->toDateString(), '10'],
        ] as [$number, $expiry, $qty]) {
            $this->actingAs($this->owner)->post('/batches', [
                'product_id' => $product->id, 'branch_id' => $this->mainBranch->id,
                'batch_number' => $number, 'expiry_date' => $expiry, 'quantity' => $qty, 'cost_price' => 10,
            ])->assertRedirect(route('batches.index'));
        }

        $this->actingAs($this->owner)->get('/batches')->assertOk()->assertSee('Near expiry');

        $cashier = $this->makeCashier();
        $this->addToCart($cashier, $product, 3);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 60]])->assertRedirect();

        $early = ProductBatch::query()->withoutGlobalScope('business')->where('batch_number', 'B-EARLY')->firstOrFail();
        $late = ProductBatch::query()->withoutGlobalScope('business')->where('batch_number', 'B-LATE')->firstOrFail();
        $this->assertSame('7.000', number_format((float) $early->quantity, 3, '.', ''));
        $this->assertSame('10.000', number_format((float) $late->quantity, 3, '.', ''));

        // Expired batch cannot be sold unless override setting is enabled.
        $expired = new ProductBatch([
            'product_id' => $product->id, 'branch_id' => $this->mainBranch->id,
            'batch_number' => 'B-EXP', 'expiry_date' => now()->subDay()->toDateString(), 'quantity' => '5', 'received_quantity' => '5', 'cost_price' => 10,
        ]);
        $expired->business_id = $this->business->id;
        $expired->save();

        $expiredOnly = $this->makeProduct('Old Juice', 15);
        $this->addStock($expiredOnly, 5);
        $exp = new ProductBatch([
            'product_id' => $expiredOnly->id, 'branch_id' => $this->mainBranch->id,
            'batch_number' => 'EXP-ONLY', 'expiry_date' => now()->subDay()->toDateString(), 'quantity' => '5', 'received_quantity' => '5', 'cost_price' => 10,
        ]);
        $exp->business_id = $this->business->id;
        $exp->save();

        $this->addToCart($cashier, $expiredOnly, 1);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 15]])->assertSessionHasErrors('stock');
        $this->assertSame('5.000', number_format((float) $exp->fresh()->quantity, 3, '.', ''));
    }

    public function test_serial_and_imei_uniqueness_and_sold_serial_protection(): void
    {
        $this->switchBusinessType('mobile-phone-shop');
        $this->enableModule('mobile_shop');
        $product = $this->makeProduct('Smartphone', 500);

        $this->actingAs($this->owner)->post('/serials', [
            'product_id' => $product->id, 'branch_id' => $this->mainBranch->id,
            'serial_number' => 'SN-001', 'imei' => '356789012345678',
            'warranty_start' => '2026-01-01', 'warranty_end' => '2027-01-01',
        ])->assertRedirect(route('serials.index'));
        $serial = ProductSerial::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('serial_number', 'SN-001')->firstOrFail();

        // Duplicate serial rejected.
        $this->actingAs($this->owner)->from('/serials/create')->post('/serials', [
            'product_id' => $product->id, 'branch_id' => $this->mainBranch->id, 'serial_number' => 'SN-001',
        ])->assertSessionHasErrors('serial_number');

        // Duplicate IMEI rejected.
        $this->actingAs($this->owner)->from('/serials/create')->post('/serials', [
            'product_id' => $product->id, 'branch_id' => $this->mainBranch->id,
            'serial_number' => 'SN-002', 'imei' => '356789012345678',
        ])->assertSessionHasErrors('imei');

        // Status lookup/search.
        $this->actingAs($this->owner)->get('/serials?q=IMEI-NONE')->assertOk();
        $this->actingAs($this->owner)->get('/serials?q=356789012345678')->assertOk()->assertSee('SN-001');

        // Manual sold status is blocked: serials are sold only via checkout.
        $this->actingAs($this->owner)->from('/serials')->put('/serials/'.$serial->id.'/status', ['status' => 'sold'])
            ->assertSessionHasErrors('status');

        $this->actingAs($this->owner)->put('/serials/'.$serial->id.'/status', ['status' => 'under_repair'])
            ->assertRedirect(route('serials.index'));
        $this->assertSame('under_repair', $serial->fresh()->status);

        $serial->status = ProductSerial::STATUS_SOLD;
        $serial->save();
        $this->actingAs($this->owner)->from('/serials')->put('/serials/'.$serial->id.'/status', ['status' => 'in_stock'])
            ->assertSessionHasErrors('status');
        $this->assertSame('sold', $serial->fresh()->status);
    }

    public function test_price_lists_quantity_tiers_customer_price_and_minimum_price(): void
    {
        $product = $this->makeProduct('Rice Bag', 500);
        $product->wholesale_price = 380;
        $product->min_selling_price = 400;
        $product->save();

        $items = [
            ['product_id' => $product->id, 'min_quantity' => 1, 'max_quantity' => 9, 'price' => 500],
            ['product_id' => $product->id, 'min_quantity' => 10, 'max_quantity' => 49, 'price' => 450],
            ['product_id' => $product->id, 'min_quantity' => 50, 'max_quantity' => '', 'price' => 400],
        ];

        $this->actingAs($this->owner)->post('/price-lists', [
            'name' => 'Default Retail Tiers', 'is_default' => '1', 'is_active' => '1', 'items' => $items,
        ])->assertRedirect(route('price-lists.index'));

        $pricing = app(PricingService::class);
        $this->assertSame('500.00', number_format((float) $pricing->resolvePrice($product->fresh(), null, 5), 2, '.', ''));
        $this->assertSame('450.00', number_format((float) $pricing->resolvePrice($product->fresh(), null, 20), 2, '.', ''));
        $this->assertSame('400.00', number_format((float) $pricing->resolvePrice($product->fresh(), null, 60), 2, '.', ''));

        // Customer-specific price list overrides the default list.
        $this->actingAs($this->owner)->post('/price-lists', [
            'name' => 'VIP Contract', 'is_active' => '1',
            'items' => [['product_id' => $product->id, 'min_quantity' => 1, 'max_quantity' => '', 'price' => 470]],
        ])->assertRedirect(route('price-lists.index'));
        $vip = PriceList::query()->withoutGlobalScope('business')->where('name', 'VIP Contract')->firstOrFail();

        $customer = $this->makeCustomer('VIP Buyer');
        $customer->price_list_id = $vip->id;
        $customer->save();

        $this->assertSame('470.00', number_format((float) $pricing->resolvePrice($product->fresh(), null, 5, $customer), 2, '.', ''));
        $this->assertTrue($pricing->belowMinimum($product->fresh(), '350.00'));
        $this->assertFalse($pricing->belowMinimum($product->fresh(), '400.00'));

        // Wholesale customer uses wholesale price when no price list tier applies.
        $plain = $this->makeProduct('Unlisted Item', 300);
        $plain->wholesale_price = 250;
        $plain->save();
        $wholesale = $this->makeCustomer('Wholesale Buyer');
        $wholesale->customer_group = 'wholesale';
        $wholesale->save();
        $this->assertSame('250.00', number_format((float) $pricing->resolvePrice($plain, null, 100, $wholesale), 2, '.', ''));
    }

    public function test_recipe_deducts_ingredients_once_and_blocks_shortage(): void
    {
        $dish = $this->makeProduct('Chicken Kottu', 600);
        $chicken = $this->makeProduct('Chicken', 100);
        $roti = $this->makeProduct('Godamba Roti', 10);
        $this->addStock($dish, 5);
        $this->addStock($chicken, 20);
        $this->addStock($roti, 20);

        $gram = Unit::query()->withoutGlobalScope('business')->whereNull('business_id')->where('abbreviation', 'g')->firstOrFail();
        $chicken->unit = 'kg';
        $chicken->unit_id = Unit::query()->withoutGlobalScope('business')->whereNull('business_id')->where('abbreviation', 'kg')->value('id');
        $chicken->save();

        $this->actingAs($this->owner)->post('/recipes', [
            'product_id' => $dish->id,
            'name' => 'House Kottu',
            'yield_quantity' => 1,
            'deduct_timing' => 'at_sale',
            'is_active' => '1',
            'items' => [
                ['ingredient_product_id' => $chicken->id, 'quantity' => 150, 'unit_id' => $gram->id],
                ['ingredient_product_id' => $roti->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('recipes.index'));

        $recipe = ProductRecipe::query()->withoutGlobalScope('business')->where('product_id', $dish->id)->firstOrFail();
        $this->assertSame('0.150', app(RecipeService::class)->requirementsFor($dish, '1')[0]['quantity']);

        $cashier = $this->makeCashier();
        $this->addToCart($cashier, $dish, 2);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 1200]])->assertRedirect();

        // 2 dishes = 300g chicken = 0.300 kg; 4 roti pieces.
        $this->assertSame('19.700', $this->balance($this->mainBranch, $chicken));
        $this->assertSame('16.000', $this->balance($this->mainBranch, $roti));

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $deductionsBefore = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'recipe_consumption')->count();
        $this->assertSame(2, $deductionsBefore);

        // Calling deduction again for the same sale must not double deduct.
        $this->assertSame(0, app(RecipeService::class)->deductForSale($this->business, $this->mainBranch, $sale, $this->owner));
        $this->assertSame('19.700', $this->balance($this->mainBranch, $chicken));

        // Shortage blocks the sale and rolls back stock.
        app(StockService::class)->change($this->business->id, $this->mainBranch->id, $roti->id, '-16', 'adjustment', ['user_id' => $this->owner->id]);
        $this->addToCart($cashier, $dish, 1);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 600]])->assertSessionHasErrors('stock');
        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('0.000', $this->balance($this->mainBranch, $roti));
    }

    public function test_industry_profiles_cover_all_business_types_and_examples(): void
    {
        $profiles = app(IndustryProfileService::class);

        $this->assertCount(45, BusinessType::query()->get());
        $this->assertCount(45, config('industry_profiles.business_types'));

        $checks = [
            'clothing-store' => ['variants', 'barcode'],
            'grocery-store' => ['batches', 'expiry', 'barcode'],
            'mobile-phone-shop' => ['serials', 'imei', 'warranty'],
            'restaurant' => ['recipes', 'modifiers'],
            'bakery' => ['recipes', 'batches', 'expiry'],
            'hardware-store' => ['unit_conversion', 'warehouse'],
            'wholesale-business' => ['wholesale', 'unit_conversion', 'warehouse'],
            'service-business' => ['non_stock'],
        ];

        foreach ($checks as $slug => $features) {
            $type = BusinessType::query()->where('slug', $slug)->firstOrFail();
            $profile = $profiles->forType($type);
            foreach ($features as $feature) {
                $this->assertTrue($profile['features'][$feature] ?? false, $slug.' should support '.$feature);
            }
        }

        $service = $profiles->forType(BusinessType::query()->where('slug', 'service-business')->firstOrFail());
        $this->assertSame('service', $service['default_product_type']);
        $this->assertNotContains('standard', $service['product_types']);

        // Existing rule preserved: hardware-store has no compatible industry modules.
        $this->assertSame([], app(\App\Services\ModuleManager::class)->keysForBusinessType('hardware-store'));
    }

    public function test_product_csv_import_preview_validation_and_export(): void
    {
        $existing = $this->makeProduct('Existing Tea', 100, 0, 'BC-EXIST');
        $existing->sku = 'TEA-001';
        $existing->save();

        $csv = "name,sku,barcode,category,brand,unit,product_type,cost_price,selling_price,wholesale_price,min_selling_price,tax_rate,low_stock_threshold,max_stock,track_stock,is_active\n"
            ."New Coffee,COF-001,BC-COF, , ,pcs,standard,50,120,,,0,5,,1,1\n"
            ."Updated Tea,TEA-001,BC-EXIST,,,pcs,standard,60,110,,,0,5,,1,1\n"
            ."Broken Row,BRK-001,, , ,pcs,standard,1,-5,,,0,,,,1\n"
            ."Bad Type,BT-001,, , ,pcs,spaceship,1,10,,,0,,,,1\n";

        $response = $this->actingAs($this->owner)->post('/products/import/preview', [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $csv),
        ]);
        $response->assertOk();
        $response->assertSee('New Coffee');
        $response->assertSee('Selling price must be a number zero or more.');
        $response->assertSee('Product type "spaceship" is not supported.');
        $token = $response->viewData('token');

        $this->actingAs($this->owner)->post('/products/import/confirm', ['token' => $token])
            ->assertRedirect(route('products.index'));

        $coffee = Product::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('sku', 'COF-001')->first();
        $this->assertNotNull($coffee);
        $this->assertSame('120.00', (string) $coffee->selling_price);
        $this->assertSame('110.00', (string) $existing->fresh()->selling_price);
        $this->assertNull(Product::query()->withoutGlobalScope('business')->where('sku', 'BRK-001')->first());
        $this->assertNull(Product::query()->withoutGlobalScope('business')->where('sku', 'BT-001')->first());
        $this->assertDatabaseHas('product_import_logs', [
            'business_id' => $this->business->id, 'imported_rows' => 1, 'updated_rows' => 1, 'error_rows' => 2,
        ]);

        // Repeating the same import updates instead of creating duplicates.
        $again = $this->actingAs($this->owner)->post('/products/import/preview', [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $csv),
        ]);
        $this->actingAs($this->owner)->post('/products/import/confirm', ['token' => $again->viewData('token')]);
        $this->assertSame(1, Product::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('sku', 'COF-001')->count());

        $export = $this->actingAs($this->owner)->get('/products/export')->assertOk();
        $this->assertStringContainsString('New Coffee', $export->streamedContent());
        $this->assertStringContainsString('COF-001', $export->streamedContent());

        $this->actingAs($this->owner)->get('/products/import/template')->assertOk();
    }

    public function test_tenant_isolation_permissions_and_platform_admin_screens(): void
    {
        $product = $this->makeProduct('Private Item', 10);

        $employee = $this->addStaff('employee-p3@example.test', ['employee'], [$this->mainBranch->id]);
        $this->actingAs($employee)->get('/brands')->assertForbidden();
        $this->actingAs($employee)->post('/brands', ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($employee)->get('/warehouses')->assertForbidden();
        $this->actingAs($employee)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id, 'product_id' => $product->id, 'direction' => 'add', 'quantity' => 1,
        ])->assertForbidden();
        $this->actingAs($employee)->get('/products/import')->assertForbidden();

        // Another tenant cannot edit this tenant's product or price list.
        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Phase3 Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other-p3@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000009',
            'country' => 'Testland', 'address' => '9 Road', 'currency' => 'USD', 'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $subscription = new Subscription([
            'subscription_plan_id' => $plan->id, 'status' => Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly', 'starts_at' => now(), 'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $otherBusiness->id;
        $subscription->save();

        $this->actingAs($otherOwner)->get('/products/'.$product->id.'/edit')->assertNotFound();
        $this->actingAs($otherOwner)->put('/products/'.$product->id, ['name' => 'Hijack', 'selling_price' => 1])->assertNotFound();
        $this->assertSame('Private Item', $product->fresh()->name);

        // Platform Admin super admin can manage global definitions; support admin gets 403.
        $super = new PlatformAdmin(['name' => 'Super', 'email' => 'super-p3@example.test', 'password' => bcrypt('Password123!'), 'role' => PlatformAdmin::ROLE_SUPER_ADMIN]);
        $super->save();
        $support = new PlatformAdmin(['name' => 'Support', 'email' => 'support-p3@example.test', 'password' => bcrypt('Password123!'), 'role' => PlatformAdmin::ROLE_SUPPORT_ADMIN]);
        $support->save();

        $this->actingAs($super, 'platform_admin')->get('/admin/shared-attributes')->assertOk()->assertSee('Shared product attributes');
        $this->actingAs($super, 'platform_admin')->post('/admin/shared-attributes', [
            'name' => 'Shared Material', 'input_type' => 'text',
        ])->assertRedirect(route('admin.shared-attributes.index'));
        $this->assertDatabaseHas('product_attribute_definitions', ['name' => 'Shared Material', 'business_id' => null]);

        $this->actingAs($super, 'platform_admin')->get('/admin/global-units')->assertOk();
        $this->actingAs($super, 'platform_admin')->get('/admin/industry-config')->assertOk();
        $type = BusinessType::query()->where('slug', 'clothing-store')->firstOrFail();
        $this->actingAs($super, 'platform_admin')->get('/admin/industry-config/'.$type->id.'/edit')->assertOk()->assertSee('Module compatibility');

        $this->actingAs($support, 'platform_admin')->get('/admin/shared-attributes')->assertForbidden();
        $this->actingAs($support, 'platform_admin')->get('/admin/industry-config')->assertForbidden();
    }

    public function test_variant_combinations_and_duplicate_prevention(): void
    {
        $this->switchBusinessType('clothing-store');
        $this->enableModule('clothing');
        $product = $this->makeProduct('T-Shirt', 1000);

        $this->actingAs($this->owner)->post('/variants', [
            'product_id' => $product->id, 'size' => 'M', 'color' => 'Blue', 'sku' => 'TS-M-BLUE',
        ])->assertRedirect(route('variants.index'));
        $variant = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('sku', 'TS-M-BLUE')->firstOrFail();

        // Same variant combination is rejected.
        $this->actingAs($this->owner)->from('/variants/create')->post('/variants', [
            'product_id' => $product->id, 'size' => 'M', 'color' => 'Blue',
        ])->assertSessionHasErrors('size');

        // Generator creates missing combinations and keeps existing ones unchanged.
        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M', 'L'], 'Color' => ['Blue', 'Red']]),
        ])->assertRedirect(route('variants.index'));

        $this->assertSame(4, ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('product_id', $product->id)->count());
        $this->assertSame($variant->id, ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('sku', 'TS-M-BLUE')->value('id'));

        // Duplicate SKU/barcode validation on variant.
        $this->actingAs($this->owner)->from('/variants/create')->post('/variants', [
            'product_id' => $product->id, 'size' => 'XL', 'color' => 'Green', 'sku' => 'TS-M-BLUE',
        ])->assertSessionHasErrors('sku');
    }
}
