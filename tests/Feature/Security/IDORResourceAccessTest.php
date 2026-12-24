<?php

namespace Tests\Feature\Security;

use App\Models\Business;
use App\Models\BusinessType;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IDORResourceAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeBusiness(string $name, string $email): array
    {
        [$user, $business] = app(BusinessProvisioner::class)->register([
            'business_name' => $name,
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => $name.' Owner',
            'email' => $email,
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        return [$user->fresh(), $business];
    }

    public function test_cross_tenant_product_access_is_blocked(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha', 'alpha@example.test');
        [$ownerB] = $this->makeBusiness('Beta', 'beta@example.test');

        $product = new Product(['name' => 'Secret Product', 'sku' => 'SKU-SECRET', 'selling_price' => 10, 'cost_price' => 5]);
        $product->business_id = $businessA->id;
        $product->save();

        $this->actingAs($ownerB)->get('/products/'.$product->id.'/edit')->assertNotFound();
    }

    public function test_cross_tenant_customer_access_is_blocked(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha', 'alpha@example.test');
        [$ownerB] = $this->makeBusiness('Beta', 'beta@example.test');

        $customer = new Customer(['name' => 'Secret Customer']);
        $customer->business_id = $businessA->id;
        $customer->save();

        $this->actingAs($ownerB)->get('/customers/'.$customer->id)->assertNotFound();
    }

    public function test_cross_tenant_supplier_access_is_blocked(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha', 'alpha@example.test');
        [$ownerB] = $this->makeBusiness('Beta', 'beta@example.test');

        $supplier = new Supplier(['name' => 'Secret Supplier']);
        $supplier->business_id = $businessA->id;
        $supplier->save();

        $this->actingAs($ownerB)->get('/suppliers/'.$supplier->id.'/edit')->assertNotFound();
    }

    public function test_cross_tenant_warehouse_access_is_blocked(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha', 'alpha@example.test');
        [$ownerB] = $this->makeBusiness('Beta', 'beta@example.test');

        $branch = \App\Models\Branch::query()->where('business_id', $businessA->id)->firstOrFail();
        $warehouse = new Warehouse(['name' => 'Secret Warehouse', 'code' => 'W1', 'branch_id' => $branch->id]);
        $warehouse->business_id = $businessA->id;
        $warehouse->save();

        $this->actingAs($ownerB)->get('/warehouses/'.$warehouse->id.'/edit')->assertNotFound();
    }

    public function test_cross_tenant_expense_access_is_blocked(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha', 'alpha@example.test');
        [$ownerB, $businessB] = $this->makeBusiness('Beta', 'beta@example.test');

        $expense = new Expense(['description' => 'Secret Expense', 'amount' => 10, 'expense_date' => now(), 'user_id' => $ownerA->id]);
        $expense->business_id = $businessA->id;
        $expense->save();

        $this->actingAs($ownerB)->get('/expenses/'.$expense->id.'/edit')->assertNotFound();
    }
}