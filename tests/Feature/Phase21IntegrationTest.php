<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Services\ModuleAccessService;
use App\Services\ModuleManager;
use App\Services\PosTemplateResolver;
use App\Tenancy\TenantContext;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase21IntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function type(string $slug): BusinessType
    {
        return BusinessType::query()->where('slug', $slug)->firstOrFail();
    }

    private function provision(string $typeSlug, string $planSlug = 'professional', string $email = null): array
    {
        $type = $this->type($typeSlug);
        $email = $email ?? Str::random(8).'@example.test';

        [$owner, $business] = app(BusinessProvisioner::class)->register([
            'business_name' => $type->name.' Biz',
            'business_type_id' => $type->id,
            'business_category_id' => $type->business_category_id,
            'pos_template_id' => $type->pos_template_id,
            'owner_name' => 'Owner',
            'email' => $email,
            'password' => 'Password123!',
            'mobile' => '+10000000000',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $plan = SubscriptionPlan::query()->where('slug', $planSlug)->firstOrFail();
        $subscription = new Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        $branch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('code', 'MAIN')->firstOrFail();

        return [$owner->fresh(), $business->fresh(), $branch];
    }

    private function addStaff(Business $business, User $user, string $roleSlug, array $branchIds): void
    {
        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $business->id;
        $membership->save();

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('slug', $roleSlug)->firstOrFail();

        $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
        $userRole->business_id = $business->id;
        $userRole->save();

        foreach ($branchIds as $branchId) {
            $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branchId]);
            $access->business_id = $business->id;
            $access->save();
        }
    }

    private function payload(array $overrides = []): array
    {
        $type = $this->type('restaurant');

        return array_merge([
            'business_name' => 'Reg Biz',
            'business_category_id' => $type->business_category_id,
            'business_type_id' => $type->id,
            'registration_token' => (string) Str::uuid(),
            'owner_name' => 'Reg Owner',
            'email' => Str::random(8).'@example.test',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ], $overrides);
    }

    public function test_registration_page_shows_only_active_categories_and_their_types(): void
    {
        $inactive = BusinessCategory::query()->where('slug', 'wholesale-distribution')->firstOrFail();
        $inactive->is_active = false;
        $inactive->save();

        $response = $this->get('/register')->assertOk();
        $response->assertSee($this->type('restaurant')->name);
        $response->assertDontSee('data-category="'.$inactive->id.'"', false);
        $response->assertDontSee($this->type('wholesale-business')->name);

        $activeCategory = BusinessCategory::query()->where('is_active', true)->firstOrFail();
        $types = BusinessType::query()->where('business_category_id', $activeCategory->id)->pluck('name');
        foreach ($types as $name) {
            $response->assertSee($name);
        }
    }

    public function test_registration_saves_category_type_and_recommended_template(): void
    {
        Notification::fake();

        $this->post('/register', $this->payload())->assertRedirect(route('verification.notice'));

        $type = $this->type('restaurant');
        $business = Business::query()->firstOrFail();

        $this->assertSame($type->business_category_id, (int) $business->business_category_id);
        $this->assertSame($type->id, (int) $business->business_type_id);
        $this->assertSame($type->pos_template_id, (int) $business->pos_template_id);
        $this->assertSame('restaurant-pos', $business->posTemplate->key);
        $this->assertNotNull($business->registration_token);
    }

    public function test_registration_rejects_inactive_and_incompatible_type(): void
    {
        Notification::fake();

        $restaurant = $this->type('restaurant');
        $grocery = $this->type('grocery-store');

        $this->from('/register')->post('/register', $this->payload([
            'business_category_id' => $restaurant->business_category_id,
            'business_type_id' => $grocery->id,
        ]))->assertSessionHasErrors('business_type_id');

        $restaurant->is_active = false;
        $restaurant->save();

        $this->from('/register')->post('/register', $this->payload())->assertSessionHasErrors('business_type_id');

        $groceryCategory = $grocery->category;
        $groceryCategory->is_active = false;
        $groceryCategory->save();

        $this->from('/register')->post('/register', $this->payload([
            'business_category_id' => $groceryCategory->id,
            'business_type_id' => $grocery->id,
        ]))->assertSessionHasErrors('business_category_id');

        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_registration_token_does_not_create_duplicate_workspace(): void
    {
        Notification::fake();

        $payload = $this->payload();
        $this->post('/register', $payload)->assertRedirect(route('verification.notice'));
        $firstBusiness = Business::query()->firstOrFail();
        $firstUser = User::query()->firstOrFail();
        auth()->logout();

        $this->post('/register', array_merge($payload, ['email' => 'another@example.test']))
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseCount('businesses', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertAuthenticatedAs($firstUser);
        $this->assertSame($firstBusiness->id, (int) session('current_business_id'));
        $this->assertNull(User::query()->where('email', 'another@example.test')->first());
    }

    public function test_business_keeps_legacy_template_backfill_and_safe_fallback(): void
    {
        [$owner, $business] = $this->provision('grocery-store');
        $resolver = app(PosTemplateResolver::class);

        $resolved = $resolver->forBusiness($business);
        $this->assertSame('batch-retail-pos', $resolved['key']);
        $this->assertFalse($resolved['is_fallback']);

        $type = $this->type('grocery-store');
        $type->pos_template_id = null;
        $type->save();
        $business->pos_template_id = null;
        $business->save();

        $fallback = $resolver->forBusiness($business->fresh());
        $this->assertSame('general-pos', $fallback['key']);
        $this->assertTrue($fallback['is_fallback']);
    }

    public function test_each_business_type_gets_its_own_pos_template(): void
    {
        $resolver = app(PosTemplateResolver::class);

        foreach ([
            'restaurant' => 'restaurant-pos',
            'clothing-store' => 'variant-retail-pos',
            'grocery-store' => 'batch-retail-pos',
            'mobile-phone-shop' => 'serial-device-pos',
        ] as $slug => $expectedKey) {
            [$owner, $business] = $this->provision($slug);
            $this->assertSame($expectedKey, $resolver->forBusiness($business)['key'], $slug);
        }
    }

    public function test_pos_interface_uses_template_and_does_not_show_wrong_industry_ui(): void
    {
        [$clothingOwner, $clothing] = $this->provision('clothing-store');
        $clothingResponse = $this->actingAs($clothingOwner)->get(route('pos.index'))->assertOk();
        $clothingResponse->assertSee('Variant-Based Retail POS');
        $clothingResponse->assertSee('Variant retail workflow');
        $clothingResponse->assertDontSee('Restaurant workflow');

        $clothingProduct = new Product([
            'category_id' => null,
            'name' => 'Test Shirt',
            'sku' => 'SHIRT-1',
            'unit' => 'pcs',
            'cost_price' => 1,
            'selling_price' => 10,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
        $clothingProduct->business_id = $clothing->id;
        $clothingProduct->save();
        $this->actingAs($clothingOwner)->post('/pos/cart/add', ['product_id' => $clothingProduct->id, 'quantity' => 1]);

        $clothingPayment = $this->actingAs($clothingOwner)->get(route('pos.payment'))->assertOk();
        $clothingPayment->assertSee('Variant-Based Retail POS');
        $clothingPayment->assertDontSee('name="order_type"', false);
        $clothingPayment->assertDontSee('name="restaurant_table_id"', false);

        [$restaurantOwner, $restaurant] = $this->provision('restaurant');
        $restaurantResponse = $this->actingAs($restaurantOwner)->get(route('pos.index'))->assertOk();
        $restaurantResponse->assertSee('Restaurant POS');
        $restaurantResponse->assertSee('Restaurant workflow');
        $restaurantResponse->assertDontSee('Variant retail workflow');

        $product = new Product([
            'category_id' => null,
            'name' => 'Test Dish',
            'sku' => 'DISH-1',
            'unit' => 'pcs',
            'cost_price' => 1,
            'selling_price' => 5,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
        $product->business_id = $restaurant->id;
        $product->save();

        $this->actingAs($restaurantOwner)->post('/pos/cart/add', ['product_id' => $product->id, 'quantity' => 1]);
        $restaurantPayment = $this->actingAs($restaurantOwner)->get(route('pos.payment'))->assertOk();
        $restaurantPayment->assertSee('name="order_type"', false);
        $restaurantPayment->assertSee('name="restaurant_table_id"', false);
    }

    public function test_module_routes_match_business_type_for_restaurant_clothing_grocery_mobile(): void
    {
        [$restaurantOwner] = $this->provision('restaurant');
        $this->actingAs($restaurantOwner)->get('/restaurant')->assertOk();
        $this->actingAs($restaurantOwner)->get('/batches')->assertForbidden();
        $this->actingAs($restaurantOwner)->get('/variants')->assertForbidden();
        $this->actingAs($restaurantOwner)->get('/serials')->assertForbidden();

        [$clothingOwner] = $this->provision('clothing-store');
        $this->actingAs($clothingOwner)->get('/variants')->assertOk();
        $this->actingAs($clothingOwner)->get('/restaurant')->assertForbidden();
        $this->actingAs($clothingOwner)->get('/batches')->assertForbidden();
        $this->actingAs($clothingOwner)->get('/serials')->assertForbidden();

        [$groceryOwner] = $this->provision('grocery-store');
        $this->actingAs($groceryOwner)->get('/batches')->assertOk();
        $this->actingAs($groceryOwner)->get('/restaurant')->assertForbidden();
        $this->actingAs($groceryOwner)->get('/variants')->assertForbidden();
        $this->actingAs($groceryOwner)->get('/serials')->assertForbidden();

        [$mobileOwner] = $this->provision('mobile-phone-shop');
        $this->actingAs($mobileOwner)->get('/serials')->assertOk();
        $this->actingAs($mobileOwner)->get('/restaurant')->assertForbidden();
        $this->actingAs($mobileOwner)->get('/batches')->assertForbidden();
        $this->actingAs($mobileOwner)->get('/variants')->assertForbidden();
    }

    public function test_module_access_uses_business_type_and_enabled_module_without_plan_feature(): void
    {
        [$groceryOwner, $grocery] = $this->provision('grocery-store', 'trial');

        $this->assertContains('grocery', app(ModuleManager::class)->enabledFor($grocery->id));
        $this->actingAs($groceryOwner)->get('/batches')->assertOk();
        $this->assertTrue(app(ModuleAccessService::class)->allowsBusinessModule($grocery, 'grocery'));

        app(ModuleManager::class)->disable((int) $grocery->id, 'grocery');
        $this->assertFalse(app(ModuleAccessService::class)->allowsBusinessModule($grocery, 'grocery'));
    }

    public function test_free_plan_clothing_module_can_be_toggled_without_navigation_entry(): void
    {
        [$clothingOwner, $clothing] = $this->provision('clothing-store', 'trial');

        $this->assertContains('clothing', app(ModuleManager::class)->enabledFor($clothing->id));
        $this->actingAs($clothingOwner)->get('/variants')->assertOk();
        $this->actingAs($clothingOwner)->get('/dashboard')->assertOk()->assertDontSee('Variants');

        // Disable, then enable the module again on the free plan.
        $this->actingAs($clothingOwner)->post(route('modules.toggle', 'clothing'), ['enable' => '0'])
            ->assertRedirect(route('modules.index'));
        $this->assertFalse(app(ModuleManager::class)->isEnabled((int) $clothing->id, 'clothing'));
        $this->actingAs($clothingOwner)->get('/variants')->assertForbidden();
        $this->actingAs($clothingOwner)->get('/dashboard')->assertOk()->assertDontSee('Variants');

        $this->actingAs($clothingOwner)->post(route('modules.toggle', 'clothing'), ['enable' => '1'])
            ->assertRedirect(route('modules.index'));
        $this->assertTrue(app(ModuleManager::class)->isEnabled((int) $clothing->id, 'clothing'));
        $this->actingAs($clothingOwner)->get('/variants')->assertOk();
    }

    public function test_permission_required_for_module_routes(): void
    {
        [$owner, $grocery, $branch] = $this->provision('grocery-store');
        $this->actingAs($owner)->get('/batches')->assertOk();

        $staff = User::factory()->create(['email' => 'manager@example.test', 'email_verified_at' => now()]);
        $this->addStaff($grocery, $staff, 'branch_manager', [$branch->id]);

        $this->actingAs($staff)->get('/batches')->assertForbidden();
    }

    public function test_branch_access_required_for_module_route_actions(): void
    {
        [$owner, $restaurant, $main] = $this->provision('restaurant');
        $second = new Branch(['name' => 'Branch 2', 'code' => 'BR2', 'is_default' => false, 'is_active' => true]);
        $second->business_id = $restaurant->id;
        $second->save();

        $role = new Role([
            'name' => 'Restaurant Manager',
            'slug' => 'restaurant-manager',
            'interface' => Role::INTERFACE_ADMIN,
            'is_system' => false,
        ]);
        $role->business_id = $restaurant->id;
        $role->save();
        $role->permissions()->sync(Permission::query()->whereIn('slug', ['restaurant.view', 'restaurant.manage'])->pluck('id'));

        $staff = User::factory()->create(['email' => 'cashier@example.test', 'email_verified_at' => now()]);
        $this->addStaff($restaurant, $staff, 'restaurant-manager', [$main->id]);

        $this->actingAs($staff)->get('/restaurant')->assertOk();
        $this->actingAs($staff)->post('/restaurant/tables', [
            'branch_id' => $second->id,
            'name' => 'Blocked Table',
            'capacity' => 4,
        ])->assertForbidden();

        $this->assertDatabaseMissing('restaurant_tables', ['name' => 'Blocked Table']);
    }

    public function test_module_access_is_denied_across_tenants(): void
    {
        [$ownerA, $businessA] = $this->provision('grocery-store');
        [$ownerB] = $this->provision('restaurant');

        $product = new Product([
            'category_id' => null,
            'name' => 'Tenant A Product',
            'sku' => 'TA-1',
            'unit' => 'pcs',
            'cost_price' => 1,
            'selling_price' => 2,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
        $product->business_id = $businessA->id;
        $product->save();

        $this->actingAs($ownerB)->get('/batches')->assertForbidden();
        $this->actingAs($ownerA)->get('/batches')->assertOk();
    }
}
