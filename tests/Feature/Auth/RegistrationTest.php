<?php

namespace Tests\Feature\Auth;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function validPayload(array $overrides = []): array
    {
        $type = BusinessType::query()->with('posTemplate')->firstOrFail();

        return array_merge([
            'business_name' => 'Acme Retail',
            'business_category_id' => $type->business_category_id,
            'business_type_id' => $type->id,
            'registration_token' => (string) \Illuminate\Support\Str::uuid(),
            'owner_name' => 'Jane Owner',
            'email' => 'jane@example.test',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Market Street',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ], $overrides);
    }

    public function test_registration_creates_isolated_business_workspace(): void
    {
        Notification::fake();

        $response = $this->post('/register', $this->validPayload());

        $response->assertRedirect(route('verification.notice'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'jane@example.test')->firstOrFail();
        $business = Business::query()->where('owner_user_id', $user->id)->firstOrFail();

        $this->assertSame('Acme Retail', $business->name);
        $this->assertSame('active', $business->status);

        // Default settings.
        $settings = BusinessSetting::query()->withoutGlobalScope('business')->where('business_id', $business->id)->first();
        $this->assertNotNull($settings);

        // Default branch.
        $branches = Branch::query()->withoutGlobalScope('business')->where('business_id', $business->id)->get();
        $this->assertCount(1, $branches);
        $this->assertSame('MAIN', $branches->first()->code);
        $this->assertTrue($branches->first()->is_default);

        // Owner membership and owner role.
        $membership = BusinessMembership::query()
            ->where('business_id', $business->id)->where('user_id', $user->id)->first();
        $this->assertNotNull($membership);
        $this->assertSame('active', $membership->status);

        $ownerRole = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->where('slug', 'owner')->firstOrFail();
        $this->assertSame(
            Permission::query()->count(),
            $ownerRole->permissions()->count()
        );
        $this->assertDatabaseHas('user_roles', [
            'business_id' => $business->id,
            'user_id' => $user->id,
            'role_id' => $ownerRole->id,
        ]);

        // All default role templates created for the new business.
        $this->assertSame(
            count(config('roles.templates')),
            Role::query()->withoutGlobalScope('business')->where('business_id', $business->id)->count()
        );

        // No subscription is assigned until the owner chooses a package.
        $this->assertSame(0, Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->count());

        // Session points to the new business.
        $response->assertSessionHas('current_business_id', $business->id);

        // Verification email sent, account unverified.
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_unverified_user_cannot_open_dashboard(): void
    {
        Notification::fake();

        $this->post('/register', $this->validPayload());

        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
    }

    public function test_registration_requires_valid_fields(): void
    {
        $response = $this->from('/register')->post('/register', []);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors([
            'business_name', 'business_category_id', 'business_type_id', 'registration_token', 'owner_name', 'email', 'mobile',
            'country', 'address', 'currency', 'timezone', 'password',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_duplicate_email_and_bad_business_type(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $response = $this->from('/register')->post('/register', $this->validPayload([
            'email' => 'taken@example.test',
            'business_type_id' => 999999,
            'password_confirmation' => 'different',
        ]));

        $response->assertSessionHasErrors(['email', 'business_type_id', 'password']);
        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_slug_is_made_unique_for_same_business_name(): void
    {
        Notification::fake();

        $this->post('/register', $this->validPayload());
        auth()->logout();

        $this->post('/register', $this->validPayload([
            'email' => 'second@example.test',
            'owner_name' => 'Second Owner',
        ]));

        $slugs = Business::query()->orderBy('id')->pluck('slug')->all();
        $this->assertSame(['acme-retail', 'acme-retail-2'], $slugs);
    }
}
