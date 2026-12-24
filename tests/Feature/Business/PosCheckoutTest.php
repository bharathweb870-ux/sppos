<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\CashRegisterSession;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class PosCheckoutTest extends PosTestCase
{
    public function test_barcode_scan_and_search_add_products_to_cart(): void
    {
        $product = $this->makeProduct('Milk 1L', 2.50, 0.0, '4001234567890');
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('Point of sale')->assertSee('Milk 1L');

        $this->actingAs($cashier)->post('/pos/scan', ['barcode' => '4001234567890'])
            ->assertRedirect(route('pos.index'));
        $this->assertEquals(['quantity' => 1.0, 'discount' => 0.0, 'variant_id' => null, 'serial_ids' => []], session('pos_cart')['items'][$product->id.':0']);

        // Scanning again increases the quantity.
        $this->actingAs($cashier)->post('/pos/scan', ['barcode' => '4001234567890']);
        $this->assertEquals(2.0, session('pos_cart')['items'][$product->id.':0']['quantity']);

        // Unknown barcode shows an error and does not change the cart.
        $this->actingAs($cashier)->from('/pos')->post('/pos/scan', ['barcode' => '0000000000000'])
            ->assertSessionHasErrors('barcode');
        $this->assertEquals(2.0, session('pos_cart')['items'][$product->id.':0']['quantity']);

        // SKU works as a scanned code too.
        $this->actingAs($cashier)->post('/pos/scan', ['barcode' => $product->sku]);
        $this->assertEquals(3.0, session('pos_cart')['items'][$product->id.':0']['quantity']);

        // Search finds the product in the catalog grid; an unknown term returns none.
        $found = $this->actingAs($cashier)->get('/pos?q=milk')->assertOk()->assertSee('Milk 1L');
        $this->assertCount(1, $found->viewData('products'));
        $empty = $this->actingAs($cashier)->get('/pos?q=nothingmatches')->assertOk();
        $this->assertCount(0, $empty->viewData('products'));
    }

    public function test_cash_checkout_requires_register_and_completes_sale_with_stock_deduction(): void
    {
        $product = $this->makeProduct('Rice 1kg', 10.00);
        $this->addStock($product, 20);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);

        $this->addToCart($cashier, $product, 3);

        // Cash payment without an open register is blocked.
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 30.00]])->assertSessionHasErrors('cash');
        $this->assertSame(0, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());

        $register = $this->openRegister($cashier, $this->mainBranch, 100.00);

        $response = $this->checkout($cashier, [['method' => 'cash', 'amount' => 30.00]]);
        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $response->assertRedirect(route('sales.receipt', ['sale' => $sale, 'print' => 1]));

        $this->assertSame('INV-000001', $sale->invoice_number);
        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);
        $this->assertSame('30.00', $sale->total);
        $this->assertSame('30.00', $sale->paid_total);
        $this->assertSame('0.00', $sale->due_total);
        $this->assertSame($this->business->id, $sale->business_id);
        $this->assertSame($this->mainBranch->id, (int) $sale->branch_id);
        $this->assertSame($cashier->id, (int) $sale->user_id);

        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();
        $this->assertSame('Rice 1kg', $item->product_name);
        $this->assertSame('3.000', $item->quantity);
        $this->assertSame('30.00', $item->line_total);

        // Stock deducted and movement recorded.
        $balance = StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $product->id)
            ->firstOrFail();
        $this->assertSame('17.000', $balance->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id, 'product_id' => $product->id, 'type' => 'sale',
            'quantity_change' => '-3.000', 'reference_type' => 'sale', 'reference_id' => $sale->id,
        ]);

        // Payment and cash movement recorded.
        $this->assertDatabaseHas('sale_payments', [
            'business_id' => $this->business->id, 'sale_id' => $sale->id, 'method' => 'cash', 'amount' => '30.00',
        ]);
        $this->assertDatabaseHas('cash_movements', [
            'business_id' => $this->business->id, 'cash_register_session_id' => $register->id,
            'type' => 'sale_payment', 'amount' => '30.00', 'reference_type' => 'sale', 'reference_id' => $sale->id,
        ]);

        // Cart is empty after checkout and the next sale gets the next number.
        $this->assertSame([], session('pos_cart')['items']);

        $this->addToCart($cashier, $product, 1);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 10.00]])->assertRedirect();
        $second = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)
            ->where('id', '!=', $sale->id)->firstOrFail();
        $this->assertSame('INV-000002', $second->invoice_number);

        // Sale detail and receipt show the sale.
        $this->actingAs($cashier)->get('/sales/'.$sale->id)->assertOk()->assertSee('INV-000001')->assertSee('Rice 1kg');
        $this->actingAs($cashier)->get('/sales/'.$sale->id.'/receipt')->assertOk()->assertSee('INV-000001')->assertSee('Print / Reprint');
        $this->actingAs($cashier)->get('/pos/sales-history')->assertOk()->assertSee('INV-000001')->assertSee('INV-000002');
    }

    public function test_tax_and_discount_calculation(): void
    {
        $this->enableTax(10);
        $product = $this->makeProduct('Juice', 100.00, 10.0);
        $this->addStock($product, 10);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->addToCart($cashier, $product, 2, 20.00);

        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('198.00');

        $this->checkout($cashier, [['method' => 'cash', 'amount' => 198.00]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('200.00', $sale->subtotal);
        $this->assertSame('20.00', $sale->discount_total);
        $this->assertSame('18.00', $sale->tax_total);
        $this->assertSame('198.00', $sale->total);

        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();
        $this->assertSame('10.00', $item->tax_rate);
        $this->assertSame('18.00', $item->tax_amount);
        $this->assertSame('198.00', $item->line_total);
    }

    public function test_discount_permission_is_enforced_on_server(): void
    {
        $product = $this->makeProduct('Soap', 50.00);
        $this->addStock($product, 10);
        $employee = $this->addStaff('employee@example.test', ['employee'], [$this->mainBranch->id]);
        $this->openRegister($employee, $this->mainBranch, 0);

        // Employee has sales.create but not sales.discount: discount update is ignored.
        $this->addToCart($employee, $product, 1);
        $this->actingAs($employee)->post('/pos/cart/update', [
            'product_id' => $product->id, 'quantity' => 1, 'discount' => 10,
        ])->assertRedirect(route('pos.index'));
        $this->assertEquals(0.0, session('pos_cart')['items'][$product->id.':0']['discount']);

        // Even a tampered cart with a discount is stopped at checkout.
        $cart = session('pos_cart');
        $cart['items'][$product->id.':0']['discount'] = 10.0;
        session(['pos_cart' => $cart]);

        $this->checkout($employee, [['method' => 'cash', 'amount' => 40.00]])->assertSessionHasErrors('discount');
        $this->assertSame(0, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_insufficient_stock_rolls_back_the_whole_sale(): void
    {
        $product = $this->makeProduct('Limited Item', 25.00);
        $this->addStock($product, 7);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 50.00);

        $this->addToCart($cashier, $product, 2);

        // Only 7 in stock: asking for 10 fails.
        $this->actingAs($cashier)->post('/pos/cart/update', ['product_id' => $product->id, 'quantity' => 10, 'discount' => 0]);

        $this->checkout($cashier, [['method' => 'cash', 'amount' => 250.00]])->assertSessionHasErrors('stock');

        $this->assertSame(0, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame(0, DB::table('sale_items')->where('business_id', $this->business->id)->count());
        $this->assertSame('7.000', StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('product_id', $product->id)->firstOrFail()->quantity);
        $this->assertSame(0, DB::table('cash_movements')->where('business_id', $this->business->id)->count());
        $this->assertSame(0, DB::table('invoice_sequences')->where('business_id', $this->business->id)->where('type', 'sale')->count());
    }

    public function test_multi_branch_pos_uses_selected_branch_stock_and_access(): void
    {
        $product = $this->makeProduct('Branch Item', 15.00);
        $this->addStock($product, 5, $this->secondBranch);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->secondBranch->id]);
        $this->openRegister($cashier, $this->secondBranch, 0);

        // Default selling branch is the only accessible branch (second branch).
        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('Second Branch');

        $this->addToCart($cashier, $product, 2);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 30.00]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame($this->secondBranch->id, (int) $sale->branch_id);
        $this->assertSame('3.000', StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('branch_id', $this->secondBranch->id)
            ->where('product_id', $product->id)->firstOrFail()->quantity);

        // Cashier cannot switch to a branch they are not assigned to.
        $this->actingAs($cashier)->post('/pos/branch', ['branch_id' => $this->mainBranch->id])->assertForbidden();

        // Owner selling from main branch (no stock there) is blocked.
        $this->actingAs($this->owner)->post('/pos/branch', ['branch_id' => $this->mainBranch->id])->assertRedirect(route('pos.index'));
        $this->openRegister($this->owner, $this->mainBranch, 0);
        $this->addToCart($this->owner, $product, 1);
        $this->checkout($this->owner, [['method' => 'cash', 'amount' => 15.00]])->assertSessionHasErrors('stock');
    }

    public function test_split_payment_and_customer_credit_rules(): void
    {
        $product = $this->makeProduct('Service Bundle', 100.00);
        $this->addStock($product, 10);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $customer = $this->makeCustomer('Credit Customer', 80.00, '+1000111');

        // Walk-in partial payment is blocked.
        $this->addToCart($cashier, $product, 1);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 40.00]])->assertSessionHasErrors('payments');

        // Select the customer, split cash + card, leave 20 on credit.
        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id])->assertRedirect(route('pos.index'));
        $this->checkout($cashier, [
            ['method' => 'cash', 'amount' => 30.00],
            ['method' => 'card', 'amount' => 50.00],
        ])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('100.00', $sale->total);
        $this->assertSame('80.00', $sale->paid_total);
        $this->assertSame('20.00', $sale->due_total);
        $this->assertSame($customer->id, (int) $sale->customer_id);
        $this->assertSame(2, DB::table('sale_payments')->where('sale_id', $sale->id)->count());
        $this->assertSame('20.00', $customer->fresh()->outstanding_balance);

        // Cash movement only for the cash part.
        $this->assertSame('30.00', number_format((float) DB::table('cash_movements')->where('business_id', $this->business->id)->sum('amount'), 2, '.', ''));

        // Payments above total are rejected.
        $this->addToCart($cashier, $product, 1);
        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => null]);
        $this->checkout($cashier, [['method' => 'card', 'amount' => 120.00]])->assertSessionHasErrors('payments');

        // Customer credit limit: 80 limit, 20 already used. A new 70 due exceeds it.
        $customer->refresh();
        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->checkout($cashier, [['method' => 'card', 'amount' => 30.00]])->assertSessionHasErrors('payments');

        // Paying 40 (due 60 <= 60 left) is allowed.
        $this->checkout($cashier, [['method' => 'card', 'amount' => 40.00]])->assertRedirect();
        $this->assertSame('80.00', $customer->fresh()->outstanding_balance);
    }

    public function test_duplicate_submit_with_same_cart_key_creates_one_sale(): void
    {
        $product = $this->makeProduct('Idempotent Item', 10.00);
        $this->addStock($product, 10);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->addToCart($cashier, $product, 1);
        $cartBefore = session('pos_cart');

        $this->checkout($cashier, [['method' => 'cash', 'amount' => 10.00]])->assertRedirect();
        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();

        // Simulate a double submit: the same cart with the same key is posted again.
        session(['pos_cart' => $cartBefore]);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 10.00]])
            ->assertRedirect(route('sales.receipt', ['sale' => $sale, 'print' => 1]));

        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('9.000', StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $product->id)->firstOrFail()->quantity);
        $this->assertSame(1, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'sale')->count());
    }

    public function test_hold_and_resume_sale(): void
    {
        $product = $this->makeProduct('Held Item', 12.00);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);

        $this->addToCart($cashier, $product, 2);

        $this->actingAs($cashier)->post('/pos/hold', ['note' => 'Customer at counter'])
            ->assertRedirect(route('pos.index'));

        $held = HeldSale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('Customer at counter', $held->note);
        $this->assertSame([], session('pos_cart')['items']);

        $this->actingAs($cashier)->get('/pos/held')->assertOk()->assertSee('Customer at counter');

        $this->actingAs($cashier)->post('/pos/held/'.$held->id.'/resume')->assertRedirect(route('pos.index'));
        $this->assertEquals(2.0, session('pos_cart')['items'][$product->id.':0']['quantity']);
        $this->assertDatabaseMissing('held_sales', ['id' => $held->id]);
    }

    public function test_pos_permissions_and_cross_tenant_sale_access(): void
    {
        $product = $this->makeProduct('Restricted Item', 10.00);
        $accountant = $this->addStaff('accountant@example.test', ['accountant'], [$this->mainBranch->id]);

        // Accountant has sales.view only, so no POS access.
        $this->actingAs($accountant)->get('/pos')->assertForbidden();
        $this->actingAs($accountant)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1])->assertForbidden();
        $this->actingAs($accountant)->post('/pos/checkout', ['payments' => [['method' => 'card', 'amount' => 10]]])->assertForbidden();

        // A guest is sent to the login page.
        auth()->logout();
        $this->get('/pos')->assertRedirect(route('login'));
        $this->get('/sales')->assertRedirect(route('login'));

        // Owner makes a sale on the main branch.
        $this->addStock($product, 5);
        $this->openRegister($this->owner, $this->mainBranch, 0);
        $this->addToCart($this->owner, $product, 1);
        $this->checkout($this->owner, [['method' => 'card', 'amount' => 10.00]])->assertRedirect();
        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $saleItemId = $sale->items()->withoutGlobalScope('business')->firstOrFail()->id;

        // Accountant (sales.view) can read sales and receipts.
        $this->actingAs($accountant)->get('/sales/'.$sale->id)->assertOk();
        $this->actingAs($accountant)->get('/sales/'.$sale->id.'/receipt')->assertOk();

        // A cashier assigned only to the second branch cannot open a main-branch sale.
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->secondBranch->id]);
        $this->actingAs($cashier)->get('/sales/'.$sale->id)->assertForbidden();
        $this->actingAs($cashier)->get('/sales/'.$sale->id.'/receipt')->assertForbidden();
        $this->actingAs($cashier)->get('/pos/sales-history')->assertOk()->assertDontSee($sale->invoice_number);

        // Another business cannot see or open this sale.
        [$otherOwner, $otherBusiness] = app(\App\Services\BusinessProvisioner::class)->register([
            'business_name' => 'Other Tenant',
            'business_type_id' => \App\Models\BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000009',
            'country' => 'Testland',
            'address' => '9 Road',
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

        $this->actingAs($otherOwner)->get('/sales')->assertOk()->assertDontSee($sale->invoice_number);
        $this->actingAs($otherOwner)->get('/sales/'.$sale->id)->assertNotFound();
        $this->actingAs($otherOwner)->get('/sales/'.$sale->id.'/receipt')->assertNotFound();
        $this->actingAs($otherOwner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$saleItemId => 1], 'method' => 'card',
        ])->assertNotFound();

        // Another business cannot add this product to its cart.
        $this->actingAs($otherOwner)->from('/pos')->post('/pos/cart/add', [
            'product_id' => $product->id, 'quantity' => 1,
        ])->assertSessionHasErrors('product');
    }
}
