<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'settings' => PlatformSetting::allKeyed(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'platform_name' => ['required', 'string', 'max:100'],
            'support_email' => ['required', 'string', 'email', 'max:255'],
            'default_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'default_trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'mail_provider' => ['nullable', 'string', 'in:none,brevo,mailgun,sendgrid,resend,smtp'],
            'mail_region' => ['nullable', 'string', 'in:us,eu'],
            'mail_domain' => ['nullable', 'string', 'max:255'],
            'mail_sender_email' => ['nullable', 'string', 'email', 'max:255'],
            'mail_sender_name' => ['nullable', 'string', 'max:255'],
            'mail_api_key' => ['nullable', 'string', 'max:500'],
            'payment_provider' => ['nullable', 'string', 'in:none,stripe,paypal,square,razorpay,paystack,xendit,payhere'],
            'payment_api_key' => ['nullable', 'string', 'max:500'],
            'payment_secret' => ['nullable', 'string', 'max:500'],
            'payment_environment' => ['nullable', 'string', 'in:sandbox,live'],
            'payment_app_id' => ['nullable', 'string', 'max:500'],
            'payment_app_secret' => ['nullable', 'string', 'max:500'],
            'sms_provider' => ['nullable', 'string', 'in:none,twilio'],
            'sms_api_key' => ['nullable', 'string', 'max:500'],
        ]);

        PlatformSetting::set('platform_name', $data['platform_name']);
        PlatformSetting::set('support_email', $data['support_email']);
        PlatformSetting::set('default_currency', strtoupper($data['default_currency']));
        PlatformSetting::set('default_trial_days', (string) $data['default_trial_days']);
        PlatformSetting::set('mail_provider', $data['mail_provider'] ?? 'none');
        PlatformSetting::set('mail_region', $data['mail_region'] ?? 'us');
        if (array_key_exists('mail_domain', $data)) {
            PlatformSetting::set('mail_domain', $data['mail_domain'] !== null && $data['mail_domain'] !== '' ? $data['mail_domain'] : PlatformSetting::get('mail_domain'));
        }

        if (array_key_exists('mail_sender_email', $data)) {
            PlatformSetting::set('mail_sender_email', $data['mail_sender_email'] !== null && $data['mail_sender_email'] !== '' ? $data['mail_sender_email'] : (PlatformSetting::get('mail_sender_email') ?: 'onboarding@resend.dev'));
        }

        if (array_key_exists('mail_sender_name', $data)) {
            PlatformSetting::set('mail_sender_name', $data['mail_sender_name'] !== null && $data['mail_sender_name'] !== '' ? $data['mail_sender_name'] : (PlatformSetting::get('mail_sender_name') ?: 'SPPOS Testing'));
        }

        if (! empty($data['mail_api_key'])) {
            PlatformSetting::set('mail_api_key', encrypt($data['mail_api_key']));
        }

        PlatformSetting::set('payment_provider', $data['payment_provider'] ?? 'none');
        PlatformSetting::set('payment_environment', $data['payment_environment'] ?? 'sandbox');

        if (! empty($data['payment_api_key'])) {
            PlatformSetting::set('payment_api_key', encrypt($data['payment_api_key']));
        }

        if (! empty($data['payment_secret'])) {
            PlatformSetting::set('payment_secret', encrypt($data['payment_secret']));
        }

        if (array_key_exists('payment_app_id', $data)) {
            PlatformSetting::set('payment_app_id', $data['payment_app_id'] !== null && $data['payment_app_id'] !== '' ? encrypt($data['payment_app_id']) : PlatformSetting::get('payment_app_id'));
        }

        if (! empty($data['payment_app_secret'])) {
            PlatformSetting::set('payment_app_secret', encrypt($data['payment_app_secret']));
        }

        PlatformSetting::set('sms_provider', $data['sms_provider'] ?? 'none');

        if (! empty($data['sms_api_key'])) {
            PlatformSetting::set('sms_api_key', encrypt($data['sms_api_key']));
        }

        return redirect()->route('admin.settings.edit')->with('status', 'Platform settings saved.');
    }

    public function testMail(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $result = app(\App\Services\PlatformMailService::class)->send(
            (string) $request->input('email', \App\Models\PlatformSetting::get('support_email')),
            'Platform test email',
            '<p>This is a test email from the platform settings.</p>'
        );

        return redirect()->route('admin.settings.edit')->with('status', $result['message']);
    }

    public function testSms(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $result = app(\App\Services\PlatformSmsService::class)->send(
            (string) $request->input('phone'),
            'Platform test SMS'
        );

        return redirect()->route('admin.settings.edit')->with('status', $result['message']);
    }

    public function testPayment(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'payment_provider' => ['nullable', 'string', 'in:none,stripe,paypal,square,razorpay,paystack,xendit,payhere'],
            'payment_environment' => ['nullable', 'string', 'in:sandbox,live'],
            'payment_api_key' => ['nullable', 'string', 'max:500'],
            'payment_secret' => ['nullable', 'string', 'max:500'],
            'payment_app_id' => ['nullable', 'string', 'max:500'],
            'payment_app_secret' => ['nullable', 'string', 'max:500'],
        ]);

        if (array_key_exists('payment_provider', $data)) {
            \App\Models\PlatformSetting::set('payment_provider', $data['payment_provider'] ?? 'none');
        }
        if (array_key_exists('payment_environment', $data)) {
            \App\Models\PlatformSetting::set('payment_environment', $data['payment_environment'] ?? 'sandbox');
        }
        if (! empty($data['payment_api_key'])) {
            \App\Models\PlatformSetting::set('payment_api_key', encrypt($data['payment_api_key']));
        }
        if (! empty($data['payment_secret'])) {
            \App\Models\PlatformSetting::set('payment_secret', encrypt($data['payment_secret']));
        }
        if (array_key_exists('payment_app_id', $data) && $data['payment_app_id'] !== null && $data['payment_app_id'] !== '') {
            \App\Models\PlatformSetting::set('payment_app_id', encrypt($data['payment_app_id']));
        }
        if (! empty($data['payment_app_secret'])) {
            \App\Models\PlatformSetting::set('payment_app_secret', encrypt($data['payment_app_secret']));
        }

        $result = app(\App\Services\PlatformPaymentService::class)->testConnection();

        return redirect()->route('admin.settings.edit')->with('status', $result['message']);
    }
}
