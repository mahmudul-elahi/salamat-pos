<?php

declare(strict_types=1);

namespace App\Services\Pos\Feed;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends push notifications through Firebase Cloud Messaging (HTTP v1).
 */
class FcmClient
{
    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function isConfigured(): bool
    {
        $path = config('feed.fcm_credentials');

        return is_string($path) && $path !== '' && is_readable($path);
    }

    /**
     * @param  array<string, string>  $data
     * @return bool False when the phone no longer has the app
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): bool
    {
        $response = $this->request()->post(
            "https://fcm.googleapis.com/v1/projects/{$this->credentials()['project_id']}/messages:send",
            ['message' => [
                'token' => $deviceToken,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => $data,
                'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'salamat-alerts']],
            ]]
        );

        if ($response->notFound()) {
            return false;
        }

        $response->throw();

        return true;
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(10);
    }

    private function accessToken(): string
    {
        return Cache::remember('feed_fcm_access_token', now()->addMinutes(50), function (): string {
            return Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->signedAssertion(),
            ])->throw()->json('access_token');
        });
    }

    private function signedAssertion(): string
    {
        $credentials = $this->credentials();

        $segments = array_map(
            fn (array $part) => $this->base64Url(json_encode($part, JSON_THROW_ON_ERROR)),
            [
                ['alg' => 'RS256', 'typ' => 'JWT'],
                [
                    'iss' => $credentials['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => self::TOKEN_URL,
                    'iat' => now()->timestamp,
                    'exp' => now()->addHour()->timestamp,
                ],
            ]
        );

        $unsigned = implode('.', $segments);

        if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The Firebase private key could not sign the request.');
        }

        return $unsigned.'.'.$this->base64Url($signature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string}
     */
    private function credentials(): array
    {
        return json_decode((string) file_get_contents(config('feed.fcm_credentials')), true, flags: JSON_THROW_ON_ERROR);
    }
}
