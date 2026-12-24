<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Services\CashRegisterService;
use App\Services\StockService;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class PosTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Business $business;

    protected Branch $mainBranch;

    protected Branch $secondBranch;

    protected int $productCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);

        [$this->owner, $this->business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'POS Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'POS Owner',
            'email' => 'owner@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $this->owner->forceFill(['email_verified_at' => now()])->save();

        $plan = SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $this->business->id;
        $subscription->save();

        $this->mainBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'MAIN')->firstOrFail();

        $second = new Branch(['name' => 'Second Branch', 'code' => 'BR2', 'is_default' => false, 'is_active' => true]);
        $second->business_id = $this->business->id;
        $second->save();
        $this->secondBranch = $second;
    }

    protected function switchBusinessType(string $slug): void
    {
        $type = BusinessType::query()->where('slug', $slug)->firstOrFail();
        $this->business->business_type_id = $type->id;
        $this->business->business_category_id = $type->business_category_id;
        $this->business->pos_template_id = $type->pos_template_id;
        $this->business->save();
        $this->business->unsetRelation('type');

        $plan = SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
        $subscription->subscription_plan_id = $plan->id;
        $subscription->save();
    }

    protected function role(string $slug): Role
    {
        return Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', $slug)->firstOrFail();
    }

    protected function addStaff(string $email, array $roleSlugs, array $branchIds): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        foreach ($roleSlugs as $slug) {
            $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $this->role($slug)->id]);
            $userRole->business_id = $this->business->id;
            $userRole->save();
        }

        foreach ($branchIds as $branchId) {
            $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branchId]);
            $access->business_id = $this->business->id;
            $access->save();
        }

        return $user->fresh();
    }

    protected function makeProduct(string $name, float $price = 100.0, float $taxRate = 0.0, ?string $barcode = null, ?int $categoryId = null): Product
    {
        $this->productCounter++;

        $product = new Product([
            'category_id' => $categoryId,
            'name' => $name,
            'sku' => 'SKU-T'.$this->productCounter,
            'barcode' => $barcode,
            'unit' => 'pcs',
            'cost_price' => 50,
            'selling_price' => $price,
            'tax_rate' => $taxRate,
            'is_active' => true,
        ]);
        $product->business_id = $this->business->id;
        $product->save();

        return $product;
    }

    protected function addStock(Product $product, float $quantity, ?Branch $branch = null): void
    {
        app(StockService::class)->change(
            $this->business->id,
            ($branch ?? $this->mainBranch)->id,
            $product->id,
            '+'.number_format($quantity, 3, '.', ''),
            'adjustment',
            ['user_id' => $this->owner->id]
        );
    }

    protected function makeCustomer(string $name, float $creditLimit = 0.0, ?string $mobile = null): Customer
    {
        $customer = new Customer([
            'name' => $name,
            'mobile' => $mobile,
            'credit_limit' => $creditLimit,
            'outstanding_balance' => 0,
            'is_active' => true,
        ]);
        $customer->business_id = $this->business->id;
        $customer->save();

        return $customer;
    }

    protected function enableTax(float $rate = 0.0): void
    {
        BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->update(['tax_enabled' => true, 'default_tax_rate' => $rate]);
    }

    protected function openRegister(User $user, ?Branch $branch = null, float $opening = 0.0)
    {
        return app(CashRegisterService::class)->openSession($user, $branch ?? $this->mainBranch, $opening);
    }

    protected function addToCart(User $user, Product $product, float $quantity = 1.0, ?float $discount = null)
    {
        $response = $this->actingAs($user)->post('/pos/cart/add', [
            'product_id' => $product->id,
            'quantity' => $quantity,
        ])->assertRedirect(route('pos.index'));

        if ($discount !== null) {
            $response = $this->actingAs($user)->post('/pos/cart/update', [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'discount' => $discount,
            ])->assertRedirect(route('pos.index'));
        }

        return $response;
    }

    /**
     * @param  array<int, array{method: string, amount: float|int|string}>  $payments
     */
    protected function checkout(User $user, array $payments, array $extra = [])
    {
        return $this->actingAs($user)->post('/pos/checkout', array_merge(['payments' => $payments], $extra));
    }
}
