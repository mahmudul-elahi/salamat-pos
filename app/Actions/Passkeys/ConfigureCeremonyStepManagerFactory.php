<?php

declare(strict_types=1);

namespace App\Actions\Passkeys;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction;
use Spatie\LaravelPasskeys\Support\Config;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

/**
 * The WebAuthn library accepts only https origins. Browsers also treat
 * http://localhost as secure, so allow it when the passkey domain is
 * localhost (local development with PASSKEY_RP_ID=localhost). The live site
 * uses https and is unaffected.
 */
class ConfigureCeremonyStepManagerFactory extends ConfigureCeremonyStepManagerFactoryAction
{
    #[\Override]
    public function execute(): CeremonyStepManagerFactory
    {
        $factory = parent::execute();

        if (Config::getRelyingPartyId() === 'localhost') {
            $factory->setSecuredRelyingPartyId(['localhost']);
        }

        return $factory;
    }
}
