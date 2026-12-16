<?php

namespace Snorky22\ApiForge\Core\Auth;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;

/**
 * The env var processor `api_key`: `%env(api_key:KAGI_API_KEY)%` is the environment variable KAGI_API_KEY when it is
 * set and not empty, and otherwise the first key that the {@see ApiKeyProviderInterface} services of the application
 * return for "KAGI_API_KEY" ("" when there is none, or no such service: the same as an empty variable).
 *
 * Register it in the application, not in the bundle, which may be enabled in the dev environment only while the
 * clients run in production too (autoconfiguration tags it as an env var processor; api-forge:make:resource writes
 * this registration, in config/packages/api_forge_key_processor.yaml, when none is there). The providers it asks are
 * the services tagged api_forge.api_key_provider (see ApiKeyProviderInterface):
 *
 *     Snorky22\ApiForge\Core\Auth\ApiKeyEnvVarProcessor: { autowire: true, autoconfigure: true }
 *
 * Symfony resolves an environment variable once per container, when the service using it is created: in a request
 * that is right (the key of the user of the request), but a long-running process (a Messenger worker, FrankenPHP in
 * worker mode) would keep the first key it resolved. There, and for a key per call, write the client WITHOUT a key
 * (`api-forge:make:resource --key-per-call`) and give the key with each call: `$client->withOptions(['auth_bearer' => $key])`.
 * With a key in the scoped client (this processor's `%env(api_key:NAME)%` too) that call would NOT send `$key`: a
 * scoped client applies its own auth_bearer at request time, over the one given later.
 */
final class ApiKeyEnvVarProcessor implements EnvVarProcessorInterface
{
    public const PREFIX = 'api_key';

    /**
     * @param iterable<ApiKeyProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(ApiKeyProviderInterface::TAG)]
        private readonly iterable $providers = [],
    ) {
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

        foreach ($this->providers as $provider) {
            $key = $provider->apiKey($name);
            if (null !== $key && '' !== trim($key)) {
                return $key;
            }
        }

        return '';
    }

    public static function getProvidedTypes(): array
    {
        return [self::PREFIX => 'string'];
    }
}
