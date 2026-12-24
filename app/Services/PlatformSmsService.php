<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class PlatformSmsService
{
    public function provider(): string
    {
        return (string) \App\Models\PlatformSetting::get('sms_provider', 'none');
    }

    private function credentials(): ?array
    {
        $value = \App\Models\PlatformSetting::get('sms_api_key');
        if ($value === null) {
            return null;
        }
        try {
            $value = decrypt($value);
        } catch (\Throwable $e) {
            return null;
        }
        $parts = explode(':', $value, 3);
        if (count($parts) < 3) {
            return null;
        }
        return ['sid' => $parts[0], 'token' => $parts[1], 'from' => $parts[2]];
    }

    public function isConfigured(): bool
    {
        return $this->provider() !== 'none' && $this->credentials() !== null;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function send(string $to, string $message): array
    {
        if ($this->provider() === 'none') {
            return ['ok' => false, 'message' => 'SMS provider is not configured.'];
        }
        $creds = $this->credentials();
        if ($creds === null) {
            return ['ok' => false, 'message' => 'SMS credentials are missing or invalid. Use sid:token:from.'];
        }

        try {
            if ($this->provider() === 'twilio') {
                $response = Http::withBasicAuth($creds['sid'], $creds['token'])
                    ->asForm()
                    ->post("https://api.twilio.com/2010-04-01/Accounts/{$creds['sid']}/Messages.json", [
                        'From' => $creds['from'],
                        'To' => $to,
                        'Body' => $message,
                    ]);
                if ($response->successful()) {
                    return ['ok' => true, 'message' => 'Sent.'];
                }
                return ['ok' => false, 'message' => 'Provider returned ' . $response->status() . ': ' . $response->body()];
            }
            return ['ok' => false, 'message' => 'Unsupported SMS provider.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
