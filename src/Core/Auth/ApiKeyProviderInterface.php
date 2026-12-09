<?php

namespace Snorky22\ApiForge\Core\Auth;

/**
 * Where an API key comes from when it is not in the environment: a service of the application, for instance one that
 * reads the key of the user who is logged in.
 *
 * It is asked by the env var processor {@see ApiKeyEnvVarProcessor}: a scoped client configured with
 * `auth_bearer: '%env(api_key:KAGI_API_KEY)%'` uses the environment variable KAGI_API_KEY when it is set, and otherwise
 * the key this service returns for the name "KAGI_API_KEY".
 */
interface ApiKeyProviderInterface
{
    /**
     * @param string $name the name of the environment variable the configuration refers to, e.g. "KAGI_API_KEY"
     *
     * @return string|null the key, or null when there is none (the client then has no key, as with an empty variable)
     */
    public function apiKey(string $name): ?string;
}
