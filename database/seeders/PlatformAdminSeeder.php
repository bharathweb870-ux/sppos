<?php

namespace Database\Seeders;

use App\Models\PlatformAdmin;
use Illuminate\Database\Seeder;

/**
 * LOCAL DEVELOPMENT ONLY. Creates demo platform admin accounts.
 * Never use these credentials in production.
 */
class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $admins = [
            ['name' => 'Super Admin', 'email' => 'superadmin@demo.test', 'role' => PlatformAdmin::ROLE_SUPER_ADMIN],
            ['name' => 'Support Admin', 'email' => 'support@demo.test', 'role' => PlatformAdmin::ROLE_SUPPORT_ADMIN],
            ['name' => 'Finance Admin', 'email' => 'finance@demo.test', 'role' => PlatformAdmin::ROLE_FINANCE_ADMIN],
        ];

        foreach ($admins as $admin) {
            PlatformAdmin::query()->firstOrCreate(
                ['email' => $admin['email']],
                [
                    'name' => $admin['name'],
                    'role' => $admin['role'],
                    'password' => 'Password123!',
                    'is_active' => true,
                ]
            );
        }
    }
}
