<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\KitchenOrder;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\RestaurantTable;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Services\CashRegisterService;
use App\Services\ModuleManager;
use App\Services\StockService;
use Tests\Feature\Business\PosTestCase;

class ShopTypeModuleAutoEnableTest extends PosTestCase
{
    /**
     * @return array{0: User, 1: Business, 2: Branch}
     */
    private function provisionType(string $typeSlug, string $name, string $email): array
    {
        $type = BusinessType::query()->where('slug', $typeSlug)->firstOrFail();

        [$owner, $business] = app(BusinessProvisioner::class)->register([
            'business_name' => $name,
            'business_type_id' => $type->id,
            'owner_name' => $name.' Owner',
            'email' => $email,
            'password' => 'Password123!',
            'mobile' => '+10000000'.$type->id,
            'country' => 'Testland',
            'address' => '1 Test Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        $branch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('code', 'MAIN')->firstOrFail();

        return [$owner->fresh(), $business, $branch];
    }

    private function productFor(Business $business, string $name, float $price): Product
    {
        $this->productCounter++;

        $product = new Product([
            'category_id' => null,
            'name' => $name,
            'sku' => 'SKU-MOD-'.$this->productCounter,
            'barcode' => null,
            'unit' => 'pcs',
            'cost_price' => $price / 2,
            'selling_price' => $price,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
        $product->business_id = $business->id;
        $product->save();

        return $product;
    }

    private function stockFor(Business $business, Branch $branch, Product $product, float $quantity, User $actor): void
    {
        app(StockService::class)->change(
            $business->id,
            $branch->id,
            $product->id,
            '+'.number_format($quantity, 3, '.', ''),
            'adjustment',
            ['user_id' => $actor->id]
        );
    }

    private function cashierFor(Business $business, Branch $branch, string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $business->id;
        $membership->save();

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('slug', 'cashier')->firstOrFail();

        $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
        $userRole->business_id = $business->id;
        $userRole->save();

        $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branch->id]);
        $access->business_id = $business->id;
        $access->save();

        app(CashRegisterService::class)->openSession($user->fresh(), $branch, 0);

        return $user->fresh();
    }

    private function balanceValue(Business $business, Branch $branch, Product $product): string
    {
        return (string) StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->where('product_id', $product->id)
            ->value('quantity');
    }

    public function test_restaurant_shop_enables_restaurant_module_and_table_order_flow_from_start(): void
    {
        [$owner, $business, $branch] = $this->provisionType('restaurant', 'New Restaurant', 'auto-rest@example.test');

        $enabled = app(ModuleManager::class)->enabledFor($business->id);
        sort($enabled);
        $this->assertSame(['restaurant'], $enabled);

        $this->flushSession();
        $response = $this->actingAs($owner)->get('/modules')->assertOk();
        $flags = collect($response->viewData('modules'))->pluck('enabled', 'key')->all();
        $this->assertTrue($flags['restaurant']);
        $this->assertFalse($flags['grocery']);
        $this->assertFalse($flags['mobile_shop']);
        $this->assertFalse($flags['clothing']);

        // Module features work immediately, with no manual toggle.
        $this->actingAs($owner)->post('/restaurant/tables', [
            'branch_id' => $branch->id,
            'name' => 'Table A1',
            'capacity' => 4,
        ])->assertRedirect(route('restaurant.index'));

        $table = RestaurantTable::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('name', 'Table A1')->firstOrFail();

        $product = $this->productFor($business, 'Pasta', 30.00);
        $this->stockFor($business, $branch, $product, 5, $owner);
        $cashier = $this->cashierFor($business, $branch, 'auto-rest-cashier@example.test');

        $this->flushSession();
        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect(route('pos.index'));

        $this->actingAs($cashier)->get('/pos/payment')
            ->assertOk()
            ->assertSee('Order type')
            ->assertSee('Table A1');

        $this->actingAs($cashier)->post('/pos/checkout', [
            'payments' => [['method' => 'cash', 'amount' => 30]],
            'restaurant_table_id' => $table->id,
            'order_type' => 'dine_in',
        ])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->latest('id')->firstOrFail();
        $order = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertSame($table->id, (int) $order->restaurant_table_id);
        $this->assertSame('dine_in', $order->order_type);
        $this->assertSame($cashier->id, (int) $order->waiter_id);
        $this->assertSame('Pasta', $order->items[0]['name'] ?? null);
        $this->assertSame('occupied', $table->fresh()->status);

        $this->actingAs($owner)->get(route('restaurant.orders.kot', $order))
            ->assertOk()
            ->assertSee('KITCHEN ORDER TICKET')
            ->assertSee('Table A1')
            ->assertSee('DINE IN')
            ->assertSee('Pasta');
        $this->assertNotNull($order->fresh()->kot_printed_at);

        $this->actingAs($owner)->get('/restaurant')->assertOk()->assertSee('Table A1');
        $this->actingAs($owner)->put('/restaurant/orders/'.$order->id, ['status' => 'served'])
            ->assertRedirect(route('restaurant.index'));
        $this->assertSame('free', $table->fresh()->status);
        $this->assertNotNull($order->fresh()->completed_at);

        // Other industry module routes stay closed.
        $this->actingAs($owner)->get('/batches')->assertForbidden();
        $this->actingAs($owner)->get('/serials')->assertForbidden();
        $this->actingAs($owner)->get('/variants')->assertForbidden();
    }

    public function test_grocery_shop_enables_grocery_module_and_batch_fefo_flow_from_start(): void
    {
        [$owner, $business, $branch] = $this->provisionType('grocery-store', 'New Grocery', 'auto-grocery@example.test');

        $enabled = app(ModuleManager::class)->enabledFor($business->id);
        sort($enabled);
        $this->assertSame(['grocery'], $enabled);

        $this->flushSession();
        $this->actingAs($owner)->get('/modules')->assertOk();
        $this->actingAs($owner)->get('/batches')->assertOk();

        $product = $this->productFor($business, 'Yogurt', 10.00);
        $this->stockFor($business, $branch, $product, 7, $owner);

        // Register batches directly through the module page.
        $this->actingAs($owner)->post('/batches', [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'batch_number' => 'LATE',
            'expiry_date' => now()->addDays(10)->toDateString(),
            'quantity' => 5,
            'cost_price' => 5,
        ])->assertRedirect(route('batches.index'));
        $this->actingAs($owner)->post('/batches', [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'batch_number' => 'SOON',
            'expiry_date' => now()->addDays(2)->toDateString(),
            'quantity' => 2,
            'cost_price' => 5,
        ])->assertRedirect(route('batches.index'));

        $soon = ProductBatch::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('batch_number', 'SOON')->firstOrFail();
        $late = ProductBatch::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('batch_number', 'LATE')->firstOrFail();
        $this->assertSame('2.000', $soon->quantity);
        $this->assertSame('5.000', $late->quantity);

        $cashier = $this->cashierFor($business, $branch, 'auto-grocery-cashier@example.test');

        $this->flushSession();
        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 3,
        ])->assertRedirect(route('pos.index'));
        $this->actingAs($cashier)->post('/pos/checkout', [
            'payments' => [['method' => 'cash', 'amount' => 30]],
        ])->assertRedirect();

        // Oldest expiry goes first: the SOON batch is empty, LATE drops to 4.
        $this->assertSame('0.000', $soon->fresh()->quantity);
        $this->assertSame('4.000', $late->fresh()->quantity);
        $this->assertSame('4.000', $this->balanceValue($business, $branch, $product));

        // Other industry module routes stay closed.
        $this->actingAs($owner)->get('/restaurant')->assertForbidden();
        $this->actingAs($owner)->get('/serials')->assertForbidden();
        $this->actingAs($owner)->get('/variants')->assertForbidden();
    }

    public function test_mobile_shop_enables_mobile_module_and_serial_flow_from_start(): void
    {
        [$owner, $business, $branch] = $this->provisionType('mobile-phone-shop', 'New Mobile Shop', 'auto-mobile@example.test');

        $enabled = app(ModuleManager::class)->enabledFor($business->id);
        sort($enabled);
        $this->assertSame(['mobile_shop'], $enabled);

        $this->flushSession();
        $this->actingAs($owner)->get('/modules')->assertOk();

        $product = $this->productFor($business, 'Phone Pro', 500.00);
        $this->stockFor($business, $branch, $product, 3, $owner);

        $this->actingAs($owner)->post('/serials', [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'serial_number' => 'IMEI-AUTO-1',
        ])->assertRedirect(route('serials.index'));
        $this->actingAs($owner)->get('/serials')->assertOk()->assertSee('IMEI-AUTO-1');

        $serial = ProductSerial::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('serial_number', 'IMEI-AUTO-1')->firstOrFail();

        $cashier = $this->cashierFor($business, $branch, 'auto-mobile-cashier@example.test');

        $this->flushSession();
        $this->actingAs($cashier)->post('/pos/scan', ['barcode' => 'IMEI-AUTO-1'])
            ->assertRedirect(route('pos.index'));
        $this->assertEquals([$serial->id], session('pos_cart')['items'][$product->id.':0']['serial_ids']);

        $this->actingAs($cashier)->post('/pos/checkout', [
            'payments' => [['method' => 'card', 'amount' => 500]],
        ])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->latest('id')->firstOrFail();
        $this->assertSame(ProductSerial::STATUS_SOLD, $serial->fresh()->status);
        $this->assertSame($sale->id, (int) $serial->fresh()->sale_id);
        $this->assertSame('2.000', $this->balanceValue($business, $branch, $product));

        // Other industry module routes stay closed.
        $this->actingAs($owner)->get('/restaurant')->assertForbidden();
        $this->actingAs($owner)->get('/batches')->assertForbidden();
        $this->actingAs($owner)->get('/variants')->assertForbidden();
    }

    public function test_clothing_shop_enables_clothing_module_and_variant_flow_from_start(): void
    {
        [$owner, $business, $branch] = $this->provisionType('clothing-store', 'New Clothing Shop', 'auto-clothing@example.test');

        $enabled = app(ModuleManager::class)->enabledFor($business->id);
        sort($enabled);
        $this->assertSame(['clothing'], $enabled);

        $this->flushSession();
        $this->actingAs($owner)->get('/modules')->assertOk();

        $product = $this->productFor($business, 'Jacket', 60.00);
        $this->stockFor($business, $branch, $product, 5, $owner);

        $this->actingAs($owner)->post('/variants', [
            'product_id' => $product->id,
            'size' => 'L',
            'color' => 'Black',
            'sku' => 'JKT-L-BLK',
            'price_adjustment' => 0,
            'stock_quantity' => 3,
        ])->assertRedirect(route('variants.index'));
        $this->actingAs($owner)->get('/variants')->assertOk()->assertSee('JKT-L-BLK');

        $variant = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('sku', 'JKT-L-BLK')->firstOrFail();

        $cashier = $this->cashierFor($business, $branch, 'auto-clothing-cashier@example.test');

        $this->flushSession();
        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('L/Black');
        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
            'variant_id' => $variant->id,
        ])->assertRedirect(route('pos.index'));
        $this->actingAs($cashier)->post('/pos/checkout', [
            'payments' => [['method' => 'card', 'amount' => 60]],
        ])->assertRedirect();

        $this->assertSame('2.000', $variant->fresh()->stock_quantity);
        $this->assertSame('4.000', $this->balanceValue($business, $branch, $product));

        // Other industry module routes stay closed.
        $this->actingAs($owner)->get('/restaurant')->assertForbidden();
        $this->actingAs($owner)->get('/batches')->assertForbidden();
        $this->actingAs($owner)->get('/serials')->assertForbidden();
    }

    public function test_business_types_without_an_industry_match_start_with_no_module(): void
    {
        [$owner, $business] = $this->provisionType('hardware-store', 'New Hardware', 'auto-hardware@example.test');

        $this->assertSame([], app(ModuleManager::class)->enabledFor($business->id));

        $this->flushSession();
        $this->actingAs($owner)->get('/restaurant')->assertForbidden();
        $this->actingAs($owner)->get('/batches')->assertForbidden();
        $this->actingAs($owner)->get('/serials')->assertForbidden();
        $this->actingAs($owner)->get('/variants')->assertForbidden();

        // Unrelated modules cannot be enabled for this business type.
        $this->actingAs($owner)->post('/modules/restaurant/toggle', ['enable' => 1])
            ->assertForbidden();
        $this->assertSame([], app(ModuleManager::class)->enabledFor($business->id));
        $this->actingAs($owner)->get('/restaurant')->assertForbidden();
    }
}
