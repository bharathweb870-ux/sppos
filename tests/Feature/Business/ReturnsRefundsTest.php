<?php

namespace Tests\Feature\Business;

use App\Models\Refund;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class ReturnsRefundsTest extends PosTestCase
{
    private function completedCashSale(float $price = 25.00, float $quantity = 2, string $method = 'cash', float $paid = null): array
    {
        $product = $this->makeProduct('Returnable Item', $price);
        $this->addStock($product, 10);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $register = $this->openRegister($cashier, $this->mainBranch, 0);

        $this->addToCart($cashier, $product, $quantity);
        $total = round($price * $quantity, 2);

        $this->checkout($cashier, [['method' => $method, 'amount' => $paid ?? $total]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->latest('id')->firstOrFail();

        return [$sale, $sale->items()->withoutGlobalScope('business')->firstOrFail(), $cashier, $register, $product];
    }

    public function test_partial_cash_refund_restocks_and_records_cash_movement(): void
    {
        [$sale, $item, $cashier, $register, $product] = $this->completedCashSale(25.00, 2);
        $owner = $this->owner;

        // Owner opens their own register to pay out cash.
        $ownerRegister = $this->openRegister($owner, $this->mainBranch, 50.00);

        $this->actingAs($owner)->get('/sales/'.$sale->id)
            ->assertOk()
            ->assertSee('Return items and refund')
            ->assertSee('data-confirm="Record this return and refund? The refund cannot be undone."', false);

        $this->actingAs($owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'cash',
            'restock' => '1',
            'reason' => 'Damaged pack',
        ])->assertRedirect(route('sales.show', $sale));

        $return = DB::table('returns')->where('business_id', $this->business->id)->first();
        $this->assertNotNull($return);
        $this->assertSame('RET-000001', $return->return_number);
        $this->assertSame('25.00', number_format((float) $return->total, 2, '.', ''));
        $this->assertSame(1, (int) $return->restocked);
        $this->assertSame('Damaged pack', $return->reason);

        $refund = Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('REF-000001', $refund->refund_number);
        $this->assertSame('cash', $refund->method);
        $this->assertSame('25.00', $refund->amount);

        // Stock: started 10, sold 2 (8), returned 1 (9).
        $this->assertSame('9.000', StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $product->id)->firstOrFail()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id, 'product_id' => $product->id,
            'type' => 'sale_return', 'quantity_change' => '1.000', 'reference_type' => 'return', 'reference_id' => $return->id,
        ]);

        // Cash leaves the owner's register.
        $this->assertDatabaseHas('cash_movements', [
            'business_id' => $this->business->id, 'cash_register_session_id' => $ownerRegister->id,
            'type' => 'refund', 'amount' => '-25.00', 'reference_type' => 'return', 'reference_id' => $return->id,
        ]);
        $this->assertSame('-25.00', number_format((float) DB::table('cash_movements')->where('cash_register_session_id', $ownerRegister->id)->sum('amount'), 2, '.', ''));
        // The cashier's register (where the sale was paid) is not touched by the payout.
        $this->assertSame('50.00', number_format((float) DB::table('cash_movements')->where('cash_register_session_id', $register->id)->sum('amount'), 2, '.', ''));

        $sale->refresh();
        $this->assertSame(Sale::STATUS_PARTIALLY_REFUNDED, $sale->status);
        $this->assertSame('25.00', $sale->refunded_total);

        // The page now shows the return and the remaining refundable quantity.
        $this->actingAs($owner)->get('/sales/'.$sale->id)
            ->assertOk()
            ->assertSee('RET-000001')
            ->assertSee('REF-000001')
            ->assertSee('Refundable paid amount');
    }

    public function test_full_refund_marks_sale_refunded_and_blocks_more_returns(): void
    {
        [$sale, $item] = $this->completedCashSale(25.00, 2, 'card');

        // First refund 1 unit to card (no register needed for card).
        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertSame(Sale::STATUS_PARTIALLY_REFUNDED, $sale->fresh()->status);
        $this->assertSame('25.00', $sale->fresh()->refunded_total);
        $this->assertSame(0, DB::table('cash_movements')->where('business_id', $this->business->id)->where('type', 'refund')->count());

        // Over-quantity return is rejected.
        $this->actingAs($this->owner)->from('/sales/'.$sale->id)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
        ])->assertSessionHasErrors('items');

        // Return the last unit to card.
        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $sale));

        $sale->refresh();
        $this->assertSame('50.00', $sale->refunded_total);
        $this->assertSame(Sale::STATUS_REFUNDED, $sale->status);
        $this->assertSame(2, DB::table('returns')->where('sale_id', $sale->id)->count());
        $this->assertSame(2, Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());

        // Every unit is returned. A new return request has no quantity left.
        $this->actingAs($this->owner)->from('/sales/'.$sale->id)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
        ])->assertSessionHasErrors('items');
    }

    public function test_refund_without_restock_does_not_change_stock(): void
    {
        [$sale, $item, $cashier, $register, $product] = $this->completedCashSale(25.00, 2, 'card');

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
            // restock checkbox not sent
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertSame('8.000', StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $product->id)->firstOrFail()->quantity);
        $this->assertSame(0, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('type', 'sale_return')->count());

        $sale->refresh();
        $this->assertSame(Sale::STATUS_REFUNDED, $sale->status);
        $this->assertSame('50.00', $sale->refunded_total);
        $this->assertSame(0, (int) DB::table('returns')->where('sale_id', $sale->id)->value('restocked'));

        // A fully refunded sale has no refund form left.
        $this->actingAs($this->owner)->get('/sales/'.$sale->id)
            ->assertOk()
            ->assertDontSee('Return items and refund');
    }

    public function test_cash_refund_requires_open_register_and_refund_permission(): void
    {
        [$sale, $item, $cashier] = $this->completedCashSale(20.00, 1, 'card');

        // Cash refund without an open register fails.
        $this->actingAs($this->owner)->from('/sales/'.$sale->id)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'cash',
        ])->assertSessionHasErrors('method');

        $this->assertSame(0, Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame('9.000', StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $item->product_id)->firstOrFail()->quantity);

        // Cashier has sales.create and sales.discount but not sales.refund.
        $this->actingAs($cashier)->get('/sales/'.$sale->id)->assertOk()->assertDontSee('Return items and refund');
        $this->actingAs($cashier)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
        ])->assertForbidden();
        $this->assertSame('0.00', $sale->fresh()->refunded_total);

        // Invalid method is rejected.
        $this->openRegister($this->owner, $this->mainBranch, 0);
        $this->actingAs($this->owner)->from('/sales/'.$sale->id)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'crypto',
        ])->assertSessionHasErrors('method');

        // Returning nothing is rejected.
        $this->actingAs($this->owner)->from('/sales/'.$sale->id)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 0],
            'method' => 'cash',
        ])->assertSessionHasErrors('items');
    }

    private function creditSale(float $price, float $quantity, float $paid, float $creditLimit = 500.00): array
    {
        $product = $this->makeProduct('Credit Item', $price);
        $this->addStock($product, 10);
        $customer = $this->makeCustomer('Credit Buyer', $creditLimit);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $register = $this->openRegister($cashier, $this->mainBranch, 0);

        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->addToCart($cashier, $product, $quantity);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => $paid]])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->latest('id')->firstOrFail();
        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();

        return [$sale, $item, $customer, $cashier, $register, $product];
    }

    private function customerBalance(int $customerId): string
    {
        return number_format((float) DB::table('customers')->where('id', $customerId)->value('outstanding_balance'), 2, '.', '');
    }

    public function test_credit_sale_full_return_clears_due_and_refunds_only_the_paid_part(): void
    {
        // Total 100, paid 40 cash, due 60, customer outstanding 60.
        [$sale, $item, $customer] = $this->creditSale(50.00, 2, 40.00);
        $this->assertSame('60.00', $sale->due_total);
        $this->assertSame('60.00', $this->customerBalance($customer->id));

        $ownerRegister = $this->openRegister($this->owner, $this->mainBranch, 100.00);

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'cash',
            'restock' => '1',
        ])->assertRedirect(route('sales.show', $sale));

        $return = DB::table('returns')->where('sale_id', $sale->id)->first();
        $this->assertNotNull($return);
        // The return records the full goods value (100).
        $this->assertSame('100.00', number_format((float) $return->total, 2, '.', ''));

        // Only the paid 40 is paid back in cash.
        $refund = Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('REF-000001', $refund->refund_number);
        $this->assertSame('40.00', $refund->amount);
        $this->assertDatabaseHas('cash_movements', [
            'cash_register_session_id' => $ownerRegister->id,
            'type' => 'refund',
            'amount' => '-40.00',
            'reference_id' => $return->id,
        ]);

        $sale->refresh();
        $this->assertSame('0.00', $sale->due_total);
        $this->assertSame('40.00', $sale->refunded_total);
        $this->assertSame('40.00', $sale->paid_total);
        $this->assertSame(Sale::STATUS_REFUNDED, $sale->status);
        $this->assertSame('0.00', $this->customerBalance($customer->id));
    }

    public function test_credit_return_below_due_reduces_due_then_pays_back_the_rest(): void
    {
        // Total 150, paid 90 cash, due 60, customer outstanding 60.
        [$sale, $item, $customer] = $this->creditSale(50.00, 3, 90.00);
        $this->assertSame('60.00', $sale->due_total);

        // Return 1 unit (50) with cash method and no open register.
        // It only cancels due, so no cash is paid out and no register is needed.
        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'cash',
        ])->assertRedirect(route('sales.show', $sale));

        $sale->refresh();
        $this->assertSame('10.00', $sale->due_total);
        $this->assertSame('0.00', $sale->refunded_total);
        $this->assertSame(Sale::STATUS_PARTIALLY_REFUNDED, $sale->status);
        $this->assertSame('10.00', $this->customerBalance($customer->id));
        $this->assertSame(0, Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertSame(0, DB::table('cash_movements')->where('business_id', $this->business->id)->where('type', 'refund')->count());

        // Return 1 more unit (50): 10 cancels the rest of the due, 40 is refunded.
        // Cash needs an open register, so this fails first.
        $this->actingAs($this->owner)->from('/sales/'.$sale->id)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'cash',
        ])->assertSessionHasErrors('method');
        $this->assertSame('10.00', $sale->fresh()->due_total);

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $sale));

        $sale->refresh();
        $this->assertSame('0.00', $sale->due_total);
        $this->assertSame('40.00', $sale->refunded_total);
        $this->assertSame(Sale::STATUS_PARTIALLY_REFUNDED, $sale->status);
        $this->assertSame('0.00', $this->customerBalance($customer->id));
        $refund = Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame('40.00', $refund->amount);

        // Last unit (50): due is already zero, so all 50 is refunded.
        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 1],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $sale));

        $sale->refresh();
        $this->assertSame('0.00', $sale->due_total);
        $this->assertSame('90.00', $sale->refunded_total);
        $this->assertSame('90.00', $sale->paid_total);
        $this->assertSame(Sale::STATUS_REFUNDED, $sale->status);
        $this->assertSame('0.00', $this->customerBalance($customer->id));
        $this->assertSame(2, Refund::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_credit_return_only_clears_due_of_its_own_sale(): void
    {
        $product = $this->makeProduct('Shared Credit Item', 50.00);
        $this->addStock($product, 10);
        $customer = $this->makeCustomer('Two Sale Buyer', 500.00);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        // Sale 1: total 100, paid 40, due 60.
        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->addToCart($cashier, $product, 2);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 40.00]])->assertRedirect();

        // Sale 2: total 50, paid 10, due 40. Outstanding is now 100.
        $this->actingAs($cashier)->post('/pos/customer', ['customer_id' => $customer->id]);
        $this->addToCart($cashier, $product, 1);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 10.00]])->assertRedirect();

        $sales = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->orderBy('id')->get();
        $first = $sales[0];
        $second = $sales[1];
        $item = $first->items()->withoutGlobalScope('business')->firstOrFail();
        $this->assertSame('100.00', $this->customerBalance($customer->id));

        // Return all of sale 1 (100): clears sale 1 due 60, refunds 40.
        $this->actingAs($this->owner)->post('/sales/'.$first->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
        ])->assertRedirect(route('sales.show', $first));

        $first->refresh();
        $second->refresh();
        $this->assertSame('0.00', $first->due_total);
        $this->assertSame('40.00', $first->refunded_total);
        $this->assertSame(Sale::STATUS_REFUNDED, $first->status);
        // Sale 2 due stays. The customer still owes 40.
        $this->assertSame('40.00', $second->due_total);
        $this->assertSame('40.00', $this->customerBalance($customer->id));
    }
}
