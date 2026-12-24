@extends('layouts.admin')

@section('title', 'Platform settings - Platform Admin')
@section('heading', 'Platform settings')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Platform settings</h1>
        <p class="mt-1 text-sm text-slate-500">Global settings for the SaaS platform.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}"
          class="grid max-w-2xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @method('PUT')

        <div>
            <label class="block text-sm font-medium text-slate-700">Platform name</label>
            <input name="platform_name" type="text" required value="{{ old('platform_name', $settings['platform_name'] ?? 'SaaS POS') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Support email</label>
            <input name="support_email" type="email" required value="{{ old('support_email', $settings['support_email'] ?? '') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Default currency</label>
            <input name="default_currency" type="text" maxlength="3" required value="{{ old('default_currency', $settings['default_currency'] ?? 'USD') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Default trial days</label>
            <input name="default_trial_days" type="number" min="0" max="365" required value="{{ old('default_trial_days', $settings['default_trial_days'] ?? 14) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Mail provider</label>
            <select name="mail_provider" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach (['none','brevo','mailgun','sendgrid','resend','smtp'] as $provider)
                    <option value="{{ $provider }}" @selected(old('mail_provider', $settings['mail_provider'] ?? 'none') === $provider)>{{ ucfirst($provider) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Mail region</label>
            <select name="mail_region" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach (['us','eu'] as $region)
                    <option value="{{ $region }}" @selected(old('mail_region', $settings['mail_region'] ?? 'us') === $region)>{{ strtoupper($region) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Mail sending domain</label>
            <input name="mail_domain" type="text" value="{{ old('mail_domain', $settings['mail_domain'] ?? '') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="mg.example.com">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Mail API key</label>
            <input name="mail_api_key" type="password" autocomplete="off" placeholder="{{ ! empty($settings['mail_api_key']) ? 'Configured (leave blank to keep)' : 'Enter API key' }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <p class="mt-1 text-xs text-slate-500">Stored encrypted. Leave blank to keep the current key. For SMTP use host:port:username:password (example smtp.gmail.com:587:you@gmail.com:app-password).</p>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Mail sender email</label>
            <input name="mail_sender_email" type="email" value="{{ old('mail_sender_email', $settings['mail_sender_email'] ?? '') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="{{ $settings['support_email'] ?? 'onboarding@resend.dev' }}">
            <p class="mt-1 text-xs text-slate-500">Verification and account emails are sent from this address. Leave empty to use the support email.</p>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Mail sender name</label>
            <input name="mail_sender_name" type="text" value="{{ old('mail_sender_name', $settings['mail_sender_name'] ?? 'SPPOS Testing') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="{{ $settings['platform_name'] ?? 'SaaS POS' }}">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Payment provider</label>
            <select name="payment_provider" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach (['none','stripe','paypal','square','razorpay','paystack','xendit','payhere'] as $provider)
                    <option value="{{ $provider }}" @selected(old('payment_provider', $settings['payment_provider'] ?? 'none') === $provider)>{{ ucfirst($provider) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Payment environment</label>
            <select name="payment_environment" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach (['sandbox','live'] as $env)
                    <option value="{{ $env }}" @selected(old('payment_environment', $settings['payment_environment'] ?? 'sandbox') === $env)>{{ ucfirst($env) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Payment API key</label>
            <input name="payment_api_key" type="password" autocomplete="off" placeholder="{{ ! empty($settings['payment_api_key']) ? 'Configured (leave blank to keep)' : 'Enter API key' }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Payment secret / webhook secret</label>
            <input name="payment_secret" type="password" autocomplete="off" placeholder="{{ ! empty($settings['payment_secret']) ? 'Configured (leave blank to keep)' : 'Enter secret' }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <p class="mt-1 text-xs text-slate-500">Stored encrypted. Leave blank to keep the current value.</p>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Payment App ID (PayHere charging)</label>
            <input name="payment_app_id" type="password" autocomplete="off" placeholder="{{ ! empty($settings['payment_app_id']) ? 'Configured (leave blank to keep)' : 'Enter App ID' }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">Payment App Secret (PayHere charging)</label>
            <input name="payment_app_secret" type="password" autocomplete="off" placeholder="{{ ! empty($settings['payment_app_secret']) ? 'Configured (leave blank to keep)' : 'Enter App Secret' }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">SMS provider</label>
            <select name="sms_provider" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach (['none','twilio'] as $provider)
                    <option value="{{ $provider }}" @selected(old('sms_provider', $settings['sms_provider'] ?? 'none') === $provider)>{{ ucfirst($provider) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700">SMS credentials</label>
            <input name="sms_api_key" type="password" autocomplete="off" placeholder="{{ ! empty($settings['sms_api_key']) ? 'Configured (leave blank to keep)' : 'sid:token:from' }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <p class="mt-1 text-xs text-slate-500">Twilio format: ACCOUNT_SID:AUTH_TOKEN:+1234567890. Stored encrypted.</p>
        </div>

        <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
            <p class="font-semibold">Payment diagnostics</p>
            <p>Provider: {{ $settings['payment_provider'] ?? 'none' }}</p>
            <p>Environment: {{ $settings['payment_environment'] ?? 'sandbox' }}</p>
            <p>Merchant ID configured: {{ ! empty($settings['payment_api_key']) ? 'Yes' : 'No' }}</p>
            <p>Merchant Secret configured: {{ ! empty($settings['payment_secret']) ? 'Yes' : 'No' }}</p>
            <p>App ID configured: {{ ! empty($settings['payment_app_id']) ? 'Yes' : 'No' }}</p>
            <p>App Secret configured: {{ ! empty($settings['payment_app_secret']) ? 'Yes' : 'No' }}</p>
        </div>

        <div class="sm:col-span-2 flex flex-wrap gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save settings</button>
            <button type="submit" formaction="{{ route('admin.settings.test-mail') }}" formmethod="POST" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Test email</button>
            <button type="submit" formaction="{{ route('admin.settings.test-sms') }}" formmethod="POST" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Test SMS</button>
            <button type="submit" formaction="{{ route('admin.settings.test-payment') }}" formmethod="POST" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Test payment</button>
        </div>
    </form>
@endsection
