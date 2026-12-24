<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Services\StockService;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $business;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);

        [$this->owner, $this->business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Report Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Report Owner',
            'email' => 'reports@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000200',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $this->owner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $this->business->id;
        $subscription->save();

        $this->branch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('code', 'MAIN')
            ->firstOrFail();
    }

    private function addStaff(string $email, array $roleSlugs, array $branchIds): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        foreach ($roleSlugs as $slug) {
            $role = Role::query()->withoutGlobalScope('business')
                ->where('business_id', $this->business->id)
                ->where('slug', $slug)
                ->firstOrFail();

            $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
            $userRole->business_id = $this->business->id;
            $userRole->save();
        }

        foreach ($branchIds as $branchId) {
            $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branchId]);
            $access->business_id = $this->business->id;
            $access->save();
        }

        return $user;
    }

    private function makeProduct(string $name, float $cost = 5, float $price = 10, float $threshold = 0): Product
    {
        $product = new Product([
            'name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-'.uniqid(),
            'unit' => 'pcs',
            'cost_price' => $cost,
            'selling_price' => $price,
            'tax_rate' => 5,
            'low_stock_threshold' => $threshold,
            'is_active' => true,
        ]);
        $product->business_id = $this->business->id;
        $product->save();

        return $product;
    }

    private function makeSale(Product $product, Branch $branch, float $quantity, string $invoice): Sale
    {
        $total = $quantity * (float) $product->selling_price;

        $sale = new Sale([
            'branch_id' => $branch->id,
            'user_id' => $this->owner->id,
            'invoice_number' => $invoice,
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => $total,
            'discount_total' => 0,
            'tax_total' => $total * 0.05,
            'total' => $total,
            'paid_total' => $total,
            'due_total' => 0,
            'refunded_total' => 0,
            'sold_at' => now(),
        ]);
        $sale->business_id = $this->business->id;
        $sale->save();

        $item = new SaleItem([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit' => 'pcs',
            'unit_price' => $product->selling_price,
            'quantity' => $quantity,
            'line_subtotal' => $total,
            'discount_amount' => 0,
            'tax_rate' => 5,
            'tax_amount' => $total * 0.05,
            'line_total' => $total,
        ]);
        $item->business_id = $this->business->id;
        $item->save();

        $payment = new SalePayment([
            'sale_id' => $sale->id,
            'method' => 'cash',
            'amount' => $total,
            'paid_at' => now(),
        ]);
        $payment->business_id = $this->business->id;
        $payment->save();

        return $sale;
    }

    public function test_owner_can_view_reports_and_export_csv(): void
    {
        $product = $this->makeProduct('Report Milk', 4, 10);
        $this->makeSale($product, $this->branch, 2, 'INV-REPORT-1');

        $this->actingAs($this->owner)->get('/reports')
            ->assertOk()
            ->assertSee('Reports & analytics')
            ->assertSee('Report Milk');

        $this->actingAs($this->owner)->get('/reports/sales')
            ->assertOk()
            ->assertSee('INV-REPORT-1')
            ->assertSee('Report Milk');

        $this->actingAs($this->owner)->get('/reports/inventory')->assertOk();
        $this->actingAs($this->owner)->get('/reports/purchases')->assertOk();
        $this->actingAs($this->owner)->get('/reports/finance')->assertOk()->assertSee('Net profit');

        $export = $this->actingAs($this->owner)->get('/reports/export?report=sales');
        $export->assertOk();
        $export->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('INV-REPORT-1', $export->streamedContent());
    }

    public function test_user_without_report_permission_cannot_view_or_export_reports(): void
    {
        $cashier = $this->addStaff('cashier-reports@example.test', ['cashier'], [$this->branch->id]);

        $this->actingAs($cashier)->get('/reports')->assertForbidden();
        $this->actingAs($cashier)->get('/reports/sales')->assertForbidden();
        $this->actingAs($cashier)->get('/reports/export?report=sales')->assertForbidden();
    }

    public function test_reports_only_include_branches_the_user_can_access(): void
    {
        $second = new Branch(['name' => 'Second Branch', 'code' => 'BR2', 'is_default' => false, 'is_active' => true]);
        $second->business_id = $this->business->id;
        $second->save();

        $product = $this->makeProduct('Branch Milk', 4, 10);
        $this->makeSale($product, $this->branch, 1, 'INV-MAIN-1');
        $this->makeSale($product, $second, 1, 'INV-SECOND-1');

        $supervisor = $this->addStaff('supervisor-reports@example.test', ['branch_manager'], [$this->branch->id]);

        $this->actingAs($supervisor)->get('/reports/sales')
            ->assertOk()
            ->assertSee('INV-MAIN-1')
            ->assertDontSee('INV-SECOND-1');

        $export = $this->actingAs($supervisor)->get('/reports/export?report=sales');
        $export->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString('INV-MAIN-1', $csv);
        $this->assertStringNotContainsString('INV-SECOND-1', $csv);
    }

    public function test_alerts_create_notifications_and_mark_as_read(): void
    {
        $product = $this->makeProduct('Low Stock Item', 2, 5, 5);
        app(StockService::class)->change(
            $this->business->id,
            $this->branch->id,
            $product->id,
            '2',
            'purchase',
            ['user_id' => $this->owner->id]
        );

        $customer = new Customer(['name' => 'Due Customer', 'outstanding_balance' => 150, 'is_active' => true]);
        $customer->business_id = $this->business->id;
        $customer->save();

        $order = new PurchaseOrder([
            'branch_id' => $this->branch->id,
            'user_id' => $this->owner->id,
            'po_number' => 'PO-ALERT-1',
            'status' => PurchaseOrder::STATUS_DRAFT,
            'total' => 100,
            'paid_amount' => 0,
        ]);
        $order->business_id = $this->business->id;
        $order->save();

        $this->actingAs($this->owner)->get('/alerts')
            ->assertOk()
            ->assertSee('Low stock: Low Stock Item')
            ->assertSee('Customer balance due: Due Customer')
            ->assertSee('Purchase order PO-ALERT-1 needs action');

        $notification = AppNotification::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('user_id', $this->owner->id)
            ->where('type', 'low_stock')
            ->firstOrFail();

        $this->assertNull($notification->read_at);

        $this->actingAs($this->owner)->post(route('notifications.read', $notification))->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);

        $this->actingAs($this->owner)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, AppNotification::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('user_id', $this->owner->id)
            ->whereNull('read_at')
            ->count());
    }

    public function test_two_users_in_same_business_receive_the_same_alert(): void
    {
        $product = $this->makeProduct('Shared Alert Item', 2, 5, 5);
        app(StockService::class)->change(
            $this->business->id,
            $this->branch->id,
            $product->id,
            '2',
            'purchase',
            ['user_id' => $this->owner->id]
        );

        $manager = $this->addStaff('manager-alerts@example.test', ['branch_manager'], [$this->branch->id]);

        $this->actingAs($this->owner)->get('/alerts')
            ->assertOk()
            ->assertSee('Low stock: Shared Alert Item');

        $this->actingAs($manager)->get('/alerts')
            ->assertOk()
            ->assertSee('Low stock: Shared Alert Item');

        $this->assertSame(2, AppNotification::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('type', 'low_stock')
            ->whereIn('user_id', [$this->owner->id, $manager->id])
            ->count());

        $this->assertDatabaseHas('app_notifications', [
            'business_id' => $this->business->id,
            'user_id' => $this->owner->id,
            'type' => 'low_stock',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'business_id' => $this->business->id,
            'user_id' => $manager->id,
            'type' => 'low_stock',
        ]);
    }

    public function test_notifications_are_isolated_per_business_and_user(): void
    {
        $product = $this->makeProduct('Tenant Item', 1, 2, 5);
        app(StockService::class)->change(
            $this->business->id,
            $this->branch->id,
            $product->id,
            '1',
            'purchase',
            ['user_id' => $this->owner->id]
        );

        $this->actingAs($this->owner)->get('/alerts')->assertOk()->assertSee('Low stock: Tenant Item');

        $notification = AppNotification::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('user_id', $this->owner->id)
            ->firstOrFail();

        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other-reports@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000201',
            'country' => 'Testland',
            'address' => '2 Road',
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

        $this->actingAs($otherOwner)->get('/alerts')
            ->assertOk()
            ->assertDontSee('Low stock: Tenant Item');

        $this->actingAs($otherOwner)->post(route('notifications.read', $notification))->assertNotFound();
    }
}
