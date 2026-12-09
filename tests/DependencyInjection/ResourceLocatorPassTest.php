<?php

namespace Snorky22\ApiForge\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Command\CallCommand;
use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;
use Snorky22\ApiForge\DependencyInjection\ResourceLocatorPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;

final class ResourceLocatorPassTest extends TestCase
{
    public function testResourcesWithAMissingServiceAreLeftOut(): void
    {
        $container = new ContainerBuilder();
        $container->register('kagi.client', MockHttpClient::class);
        $container->register('App\API\Kagi\Search')->addArgument(new Reference('kagi.client'))->addTag('api_forge.resource');
        $container->register('App\API\Paddle\Prices')->addArgument(new Reference('paddle.client'))->addTag('api_forge.resource');
        $container->register(CallCommand::class, CallCommand::class)->setArguments([null, 'App\API', [], []]);

        (new ResourceLocatorPass())->process($container);

        $arguments = $container->getDefinition(CallCommand::class)->getArguments();
        self::assertSame(['App\API\Paddle\Prices' => 'paddle.client'], $arguments[2]);
        $locator = $container->getDefinition((string) $arguments[0]);
        self::assertSame(['App\API\Kagi\Search'], array_keys($locator->getArgument(0)));
    }

    public function testGivesTheEnvironmentVariablesTheClientAuthenticatesWith(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('env(PADDLE_API_KEY)', '');
        $container->setParameter('env(KAGI_API_KEY)', 'default-key');
        $container->setParameter('env(PADDLE_BASE_URI)', 'https://api.paddle.com/');
        // A scoped client is wrapped: the resource refers to the wrapper, which refers to the scoping client
        $container->register('paddle.client.scoping', MockHttpClient::class)->setArguments([null, 'x', [
            'auth_bearer' => $container->resolveEnvPlaceholders('%env(PADDLE_API_KEY)%'),
            'base_uri' => $container->resolveEnvPlaceholders('%env(PADDLE_BASE_URI)%'),
            'headers' => ['Accept' => 'application/json', 'X-Api-Key' => $container->resolveEnvPlaceholders('%env(string:KAGI_API_KEY)%')],
        ]]);
        $container->register('paddle.client', MockHttpClient::class)->addArgument(new Reference('paddle.client.scoping'));
        $container->register('App\API\Paddle\Prices')->addArgument(new Reference('paddle.client'))->addTag('api_forge.resource');
        $container->register('plain.client', MockHttpClient::class);
        $container->register('App\API\Plain\Things')->addArgument(new Reference('plain.client'))->addTag('api_forge.resource');
        $container->register(CallCommand::class, CallCommand::class)->setArguments([null, 'App\API', [], []]);

        (new ResourceLocatorPass())->process($container);

        // The base URI is not a credential; a resource without authentication has none
        self::assertSame(['App\API\Paddle\Prices' => ['PADDLE_API_KEY' => '', 'KAGI_API_KEY' => 'default-key']], $container->getDefinition(CallCommand::class)->getArgument(3));
    }

    public function testGivesTheVariablesTheKeyProviderCanReplaceAndTheProvider(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('env(KAGI_API_KEY)', '');
        $container->setParameter('env(OTHER_KEY)', '');
        $container->register('kagi.client', MockHttpClient::class)->setArguments([null, 'x', [
            'auth_bearer' => $container->resolveEnvPlaceholders('%env(api_key:KAGI_API_KEY)%'),
            'headers' => ['X-Api-Key' => $container->resolveEnvPlaceholders('%env(OTHER_KEY)%')],
        ]]);
        $container->register('App\API\Kagi\Search')->addArgument(new Reference('kagi.client'))->addTag('api_forge.resource');
        $container->register('App\Security\UserApiKeys', StubKeys::class);
        $container->setAlias(ApiKeyProviderInterface::class, 'App\Security\UserApiKeys');
        $container->register(CallCommand::class, CallCommand::class)->setArguments([null, 'App\API', [], []]);

        (new ResourceLocatorPass())->process($container);

        $arguments = $container->getDefinition(CallCommand::class)->getArguments();
        // The one the provider can replace is marked; the other is checked in the environment only
        self::assertSame(['App\API\Kagi\Search' => ['api_key:KAGI_API_KEY' => '', 'OTHER_KEY' => '']], $arguments[3]);
        self::assertInstanceOf(Reference::class, $arguments[4]);
        self::assertSame(ApiKeyProviderInterface::class, (string) $arguments[4]);
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $arguments[4]->getInvalidBehavior(), 'an application without a provider still compiles');
    }
}

/** @internal a key provider to register */
final class StubKeys implements ApiKeyProviderInterface
{
    public function apiKey(string $name): ?string
    {
        return null;
    }
}
