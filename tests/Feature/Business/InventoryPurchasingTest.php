<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BusinessType;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;

class InventoryPurchasingTest extends PosTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $subscription = \App\Models\Subscription::query()
            ->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = $plan->id;
        $subscription->save();
    }
    private function makeSupplier(string $name = 'Acme Wholesale'): Supplier
    {
        $supplier = new Supplier([
            'name' => $name,
            'contact_person' => 'Sam',
            'mobile' => '+15550001',
            'email' => 'sam@acme.test',
            'is_active' => true,
        ]);
        $supplier->business_id = $this->business->id;
        $supplier->save();

        return $supplier;
    }

    private function otherOwner(): \App\Models\User
    {
        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Inventory Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other-inv@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000003',
            'country' => 'Testland',
            'address' => '3 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $otherBusiness->id;
        $subscription->save();

        return $otherOwner;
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

    private function createDraftOrder(array $items, ?Branch $branch = null, ?Supplier $supplier = null): PurchaseOrder
    {
        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => ($branch ?? $this->mainBranch)->id,
            'supplier_id' => $supplier?->id,
            'note' => 'Weekly restock',
            'items' => $items,
        ])->assertRedirect();

        return PurchaseOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->latest('id')->firstOrFail();
    }

    public function test_supplier_crud_rules_and_permissions(): void
    {
        $this->actingAs($this->owner)->get('/suppliers')->assertOk()->assertSee('No suppliers yet');

        $this->actingAs($this->owner)->post('/suppliers', [
            'name' => 'Fresh Foods',
            'contact_person' => 'Ana',
            'mobile' => '+15550002',
            'email' => 'ana@fresh.test',
            'address' => '2 Market Street',
            'notes' => 'Delivers on Monday',
            'is_active' => '1',
            'business_id' => 999999,
        ])->assertRedirect(route('suppliers.index'));

        $supplier = Supplier::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Fresh Foods')->firstOrFail();
        $this->assertSame($this->business->id, $supplier->business_id);
        $this->assertTrue($supplier->is_active);

        // Duplicate name in the same business fails.
        $this->actingAs($this->owner)->from('/suppliers/create')->post('/suppliers', [
            'name' => 'Fresh Foods',
        ])->assertSessionHasErrors('name');

        // Invalid email is rejected.
        $this->actingAs($this->owner)->from('/suppliers/create')->post('/suppliers', [
            'name' => 'Bad Email',
            'email' => 'not-an-email',
        ])->assertSessionHasErrors('email');

        $this->actingAs($this->owner)->get('/suppliers?q=fresh')->assertOk()->assertSee('Fresh Foods')->assertDontSee('Bad Email');

        $this->actingAs($this->owner)->get('/suppliers/'.$supplier->id.'/edit')
            ->assertOk()->assertSee('Edit supplier: Fresh Foods');

        $this->actingAs($this->owner)->put('/suppliers/'.$supplier->id, [
            'name' => 'Fresh Foods Ltd',
            'contact_person' => 'Ana B',
            'email' => 'ana@fresh.test',
            // is_active missing means inactive
        ])->assertRedirect(route('suppliers.index'));

        $supplier->refresh();
        $this->assertSame('Fresh Foods Ltd', $supplier->name);
        $this->assertFalse($supplier->is_active);

        // Clean supplier can be deleted.
        $clean = $this->makeSupplier('Clean Supplier');
        $this->actingAs($this->owner)->delete('/suppliers/'.$clean->id)->assertRedirect(route('suppliers.index'));
        $this->assertDatabaseMissing('suppliers', ['id' => $clean->id]);

        // Cashier has no supplier permissions.
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->get('/suppliers')->assertForbidden();
        $this->actingAs($cashier)->post('/suppliers', ['name' => 'Nope'])->assertForbidden();

        // Branch manager can create and edit but not delete.
        $manager = $this->addStaff('manager@example.test', ['branch_manager'], [$this->mainBranch->id]);
        $this->actingAs($manager)->get('/suppliers')->assertOk();
        $this->actingAs($manager)->post('/suppliers', ['name' => 'Manager Supplier'])->assertRedirect();
        $this->actingAs($manager)->delete('/suppliers/'.$supplier->id)->assertForbidden();

        // Cross tenant access is blocked.
        $other = $this->otherOwner();
        $this->actingAs($other)->get('/suppliers/'.$supplier->id.'/edit')->assertNotFound();
        $this->actingAs($other)->put('/suppliers/'.$supplier->id, ['name' => 'Stolen'])->assertNotFound();
        $this->actingAs($other)->delete('/suppliers/'.$supplier->id)->assertNotFound();
        $this->actingAs($other)->get('/suppliers')->assertOk()->assertDontSee('Fresh Foods');
    }

    public function test_purchase_order_draft_edit_receive_and_stock_added(): void
    {
        $supplier = $this->makeSupplier();
        $rice = $this->makeProduct('Rice 5kg', 12.00);
        $oil = $this->makeProduct('Cooking Oil', 8.00);

        $this->actingAs($this->owner)->get('/purchase-orders/create')->assertOk()->assertSee('New purchase order');

        $order = $this->createDraftOrder([
            ['product_id' => $rice->id, 'quantity' => 20, 'unit_cost' => 3.50, 'expiry_date' => '2027-01-01'],
            ['product_id' => $oil->id, 'quantity' => 5, 'unit_cost' => 2.00, 'expiry_date' => '2027-01-01'],
        ], $this->mainBranch, $supplier);

        $this->assertSame('PO-000001', $order->po_number);
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $order->status);
        $this->assertSame('80.00', $order->total);
        $this->assertSame($supplier->id, (int) $order->supplier_id);
        $this->assertSame($this->mainBranch->id, (int) $order->branch_id);
        $this->assertSame(2, $order->items()->withoutGlobalScope('business')->count());

        // Draft order does not change stock yet.
        $this->assertSame('0.000', $this->balance($this->mainBranch, $rice));
        $this->assertSame(0, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'purchase')->count());

        $this->actingAs($this->owner)->get('/purchase-orders/'.$order->id)
            ->assertOk()
            ->assertSee('PO-000001')
            ->assertSee('Rice 5kg')
            ->assertSee('Receive purchase order')
            ->assertSee('data-confirm="Receive the goods for purchase order PO-000001 now? The quantities you entered are added to stock and this cannot be undone."', false);

        // Edit the draft: quantity and note change, total is recalculated.
        $this->actingAs($this->owner)->get('/purchase-orders/'.$order->id.'/edit')
            ->assertOk()->assertSee('Edit purchase order PO-000001');

        $this->actingAs($this->owner)->put('/purchase-orders/'.$order->id, [
            'supplier_id' => $supplier->id,
            'note' => 'Updated order',
            'items' => [
                ['product_id' => $rice->id, 'quantity' => 25, 'unit_cost' => 3.50, 'expiry_date' => '2027-01-01'],
                ['product_id' => $oil->id, 'quantity' => 5, 'unit_cost' => 2.00, 'expiry_date' => '2027-01-01'],
            ],
        ])->assertRedirect(route('purchase-orders.show', $order));

        $order->refresh();
        $this->assertSame('97.50', $order->total);
        $this->assertSame('Updated order', $order->note);
        $this->assertSame(2, $order->items()->withoutGlobalScope('business')->count());

        // Receive adds the stock to the order branch.
        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')
            ->assertRedirect(route('purchase-orders.show', $order));

        $order->refresh();
        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $order->status);
        $this->assertSame($this->owner->id, (int) $order->received_by);
        $this->assertNotNull($order->received_at);

        $this->assertSame('25.000', $this->balance($this->mainBranch, $rice));
        $this->assertSame('5.000', $this->balance($this->mainBranch, $oil));
        $this->assertSame('0.000', $this->balance($this->secondBranch, $rice));

        $movement = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $rice->id)
            ->where('type', 'purchase')
            ->firstOrFail();
        $this->assertSame('25.000', $movement->quantity_change);
        $this->assertSame($this->mainBranch->id, (int) $movement->branch_id);
        $this->assertSame($this->owner->id, (int) $movement->user_id);
        $this->assertSame('purchase_order', $movement->reference_type);
        $this->assertSame($order->id, (int) $movement->reference_id);
        $this->assertStringContainsString('PO-000001', (string) $movement->reason);

        // A received order cannot be received again, changed or deleted.
        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)
            ->post('/purchase-orders/'.$order->id.'/receive')
            ->assertSessionHasErrors('order');
        $this->assertSame('25.000', $this->balance($this->mainBranch, $rice));

        $this->actingAs($this->owner)->get('/purchase-orders/'.$order->id.'/edit')
            ->assertRedirect(route('purchase-orders.show', $order));

        $this->actingAs($this->owner)->put('/purchase-orders/'.$order->id, [
            'items' => [['product_id' => $rice->id, 'quantity' => 99, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('order');

        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)
            ->delete('/purchase-orders/'.$order->id)
            ->assertSessionHasErrors('order');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id]);

        // The supplier now has an order and cannot be deleted.
        $this->actingAs($this->owner)->from('/suppliers/'.$supplier->id.'/edit')
            ->delete('/suppliers/'.$supplier->id)
            ->assertSessionHasErrors('supplier');
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
    }

    public function test_purchase_order_can_be_cancelled_or_deleted_while_draft(): void
    {
        $product = $this->makeProduct('Draft Item', 5.00);

        $cancel = $this->createDraftOrder([
            ['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 1.00, 'expiry_date' => '2027-01-01'],
        ]);
        $this->actingAs($this->owner)->post('/purchase-orders/'.$cancel->id.'/cancel')
            ->assertRedirect(route('purchase-orders.show', $cancel));
        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $cancel->fresh()->status);
        $this->assertSame('0.000', $this->balance($this->mainBranch, $product));

        // A cancelled order cannot be received.
        $this->actingAs($this->owner)->from('/purchase-orders/'.$cancel->id)
            ->post('/purchase-orders/'.$cancel->id.'/receive')
            ->assertSessionHasErrors('order');
        $this->assertSame('0.000', $this->balance($this->mainBranch, $product));

        $draft = $this->createDraftOrder([
            ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 1.00, 'expiry_date' => '2027-01-01'],
        ]);
        $this->assertSame('PO-000002', $draft->po_number);

        $this->actingAs($this->owner)->delete('/purchase-orders/'.$draft->id)
            ->assertRedirect(route('purchase-orders.index'));
        $this->assertDatabaseMissing('purchase_orders', ['id' => $draft->id]);
        $this->assertDatabaseMissing('purchase_order_items', ['purchase_order_id' => $draft->id]);

        // List and search.
        $orders = $this->actingAs($this->owner)->get('/purchase-orders')->assertOk()->viewData('orders');
        $this->assertSame(['PO-000001'], $orders->pluck('po_number')->all());

        $cancelled = $this->actingAs($this->owner)->get('/purchase-orders?status=cancelled')->assertOk()->viewData('orders');
        $this->assertSame(['PO-000001'], $cancelled->pluck('po_number')->all());
    }

    public function test_purchase_order_validation_branch_rule_and_permissions(): void
    {
        $product = $this->makeProduct('Valid Item', 10.00);
        $inactive = $this->makeProduct('Inactive Item', 10.00, 0.0, null, null);
        $inactive->is_active = false;
        $inactive->save();

        // Empty items.
        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => '', 'quantity' => '', 'unit_cost' => '', 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('items');

        // Missing product row.
        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => '', 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('items');

        // Zero quantity, missing cost, duplicate product, inactive product.
        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 0, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => '', 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01'],
                ['product_id' => $product->id, 'quantity' => 3, 'unit_cost' => 1, 'expiry_date' => '2027-01-01'],
            ],
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $inactive->id, 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('items');

        // Invalid supplier ID is rejected.
        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'supplier_id' => 999999,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('supplier_id');

        // Inactive branch is rejected.
        $this->secondBranch->is_active = false;
        $this->secondBranch->save();
        $this->actingAs($this->owner)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('branch_id');
        $this->secondBranch->is_active = true;
        $this->secondBranch->save();

        $this->assertSame(0, PurchaseOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());

        // Supervisor can view and create, but cannot receive or edit.
        $supervisor = $this->addStaff('supervisor@example.test', ['supervisor'], [$this->mainBranch->id]);
        $this->actingAs($supervisor)->get('/purchase-orders')->assertOk();
        $this->actingAs($supervisor)->get('/purchase-orders/create')->assertOk();
        $this->actingAs($supervisor)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3, 'unit_cost' => 2, 'expiry_date' => '2027-01-01']],
        ])->assertRedirect();

        $order = PurchaseOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame($supervisor->id, (int) $order->user_id);

        $this->actingAs($supervisor)->post('/purchase-orders/'.$order->id.'/receive')->assertForbidden();
        $this->actingAs($supervisor)->get('/purchase-orders/'.$order->id.'/edit')->assertForbidden();
        $this->actingAs($supervisor)->put('/purchase-orders/'.$order->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 2, 'expiry_date' => '2027-01-01']],
        ])->assertForbidden();
        $this->actingAs($supervisor)->post('/purchase-orders/'.$order->id.'/cancel')->assertForbidden();
        $this->actingAs($supervisor)->delete('/purchase-orders/'.$order->id)->assertForbidden();

        // Inventory manager can view only.
        $inventoryManager = $this->addStaff('inv@example.test', ['inventory_manager'], [$this->mainBranch->id]);
        $this->actingAs($inventoryManager)->get('/purchase-orders')->assertOk();
        $this->actingAs($inventoryManager)->get('/purchase-orders/create')->assertForbidden();
        $this->actingAs($inventoryManager)->get('/purchase-orders/'.$order->id)->assertOk();

        // Accountant can view only.
        $accountant = $this->addStaff('acc@example.test', ['accountant'], [$this->mainBranch->id]);
        $this->actingAs($accountant)->get('/purchase-orders')->assertOk();
        $this->actingAs($accountant)->post('/purchase-orders/'.$order->id.'/receive')->assertForbidden();

        // Cashier has no purchase permissions.
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->get('/purchase-orders')->assertForbidden();
        $this->actingAs($cashier)->get('/purchase-orders/'.$order->id)->assertForbidden();

        // Branch restriction: supervisor cannot create for or see the second branch.
        $this->actingAs($supervisor)->from('/purchase-orders/create')->post('/purchase-orders', [
            'branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertForbidden();

        $otherBranchOrder = $this->createDraftOrder([
            ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 1, 'expiry_date' => '2027-01-01'],
        ], $this->secondBranch);

        $visible = $this->actingAs($supervisor)->get('/purchase-orders')->assertOk()->viewData('orders');
        $this->assertSame([$order->po_number], $visible->pluck('po_number')->all());
        $this->actingAs($supervisor)->get('/purchase-orders/'.$otherBranchOrder->id)->assertForbidden();
        $this->actingAs($supervisor)->post('/purchase-orders/'.$otherBranchOrder->id.'/receive')->assertForbidden();

        // Purchasing manager can receive.
        $purchasing = $this->addStaff('purchasing@example.test', ['purchasing_manager'], [$this->mainBranch->id]);
        $this->actingAs($purchasing)->post('/purchase-orders/'.$order->id.'/receive')
            ->assertRedirect(route('purchase-orders.show', $order));
        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $order->fresh()->status);

        // Cross tenant access is blocked.
        $other = $this->otherOwner();
        $otherOrders = $this->actingAs($other)->get('/purchase-orders')->assertOk()->viewData('orders');
        $this->assertCount(0, $otherOrders);
        $this->actingAs($other)->get('/purchase-orders/'.$order->id)->assertNotFound();
        $this->actingAs($other)->get('/purchase-orders/'.$order->id.'/edit')->assertNotFound();
        $this->actingAs($other)->post('/purchase-orders/'.$order->id.'/receive')->assertNotFound();
        $this->actingAs($other)->put('/purchase-orders/'.$order->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertNotFound();
        $this->actingAs($other)->delete('/purchase-orders/'.$order->id)->assertNotFound();
    }

    public function test_stock_transfer_moves_stock_between_branches(): void
    {
        $product = $this->makeProduct('Transfer Item', 15.00);
        $this->addStock($product, 10, $this->mainBranch);

        $this->actingAs($this->owner)->get('/stock-transfers/create')->assertOk()->assertSee('New stock transfer');

        $this->actingAs($this->owner)->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'note' => 'Weekend demand',
            'items' => [['product_id' => $product->id, 'quantity' => 4]],
        ])->assertRedirect();

        $transfer = StockTransfer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('TRF-000001', $transfer->transfer_number);
        $this->assertSame($this->mainBranch->id, (int) $transfer->from_branch_id);
        $this->assertSame($this->secondBranch->id, (int) $transfer->to_branch_id);
        $this->assertSame($this->owner->id, (int) $transfer->user_id);
        $this->assertNotNull($transfer->transferred_at);
        $this->assertSame('Weekend demand', $transfer->note);
        $this->assertSame(1, $transfer->items()->withoutGlobalScope('business')->count());

        $this->assertSame('6.000', $this->balance($this->mainBranch, $product));
        $this->assertSame('4.000', $this->balance($this->secondBranch, $product));

        $out = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'transfer_out')->firstOrFail();
        $this->assertSame('-4.000', $out->quantity_change);
        $this->assertSame($this->mainBranch->id, (int) $out->branch_id);
        $this->assertSame('stock_transfer', $out->reference_type);
        $this->assertSame($transfer->id, (int) $out->reference_id);

        $in = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'transfer_in')->firstOrFail();
        $this->assertSame('4.000', $in->quantity_change);
        $this->assertSame($this->secondBranch->id, (int) $in->branch_id);
        $this->assertSame('stock_transfer', $in->reference_type);
        $this->assertSame($transfer->id, (int) $in->reference_id);

        $this->actingAs($this->owner)->get('/stock-transfers')
            ->assertOk()->assertSee('TRF-000001')->assertSee('Main Branch')->assertSee('Second Branch');

        $this->actingAs($this->owner)->get('/stock-transfers/'.$transfer->id)
            ->assertOk()
            ->assertSee('TRF-000001')
            ->assertSee('Transfer Item')
            ->assertSee('Weekend demand');

        // Not enough stock rolls back the whole transfer.
        $this->actingAs($this->owner)->from('/stock-transfers/create')->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->owner)->from('/stock-transfers/create')->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 7]],
        ])->assertSessionHasErrors('stock');

        $this->assertSame('6.000', $this->balance($this->mainBranch, $product));
        $this->assertSame('4.000', $this->balance($this->secondBranch, $product));
        $this->assertSame(1, StockTransfer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());

        // Same branch is rejected.
        $this->actingAs($this->owner)->from('/stock-transfers/create')->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('to_branch_id');
    }

    public function test_stock_transfer_validation_permissions_and_tenant_rules(): void
    {
        $product = $this->makeProduct('Scarce Item', 5.00);
        $this->addStock($product, 2, $this->mainBranch);

        // Empty rows.
        $this->actingAs($this->owner)->from('/stock-transfers/create')->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => '', 'quantity' => '']],
        ])->assertSessionHasErrors('items');

        // Zero quantity.
        $this->actingAs($this->owner)->from('/stock-transfers/create')->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 0]],
        ])->assertSessionHasErrors('items.0.quantity');

        // Inactive target branch.
        $this->secondBranch->is_active = false;
        $this->secondBranch->save();
        $this->actingAs($this->owner)->from('/stock-transfers/create')->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('branch');
        $this->secondBranch->is_active = true;
        $this->secondBranch->save();

        $this->assertSame(0, StockTransfer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());

        // Cashier can view but cannot create a transfer.
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->get('/stock-transfers')->assertForbidden();
        $this->actingAs($cashier)->get('/stock-transfers/create')->assertForbidden();
        $this->actingAs($cashier)->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertForbidden();

        // Inventory manager has inventory.transfer.
        $inventoryManager = $this->addStaff('inv@example.test', ['inventory_manager'], [$this->mainBranch->id, $this->secondBranch->id]);
        $this->actingAs($inventoryManager)->post('/stock-transfers', [
            'from_branch_id' => $this->mainBranch->id,
            'to_branch_id' => $this->secondBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertRedirect();

        $mainTransfer = StockTransfer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->latest('id')->firstOrFail();

        // A user with only the main branch can see the transfer but cannot send stock out of the second branch.
        $mainOnly = $this->addStaff('mainonly@example.test', ['inventory_manager'], [$this->mainBranch->id]);
        $this->actingAs($mainOnly)->get('/stock-transfers/'.$mainTransfer->id)->assertOk();
        $this->actingAs($mainOnly)->get('/stock-transfers/create')
            ->assertOk()->assertSee('Main Branch')->assertDontSee('Second Branch');

        $this->actingAs($mainOnly)->post('/stock-transfers', [
            'from_branch_id' => $this->secondBranch->id,
            'to_branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertForbidden();

        // A transfer between two other branches is hidden from the main-only user.
        $third = new Branch(['name' => 'Third Branch', 'code' => 'BR3', 'is_default' => false, 'is_active' => true]);
        $third->business_id = $this->business->id;
        $third->save();
        $this->addStock($product, 3, $this->secondBranch);

        $this->actingAs($this->owner)->post('/stock-transfers', [
            'from_branch_id' => $this->secondBranch->id,
            'to_branch_id' => $third->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertRedirect();

        $hidden = StockTransfer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->latest('id')->firstOrFail();

        $visible = $this->actingAs($mainOnly)->get('/stock-transfers')->assertOk()->viewData('transfers');
        $this->assertSame([$mainTransfer->transfer_number], $visible->pluck('transfer_number')->all());
        $this->actingAs($mainOnly)->get('/stock-transfers/'.$hidden->id)->assertForbidden();

        // Branch with transfer history cannot be deleted.
        $this->actingAs($this->owner)->from('/branches')
            ->delete('/branches/'.$third->id)
            ->assertSessionHasErrors('branch');
        $this->assertDatabaseHas('branches', ['id' => $third->id]);

        // Branch with purchase order history cannot be deleted.
        $order = $this->createDraftOrder([
            ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 1, 'expiry_date' => '2027-01-01'],
        ], $this->secondBranch);
        $fourth = new Branch(['name' => 'Fourth Branch', 'code' => 'BR4', 'is_default' => false, 'is_active' => true]);
        $fourth->business_id = $this->business->id;
        $fourth->save();
        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $fourth->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertRedirect();
        $this->actingAs($this->owner)->from('/branches')
            ->delete('/branches/'.$fourth->id)
            ->assertSessionHasErrors('branch');
        $this->assertNotNull($order->fresh());

        // Cross tenant access is blocked.
        $other = $this->otherOwner();
        $this->actingAs($other)->get('/stock-transfers')->assertOk()->assertDontSee($mainTransfer->transfer_number);
        $this->actingAs($other)->get('/stock-transfers/'.$mainTransfer->id)->assertNotFound();
        $this->actingAs($other)->get('/stock-transfers/create')->assertOk();
    }

    public function test_stock_adjustments_and_history_page(): void
    {
        $product = $this->makeProduct('Adjust Item', 20.00);

        $this->actingAs($this->owner)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'direction' => 'add',
            'quantity' => 8,
            'reason' => 'Opening count',
        ])->assertRedirect(route('inventory.index'));

        $this->assertSame('8.000', $this->balance($this->mainBranch, $product));

        $this->actingAs($this->owner)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'direction' => 'remove',
            'quantity' => 2.5,
            'reason' => 'Damaged',
        ])->assertRedirect(route('inventory.index'));

        $this->assertSame('5.500', $this->balance($this->mainBranch, $product));

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id,
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity_change' => '8.000',
            'reason' => 'Opening count',
            'user_id' => $this->owner->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity_change' => '-2.500',
            'reason' => 'Damaged',
        ]);

        // Removing more than the available stock fails and does not change stock.
        $this->actingAs($this->owner)->from('/inventory')->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'direction' => 'remove',
            'quantity' => 99,
            'reason' => 'Too much',
        ])->assertSessionHasErrors('stock');
        $this->assertSame('5.500', $this->balance($this->mainBranch, $product));

        // A product ID that does not belong to this business is rejected.
        $this->actingAs($this->owner)->from('/inventory')->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => 999999,
            'direction' => 'add',
            'quantity' => 1,
        ])->assertSessionHasErrors('product_id');

        // Cashier can view inventory and history but cannot adjust.
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->get('/inventory')->assertForbidden();
        $this->actingAs($cashier)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'direction' => 'add',
            'quantity' => 1,
        ])->assertForbidden();

        $this->actingAs($cashier)->get('/inventory/movements')->assertForbidden();

        // History filters: type, branch and search.
        $this->addStock($product, 3, $this->secondBranch);

        $this->actingAs($this->owner)->get('/inventory/movements?type=adjustment&branch_id='.$this->secondBranch->id)
            ->assertOk()
            ->assertSee('Second Branch')
            ->assertDontSee('Damaged');

        $this->actingAs($this->owner)->get('/inventory/movements?q=Adjust')
            ->assertOk()->assertSee('Adjust Item');

        $this->actingAs($this->owner)->get('/inventory/movements?q=NoSuchProduct')
            ->assertOk()->assertSee('No stock movements found');

        // Inventory branch filter on the stock page.
        $balances = $this->actingAs($this->owner)->get('/inventory?branch_id='.$this->secondBranch->id)
            ->assertOk()
            ->assertSee('Second Branch')
            ->viewData('balances');
        $this->assertSame([$this->secondBranch->id], $balances->pluck('branch_id')->unique()->values()->all());

        // Supervisor has inventory.adjust.
        $supervisor = $this->addStaff('supervisor@example.test', ['supervisor'], [$this->mainBranch->id]);
        $this->actingAs($supervisor)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'direction' => 'add',
            'quantity' => 1,
        ])->assertRedirect(route('inventory.index'));
        $this->assertSame('6.500', $this->balance($this->mainBranch, $product));

        // Restricted user cannot adjust stock at a branch they cannot access.
        $this->actingAs($supervisor)->post('/inventory/adjust', [
            'branch_id' => $this->secondBranch->id,
            'product_id' => $product->id,
            'direction' => 'add',
            'quantity' => 1,
        ])->assertForbidden();
    }

    public function test_low_stock_alerts_and_threshold_setting(): void
    {
        $low = $this->makeProduct('Low Stock Rice', 5.00);
        $safe = $this->makeProduct('Safe Beans', 5.00);
        $noAlert = $this->makeProduct('No Alert Salt', 5.00);

        // Save alert levels on the product form.
        $this->actingAs($this->owner)->put('/products/'.$low->id, [
            'name' => 'Low Stock Rice',
            'sku' => $low->sku,
            'unit' => 'pcs',
            'selling_price' => '5.00',
            'tax_rate' => '0',
            'low_stock_threshold' => '10',
            'is_active' => '1',
        ])->assertRedirect(route('products.edit', $low));

        $this->actingAs($this->owner)->get('/products/'.$low->id.'/edit')
            ->assertOk()->assertSee('Low stock alert level')->assertSee('10');

        $this->actingAs($this->owner)->put('/products/'.$safe->id, [
            'name' => 'Safe Beans',
            'sku' => $safe->sku,
            'unit' => 'pcs',
            'selling_price' => '5.00',
            'low_stock_threshold' => '5',
            'is_active' => '1',
        ])->assertRedirect(route('products.edit', $safe));

        $this->assertSame('10.000', $low->fresh()->low_stock_threshold);
        $this->assertSame('0.000', $noAlert->fresh()->low_stock_threshold);

        // Low Stock Rice has 4 in main (alert), Safe Beans has 8 (safe), No Alert Salt has no stock record.
        $this->addStock($low, 4, $this->mainBranch);
        $this->addStock($safe, 8, $this->mainBranch);

        $alerts = $this->actingAs($this->owner)->get('/inventory?low=1')
            ->assertOk()
            ->assertSee('Low stock items')
            ->assertSee('Low Stock Rice')
            ->viewData('alerts');

        $this->assertSame(['Low Stock Rice'], $alerts->pluck('product.name')->unique()->values()->all());
        $this->assertSame('4.000', $alerts->first()['quantity']);

        // Dashboard shows the alert count.
        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('Low stock alert')
            ->assertSee('1 item is at or below the low stock level');

        // Restock above the threshold clears the alert in the main branch.
        $this->actingAs($this->owner)->post('/inventory/adjust', [
            'branch_id' => $this->mainBranch->id,
            'product_id' => $low->id,
            'direction' => 'add',
            'quantity' => 7,
            'reason' => 'Restock',
        ])->assertRedirect(route('inventory.index'));

        $mainOnly = $this->actingAs($this->owner)->get('/inventory?low=1&branch_id='.$this->mainBranch->id);
        $this->assertCount(0, $mainOnly->viewData('alerts'));
        $mainOnly->assertSee('No low stock items right now');

        // Raising the threshold makes Safe Beans (8) low at main.
        $this->actingAs($this->owner)->put('/products/'.$safe->id, [
            'name' => 'Safe Beans',
            'sku' => $safe->sku,
            'unit' => 'pcs',
            'selling_price' => '5.00',
            'low_stock_threshold' => '8',
            'is_active' => '1',
        ])->assertRedirect(route('products.edit', $safe));

        $names = $this->actingAs($this->owner)->get('/inventory?low=1')
            ->viewData('alerts')->pluck('product.name')->unique()->values()->all();
        $this->assertSame(['Safe Beans'], $names);

        // Receiving a purchase order above the threshold clears the alert.
        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $safe->id, 'quantity' => 5, 'unit_cost' => 2, 'expiry_date' => '2027-01-01']],
        ])->assertRedirect();
        $order = PurchaseOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')->assertRedirect();

        $names = $this->actingAs($this->owner)->get('/inventory?low=1')->viewData('alerts')->pluck('product.name')->unique()->values()->all();
        $this->assertSame([], $names);

        // The products list shows the alert level.
        $this->actingAs($this->owner)->get('/products')
            ->assertOk()->assertSee('Alert at')->assertSee('Low Stock Rice');
    }

    public function test_purchase_order_partial_receiving_updates_stock_and_tracks_quantities(): void
    {
        $rice = $this->makeProduct('Partial Rice', 10.00);
        $oil = $this->makeProduct('Partial Oil', 8.00);

        $order = $this->createDraftOrder([
            ['product_id' => $rice->id, 'quantity' => 10, 'unit_cost' => 2.00, 'expiry_date' => '2027-01-01'],
            ['product_id' => $oil->id, 'quantity' => 4, 'unit_cost' => 5.00, 'expiry_date' => '2027-01-01'],
        ]);

        $this->actingAs($this->owner)->get('/purchase-orders/'.$order->id)
            ->assertOk()
            ->assertSee('Ordered')
            ->assertSee('Received')
            ->assertSee('Remaining')
            ->assertSee('Receive purchase order');

        $riceItemId = $order->items()->withoutGlobalScope('business')->where('product_id', $rice->id)->firstOrFail()->id;
        $oilItemId = $order->items()->withoutGlobalScope('business')->where('product_id', $oil->id)->firstOrFail()->id;

        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive', [
            'items' => [
                $riceItemId => 4,
                $oilItemId => 0,
            ],
        ])->assertRedirect(route('purchase-orders.show', $order));

        $order->refresh();
        $riceItem = $order->items()->withoutGlobalScope('business')->where('product_id', $rice->id)->firstOrFail();
        $oilItem = $order->items()->withoutGlobalScope('business')->where('product_id', $oil->id)->firstOrFail();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $order->status);
        $this->assertSame('4.000', $riceItem->received_quantity);
        $this->assertSame('6.000', $riceItem->remainingQuantity());
        $this->assertSame('0.000', $oilItem->received_quantity);
        $this->assertSame('4.000', $oilItem->remainingQuantity());
        $this->assertSame('4.000', $this->balance($this->mainBranch, $rice));
        $this->assertSame('0.000', $this->balance($this->mainBranch, $oil));

        $firstMovement = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('type', 'purchase')
            ->firstOrFail();
        $this->assertSame('4.000', $firstMovement->quantity_change);
        $this->assertSame($rice->id, (int) $firstMovement->product_id);
        $this->assertSame($order->id, (int) $firstMovement->reference_id);

        $this->actingAs($this->owner)->get('/purchase-orders/'.$order->id.'/edit')
            ->assertRedirect(route('purchase-orders.show', $order));
        $this->actingAs($this->owner)->put('/purchase-orders/'.$order->id, [
            'items' => [['product_id' => $rice->id, 'quantity' => 99, 'unit_cost' => 1, 'expiry_date' => '2027-01-01']],
        ])->assertSessionHasErrors('order');
        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)
            ->delete('/purchase-orders/'.$order->id)
            ->assertSessionHasErrors('order');

        $this->actingAs($this->owner)->get('/purchase-orders/'.$order->id)
            ->assertOk()
            ->assertSee('Partially received')
            ->assertSee('Receive purchase order');

        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)->post('/purchase-orders/'.$order->id.'/receive', [
            'items' => [
                $riceItem->id => 7,
            ],
        ])->assertSessionHasErrors('items');
        $this->assertSame('4.000', $this->balance($this->mainBranch, $rice));
        $this->assertSame('4.000', $riceItem->fresh()->received_quantity);

        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)->post('/purchase-orders/'.$order->id.'/receive', [
            'items' => [999999 => 1],
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)->post('/purchase-orders/'.$order->id.'/receive', [
            'items' => [$riceItem->id => 0],
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive', [
            'items' => [
                $riceItem->id => 6,
                $oilItem->id => 2,
            ],
        ])->assertRedirect(route('purchase-orders.show', $order));

        $order->refresh();
        $riceItem->refresh();
        $oilItem->refresh();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $order->status);
        $this->assertSame('10.000', $riceItem->received_quantity);
        $this->assertSame('2.000', $oilItem->received_quantity);
        $this->assertSame('10.000', $this->balance($this->mainBranch, $rice));
        $this->assertSame('2.000', $this->balance($this->mainBranch, $oil));

        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')
            ->assertRedirect(route('purchase-orders.show', $order));

        $order->refresh();
        $oilItem->refresh();

        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $order->status);
        $this->assertSame('4.000', $oilItem->received_quantity);
        $this->assertSame('4.000', $this->balance($this->mainBranch, $oil));

        $purchaseMovements = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('type', 'purchase')
            ->count();
        $this->assertSame(4, $purchaseMovements);

        $this->actingAs($this->owner)->from('/purchase-orders/'.$order->id)
            ->post('/purchase-orders/'.$order->id.'/receive')
            ->assertSessionHasErrors('order');

        $partial = $this->createDraftOrder([
            ['product_id' => $rice->id, 'quantity' => 5, 'unit_cost' => 2.00, 'expiry_date' => '2027-01-01'],
        ]);
        $item = $partial->items()->withoutGlobalScope('business')->firstOrFail();
        $this->actingAs($this->owner)->post('/purchase-orders/'.$partial->id.'/receive', [
            'items' => [$item->id => 2],
        ])->assertRedirect(route('purchase-orders.show', $partial));

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $partial->fresh()->status);
        $this->actingAs($this->owner)->post('/purchase-orders/'.$partial->id.'/cancel')
            ->assertRedirect(route('purchase-orders.show', $partial));
        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $partial->fresh()->status);
        $this->assertSame('12.000', $this->balance($this->mainBranch, $rice));

        $this->actingAs($this->owner)->from('/purchase-orders/'.$partial->id)
            ->post('/purchase-orders/'.$partial->id.'/receive')
            ->assertSessionHasErrors('order');
    }

}
