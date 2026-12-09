<?php

namespace Snorky22\ApiForge\Tests\Core\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Core\Auth\ApiKeyEnvVarProcessor;
use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;

final class ApiKeyEnvVarProcessorTest extends TestCase
{
    /** @var list<string> */
    private array $asked = [];

    private function provider(?string $key): ApiKeyProviderInterface
    {
        return new class($key, $this->asked) implements ApiKeyProviderInterface {
            /** @param list<string> $asked */
            public function __construct(private readonly ?string $key, private array &$asked)
            {
            }

            public function apiKey(string $name): ?string
            {
                $this->asked[] = $name;

                return $this->key;
            }
        };
    }

    private static function env(?string $value): \Closure
    {
        return static fn (string $name): mixed => null === $value ? throw new EnvNotFoundException(\sprintf('Environment variable not found: "%s".', $name)) : $value;
    }

    public function testTheEnvironmentWinsAndTheProviderIsNotAsked(): void
    {
        $processor = new ApiKeyEnvVarProcessor($this->provider('from-service'));

        self::assertSame('from-env', $processor->getEnv('api_key', 'KAGI_API_KEY', self::env('from-env')));
        self::assertSame([], $this->asked);
    }

    #[DataProvider('notSet')]
    public function testTheProviderIsAskedForTheNameOfTheVariableWhenTheEnvironmentHasNone(?string $value): void
    {
        $processor = new ApiKeyEnvVarProcessor($this->provider('from-service'));

        self::assertSame('from-service', $processor->getEnv('api_key', 'KAGI_API_KEY', self::env($value)));
        self::assertSame(['KAGI_API_KEY'], $this->asked);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function notSet(): iterable
    {
        yield 'variable not defined, no default' => [null];
        yield 'empty (the default of the client configuration)' => [''];
        yield 'blank' => ['  '];
    }

    public function testNoKeyAnywhereIsAnEmptyKeyAndNeverAnException(): void
    {
        self::assertSame('', (new ApiKeyEnvVarProcessor($this->provider(null)))->getEnv('api_key', 'X', self::env(null)));
        self::assertSame('', (new ApiKeyEnvVarProcessor($this->provider('')))->getEnv('api_key', 'X', self::env('')));
        self::assertSame('', (new ApiKeyEnvVarProcessor())->getEnv('api_key', 'X', self::env('')), 'no provider service at all');
        self::assertSame('from-env', (new ApiKeyEnvVarProcessor())->getEnv('api_key', 'X', self::env('from-env')));
    }

    public function testItProvidesTheApiKeyPrefixAsAString(): void
    {
        self::assertSame(['api_key' => 'string'], ApiKeyEnvVarProcessor::getProvidedTypes());
    }
}
