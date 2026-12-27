<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Pos\Feed\FcmClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmClientTest extends TestCase
{
    private string $credentialsPath;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        // Its own configuration, so the test does not depend on the one of the machine.
        $config = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $privateKey, null, $options);
        unlink($config);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->credentialsPath, json_encode([
            'project_id' => 'salamat', 'client_email' => 'push@salamat.test', 'private_key' => $privateKey,
        ]));

        config(['feed.fcm_credentials' => $this->credentialsPath]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        unlink($this->credentialsPath);

        parent::tearDown();
    }

    public function test_it_signs_in_once_and_sends_the_notification(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access']),
            'fcm.googleapis.com/*' => Http::response(['name' => 'sent']),
        ]);
        $fcm = resolve(FcmClient::class);

        $this->assertTrue($fcm->send('phone-1', 'Sale PS-1', '৳ 100.00', ['group' => 'notification']));
        $this->assertTrue($fcm->send('phone-2', 'Sale PS-1', '৳ 100.00'));

        Http::assertSentCount(3);
        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), 'oauth2')) {
                return false;
            }
            [$header, $claims, $signature] = explode('.', $request['assertion']);

            return openssl_verify("{$header}.{$claims}", base64_decode(strtr($signature, '-_', '+/')), $this->publicKey, OPENSSL_ALGO_SHA256) === 1;
        });
        Http::assertSent(fn (Request $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/salamat/messages:send'
            && $request->hasHeader('Authorization', 'Bearer access')
            && $request['message']['token'] === 'phone-1');
    }

    public function test_it_reports_a_phone_that_no_longer_has_the_app(): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'access']),
            'fcm.googleapis.com/*' => Http::response([], 404),
        ]);

        $this->assertFalse(resolve(FcmClient::class)->send('gone', 'Sale', ''));
    }

    public function test_push_is_off_without_a_service_account(): void
    {
        config(['feed.fcm_credentials' => null]);

        $this->assertFalse(resolve(FcmClient::class)->isConfigured());
    }
}
