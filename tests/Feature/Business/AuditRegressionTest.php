<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatchAllocation;
use App\Models\StockBalance;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\ModuleManager;
use App\Services\PlanEntitlements;
use App\Services\PurchaseOrderService;
use App\Services\ReportService;
use App\Services\VariantGenerator;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class AuditRegressionTest extends PosTestCase
{
    private function variantId(Product $product, string $size): int
    {
        return (int) ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->where('size', $size)
            ->orderBy('id')
            ->value('id');
    }

    public function test_cart_variant_lines_stay_separate(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Shirt', 100.00);
        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M', 'L']]),
            'stock_quantity' => 5,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $m = $this->variantId($product, 'M');
        $l = $this->variantId($product, 'L');

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1, 'variant_id' => $m]);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1, 'variant_id' => $l]);

        $items = session('pos_cart')['items'];
        $this->assertCount(2, $items);
        $this->assertSame(1.0, (float) $items[$product->id.':'.$m]['quantity']);
        $this->assertSame(1.0, (float) $items[$product->id.':'.$l]['quantity']);
        $this->assertSame($m, (int) $items[$product->id.':'.$m]['variant_id']);
        $this->assertSame($l, (int) $items[$product->id.':'.$l]['variant_id']);

        $this->actingAs($cashier)->post('/pos/cart/remove', ['product_id' => $product->id, 'variant_id' => $m]);
        $this->assertCount(1, session('pos_cart')['items']);
        $this->assertArrayHasKey($product->id.':'.$l, session('pos_cart')['items']);
    }

    public function test_cart_migration_old_key(): void
    {
        $product = $this->makeProduct('Milk', 10.00);
        $this->addStock($product, 10);

        session(['pos_cart' => [
            'items' => [
                $product->id => ['product_id' => $product->id, 'quantity' => 2, 'discount' => 0, 'variant_id' => null, 'serial_ids' => []],
            ],
            'customer_id' => null,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ]]);

        $cart = app(\App\Services\CartService::class)->cart();
        $this->assertArrayHasKey($product->id.':0', $cart['items']);
        $this->assertSame(2.0, (float) $cart['items'][$product->id.':0']['quantity']);

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 20]]])->assertRedirect();
        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_refund_restock_variant(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Jacket', 50.00);
        $this->addStock($product, 10);
        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M']]),
            'stock_quantity' => 2,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $variantId = $this->variantId($product, 'M');

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 2, 'variant_id' => $variantId]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 100]]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
            'restock' => '1',
        ])->assertRedirect(route('sales.show', $sale));

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();
        $this->assertSame('2.000', number_format((float) $stock->quantity, 3, '.', ''));
    }

    public function test_refund_restock_batch_and_old_sale_fallback(): void
    {
        $this->switchBusinessType('grocery-store');
        app(ModuleManager::class)->enable($this->business->id, 'grocery');

        $product = $this->makeProduct('Rice', 10.00);
        $this->addStock($product, 10);
        $supplier = new \App\Models\Supplier(['name' => 'S', 'is_active' => true]);
        $supplier->business_id = $this->business->id;
        $supplier->save();

        $subscription = \App\Models\Subscription::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail()->id;
        $subscription->save();

        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 2, 'expiry_date' => '2027-01-01']],
        ])->assertRedirect();
        $order = PurchaseOrder::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')->assertRedirect();

        $batch = ProductBatch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('product_id', $product->id)->firstOrFail();
        $originalQty = (string) $batch->quantity;

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 2]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 20]]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();
        $this->assertGreaterThan(0, SaleItemBatchAllocation::query()->withoutGlobalScope('business')->where('sale_item_id', $item->id)->count());

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
            'restock' => '1',
        ])->assertRedirect(route('sales.show', $sale));

        $batch->refresh();
        $this->assertSame($originalQty, number_format((float) $batch->quantity, 3, '.', ''));

        // Old sale with no allocation rows refunds without error.
        $oldSale = new Sale([
            'branch_id' => $this->mainBranch->id,
            'user_id' => $this->owner->id,
            'invoice_number' => 'INV-OLD',
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => '10.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'total' => '10.00',
            'paid_total' => '10.00',
            'due_total' => '0.00',
            'change_amount' => '0.00',
            'refunded_total' => '0.00',
            'sold_at' => now(),
        ]);
        $oldSale->business_id = $this->business->id;
        $oldSale->save();

        $oldItem = new SaleItem([
            'sale_id' => $oldSale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'unit_price' => '10.00',
            'quantity' => '1.000',
            'line_subtotal' => '10.00',
            'discount_amount' => '0.00',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'line_total' => '10.00',
            'serial_ids' => [],
        ]);
        $oldItem->business_id = $this->business->id;
        $oldItem->save();

        $this->actingAs($this->owner)->post('/sales/'.$oldSale->id.'/refund', [
            'items' => [$oldItem->id => 1],
            'method' => 'card',
            'restock' => '1',
        ])->assertRedirect(route('sales.show', $oldSale));
    }

    public function test_refund_restock_serial(): void
    {
        $this->switchBusinessType('mobile-phone-shop');
        app(ModuleManager::class)->enable($this->business->id, 'mobile_shop');

        $product = $this->makeProduct('Phone', 100.00);
        $this->addStock($product, 5);
        $this->actingAs($this->owner)->post('/serials', [
            'product_id' => $product->id,
            'branch_id' => $this->mainBranch->id,
            'serial_number' => 'SN-1',
        ])->assertRedirect(route('serials.index'));
        $serial = ProductSerial::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);
        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
            'serial_ids' => [$serial->id],
        ]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 100]]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
            'restock' => '1',
        ])->assertRedirect(route('sales.show', $sale));

        $serial->refresh();
        $this->assertSame(ProductSerial::STATUS_IN_STOCK, $serial->status);
        $this->assertNull($serial->sale_id);

        // Without restock, serial stays sold.
        $this->actingAs($this->owner)->post('/serials', [
            'product_id' => $product->id,
            'branch_id' => $this->mainBranch->id,
            'serial_number' => 'SN-2',
        ])->assertRedirect(route('serials.index'));
        $serial2 = ProductSerial::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->where('serial_number', 'SN-2')->firstOrFail();

        $this->actingAs($cashier)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => 1,
            'serial_ids' => [$serial2->id],
        ]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 100]]])->assertRedirect();
        $sale2 = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->orderBy('id', 'desc')->firstOrFail();
        $item2 = $sale2->items()->withoutGlobalScope('business')->firstOrFail();

        $this->actingAs($this->owner)->post('/sales/'.$sale2->id.'/refund', [
            'items' => [$item2->id => 1],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $sale2));

        $serial2->refresh();
        $this->assertSame(ProductSerial::STATUS_SOLD, $serial2->status);
    }

    public function test_refund_no_restock(): void
    {
        $product = $this->makeProduct('Book', 25.00);
        $this->addStock($product, 10);

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 2]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 50]]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $sale));

        $balance = StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $product->id)
            ->firstOrFail();
        $this->assertSame('8.000', number_format((float) $balance->quantity, 3, '.', ''));
    }

    public function test_variant_branch_isolation(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Pants', 40.00);
        $this->addStock($product, 5, $this->secondBranch);
        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M']]),
            'stock_quantity' => 5,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $variantId = $this->variantId($product, 'M');

        $cashier = $this->addStaff('cashier2@example.test', ['cashier'], [$this->secondBranch->id]);
        $this->openRegister($cashier, $this->secondBranch, 0);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1, 'variant_id' => $variantId]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 40]]])->assertSessionHasErrors('stock');

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();
        $this->assertSame('5.000', number_format((float) $stock->quantity, 3, '.', ''));
    }

    public function test_variant_regeneration_no_duplicates(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Dup Shirt', 40.00);

        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M', 'L']]),
            'stock_quantity' => 1,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $countAfterOne = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->count();

        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M', 'L']]),
            'stock_quantity' => 1,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $countAfterTwo = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->count();

        $this->assertSame($countAfterOne, $countAfterTwo);
    }

    public function test_variant_regeneration_preserves_stock(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Stock Shirt', 40.00);

        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M']]),
            'stock_quantity' => 7,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $variantId = $this->variantId($product, 'M');
        $before = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_variant_id', $variantId)
            ->where('branch_id', $this->mainBranch->id)
            ->firstOrFail();

        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M']]),
            'stock_quantity' => 0,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));

        $after = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_variant_id', $variantId)
            ->where('branch_id', $this->mainBranch->id)
            ->firstOrFail();

        $this->assertSame(number_format((float) $before->quantity, 3, '.', ''), number_format((float) $after->quantity, 3, '.', ''));
    }

    public function test_variant_generation_without_tenant_context(): void
    {
        $product = $this->makeProduct('Context Shirt', 40.00);
        app(TenantContext::class)->clear();

        $variants = app(VariantGenerator::class)->generate($product, ['Size' => ['M']], ['stock_quantity' => 2]);
        $this->assertCount(1, $variants);

        $variant = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->firstOrFail();
        $this->assertSame($this->business->id, (int) $variant->business_id);
    }

    public function test_credit_limit(): void
    {
        $product = $this->makeProduct('Credit Item', 60.00);
        $this->addStock($product, 10);
        $customer = $this->makeCustomer('Credit Buyer', 100.00);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 10]]])->assertRedirect();
        $customer->refresh();
        $this->assertSame(1, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('50.00', number_format((float) $customer->outstanding_balance, 2, '.', ''));

        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 10]]])->assertRedirect();
        $customer->refresh();
        $this->assertSame(2, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('100.00', number_format((float) $customer->outstanding_balance, 2, '.', ''));

        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->actingAs($cashier)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($cashier)->post('/pos/checkout', ['payments' => [['method' => 'cash', 'amount' => 10]]])->assertSessionHasErrors('payments');
        $customer->refresh();
        $this->assertSame(2, Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('100.00', number_format((float) $customer->outstanding_balance, 2, '.', ''));
    }

    public function test_credit_limit_stale_customer(): void
    {
        $product = $this->makeProduct('Credit Item', 60.00);
        $this->addStock($product, 10);
        $customer = $this->makeCustomer('Credit Buyer', 100.00);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        Customer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->whereKey($customer->id)
            ->update(['outstanding_balance' => 90]);

        $staleCustomer = Customer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->whereKey($customer->id)
            ->firstOrFail();
        $staleCustomer->outstanding_balance = 0;

        // Build cart through session the same way POS does.
        $membership = \App\Models\BusinessMembership::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('user_id', $cashier->id)
            ->firstOrFail();
        $context = app(\App\Tenancy\TenantContext::class);
        $context->set($this->business, $membership, [], null);
        session(['pos_cart' => [
            'items' => [$product->id.':0' => [
                'product_id' => $product->id,
                'quantity' => 1,
                'discount' => 0,
                'variant_id' => null,
                'serial_ids' => [],
            ]],
            'customer_id' => $customer->id,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ]]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        try {
            app(\App\Services\CheckoutService::class)->checkout(
                $this->business,
                $context,
                $this->mainBranch,
                $cashier,
                $staleCustomer,
                [['method' => 'cash', 'amount' => 10]],
                null,
                (string) session('pos_cart.key')
            );
        } finally {
            $customer->refresh();
            $this->assertSame('90.00', number_format((float) $customer->outstanding_balance, 2, '.', ''));
        }
    }

    public function test_po_receive_grocery(): void
    {
        $this->switchBusinessType('grocery-store');
        app(ModuleManager::class)->enable($this->business->id, 'grocery');
        $subscription = \App\Models\Subscription::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail()->id;
        $subscription->save();

        $product = $this->makeProduct('Grocery Item', 10.00);

        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3, 'unit_cost' => 2, 'expiry_date' => '2027-02-02']],
        ])->assertRedirect();
        $order = PurchaseOrder::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')->assertRedirect();

        $batch = ProductBatch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->firstOrFail();
        $this->assertSame('3.000', number_format((float) $batch->quantity, 3, '.', ''));
        $this->assertSame('2027-02-02', $batch->expiry_date->format('Y-m-d'));

        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 2, 'expiry_date' => null]],
        ])->assertRedirect();
        $order2 = PurchaseOrder::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->orderBy('id', 'desc')->firstOrFail();
        $this->actingAs($this->owner)->from('/purchase-orders/'.$order2->id)
            ->post('/purchase-orders/'.$order2->id.'/receive')
            ->assertSessionHasErrors('items');
    }

    public function test_po_receive_variant(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');
        $subscription = \App\Models\Subscription::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail()->id;
        $subscription->save();

        $product = $this->makeProduct('Variant Item', 10.00);
        $this->actingAs($this->owner)->post('/variants/generate', [
            'product_id' => $product->id,
            'attributes_json' => json_encode(['Size' => ['M']]),
            'stock_quantity' => 0,
            'price_adjustment' => 0,
        ])->assertRedirect(route('variants.index'));
        $variantId = $this->variantId($product, 'M');

        $this->actingAs($this->owner)->post('/purchase-orders', [
            'branch_id' => $this->mainBranch->id,
            'items' => [['product_id' => $product->id, 'variant_id' => $variantId, 'quantity' => 4, 'unit_cost' => 2, 'expiry_date' => '2027-01-01']],
        ])->assertRedirect();
        $order = PurchaseOrder::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->actingAs($this->owner)->post('/purchase-orders/'.$order->id.'/receive')->assertRedirect();

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();
        $this->assertSame('4.000', number_format((float) $stock->quantity, 3, '.', ''));
    }

    public function test_subscription_trial_to_paid(): void
    {
        $plan = SubscriptionPlan::query()->where('slug', '!=', 'trial')->where('monthly_price', '>', 0)->firstOrFail();

        $this->actingAs($this->owner)->post('/subscription/select', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertRedirect(route('subscription.checkout'));

        $pending = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('status', Subscription::STATUS_PENDING)
            ->first();
        $this->assertNotNull($pending);

        $this->assertTrue(app(PlanEntitlements::class)->isEntitled($this->business));
    }

    public function test_admin_payment_paid_activates_pending(): void
    {
        $plan = SubscriptionPlan::query()->where('slug', '!=', 'trial')->where('monthly_price', '>', 0)->firstOrFail();
        $this->actingAs($this->owner)->post('/subscription/select', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertRedirect(route('subscription.checkout'));

        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('status', Subscription::STATUS_PENDING)
            ->firstOrFail();

        $payment = SubscriptionPayment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('subscription_id', $subscription->id)
            ->firstOrFail();

        $admin = PlatformAdmin::query()->create([
            'name' => 'Admin',
            'email' => 'admin-'.uniqid().'@example.test',
            'password' => 'AdminPassword123!',
            'role' => PlatformAdmin::ROLE_FINANCE_ADMIN,
        ]);

        $this->actingAs($admin, 'platform_admin')
            ->post('/admin/payments/'.$payment->id.'/status', ['status' => 'paid'])
            ->assertRedirect();

        $subscription->refresh();
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertNotNull($subscription->ends_at);
        $endsAt = $subscription->ends_at->toDateTimeString();

        $this->actingAs($this->owner)->get('/subscription/callback')->assertRedirect();
        $subscription->refresh();
        $this->assertSame($endsAt, $subscription->ends_at->toDateTimeString());
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
    }

    public function test_admin_payment_refunded(): void
    {
        $plan = SubscriptionPlan::query()->where('slug', '!=', 'trial')->where('monthly_price', '>', 0)->firstOrFail();
        $this->actingAs($this->owner)->post('/subscription/select', [
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ])->assertRedirect(route('subscription.checkout'));

        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('status', Subscription::STATUS_PENDING)
            ->firstOrFail();

        $payment = SubscriptionPayment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('subscription_id', $subscription->id)
            ->firstOrFail();

        $admin = PlatformAdmin::query()->create([
            'name' => 'Admin',
            'email' => 'admin2-'.uniqid().'@example.test',
            'password' => 'AdminPassword123!',
            'role' => PlatformAdmin::ROLE_FINANCE_ADMIN,
        ]);

        $this->actingAs($admin, 'platform_admin')
            ->post('/admin/payments/'.$payment->id.'/status', ['status' => 'paid'])
            ->assertRedirect();

        $paidPayment = SubscriptionPayment::query()->withoutGlobalScope('business')->find($payment->id);
        $this->actingAs($admin, 'platform_admin')
            ->post('/admin/payments/'.$paidPayment->id.'/status', ['status' => 'refunded'])
            ->assertRedirect();

        $subscription->refresh();
        $this->assertSame(Subscription::STATUS_CANCELLED, $subscription->status);
        $this->assertFalse(app(PlanEntitlements::class)->isEntitled($this->business));
    }

    public function test_reports_timezone(): void
    {
        $this->business->timezone = 'Asia/Colombo';
        $this->business->save();

        $local = Carbon::parse('2026-01-02 01:00:00', 'Asia/Colombo');
        $sale = new Sale([
            'branch_id' => $this->mainBranch->id,
            'user_id' => $this->owner->id,
            'invoice_number' => 'INV-TZ',
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => '10.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'total' => '10.00',
            'paid_total' => '10.00',
            'due_total' => '0.00',
            'change_amount' => '0.00',
            'refunded_total' => '0.00',
            'sold_at' => $local->utc(),
        ]);
        $sale->business_id = $this->business->id;
        $sale->save();

        $metricsDay = app(ReportService::class)->salesMetrics($this->business->id, [$this->mainBranch->id], null, '2026-01-02', '2026-01-02');
        $metricsPrev = app(ReportService::class)->salesMetrics($this->business->id, [$this->mainBranch->id], null, '2026-01-01', '2026-01-01');

        $this->assertSame(1, $metricsDay['count']);
        $this->assertSame(0, $metricsPrev['count']);
    }

    public function test_sales_report_net_figures(): void
    {
        $sale = new Sale([
            'branch_id' => $this->mainBranch->id,
            'user_id' => $this->owner->id,
            'invoice_number' => 'INV-NET',
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'total' => '100.00',
            'paid_total' => '100.00',
            'due_total' => '0.00',
            'change_amount' => '0.00',
            'refunded_total' => '30.00',
            'sold_at' => now(),
        ]);
        $sale->business_id = $this->business->id;
        $sale->save();

        $metrics = app(ReportService::class)->salesMetrics($this->business->id, [$this->mainBranch->id], null, now()->toDateString(), now()->toDateString());
        $this->assertSame(70.0, $metrics['net_sales']);
        $this->assertSame(70.0, $metrics['net_paid']);
    }
}