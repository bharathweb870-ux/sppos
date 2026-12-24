<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * LOCAL DEVELOPMENT ONLY. Creates a demo business with one owner,
 * one branch manager and one cashier. Never run this in production.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Business::query()->where('slug', 'demo-mart')->exists()) {
            return;
        }

        DB::transaction(function () {
            $type = BusinessType::query()->where('slug', 'retail-store')->first()
                ?? BusinessType::query()->firstOrFail();

            $owner = User::query()->firstOrCreate(
                ['email' => 'owner@demo.test'],
                ['name' => 'Demo Owner', 'password' => 'Password123!', 'email_verified_at' => now()]
            );

            $business = app(BusinessProvisioner::class)->createBusiness($owner, [
                'business_name' => 'Demo Mart',
                'business_type_id' => $type->id,
                'email' => 'owner@demo.test',
                'mobile' => '+10000000001',
                'country' => 'Demo Country',
                'address' => '1 Demo Street',
                'currency' => 'USD',
                'timezone' => 'UTC',
            ]);

            $mainBranch = Branch::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->where('code', 'MAIN')->firstOrFail();

            $manager = $this->makeUser('manager@demo.test', 'Demo Branch Manager');
            $cashier = $this->makeUser('cashier@demo.test', 'Demo Cashier');

            foreach ([$manager, $cashier] as $user) {
                $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
                $membership->business_id = $business->id;
                $membership->save();

                $roleSlug = $user->is($manager) ? 'branch_manager' : 'cashier';
                $role = Role::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)->where('slug', $roleSlug)->firstOrFail();

                $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
                $userRole->business_id = $business->id;
                $userRole->save();

                $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $mainBranch->id]);
                $access->business_id = $business->id;
                $access->save();
            }
        });
    }

    private function makeUser(string $email, string $name): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'Password123!', 'email_verified_at' => now()]
        );
    }
}
