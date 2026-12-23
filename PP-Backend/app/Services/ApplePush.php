<?php

namespace App\Services;

use App\Models\PushDevice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Apple's push server (https://developer.apple.com/documentation/usernotifications).
 * Requests are signed with a key from the shop's Apple Developer account, kept
 * in storage/app/private under the name Apple gives it: AuthKey_<key id>.p8.
 */
class ApplePush
{
    private const SERVERS = [
        'sandbox'    => 'https://api.sandbox.push.apple.com',
        'production' => 'https://api.push.apple.com',
    ];

    // Apple's ways of saying that this phone can't be reached with this token any more
    private const GONE = ['BadDeviceToken', 'DeviceTokenNotForTopic', 'ExpiredToken', 'Unregistered'];

    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? config('services.apns');
    }

    public function isConfigured(): bool
    {
        return filled($this->config['key_id'] ?? null) && filled($this->config['team_id'] ?? null);
    }

    /**
     * Pushes that share an id replace each other on the phone, so trying again
     * after a timeout never shows the same news twice. Throws when it's worth
     * trying again later.
     */
    public function send(PushDevice $device, array $payload, string $id, int $expiresAt): void
    {
        $response = Http::withToken($this->providerToken(), 'bearer')
            ->withHeaders([
                'apns-topic'       => $this->config['bundle_id'],
                'apns-push-type'   => 'alert',
                'apns-priority'    => '10',
                'apns-expiration'  => (string) $expiresAt,
                'apns-collapse-id' => $id,
            ])
            ->withOptions(['version' => 2.0])   // Apple only answers over HTTP/2
            ->connectTimeout(5)
            ->timeout(10)
            ->retry(3, 1000, fn ($error) => $error instanceof ConnectionException, throw: false)
            ->post(self::SERVERS[$device->environment].'/3/device/'.$device->token, $payload);

        if ($response->successful()) {
            return;
        }

        $reason = (string) $response->json('reason');

        if ($response->status() === 410 || in_array($reason, self::GONE, true)) {
            Log::info("Apple can't reach one of the phones any more ({$reason}), so it was removed.");
            $device->delete();

            return;
        }

        if ($response->serverError() || $response->status() === 429) {
            $response->throw();
        }

        if ($response->status() === 403) {
            Cache::forget($this->cacheKey());
            $reason .= '; check APNS_KEY_ID, APNS_TEAM_ID and the key file';
        }

        Log::error("Apple refused a push notification: {$reason} (HTTP {$response->status()}).");
    }

    /** The signed token (a JWT) Apple knows this server by. It has to be reused for at least 20 and at most 60 minutes. */
    private function providerToken(): string
    {
        return Cache::remember($this->cacheKey(), now()->addMinutes(45), function () {
            $unsigned = $this->encode(json_encode(['alg' => 'ES256', 'kid' => $this->config['key_id']]))
                .'.'.$this->encode(json_encode(['iss' => $this->config['team_id'], 'iat' => now()->timestamp]));

            $file = "AuthKey_{$this->config['key_id']}.p8";
            $key  = openssl_pkey_get_private((string) Storage::disk('local')->get($file));

            if (! $key || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException("Push notifications need Apple's key in storage/app/private/{$file}.");
            }

            return $unsigned.'.'.$this->encode($this->joinedSignature($signature));
        });
    }

    /** OpenSSL packs the signature's two numbers in DER; a JWT wants them side by side, 32 bytes each. */
    private function joinedSignature(string $der): string
    {
        $length = ord($der[3]);
        $fixed  = fn (string $number) => str_pad(ltrim($number, "\0"), 32, "\0", STR_PAD_LEFT);

        return $fixed(substr($der, 4, $length)).$fixed(substr($der, 6 + $length));
    }

    private function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function cacheKey(): string
    {
        return "apns-token-{$this->config['team_id']}-{$this->config['key_id']}";
    }
}
