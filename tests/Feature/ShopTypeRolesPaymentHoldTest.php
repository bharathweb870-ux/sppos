<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\CashMovement;
use App\Models\HeldSale;
use App\Models\KitchenOrder;
use App\Models\PlatformAdmin;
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

class ShopTypeRolesPaymentHoldTest extends PosTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = \App\Models\Subscription::query()
            ->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = $plan->id;
        $subscription->save();
    }
    private function provisionShop(BusinessType $type, string $email, string $name): array
    {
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

    private function addStaffFor(Business $business, Branch $branch, string $email, string $roleSlug): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $business->id;
        $membership->save();

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('slug', $roleSlug)->firstOrFail();

        $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
        $userRole->business_id = $business->id;
        $userRole->save();

        $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branch->id]);
        $access->business_id = $business->id;
        $access->save();

        return $user->fresh();
    }

    private function makeProductFor(Business $business, string $name, float $price): Product
    {
        $this->productCounter++;

        $product = new Product([
            'category_id' => null,
            'name' => $name,
            'sku' => 'SKU-SHOP-'.$this->productCounter,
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

    private function latestSale(Business $business): Sale
    {
        return Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->latest('id')
            ->firstOrFail();
    }

    private function balance(Business $business, Branch $branch, Product $product): string
    {
        return (string) StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->where('product_id', $product->id)
            ->value('quantity');
    }

    public function test_every_shop_type_can_run_pos_sale_as_cashier_and_admin_view(): void
    {
        $types = BusinessType::query()->orderBy('id')->get();

        $this->assertGreaterThanOrEqual(14, $types->count());

        foreach ($types as $index => $type) {
            $ownerEmail = 'shop-owner-'.$index.'@example.test';
            $cashierEmail = 'shop-cashier-'.$index.'@example.test';

            [$owner, $business, $branch] = $this->provisionShop($type, $ownerEmail, $type->name.' Shop');
            $product = $this->makeProductFor($business, $type->name.' Item', 25.00);
            $this->stockFor($business, $branch, $product, 3, $owner);
            $cashier = $this->addStaffFor($business, $branch, $cashierEmail, 'cashier');

            $this->flushSession();
            $this->actingAs($owner)->get('/dashboard')
                ->assertOk()
                ->assertSee('Admin workspace');

            $this->flushSession();
            $this->actingAs($cashier)->get('/pos')
                ->assertRedirect(route('cash.index'));

            app(CashRegisterService::class)->openSession($cashier, $branch, 0);

            $this->flushSession();
            $this->actingAs($cashier)->get('/pos')
                ->assertOk()
                ->assertSee('Point of sale')
                ->assertSee($product->name);

            $this->actingAs($cashier)->post('/pos/cart/add', [
                'product_id' => $product->id,
                'quantity' => 1,
            ])->assertRedirect(route('pos.index'));

            $this->actingAs($cashier)->post('/pos/checkout', [
                'payments' => [['method' => 'cash', 'amount' => 100]],
            ])->assertRedirect();

            $sale = $this->latestSale($business);
            $this->assertSame($business->id, (int) $sale->business_id, 'Shop type: '.$type->name);
            $this->assertSame($branch->id, (int) $sale->branch_id, 'Shop type: '.$type->name);
            $this->assertSame($cashier->id, (int) $sale->user_id, 'Shop type: '.$type->name);
            $this->assertSame(Sale::STATUS_COMPLETED, $sale->status, 'Shop type: '.$type->name);
            $this->assertSame('25.00', $sale->total, 'Shop type: '.$type->name);
            $this->assertSame('25.00', $sale->paid_total, 'Shop type: '.$type->name);
            $this->assertSame('0.00', $sale->due_total, 'Shop type: '.$type->name);
            $this->assertSame('75.00', $sale->change_amount, 'Shop type: '.$type->name);
            $this->assertSame('2.000', $this->balance($business, $branch, $product), 'Shop type: '.$type->name);

            $this->flushSession();
            $this->actingAs($owner)->get('/sales')
                ->assertOk()
                ->assertSee($sale->invoice_number);
        }
    }

    public function test_all_payment_methods_and_failed_or_missing_payment_actions(): void
    {
        $product = $this->makeProduct('Payment Item', 20.00);
        $this->addStock($product, 20);
        $cashier = $this->addStaff('pay-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $methods = ['cash', 'card', 'bank_transfer', 'digital'];

        foreach ($methods as $method) {
            $this->addToCart($cashier, $product, 1);
            $amount = $method === 'cash' ? 50.00 : 20.00;

            $this->checkout($cashier, [['method' => $method, 'amount' => $amount]])->assertRedirect();

            $sale = $this->latestSale($this->business);
            $this->assertSame('20.00', $sale->total, $method);
            $this->assertSame('20.00', $sale->paid_total, $method);
            $this->assertSame($method === 'cash' ? '30.00' : '0.00', $sale->change_amount, $method);
            $this->assertDatabaseHas('sale_payments', [
                'business_id' => $this->business->id,
                'sale_id' => $sale->id,
                'method' => $method,
                'amount' => '20.00',
            ]);
        }

        $this->assertSame(4, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('16.000', $this->balance($this->business, $this->mainBranch, $product));
        $this->assertSame(1, CashMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', CashMovement::TYPE_SALE_PAYMENT)->count());

        // Missing, empty, invalid, overpaid or partial walk-in payment: no sale, no stock change, cart stays.
        $this->addToCart($cashier, $product, 1);
        $salesBefore = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count();

        $this->checkout($cashier, [['method' => 'cash', 'amount' => 0]])->assertSessionHasErrors('payments');
        $this->checkout($cashier, [])->assertSessionHasErrors('payments');
        $this->actingAs($cashier)->post('/pos/checkout', [])->assertSessionHasErrors('payments');
        $this->checkout($cashier, [['method' => 'crypto', 'amount' => 20]])->assertSessionHasErrors('payments');
        $this->checkout($cashier, [['method' => 'card', 'amount' => 25]])->assertSessionHasErrors('payments');
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 5]])->assertSessionHasErrors('payments');

        $this->assertSame($salesBefore, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('16.000', $this->balance($this->business, $this->mainBranch, $product));
        $this->assertEquals(1.0, session('pos_cart')['items'][$product->id.':0']['quantity']);

        // The unpaid cart can be held. Hold does not create a sale or move stock.
        $this->actingAs($cashier)->post('/pos/hold', ['note' => 'Payment pending'])
            ->assertRedirect(route('pos.index'));
        $this->assertSame([], session('pos_cart')['items']);
        $this->assertSame(1, HeldSale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame($salesBefore, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('16.000', $this->balance($this->business, $this->mainBranch, $product));

        // Resume and pay later.
        $held = HeldSale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->actingAs($cashier)->post('/pos/held/'.$held->id.'/resume')->assertRedirect(route('pos.index'));
        $this->assertEquals(1.0, session('pos_cart')['items'][$product->id.':0']['quantity']);
        $this->checkout($cashier, [['method' => 'card', 'amount' => 20]])->assertRedirect();
        $this->assertSame('15.000', $this->balance($this->business, $this->mainBranch, $product));
        $this->assertSame($salesBefore + 1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_hold_action_permissions_empty_cart_and_tenant_branch_isolation(): void
    {
        $product = $this->makeProduct('Held Item', 12.00);
        $this->addStock($product, 5);
        $cashier = $this->addStaff('hold-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);
        $employee = $this->addStaff('hold-employee@example.test', ['employee'], [$this->mainBranch->id]);
        $this->openRegister($employee, $this->mainBranch, 0);

        // Employee has sales.create but not sales.hold: no hold button and hold POST is blocked.
        $this->actingAs($employee)->get('/pos')->assertOk()->assertDontSee('Hold order');
        $this->addToCart($employee, $product, 1);
        $this->actingAs($employee)->post('/pos/hold', ['note' => 'No permission'])
            ->assertForbidden();
        $this->assertSame(0, HeldSale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());

        // Empty cart hold is rejected. Start a fresh session for the cashier.
        $this->flushSession();
        $this->actingAs($cashier)->post('/pos/hold', ['note' => 'Empty'])
            ->assertSessionHasErrors('cart');
        $this->assertSame(0, HeldSale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());

        // Cashier sees one hold form, holds cart, no sale and no stock deduction.
        $this->addToCart($cashier, $product, 2);
        $this->actingAs($cashier)->get('/pos')->assertOk();
        $html = $this->actingAs($cashier)->get('/pos')->getContent();
        $this->assertSame(1, substr_count($html, 'Hold order'));

        $this->actingAs($cashier)->post('/pos/hold', ['note' => 'Customer at counter'])
            ->assertRedirect(route('pos.index'));
        $held = HeldSale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('Customer at counter', $held->note);
        $this->assertSame([], session('pos_cart')['items']);
        $this->assertSame('5.000', $this->balance($this->business, $this->mainBranch, $product));
        $this->assertSame(0, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());

        $this->actingAs($cashier)->get('/pos/held')->assertOk()->assertSee('Customer at counter');

        // Another branch cashier does not see or resume this held sale.
        $branchCashier = $this->addStaff('hold-branch2@example.test', ['cashier'], [$this->secondBranch->id]);
        $this->openRegister($branchCashier, $this->secondBranch, 0);
        $this->flushSession();
        $this->actingAs($branchCashier)->get('/pos/held')->assertOk()->assertDontSee('Customer at counter');
        $this->actingAs($branchCashier)->post('/pos/held/'.$held->id.'/resume')->assertForbidden();

        // Another business cannot see or resume this held sale.
        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Hold Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Hold Owner',
            'email' => 'other-hold@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000066',
            'country' => 'Testland',
            'address' => '66 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $otherBusiness->id;
        $subscription->save();
        $this->flushSession();
        $this->actingAs($otherOwner)->get('/pos/held')->assertOk()->assertDontSee('Customer at counter');
        $this->actingAs($otherOwner)->post('/pos/held/'.$held->id.'/resume')->assertNotFound();
        $this->assertDatabaseHas('held_sales', ['id' => $held->id, 'business_id' => $this->business->id]);

        // The original cashier resumes and pays, then stock moves.
        $this->flushSession();
        $this->actingAs($cashier)->post('/pos/held/'.$held->id.'/resume')->assertRedirect(route('pos.index'));
        $this->assertEquals(2.0, session('pos_cart')['items'][$product->id.':0']['quantity']);
        $this->assertDatabaseMissing('held_sales', ['id' => $held->id]);
        $this->assertSame('5.000', $this->balance($this->business, $this->mainBranch, $product));

        $this->actingAs($cashier)->get('/pos/payment')->assertOk()->assertSee('Payment');
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 24]])->assertRedirect();
        $this->assertSame('3.000', $this->balance($this->business, $this->mainBranch, $product));
        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_admin_cashier_super_admin_roles_and_access(): void
    {
        $cashier = $this->addStaff('role-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $manager = $this->addStaff('role-manager@example.test', ['branch_manager'], [$this->mainBranch->id]);
        $accountant = $this->addStaff('role-accountant@example.test', ['accountant'], [$this->mainBranch->id]);

        // Business owner / admin interface.
        $this->actingAs($this->owner)->get('/dashboard')->assertOk()->assertSee('Admin workspace');
        $this->actingAs($this->owner)->get('/sales')->assertOk()->assertSee('Sales management');
        $this->actingAs($this->owner)->get('/admin')->assertRedirect(route('admin.login'));

        // Branch manager uses admin interface and can use POS.
        $this->actingAs($manager)->get('/dashboard')->assertOk();
        $this->actingAs($manager)->get('/pos')->assertOk()->assertSee('Point of sale');

        // Accountant cannot use POS.
        $this->actingAs($accountant)->get('/pos')->assertForbidden();

        // Cashier uses POS interface and is kept out of admin pages.
        $this->actingAs($cashier)->get('/pos')->assertRedirect(route('cash.index'));
        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(route('cash.index'));
        $this->actingAs($cashier)->get('/products')->assertForbidden();

        // Platform super admin opens platform areas, but cannot enter a tenant POS as a platform admin.
        $super = PlatformAdmin::query()->create([
            'name' => 'Super Admin',
            'email' => 'super-role@example.test',
            'password' => 'AdminPassword123!',
            'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
        ]);
        auth('web')->logout();
        $this->flushSession();
        $this->actingAs($super, 'platform_admin');
        auth()->shouldUse('platform_admin');
        $this->get('/admin')->assertOk()->assertSee('Platform overview');
        $this->get('/admin/businesses')->assertOk();
        $this->get('/admin/plans')->assertOk();
        $this->get('/admin/settings')->assertOk();
        $this->get('/admin/admins')->assertOk();
        // Tenant routes use the web guard. A platform admin has no web session.
        auth()->shouldUse('web');
        $this->get('/pos')->assertRedirect(route('login'));
    }

    public function test_restaurant_shop_table_order_and_kitchen_flow(): void
    {
        $type = \App\Models\BusinessType::query()->where('slug', 'restaurant')->firstOrFail();
        [$this->owner, $this->business] = app(\App\Services\BusinessProvisioner::class)->register([
            'business_name' => 'Restaurant Flow Shop',
            'business_type_id' => $type->id,
            'owner_name' => 'Restaurant Flow Owner',
            'email' => 'rest-flow@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000099',
            'country' => 'Testland',
            'address' => '99 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $this->owner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $this->business->id;
        $subscription->save();

        $this->mainBranch = \App\Models\Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'MAIN')->firstOrFail();
        $this->flushSession();

        $this->actingAs($this->owner)->post('/modules/restaurant/toggle', ['enable' => 1])
            ->assertRedirect(route('modules.index'));
        $this->assertTrue(app(ModuleManager::class)->isEnabled($this->business->id, 'restaurant'));

        $this->actingAs($this->owner)->post('/restaurant/tables', [
            'branch_id' => $this->mainBranch->id,
            'name' => 'Table 5',
            'capacity' => 4,
        ])->assertRedirect(route('restaurant.index'));

        $table = RestaurantTable::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Table 5')->firstOrFail();

        $product = $this->makeProduct('Grilled Fish', 40.00);
        $this->addStock($product, 5);
        $cashier = $this->addStaff('rest-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->addToCart($cashier, $product, 1);
        $this->actingAs($cashier)->get('/pos/payment')->assertOk()->assertSee('Order type')->assertSee('Table 5');
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 40]], [
            'restaurant_table_id' => $table->id,
            'order_type' => 'dine_in',
        ])->assertRedirect();

        $sale = $this->latestSale($this->business);
        $order = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertSame($table->id, (int) $order->restaurant_table_id);
        $this->assertStringContainsString('Type: dine in', (string) $order->notes);
        $this->assertStringContainsString('Grilled Fish', (string) $order->notes);
        $this->assertSame('occupied', $table->fresh()->status);

        $this->actingAs($this->owner)->get('/restaurant')->assertOk()->assertSee('Table 5');
        $this->actingAs($this->owner)->put('/restaurant/orders/'.$order->id, ['status' => 'served'])
            ->assertRedirect(route('restaurant.index'));
        $this->assertSame('free', $table->fresh()->status);
        $this->assertNotNull($order->fresh()->completed_at);
    }

    public function test_mobile_shop_serial_scan_hold_and_sale(): void
    {
        $this->switchBusinessType('mobile-phone-shop');
        app(ModuleManager::class)->enable($this->business->id, 'mobile_shop');

        $product = $this->makeProduct('Phone X', 500.00);
        $this->addStock($product, 3);

        $this->actingAs($this->owner)->post('/serials', [
            'product_id' => $product->id,
            'branch_id' => $this->mainBranch->id,
            'serial_number' => 'IMEI-1001',
        ])->assertRedirect(route('serials.index'));
        $this->actingAs($this->owner)->post('/serials', [
            'product_id' => $product->id,
            'branch_id' => $this->mainBranch->id,
            'serial_number' => 'IMEI-1002',
        ])->assertRedirect(route('serials.index'));

        $serial1 = ProductSerial::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('serial_number', 'IMEI-1001')->firstOrFail();
        $serial2 = ProductSerial::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('serial_number', 'IMEI-1002')->firstOrFail();

        $cashier = $this->addStaff('mobile-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        // Sale with one selected serial.
        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
            'serial_ids' => [$serial1->id],
        ])->assertRedirect(route('pos.index'));
        $this->checkout($cashier, [['method' => 'card', 'amount' => 500]])->assertRedirect();

        $sale = $this->latestSale($this->business);
        $this->assertSame(ProductSerial::STATUS_SOLD, $serial1->fresh()->status);
        $this->assertSame($sale->id, (int) $serial1->fresh()->sale_id);
        $this->assertNotNull($serial1->fresh()->sold_at);

        // Scan a serial, hold, resume, then pay. Serial stays in stock while held.
        $this->actingAs($cashier)->post('/pos/scan', ['barcode' => 'IMEI-1002'])
            ->assertRedirect(route('pos.index'));
        $this->assertEquals([$serial2->id], session('pos_cart')['items'][$product->id.':0']['serial_ids']);

        $this->actingAs($cashier)->post('/pos/hold', ['note' => 'Phone on hold'])
            ->assertRedirect(route('pos.index'));
        $this->assertSame(ProductSerial::STATUS_IN_STOCK, $serial2->fresh()->status);

        $held = HeldSale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $this->actingAs($cashier)->post('/pos/held/'.$held->id.'/resume')
            ->assertRedirect(route('pos.index'));
        $this->assertEquals([$serial2->id], session('pos_cart')['items'][$product->id.':0']['serial_ids']);

        $this->checkout($cashier, [['method' => 'digital', 'amount' => 500]])->assertRedirect();
        $this->assertSame(ProductSerial::STATUS_SOLD, $serial2->fresh()->status);
        $this->assertSame(2, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('1.000', $this->balance($this->business, $this->mainBranch, $product));
    }

    public function test_grocery_shop_batches_use_fefo_and_roll_back_on_short_batch(): void
    {
        $this->switchBusinessType('grocery-store');
        app(ModuleManager::class)->enable($this->business->id, 'grocery');

        $product = $this->makeProduct('Fresh Milk', 10.00);
        $this->addStock($product, 10);

        $later = new ProductBatch([
            'product_id' => $product->id, 'branch_id' => $this->mainBranch->id,
            'batch_number' => 'LATER', 'expiry_date' => now()->addDays(10)->toDateString(),
            'quantity' => 5, 'cost_price' => 5,
        ]);
        $later->business_id = $this->business->id;
        $later->save();

        $soon = new ProductBatch([
            'product_id' => $product->id, 'branch_id' => $this->mainBranch->id,
            'batch_number' => 'SOON', 'expiry_date' => now()->addDays(2)->toDateString(),
            'quantity' => 4, 'cost_price' => 5,
        ]);
        $soon->business_id = $this->business->id;
        $soon->save();

        $cashier = $this->addStaff('grocery-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->addToCart($cashier, $product, 6);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 60]])->assertRedirect();

        $this->assertSame('0.000', $soon->fresh()->quantity);
        $this->assertSame('3.000', $later->fresh()->quantity);
        $this->assertSame('4.000', $this->balance($this->business, $this->mainBranch, $product));

        // If batch stock is too low, the sale rolls back fully.
        $limited = $this->makeProduct('Batch Limited', 10.00);
        $this->addStock($limited, 10);
        $batch = new ProductBatch([
            'product_id' => $limited->id, 'branch_id' => $this->mainBranch->id,
            'batch_number' => 'ONLY-1', 'expiry_date' => now()->addDays(1)->toDateString(),
            'quantity' => 1, 'cost_price' => 5,
        ]);
        $batch->business_id = $this->business->id;
        $batch->save();

        $this->addToCart($cashier, $limited, 2);
        $this->checkout($cashier, [['method' => 'card', 'amount' => 20]])->assertSessionHasErrors('stock');

        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('1.000', $batch->fresh()->quantity);
        $this->assertSame('10.000', $this->balance($this->business, $this->mainBranch, $limited));
    }

    public function test_clothing_shop_variant_sale_reduces_variant_stock(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('T-Shirt', 30.00);
        $this->addStock($product, 5);
        $variant = new ProductVariant([
            'product_id' => $product->id, 'size' => 'M', 'color' => 'Blue',
            'sku' => 'TS-M-BLUE', 'price_adjustment' => 0, 'stock_quantity' => 5,
        ]);
        $variant->business_id = $this->business->id;
        $variant->save();

        $stock = new \App\Models\ProductVariantStock([
            'business_id' => $this->business->id,
            'branch_id' => $this->mainBranch->id,
            'product_variant_id' => $variant->id,
            'quantity' => 5,
        ]);
        $stock->save();

        $cashier = $this->addStaff('clothing-cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('M/Blue');
        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
            'variant_id' => $variant->id,
        ])->assertRedirect(route('pos.index'));

        $this->checkout($cashier, [['method' => 'card', 'amount' => 30]])->assertRedirect();

        $this->assertSame('4.000', $variant->fresh()->stock_quantity);
        $this->assertSame('4.000', $this->balance($this->business, $this->mainBranch, $product));
    }
}
