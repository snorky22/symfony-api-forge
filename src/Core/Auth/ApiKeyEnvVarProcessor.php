<?php

namespace Snorky22\ApiForge\Core\Auth;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;

/**
 * The env var processor `api_key`: `%env(api_key:KAGI_API_KEY)%` is the environment variable KAGI_API_KEY when it is
 * set and not empty, and otherwise what the {@see ApiKeyProviderInterface} service of the application returns for
 * "KAGI_API_KEY" ("" when there is none, or no such service: the same as an empty variable).
 *
 * Register it in the application, not in the bundle, which may be enabled in the dev environment only while the
 * clients run in production too (autoconfiguration tags it as an env var processor):
 *
 *     Snorky22\ApiForge\Core\Auth\ApiKeyEnvVarProcessor: ~
 *     Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface: '@App\Security\UserApiKeys'
 *
 * Symfony resolves an environment variable once per container, when the service using it is created: in a request
 * that is right (the key of the user of the request), but a long-running process (a Messenger worker, FrankenPHP in
 * worker mode) would keep the first key it resolved. There, give the key with each call:
 * `$client->withOptions(['auth_bearer' => $key])`.
 */
final class ApiKeyEnvVarProcessor implements EnvVarProcessorInterface
{
    public const PREFIX = 'api_key';

    public function __construct(private readonly ?ApiKeyProviderInterface $provider = null)
    {
    }

    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        try {
            $value = $getEnv($name);
        } catch (EnvNotFoundException) {
            $value = null;
        }
        if (\is_scalar($value) && '' !== trim((string) $value)) {
            return (string) $value;
        }

        return $this->provider?->apiKey($name) ?? '';
    }

    public static function getProvidedTypes(): array
    {
        return [self::PREFIX => 'string'];
    }
}
