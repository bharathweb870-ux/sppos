<?php

namespace Tests\Feature\Auth;

use App\Models\BusinessType;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeOwner(): array
    {
        [$user, $business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Login Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Login Owner',
            'email' => 'login@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        return [$user->fresh(), $business];
    }

    public function test_user_can_login_and_is_sent_to_dashboard(): void
    {
        [$user, $business] = $this->makeOwner();

        $response = $this->post('/login', [
            'email' => 'login@example.test',
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $response->assertSessionHas('current_business_id', $business->id);

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'login@example.test',
            'user_id' => $user->id,
            'successful' => true,
        ]);

        $this->get('/dashboard')->assertOk()->assertSee('Login Shop');
    }

    public function test_login_fails_with_wrong_password_and_is_recorded(): void
    {
        $this->makeOwner();

        $response = $this->from('/login')->post('/login', [
            'email' => 'login@example.test',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->assertDatabaseHas('login_attempts', [
            'email' => 'login@example.test',
            'successful' => false,
        ]);
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        $this->makeOwner();

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', [
                'email' => 'login@example.test',
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->from('/login')->post('/login', [
            'email' => 'login@example.test',
            'password' => 'Password123!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        [$user] = $this->makeOwner();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));

        $this->assertGuest();
    }
}
