<?php

namespace Database\Seeders;

use App\Models\PlatformSetting;
use Illuminate\Database\Seeder;

class PlatformSettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'platform_name' => 'SaaS POS',
            'support_email' => 'support@saaspos.test',
            'default_currency' => 'USD',
            'default_trial_days' => '14',
        ];

        foreach ($defaults as $key => $value) {
            PlatformSetting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
