<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BusinessTypeSeeder::class,
            PermissionSeeder::class,
            SubscriptionPlanSeeder::class,
            PlatformSettingSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([
                PlatformAdminSeeder::class,
                DemoSeeder::class,
                DemoPlatformDataSeeder::class,
            ]);
        }
    }
}
