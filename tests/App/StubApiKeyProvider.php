<?php

namespace Snorky22\ApiForge\Tests\App;

use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The key provider of the first API of ApiKeyKernel (KEYED_API_KEY): the key a test puts in ApiKeyKernel::$providerKeys.
 */
#[AutoconfigureTag(ApiKeyProviderInterface::TAG)]
final class StubApiKeyProvider implements ApiKeyProviderInterface
{
    public function apiKey(string $name): ?string
    {
        ApiKeyKernel::$asked[] = $name;

        // Only its own API's variable, like the providers the maker writes
        return 'KEYED_API_KEY' === $name ? (ApiKeyKernel::$providerKeys[$name] ?? null) : null;
    }
}
