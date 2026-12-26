<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Role;
use App\Models\Sale;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Services\InterfaceResolver;
use Tests\Feature\Business\PosTestCase;

class InterfaceSeparationTest extends PosTestCase
{
    private function assignRoleInBusiness(string $email, Business $business, string $roleSlug, Branch $branch): \App\Models\User
    {
        $user = \App\Models\User::query()->where('email', $email)->first()
            ?? \App\Models\User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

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

    public function test_owner_login_goes_to_admin_dashboard_and_sales_opens_admin_sales_management(): void
    {
        $response = $this->post('/login', [
            'email' => 'owner@example.test',
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Admin workspace')
            ->assertDontSee('SPPOS');

        $this->get('/sales')
            ->assertOk()
            ->assertSee('Sales management')
            ->assertSee('All cashiers')
            ->assertSee('All payment methods')
            ->assertSee('SaaS POS')
            ->assertDontSee('SPPOS');

        // The owner has sales.create, so the POS page is still available.
        $this->get('/pos')->assertOk()->assertSee('Point of sale');
    }

    public function test_admin_in_pos_mode_keeps_pos_layout_on_customer_tab_until_back_to_admin(): void
    {
        // Admin opens the POS. POS mode starts.
        $this->actingAs($this->owner)->get('/pos')->assertOk()->assertSee('SPPOS');

        // Customers tab stays in the POS layout.
        $this->actingAs($this->owner)->get('/customers')
            ->assertOk()
            ->assertSee('SPPOS')
            ->assertSee('My Cash Register')
            ->assertDontSee('Admin workspace');

        // Other shared POS tabs also stay in the POS layout.
        $this->actingAs($this->owner)->get('/cash-registers')
            ->assertOk()
            ->assertSee('SPPOS')
            ->assertDontSee('Admin workspace');

        // Returning to the Admin Dashboard ends POS mode.
        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('Admin workspace')
            ->assertDontSee('SPPOS');

        $this->actingAs($this->owner)->get('/customers')
            ->assertOk()
            ->assertSee('Admin workspace')
            ->assertDontSee('SPPOS');
    }

    public function test_cashier_login_goes_to_register_screen_when_closed_and_pos_when_open(): void
    {
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $cashier->forceFill(['password' => 'Password123!'])->save();

        $this->post('/login', [
            'email' => $cashier->email,
            'password' => 'Password123!',
        ])->assertRedirect(route('cash.index', absolute:false));

        $this->get('/dashboard')->assertRedirect(route('cash.index'));
        $this->get('/pos')->assertRedirect(route('cash.index'));

        $this->openRegister($cashier, $this->mainBranch, 0);
        auth()->logout();
        session()->flush();

        $this->post('/login', [
            'email' => $cashier->email,
            'password' => 'Password123!',
        ])->assertRedirect(route('pos.index', absolute:false));

        $this->get('/pos')->assertOk()->assertSee('Point of sale')->assertSee('SPPOS');
    }

    public function test_cashier_cannot_open_admin_pages_and_uses_pos_sales_history(): void
    {
        $product = $this->makeProduct('Cashier Item', 10.00);
        $this->addStock($product, 5);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(route('pos.index'));

        foreach (['/products', '/inventory', '/employees', '/roles', '/settings', '/reports', '/finance/ledger', '/suppliers', '/purchase-orders', '/alerts'] as $url) {
            $this->actingAs($cashier)->get($url)->assertForbidden();
        }

        // Admin Sales Management sends the cashier to POS Sales History.
        $this->actingAs($cashier)->get('/sales')->assertRedirect(route('pos.sales'));
        $this->actingAs($cashier)->get('/pos/sales-history')
            ->assertOk()
            ->assertSee('Sales History')
            ->assertDontSee('Sales management');

        // Cashier navigation has operational links only.
        $this->actingAs($cashier)->get('/pos')
            ->assertOk()
            ->assertSee('Sales History')
            ->assertDontSee('Products')
            ->assertDontSee('Reports')
            ->assertDontSee('Employees')
            ->assertDontSee(route('products.index'));
    }

    public function test_admin_can_see_and_filter_cashier_sales(): void
    {
        $product = $this->makeProduct('Rice 1kg', 10.00);
        $this->addStock($product, 20);
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 50.00);

        $this->addToCart($cashier, $product, 2);
        $this->checkout($cashier, [['method' => 'cash', 'amount' => 20.00]])->assertRedirect();
        $sale = Sale::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->firstOrFail();

        $this->actingAs($this->owner)->get('/sales')
            ->assertOk()
            ->assertSee('Sales management')
            ->assertSee($sale->invoice_number)
            ->assertSee($cashier->name);

        $this->actingAs($this->owner)->get('/sales?cashier_id='.$cashier->id.'&method=cash&status=completed&payment=paid')
            ->assertOk()
            ->assertSee($sale->invoice_number);

        $this->actingAs($this->owner)->get('/sales?method=card')
            ->assertOk()
            ->assertDontSee($sale->invoice_number);

        $this->actingAs($this->owner)->get('/sales/'.$sale->id)
            ->assertOk()
            ->assertSee($sale->invoice_number)
            ->assertSee('Admin workspace');
    }

    public function test_manager_uses_admin_interface_with_permitted_features_only(): void
    {
        $manager = $this->addStaff('manager@example.test', ['branch_manager'], [$this->mainBranch->id]);

        $this->actingAs($manager)->get('/dashboard')->assertOk()->assertSee('Admin workspace');
        $this->actingAs($manager)->get('/products')->assertOk();
        $this->actingAs($manager)->get('/sales')->assertOk()->assertSee('Sales management');
        $this->actingAs($manager)->get('/employees')->assertOk();

        // Branch manager cannot create roles or open finance ledger without permission.
        $this->actingAs($manager)->get('/roles')->assertOk();
        $this->actingAs($manager)->post('/roles', [
            'name' => 'Blocked Role',
            'permissions' => ['products.view'],
        ])->assertForbidden();
    }

    public function test_custom_role_configured_for_pos_uses_cashier_interface(): void
    {
        $this->actingAs($this->owner)->post('/roles', [
            'name' => 'Counter Staff',
            'description' => 'Counter operator.',
            'interface' => 'pos',
            'permissions' => ['sales.view', 'sales.create', 'sales.hold', 'sales.discount', 'customers.view'],
        ])->assertRedirect(route('roles.index'));

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', 'counter-staff')->firstOrFail();
        $this->assertSame('pos', $role->interface);

        $counter = $this->addStaff('counter@example.test', ['counter-staff'], [$this->mainBranch->id]);
        $counter->forceFill(['password' => 'Password123!'])->save();
        $this->openRegister($counter, $this->mainBranch, 0);

        $resolver = app(InterfaceResolver::class);
        $this->assertSame('pos', $resolver->forUserInBusiness($counter, $this->business));

        auth()->logout();
        $this->post('/login', [
            'email' => $counter->email,
            'password' => 'Password123!',
        ])->assertRedirect(route('pos.index', absolute:false));

        $this->get('/dashboard')->assertRedirect(route('pos.index'));
        $this->get('/products')->assertForbidden();
        $this->get('/pos')->assertOk()->assertSee('Point of sale');
    }

    public function test_owner_with_a_pos_role_still_uses_the_admin_interface(): void
    {
        // Even if a POS role is assigned, the business owner stays in Admin.
        UserRole::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('user_id', $this->owner->id)
            ->delete();

        $cashierRole = $this->role('cashier');
        $userRole = new UserRole(['user_id' => $this->owner->id, 'role_id' => $cashierRole->id]);
        $userRole->business_id = $this->business->id;
        $userRole->save();

        $this->openRegister($this->owner, $this->mainBranch, 0);

        $this->assertSame('admin', app(InterfaceResolver::class)->forUserInBusiness($this->owner, $this->business));

        $this->post('/login', [
            'email' => $this->owner->email,
            'password' => 'Password123!',
        ])->assertRedirect(route('dashboard', absolute:false));

        $this->get('/dashboard')->assertOk()->assertSee('Admin workspace');
        $this->get('/products')->assertOk();
        $this->get('/sales')->assertOk()->assertSee('Sales management');
        $this->get('/pos')->assertOk()->assertSee('SPPOS')->assertSee('Point of sale');
    }

    public function test_switching_business_keeps_the_role_interface_of_each_business(): void
    {
        $cashier = $this->addStaff('switch@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Second Workspace',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Second Owner',
            'email' => 'second-owner@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000077',
            'country' => 'Testland',
            'address' => '77 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        // Only the Professional plan allows switching between businesses.
        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_ACTIVE,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
        $subscription->business_id = $otherBusiness->id;
        $subscription->save();

        $otherBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $otherBusiness->id)->where('code', 'MAIN')->firstOrFail();

        // Same user is a cashier in POS Biz and a branch manager in Second Workspace.
        $managerUser = $this->assignRoleInBusiness($cashier->email, $otherBusiness, 'branch_manager', $otherBranch);
        $this->assertSame($cashier->id, $managerUser->id);

        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(route('pos.index'));

        $this->actingAs($managerUser)
            ->post('/businesses/'.$otherBusiness->id.'/switch')
            ->assertRedirect(route('dashboard'));

        $this->actingAs($managerUser)->get('/dashboard')->assertOk()->assertSee('Second Workspace');
        $this->actingAs($managerUser)->get('/products')->assertOk();
        $this->actingAs($managerUser)->get('/sales')->assertOk()->assertSee('Sales management');

        // Switching back restores the cashier interface for the first business.
        $this->actingAs($managerUser)
            ->post('/businesses/'.$this->business->id.'/switch')
            ->assertRedirect(route('pos.index'));

        $this->actingAs($managerUser)->get('/dashboard')->assertRedirect(route('pos.index'));
        $this->actingAs($managerUser)->get('/products')->assertForbidden();
    }
}
