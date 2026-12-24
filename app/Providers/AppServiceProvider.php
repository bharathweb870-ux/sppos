<?php

namespace App\Providers;

use App\Mail\PlatformTransport;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\PlatformMailService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        $this->applyPlatformMailSettings();

        // Permission checks run only when a tenant context is active.
        Gate::before(function (User $user, string $ability) {
            $context = app(TenantContext::class);

            if ($context->isSet() && $context->hasPermission($ability)) {
                return true;
            }

            return null;
        });
    }

    /**
     * Send application email (verification link, admin sign-in code, password reset)
     * from the address and provider saved in Platform Admin settings.
     */
    private function applyPlatformMailSettings(): void
    {
        Mail::extend('platform', fn () => new PlatformTransport(app(PlatformMailService::class)));

        try {
            if (! Schema::hasTable('platform_settings')) {
                return;
            }

            $senderEmail = trim((string) PlatformSetting::get('mail_sender_email', ''));
            $supportEmail = trim((string) PlatformSetting::get('support_email', ''));

            if ($senderEmail === '' && $supportEmail === '') {
                return;
            }

            $mail = app(PlatformMailService::class);

            config([
                'mail.from.address' => $mail->senderEmail(),
                'mail.from.name' => $mail->senderName(),
            ]);

            if ($mail->isConfigured()) {
                config(['mail.default' => 'platform']);
            }
        } catch (\Throwable $e) {
            // Never block the app when settings cannot be read.
        }
    }
}
