<?php

namespace Snorky22\ApiForge\Tests\App;

use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The key provider of a second API in ApiKeyKernel: it answers for OTHER_API_KEY only, like the ones the maker writes.
 */
#[AutoconfigureTag(ApiKeyProviderInterface::TAG)]
final class OtherApiKeyProvider implements ApiKeyProviderInterface
{
    public function apiKey(string $name): ?string
    {
        return 'OTHER_API_KEY' === $name ? (ApiKeyKernel::$providerKeys[$name] ?? null) : null;
    }
}
