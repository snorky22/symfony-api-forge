<?php

namespace Snorky22\ApiForge\Core\Auth;

/**
 * Where an API key comes from when it is not in the environment: a service of the application, for instance one that
 * reads the key of the user who is logged in. There is one per API (api-forge:make:resource writes it next to the
 * resources: `App\API\Kagi\KagiApiKeyProvider`).
 *
 * They are asked by the env var processor {@see ApiKeyEnvVarProcessor}: a scoped client configured with
 * `auth_bearer: '%env(api_key:KAGI_API_KEY)%'` uses the environment variable KAGI_API_KEY when it is set, and otherwise
 * the key the providers return for the name "KAGI_API_KEY": each one answers null for the names that are not its own,
 * and the first key found is used.
 *
 * A provider is found by its tag: put `#[AutoconfigureTag(ApiKeyProviderInterface::TAG)]` on the class (the one the
 * maker writes has it). Symfony reads that attribute from the registered class itself, not from an interface in vendor/,
 * and it works without the bundle, which may be enabled in dev only. No alias, no registration beyond the class being
 * a service (the default of an application that loads its src/ directory).
 */
interface ApiKeyProviderInterface
{
    public const TAG = 'api_forge.api_key_provider';

    /**
     * @param string $name the name of the environment variable the configuration refers to, e.g. "KAGI_API_KEY"
     *
     * @return string|null the key, or null when there is none or the name is not this API's (the client then has no
     *                     key, as with an empty variable)
     */
    public function apiKey(string $name): ?string;
}
