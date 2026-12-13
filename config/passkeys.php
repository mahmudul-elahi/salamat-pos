<?php

declare(strict_types=1);

use App\Actions\Passkeys\ConfigureCeremonyStepManagerFactory;
use App\Actions\Passkeys\GeneratePasskeyAuthenticationOptions;
use App\Models\User;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;

return [
    /*
     * Not used: the POS logs in through its own API (PasskeyLoginController),
     * which returns a Sanctum token instead of redirecting.
     */
    'redirect_to_after_login' => '/dashboard',

    'actions' => [
        'generate_passkey_register_options' => GeneratePasskeyRegisterOptionsAction::class,
        'store_passkey' => StorePasskeyAction::class,
        // The package's own version writes the challenge to the session, which
        // the token-based API doesn't have; ours only builds the options.
        'generate_passkey_authentication_options' => GeneratePasskeyAuthenticationOptions::class,
        'find_passkey' => FindPasskeyToAuthenticateAction::class,
        // Allows http://localhost for local testing; see the class.
        'configure_ceremony_step_manager_factory' => ConfigureCeremonyStepManagerFactory::class,
    ],

    /*
     * A passkey only works on the domain it was created on (the relying party
     * id) and its subdomains. Set PASSKEY_RP_ID=localhost to try passkeys on a
     * local copy whose APP_URL still points at the live site.
     */
    'relying_party' => [
        'name' => env('PASSKEY_RP_NAME', config('app.name')),
        'id' => env('PASSKEY_RP_ID', parse_url((string) config('app.url'), PHP_URL_HOST)),
        'icon' => null,
    ],

    'models' => [
        'passkey' => Passkey::class,
        'authenticatable' => env('AUTH_MODEL', User::class),
    ],
];
