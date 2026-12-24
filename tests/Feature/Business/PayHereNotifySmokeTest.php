<?php

namespace Tests\Feature\Business;

use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayHereNotifySmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_signature_is_rejected(): void
    {
        PlatformSetting::set('payment_provider', 'payhere');
        PlatformSetting::set('payment_api_key', encrypt('MERCHANT'));
        PlatformSetting::set('payment_secret', encrypt('secret'));

        $this->post(route('payments.payhere.notify'), [
            'merchant_id' => 'MERCHANT',
            'order_id' => 'PAY-2026-00001',
            'payhere_amount' => '10.00',
            'payhere_currency' => 'USD',
            'status_code' => '2',
            'md5sig' => 'invalid',
        ])->assertStatus(400);
    }
}
