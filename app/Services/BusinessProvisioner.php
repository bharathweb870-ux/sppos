<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\BusinessSetting;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BusinessProvisioner
{
    public function __construct(
        private readonly RoleProvisioner $roles,
        private readonly ModuleManager $modules,
    ) {
    }

    /**
     * Create the owner account and its business workspace in one transaction.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: User, 1: Business}
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $user = User::query()->create([
                'name' => $data['owner_name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $business = $this->createBusiness($user, $data);

            return [$user, $business];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBusiness(User $owner, array $data): Business
    {
        $business = new Business([
            'name' => $data['business_name'],
            'slug' => $this->uniqueSlug($data['business_name']),
            'business_type_id' => $data['business_type_id'],
            'email' => $data['email'],
            'mobile' => $data['mobile'] ?? null,
            'country' => $data['country'] ?? null,
            'address' => $data['address'] ?? null,
            'currency' => strtoupper($data['currency']),
            'timezone' => $data['timezone'],
        ]);
        $business->owner_user_id = $owner->id;
        $business->status = 'active';

        $type = BusinessType::query()->find($data['business_type_id']);
        $business->business_category_id = $data['business_category_id'] ?? $type?->business_category_id;
        $business->pos_template_id = $data['pos_template_id'] ?? $type?->pos_template_id;
        $business->registration_token = $data['registration_token'] ?? null;
        $business->save();

        // Enable the industry modules that match the selected business type.
        $this->modules->enableForBusinessType($business);

        $settings = new BusinessSetting([
            'invoice_prefix' => 'INV',
            'tax_enabled' => true,
            'default_tax_rate' => 0,
        ]);
        $settings->business_id = $business->id;
        $settings->save();

        $branch = new Branch([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);
        $branch->business_id = $business->id;
        $branch->save();

        $this->roles->createDefaultRoles($business);

        $membership = new BusinessMembership([
            'user_id' => $owner->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $membership->business_id = $business->id;
        $membership->save();

        $ownerRole = Role::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('slug', 'owner')
            ->firstOrFail();

        $userRole = new UserRole([
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
        ]);
        $userRole->business_id = $business->id;
        $userRole->save();

        // A new business starts without an active subscription. The owner
        // must choose a package after email verification.

        return $business;
    }

    public function uniqueSlug(string $name, ?int $ignoreBusinessId = null): string
    {
        $base = Str::slug($name) ?: 'business';
        $slug = $base;
        $counter = 2;

        $exists = fn (string $candidate) => Business::query()
            ->where('slug', $candidate)
            ->when($ignoreBusinessId !== null, fn ($query) => $query->where('id', '!=', $ignoreBusinessId))
            ->exists();

        while ($exists($slug)) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
