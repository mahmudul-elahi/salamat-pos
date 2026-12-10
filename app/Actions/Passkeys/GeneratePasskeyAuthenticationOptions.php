<?php

declare(strict_types=1);

namespace App\Actions\Passkeys;

use Illuminate\Support\Str;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Support\Config;
use Spatie\LaravelPasskeys\Support\Serializer;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Same options as the package builds, without writing them to the session:
 * the POS API is token-based, so PasskeyLoginController keeps them in the cache.
 */
class GeneratePasskeyAuthenticationOptions extends GeneratePasskeyAuthenticationOptionsAction
{
    #[\Override]
    public function execute(): string
    {
        $options = new PublicKeyCredentialRequestOptions(
            challenge: Str::random(32),
            rpId: Config::getRelyingPartyId(),
            allowCredentials: [],
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        );

        return Serializer::make()->toJson($options);
    }
}
