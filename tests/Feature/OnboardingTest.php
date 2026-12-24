<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $business;

    private Branch $mainBranch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);

        [$this->owner, $this->business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Wizard Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Wizard Owner',
            'email' => 'wizard@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $this->owner->forceFill(['email_verified_at' => now()])->save();
        $this->activateTrial($this->business);

        $this->mainBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'MAIN')->firstOrFail();
    }

    private function activateTrial(Business $business): void
    {
        $plan = SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();
    }

    private function settings(): BusinessSetting
    {
        return BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
    }

    private function addStaff(string $email, string $roleSlug): User
    {
        $user = User::factory()->create(['email' => $email]);
        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', $roleSlug)->firstOrFail();
        $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
        $userRole->business_id = $this->business->id;
        $userRole->save();

        $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $this->mainBranch->id]);
        $access->business_id = $this->business->id;
        $access->save();

        return $user->fresh();
    }

    public function test_owner_can_open_wizard_but_cashier_cannot(): void
    {
        $this->actingAs($this->owner)->get('/onboarding')
            ->assertOk()
            ->assertSee('Set up your business')
            ->assertSee('Categories & products');

        $cashier = $this->addStaff('cashier@example.test', 'cashier');
        $this->actingAs($cashier)->get('/onboarding')->assertForbidden();

        auth()->logout();
        $this->get('/onboarding')->assertRedirect('/login');
    }

    public function test_dashboard_shows_setup_banner_until_completed(): void
    {
        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('Finish your setup')
            ->assertSee('Open setup wizard');

        $this->actingAs($this->owner)->post(route('onboarding.complete'))
            ->assertRedirect(route('dashboard'));

        $this->assertNotNull($this->settings()->onboarding_completed_at);

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Finish your setup');
    }

    public function test_new_owner_lands_on_wizard_after_email_verification(): void
    {
        Notification::fake();

        $freshType = BusinessType::query()->firstOrFail();

        $this->post('/register', [
            'business_name' => 'Fresh Shop',
            'business_category_id' => $freshType->business_category_id,
            'business_type_id' => $freshType->id,
            'registration_token' => (string) \Illuminate\Support\Str::uuid(),
            'owner_name' => 'Fresh Owner',
            'email' => 'fresh@example.test',
            'mobile' => '+10000000002',
            'country' => 'Testland',
            'address' => '2 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'fresh@example.test')->firstOrFail();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('subscription.index'));
        $this->actingAs($user)->get(route('subscription.index'))->assertOk()->assertSee('Choose your subscription');
    }

    public function test_profile_update_saves_details_and_private_logo(): void
    {
        Storage::fake('local');

        $logo = UploadedFile::fake()->image('logo.png', 300, 300);

        $this->actingAs($this->owner)->post(route('onboarding.profile'), [
            'business_name' => 'Renamed Shop',
            'mobile' => '+19999999999',
            'address' => '9 New Street',
            'currency' => 'EUR',
            'timezone' => 'Europe/London',
            'logo' => $logo,
        ])->assertRedirect(route('onboarding'));

        $this->business->refresh();
        $this->assertSame('Renamed Shop', $this->business->name);
        $this->assertSame('renamed-shop', $this->business->slug);
        $this->assertSame('EUR', $this->business->currency);
        $this->assertSame('Europe/London', $this->business->timezone);

        $settings = $this->settings();
        $this->assertNotNull($settings->logo_path);
        $this->assertTrue((bool) ($settings->onboarding_state['profile'] ?? false));
        Storage::disk('local')->assertExists($settings->logo_path);

        $this->actingAs($this->owner)->get(route('business.logo'))->assertOk();
    }

    public function test_invalid_logo_is_rejected(): void
    {
        Storage::fake('local');

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.profile'), [
            'business_name' => 'Wizard Shop',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'logo' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('logo');

        $this->assertNull($this->settings()->logo_path);
    }

    public function test_logo_of_another_business_is_not_served(): void
    {
        Storage::fake('local');

        $this->actingAs($this->owner)->post(route('onboarding.profile'), [
            'business_name' => 'Wizard Shop',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]);

        [$otherOwner] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Shop',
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

        $this->actingAs($otherOwner)->get(route('business.logo'))->assertNotFound();
    }

    public function test_tax_settings_are_saved_and_validated(): void
    {
        $this->actingAs($this->owner)->post(route('onboarding.tax'), [
            'tax_enabled' => '1',
            'default_tax_rate' => '7.5',
            'invoice_prefix' => 'acme',
        ])->assertRedirect(route('onboarding'));

        $settings = $this->settings();
        $this->assertTrue($settings->tax_enabled);
        $this->assertSame('7.50', $settings->default_tax_rate);
        $this->assertSame('ACME', $settings->invoice_prefix);
        $this->assertTrue((bool) ($settings->onboarding_state['tax'] ?? false));

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.tax'), [
            'default_tax_rate' => '150',
            'invoice_prefix' => 'bad prefix!',
        ])->assertSessionHasErrors(['default_tax_rate', 'invoice_prefix']);
    }

    public function test_branch_can_be_added_and_plan_limit_is_enforced(): void
    {
        $this->actingAs($this->owner)->post(route('onboarding.branch'), [
            'branch_name' => 'Downtown',
            'branch_code' => 'DT',
            'branch_address' => '5 Down Road',
            'branch_phone' => '+1000111',
            'business_id' => 999999,
        ])->assertRedirect(route('onboarding'));

        $branch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'DT')->first();
        $this->assertNotNull($branch);
        $this->assertSame('Downtown', $branch->name);
        $this->assertSame($this->business->id, $branch->business_id);
        $this->assertTrue((bool) ($this->settings()->onboarding_state['branch'] ?? false));

        // Duplicate code inside the same business.
        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.branch'), [
            'branch_name' => 'Another',
            'branch_code' => 'DT',
        ])->assertSessionHasErrors('branch_code');

        // Trial plan allows 2 branches (MAIN + DT). Third is blocked.
        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.branch'), [
            'branch_name' => 'Third Branch',
            'branch_code' => 'BR3',
        ])->assertSessionHasErrors('branch_name');

        $this->assertSame(2, Branch::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_employee_invite_creates_account_role_branch_access_and_sends_email(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)->post(route('onboarding.employee'), [
            'employee_name' => 'New Cashier',
            'employee_email' => 'newcashier@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertRedirect(route('onboarding'));

        $user = User::query()->where('email', 'newcashier@example.test')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());

        $this->assertDatabaseHas('business_memberships', [
            'business_id' => $this->business->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $employee = Employee::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('EMP-0001', $employee->employee_code);
        $this->assertSame($this->mainBranch->id, (int) $employee->branch_id);

        $cashierRole = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', 'cashier')->firstOrFail();
        $this->assertDatabaseHas('user_roles', [
            'business_id' => $this->business->id,
            'user_id' => $user->id,
            'role_id' => $cashierRole->id,
        ]);
        $this->assertDatabaseHas('branch_user_access', [
            'business_id' => $this->business->id,
            'user_id' => $user->id,
            'branch_id' => $this->mainBranch->id,
        ]);

        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertTrue((bool) ($this->settings()->onboarding_state['team'] ?? false));

        // Same person cannot be invited twice to the same business.
        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.employee'), [
            'employee_name' => 'New Cashier',
            'employee_email' => 'newcashier@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertSessionHasErrors('employee_email');
    }

    public function test_employee_invite_validates_role_branch_and_plan_limit(): void
    {
        Notification::fake();

        // Owner role cannot be assigned through the wizard.
        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.employee'), [
            'employee_name' => 'Bad Role',
            'employee_email' => 'badrole@example.test',
            'employee_role' => 'owner',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertSessionHasErrors('employee_role');

        // Branch of another business cannot be used.
        $otherBusiness = app(BusinessProvisioner::class)->register([
            'business_name' => 'Foreign Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Foreign Owner',
            'email' => 'foreign@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000004',
            'country' => 'Testland',
            'address' => '4 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ])[1];
        $foreignBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $otherBusiness->id)->firstOrFail();

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.employee'), [
            'employee_name' => 'Wrong Branch',
            'employee_email' => 'wrongbranch@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $foreignBranch->id,
        ])->assertSessionHasErrors('employee_branch_id');

        // Trial plan allows 3 employees.
        foreach ([1, 2, 3] as $i) {
            $this->actingAs($this->owner)->post(route('onboarding.employee'), [
                'employee_name' => 'Staff '.$i,
                'employee_email' => 'staff'.$i.'@example.test',
                'employee_role' => 'cashier',
                'employee_branch_id' => $this->mainBranch->id,
            ])->assertRedirect(route('onboarding'));
        }

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.employee'), [
            'employee_name' => 'Staff 4',
            'employee_email' => 'staff4@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertSessionHasErrors('employee_name');

        $this->assertSame(3, Employee::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertDatabaseMissing('users', ['email' => 'staff4@example.test']);
    }

    public function test_categories_and_products_are_created_with_tenant_rules(): void
    {
        $this->actingAs($this->owner)->post(route('onboarding.category'), [
            'category_name' => 'Beverages',
            'category_description' => 'Drinks',
        ])->assertRedirect(route('onboarding'));

        $this->actingAs($this->owner)->post(route('onboarding.category'), [
            'category_name' => 'Beverages',
        ])->assertRedirect(route('onboarding'));

        $slugs = Category::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->orderBy('id')->pluck('slug')->all();
        $this->assertSame(['beverages', 'beverages-2'], $slugs);

        $category = Category::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', 'beverages')->firstOrFail();

        // Product with blank SKU gets an auto SKU and inherits default tax rate.
        $this->actingAs($this->owner)->post(route('onboarding.product'), [
            'product_name' => 'Cola 500ml',
            'product_category_id' => $category->id,
            'product_selling_price' => '2.50',
            'product_cost_price' => '1.20',
            'product_unit' => 'bottle',
        ])->assertRedirect(route('onboarding'));

        $product = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Cola 500ml')->firstOrFail();
        $this->assertSame('SKU-00001', $product->sku);
        $this->assertSame($category->id, (int) $product->category_id);
        $this->assertSame('2.50', $product->selling_price);
        $this->assertSame('bottle', $product->unit);
        $this->assertSame((int) $this->business->business_type_id, (int) $product->business_type_id);
        $this->assertTrue((bool) ($this->settings()->onboarding_state['catalog'] ?? false));

        // Custom SKU works, duplicate SKU is rejected.
        $this->actingAs($this->owner)->post(route('onboarding.product'), [
            'product_name' => 'Juice',
            'product_sku' => 'JUICE-1',
            'product_selling_price' => '3.00',
        ])->assertRedirect(route('onboarding'));

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.product'), [
            'product_name' => 'Juice Copy',
            'product_sku' => 'JUICE-1',
            'product_selling_price' => '3.00',
        ])->assertSessionHasErrors('product_sku');

        // A category from another business cannot be used.
        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Foreign Shop 2',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Foreign Owner 2',
            'email' => 'foreign2@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000005',
            'country' => 'Testland',
            'address' => '5 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();
        $foreignCategory = new Category(['name' => 'Foreign', 'slug' => 'foreign', 'is_active' => true]);
        $foreignCategory->business_id = $otherBusiness->id;
        $foreignCategory->save();

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.product'), [
            'product_name' => 'Bad Category Product',
            'product_category_id' => $foreignCategory->id,
            'product_selling_price' => '1.00',
        ])->assertSessionHasErrors('product_category_id');
    }

    public function test_product_plan_limit_is_enforced(): void
    {
        SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail()->update(['max_products' => 1]);

        $this->actingAs($this->owner)->post(route('onboarding.product'), [
            'product_name' => 'First Product',
            'product_selling_price' => '1.00',
        ])->assertRedirect(route('onboarding'));

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.product'), [
            'product_name' => 'Second Product',
            'product_selling_price' => '1.00',
        ])->assertSessionHasErrors('product_name');

        $this->assertSame(1, Product::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_expired_trial_blocks_wizard_additions(): void
    {
        $this->business->subscriptions()->update(['trial_ends_at' => now()->subDay()]);

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.branch'), [
            'branch_name' => 'Late Branch',
            'branch_code' => 'LATE',
        ])->assertRedirect(route('subscription.status'));

        $this->actingAs($this->owner)->from('/onboarding')->post(route('onboarding.product'), [
            'product_name' => 'Late Product',
            'product_selling_price' => '1.00',
        ])->assertRedirect(route('subscription.status'));

        $this->assertSame(1, Branch::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_wizard_data_is_isolated_between_businesses(): void
    {
        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Secret Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Secret Owner',
            'email' => 'secret@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000006',
            'country' => 'Testland',
            'address' => '6 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();
        $this->activateTrial($otherBusiness);

        $this->actingAs($otherOwner)->post(route('onboarding.category'), ['category_name' => 'Secret Category']);
        $this->actingAs($otherOwner)->post(route('onboarding.product'), [
            'product_name' => 'Secret Product',
            'product_selling_price' => '99.00',
        ]);

        // Simulate a separate browser session for the owner of business A.
        $this->flushSession();

        $response = $this->actingAs($this->owner)->get('/onboarding');
        $response->assertOk()
            ->assertDontSee('Secret Product')
            ->assertDontSee('Secret Category');
        $this->assertCount(0, $response->viewData('products'));
        $this->assertCount(0, $response->viewData('categories'));

        $this->assertSame(0, Product::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }
}
