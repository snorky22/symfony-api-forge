<?php

namespace Snorky22\ApiForge\Tests\App;

use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;

/**
 * The key provider of ApiKeyKernel: the keys a test puts in ApiKeyKernel::$providerKeys.
 */
final class StubApiKeyProvider implements ApiKeyProviderInterface
{
    public function apiKey(string $name): ?string
    {
        ApiKeyKernel::$asked[] = $name;

        return ApiKeyKernel::$providerKeys[$name] ?? null;
    }
}
