<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class PlatformMailService
{
    public function provider(): string
    {
        return (string) \App\Models\PlatformSetting::get('mail_provider', 'none');
    }

    public function apiKey(): ?string
    {
        $value = \App\Models\PlatformSetting::get('mail_api_key');
        if ($value === null) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function isConfigured(): bool
    {
        return $this->provider() !== 'none' && $this->apiKey() !== null;
    }

    public function region(): string
    {
        $value = (string) \App\Models\PlatformSetting::get('mail_region', 'us');
        return in_array($value, ['us', 'eu'], true) ? $value : 'us';
    }

    public function domain(): ?string
    {
        $value = \App\Models\PlatformSetting::get('mail_domain');
        if ($value !== null && trim($value) !== '') {
            return trim($value);
        }

        $supportEmail = (string) \App\Models\PlatformSetting::get('support_email', '');
        if (str_contains($supportEmail, '@')) {
            return substr($supportEmail, strpos($supportEmail, '@') + 1);
        }

        return null;
    }

    public function senderEmail(): string
    {
        $value = trim((string) \App\Models\PlatformSetting::get('mail_sender_email', ''));
        if ($value !== '') {
            return $value;
        }

        $supportEmail = trim((string) \App\Models\PlatformSetting::get('support_email', ''));
        if (str_contains($supportEmail, '@')) {
            return $supportEmail;
        }

        return 'onboarding@resend.dev';
    }

    public function senderName(): string
    {
        $value = trim((string) \App\Models\PlatformSetting::get('mail_sender_name', ''));
        if ($value !== '') {
            return $value;
        }

        $platformName = trim((string) \App\Models\PlatformSetting::get('platform_name', ''));

        return $platformName !== '' ? $platformName : (string) config('app.name', 'SPPOS Testing');
    }

    public function from(): string
    {
        return $this->senderName() . ' <' . $this->senderEmail() . '>';
    }

    /**
     * SMTP credentials come from the mail API key field as host:port:username:password.
     * Any other value falls back to the smtp mailer in config/mail.php (.env).
     */
    private function smtpMailer(string $key): string
    {
        $parts = explode(':', trim($key), 4);

        if (count($parts) !== 4 || trim($parts[0]) === '' || trim($parts[2]) === '' || $parts[3] === '') {
            return 'smtp';
        }

        [$host, $port, $username, $password] = array_map('trim', $parts);
        $port = (int) ($port !== '' ? $port : 587);

        config(['mail.mailers.platform_smtp' => [
            'transport' => 'smtp',
            'scheme' => $port === 465 ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password' => $password,
            'timeout' => null,
        ]]);

        \Illuminate\Support\Facades\Mail::purge('platform_smtp');

        return 'platform_smtp';
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function send(string $to, string $subject, string $html): array
    {
        $provider = $this->provider();
        $key = $this->apiKey();
        if ($provider === 'none' || $key === null) {
            return ['ok' => false, 'message' => 'Mail provider is not configured.'];
        }

        try {
            if ($provider === 'resend') {
                $response = Http::withToken($key)->post('https://api.resend.com/emails', [
                    'from' => $this->from(),
                    'to' => [$to],
                    'subject' => $subject,
                    'html' => $html,
                ]);
            } elseif ($provider === 'brevo') {
                $response = Http::withHeaders(['api-key' => $key])->post('https://api.brevo.com/v3/smtp/email', [
                    'sender' => ['email' => $this->senderEmail(), 'name' => $this->senderName()],
                    'to' => [['email' => $to]],
                    'subject' => $subject,
                    'htmlContent' => $html,
                ]);
            } elseif ($provider === 'mailgun') {
                $domain = $this->domain();
                if ($domain === null) {
                    return ['ok' => false, 'message' => 'Mailgun sending domain is missing.'];
                }
                $host = $this->region() === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
                $response = Http::asForm()->withBasicAuth('api', $key)->post('https://' . $host . '/v3/' . $domain . '/messages', [
                    'from' => $this->from(),
                    'to' => $to,
                    'subject' => $subject,
                    'html' => $html,
                ]);
            } elseif ($provider === 'sendgrid') {
                $response = Http::withToken($key)->post('https://api.sendgrid.com/v3/mail/send', [
                    'personalizations' => [['to' => [['email' => $to]]]],
                    'from' => ['email' => $this->senderEmail(), 'name' => $this->senderName()],
                    'subject' => $subject,
                    'content' => [['type' => 'text/html', 'value' => $html]],
                ]);
            } elseif ($provider === 'smtp') {
                // Use a named smtp mailer so the platform transport cannot call itself.
                \Illuminate\Support\Facades\Mail::mailer($this->smtpMailer($key))->html($html, function ($message) use ($to, $subject) {
                    $message->to($to)->subject($subject)->from($this->senderEmail(), $this->senderName());
                });
                return ['ok' => true, 'message' => 'Sent via SMTP.'];
            } else {
                return ['ok' => false, 'message' => 'Unsupported mail provider.'];
            }

            if ($response->successful()) {
                return ['ok' => true, 'message' => 'Sent.'];
            }

            return ['ok' => false, 'message' => 'Provider returned ' . $response->status() . ': ' . $response->body()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
