<?php

namespace Tests\Feature\Business;

use App\Models\BusinessType;
use App\Models\CashRegisterSession;
use App\Models\Sale;
use App\Services\BusinessProvisioner;
use Illuminate\Support\Facades\DB;

class CashRegisterTest extends PosTestCase
{
    public function test_open_register_cash_movements_and_close_with_difference(): void
    {
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);

        $this->actingAs($cashier)->get('/cash-registers')->assertOk()->assertSee('Open a register session');

        $this->actingAs($cashier)->post('/cash-registers/open', [
            'branch_id' => $this->mainBranch->id,
            'opening_balance' => 100.00,
        ])->assertRedirect(route('pos.index'));

        $session = CashRegisterSession::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $this->assertSame(CashRegisterSession::STATUS_OPEN, $session->status);
        $this->assertSame('100.00', $session->opening_balance);
        $this->assertSame($this->business->id, $session->business_id);
        $this->assertDatabaseHas('cash_registers', [
            'business_id' => $this->business->id, 'branch_id' => $this->mainBranch->id,
        ]);

        // A second open session for the same user and branch is blocked.
        $this->actingAs($cashier)->from('/cash-registers')->post('/cash-registers/open', [
            'branch_id' => $this->mainBranch->id,
            'opening_balance' => 50.00,
        ])->assertSessionHasErrors('register');

        // Negative opening balance is rejected.
        $owner = $this->owner;
        $this->actingAs($owner)->from('/cash-registers')->post('/cash-registers/open', [
            'branch_id' => $this->secondBranch->id,
            'opening_balance' => -5,
        ])->assertSessionHasErrors('opening_balance');

        // Cash in and cash out.
        $this->actingAs($cashier)->post('/cash-registers/sessions/'.$session->id.'/movement', [
            'direction' => 'in', 'amount' => 25.50, 'note' => 'Float top up',
        ])->assertRedirect(route('cash.index'));

        $this->actingAs($cashier)->post('/cash-registers/sessions/'.$session->id.'/movement', [
            'direction' => 'out', 'amount' => 10.00, 'note' => 'Ice delivery',
        ])->assertRedirect(route('cash.index'));

        // Expected = 100 + 25.50 - 10 = 115.50
        $this->actingAs($cashier)->get('/cash-registers')->assertOk()->assertSee('115.50');

        // Counted 110.50 leaves a -5.00 difference.
        $this->actingAs($cashier)->post('/cash-registers/sessions/'.$session->id.'/close', [
            'counted_balance' => 110.50,
        ])->assertRedirect(route('cash.index'));

        $session->refresh();
        $this->assertSame(CashRegisterSession::STATUS_CLOSED, $session->status);
        $this->assertSame('115.50', $session->expected_balance);
        $this->assertSame('110.50', $session->closing_balance);
        $this->assertSame('-5.00', $session->difference);
        $this->assertNotNull($session->closed_at);

        $this->actingAs($cashier)->get('/cash-registers')->assertOk()->assertSee('Your recent closed sessions')->assertSee('-5.00');

        // A closed session cannot take more movements or be closed again.
        $this->actingAs($cashier)->from('/cash-registers')->post('/cash-registers/sessions/'.$session->id.'/movement', [
            'direction' => 'in', 'amount' => 5,
        ])->assertSessionHasErrors('register');
        $this->actingAs($cashier)->from('/cash-registers')->post('/cash-registers/sessions/'.$session->id.'/close', [
            'counted_balance' => 100,
        ])->assertSessionHasErrors('register');

        // The cashier can open a new session for the branch after closing.
        $this->actingAs($cashier)->post('/cash-registers/open', [
            'branch_id' => $this->mainBranch->id,
            'opening_balance' => 0,
        ])->assertRedirect(route('pos.index'));
        $this->assertSame(2, CashRegisterSession::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());
    }

    public function test_cash_sale_updates_register_and_card_sale_does_not(): void
    {
        $product = $this->makeProduct('Register Item', 30.00);
        $this->addStock($product, 10);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);

        // Card-only sale works without any register.
        $this->addToCart($cashier, $product, 1);
        $this->checkout($cashier, [['method' => 'card', 'amount' => 30.00]])->assertRedirect();
        $this->assertSame(0, DB::table('cash_register_sessions')->where('business_id', $this->business->id)->count());

        // Open a register with 20 float, then take a split cash + card sale of 30 + 30.
        $session = $this->openRegister($cashier, $this->mainBranch, 20.00);
        $this->addToCart($cashier, $product, 2);
        $this->checkout($cashier, [
            ['method' => 'cash', 'amount' => 30.00],
            ['method' => 'card', 'amount' => 30.00],
        ])->assertRedirect();

        $this->assertSame('30.00', number_format((float) DB::table('cash_movements')
            ->where('cash_register_session_id', $session->id)->sum('amount'), 2, '.', ''));
        $this->assertSame(1, DB::table('cash_movements')->where('cash_register_session_id', $session->id)->count());

        $this->actingAs($cashier)->get('/cash-registers')->assertOk()->assertSee('50.00');
    }

    public function test_register_session_ownership_and_permissions(): void
    {
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $manager = $this->addStaff('manager@example.test', ['branch_manager'], [$this->mainBranch->id]);
        $accountant = $this->addStaff('accountant@example.test', ['accountant'], [$this->mainBranch->id]);

        $session = $this->openRegister($cashier, $this->mainBranch, 10.00);

        // Another user in the same business cannot touch this session.
        $this->actingAs($manager)->post('/cash-registers/sessions/'.$session->id.'/movement', [
            'direction' => 'in', 'amount' => 5,
        ])->assertForbidden();
        $this->actingAs($manager)->post('/cash-registers/sessions/'.$session->id.'/close', [
            'counted_balance' => 10,
        ])->assertForbidden();
        $this->assertSame(CashRegisterSession::STATUS_OPEN, $session->fresh()->status);

        // Manager only sees their own sessions, not the cashier's.
        $this->actingAs($manager)->get('/cash-registers')->assertOk()->assertDontSee('10.00');

        // Accountant has sales.view/finance.view: can view the page but cannot open a register.
        $this->actingAs($accountant)->get('/cash-registers')->assertOk();
        $this->actingAs($accountant)->post('/cash-registers/open', [
            'branch_id' => $this->mainBranch->id, 'opening_balance' => 0,
        ])->assertForbidden();

        // A branch-restricted manager cannot open a session for another branch.
        $this->actingAs($manager)->post('/cash-registers/open', [
            'branch_id' => $this->secondBranch->id, 'opening_balance' => 0,
        ])->assertForbidden();

        // Another business cannot close or add movements to this session.
        [$otherOwner] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Register Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000003',
            'country' => 'Testland',
            'address' => '3 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($otherOwner)->post('/cash-registers/sessions/'.$session->id.'/movement', [
            'direction' => 'in', 'amount' => 100,
        ])->assertNotFound();
        $this->actingAs($otherOwner)->post('/cash-registers/sessions/'.$session->id.'/close', [
            'counted_balance' => 0,
        ])->assertNotFound();

        $this->assertSame(CashRegisterSession::STATUS_OPEN, $session->fresh()->status);
    }
}
