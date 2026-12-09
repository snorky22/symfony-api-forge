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

    /**
     * @param ?string $only the only name it answers to (null: every name)
     */
    private function provider(?string $key, ?string $only = null): ApiKeyProviderInterface
    {
        return new class($key, $only, $this->asked) implements ApiKeyProviderInterface {
            /** @param list<string> $asked */
            public function __construct(private readonly ?string $key, private readonly ?string $only, private array &$asked)
            {
            }

            public function apiKey(string $name): ?string
            {
                $this->asked[] = $name;

                return null === $this->only || $name === $this->only ? $this->key : null;
            }
        };
    }

    private static function env(?string $value): \Closure
    {
        return static fn (string $name): mixed => null === $value ? throw new EnvNotFoundException(\sprintf('Environment variable not found: "%s".', $name)) : $value;
    }

    public function testTheEnvironmentWinsAndTheProviderIsNotAsked(): void
    {
        $processor = new ApiKeyEnvVarProcessor([$this->provider('from-service')]);

        self::assertSame('from-env', $processor->getEnv('api_key', 'KAGI_API_KEY', self::env('from-env')));
        self::assertSame([], $this->asked);
    }

    #[DataProvider('notSet')]
    public function testTheProviderIsAskedForTheNameOfTheVariableWhenTheEnvironmentHasNone(?string $value): void
    {
        $processor = new ApiKeyEnvVarProcessor([$this->provider('from-service')]);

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
        self::assertSame('', (new ApiKeyEnvVarProcessor([$this->provider(null)]))->getEnv('api_key', 'X', self::env(null)));
        self::assertSame('', (new ApiKeyEnvVarProcessor([$this->provider('')]))->getEnv('api_key', 'X', self::env('')));
        self::assertSame('', (new ApiKeyEnvVarProcessor())->getEnv('api_key', 'X', self::env('')), 'no provider service at all');
        self::assertSame('from-env', (new ApiKeyEnvVarProcessor())->getEnv('api_key', 'X', self::env('from-env')));
    }

    public function testTheProvidersOfEveryApiAreAskedInTurnAndTheFirstKeyWins(): void
    {
        $processor = new ApiKeyEnvVarProcessor([
            $this->provider('kagi-key', 'KAGI_API_KEY'),
            $this->provider('firecrawl-key', 'FIRECRAWL_API_KEY'),
            $this->provider('fallback', null),
        ]);

        self::assertSame('kagi-key', $processor->getEnv('api_key', 'KAGI_API_KEY', self::env('')));
        self::assertSame('firecrawl-key', $processor->getEnv('api_key', 'FIRECRAWL_API_KEY', self::env('')));
        self::assertSame('fallback', $processor->getEnv('api_key', 'OTHER_API_KEY', self::env('')));
    }

    public function testAProviderWithoutAKeyLeavesTheNextOneTheChance(): void
    {
        $processor = new ApiKeyEnvVarProcessor([$this->provider(null), $this->provider('  '), $this->provider('second')]);

        self::assertSame('second', $processor->getEnv('api_key', 'X', self::env('')));
    }

    public function testItProvidesTheApiKeyPrefixAsAString(): void
    {
        self::assertSame(['api_key' => 'string'], ApiKeyEnvVarProcessor::getProvidedTypes());
    }
}
