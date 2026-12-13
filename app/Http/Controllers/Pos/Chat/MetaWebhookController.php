<?php

namespace App\Http\Controllers\Pos\Chat;

use App\Http\Controllers\Controller;
use App\Services\Chat\MetaWebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * A Meta App only ever has ONE registered webhook Callback URL - it is not
 * per-product. WhatsApp, Messenger, and Instagram events for this app all
 * arrive here (routes/api.php: "webhooks/meta"), distinguished only by the
 * top-level "object" field in the payload ("whatsapp_business_account" |
 * "page" | "instagram"). This is the single URL that should be registered
 * in the Meta App dashboard, under whichever product's "Configure Webhooks"
 * screen was used first - the other products' "Configure webhooks" step
 * will show as already-done because it's the same underlying app-level
 * setting.
 */
class MetaWebhookController extends Controller
{
    /**
     * Meta's webhook verification handshake, called once when the callback
     * URL is registered. The verify token is app-level (shared across
     * products), so any one of the per-service config values works.
     */
    public function verify(Request $request)
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        $validTokens = array_filter([
            config('services.whatsapp.webhook_verify_token'),
            config('services.messenger.webhook_verify_token'),
            config('services.instagram.webhook_verify_token'),
        ]);

        foreach ($validTokens as $validToken) {
            if ($mode === 'subscribe' && hash_equals((string) $validToken, (string) $token)) {
                return response($challenge, 200);
            }
        }

        return response('Forbidden', 403);
    }

    /**
     * Receives inbound events for every channel. Always acks quickly (Meta
     * retries aggressively on non-2xx / slow responses).
     */
    public function handle(Request $request, MetaWebhookProcessor $processor): JsonResponse
    {
        if (! $this->hasValidSignature($request)) {
            Log::warning('Meta webhook: invalid signature');

            return response()->json(['error' => 'Invalid signature'], 403);
        }

        $processor->process($request->input());

        return response()->json(['status' => 'received']);
    }

    private function hasValidSignature(Request $request): bool
    {
        $signatureHeader = $request->header('X-Hub-Signature-256');

        if (! $signatureHeader) {
            return false;
        }

        // WhatsApp/Messenger and Instagram aren't guaranteed to be the same
        // Meta App (they aren't in this project's setup), so each one signs
        // with its own App Secret. Try every configured secret rather than
        // assuming one is shared, same as verify() does for the token.
        $candidateSecrets = array_unique(array_filter([
            config('services.whatsapp.app_secret'),
            config('services.messenger.app_secret'),
            config('services.instagram.app_secret'),
        ]));

        foreach ($candidateSecrets as $appSecret) {
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

            if (hash_equals($expected, (string) $signatureHeader)) {
                return true;
            }
        }

        return false;
    }
}
