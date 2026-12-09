<?php

namespace Snorky22\ApiForge\Tests\Command;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Command\CallCommand;
use Snorky22\ApiForge\Core\Auth\ApiKeyProviderInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * The check "the API key is not set" of api-forge:call, for the variables a key provider can replace.
 */
final class CallCommandKeyProviderTest extends TestCase
{
    private const CLASS_NAME = 'App\API\Kagi\Search';

    protected function setUp(): void
    {
        unset($_SERVER['KEYED_KEY'], $_ENV['KEYED_KEY'], $_SERVER['PLAIN_KEY'], $_ENV['PLAIN_KEY']);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['KEYED_KEY'], $_ENV['KEYED_KEY'], $_SERVER['PLAIN_KEY'], $_ENV['PLAIN_KEY']);
    }

    private function provider(?string $key): ApiKeyProviderInterface
    {
        return new class($key) implements ApiKeyProviderInterface {
            public function __construct(private readonly ?string $key)
            {
            }

            public function apiKey(string $name): ?string
            {
                return 'KEYED_KEY' === $name ? $this->key : null;
            }
        };
    }

    /**
     * @param array<string, string> $credentials
     *
     * @return list<string> the variables reported as empty
     */
    private function empty(array $credentials, ?ApiKeyProviderInterface ...$providers): array
    {
        $command = new CallCommand(new ServiceLocator([]), 'App\API', [], [self::CLASS_NAME => $credentials], array_values(array_filter($providers)));

        return (new \ReflectionMethod($command, 'emptyCredentials'))->invoke($command, self::CLASS_NAME);
    }

    public function testAKeyOfTheProviderIsAKey(): void
    {
        self::assertSame([], $this->empty(['api_key:KEYED_KEY' => ''], $this->provider('user-key')));
    }

    public function testTheProviderOfAnotherApiDoesNotCount(): void
    {
        // Each provider answers for its own variable only: the one asked here knows KEYED_KEY, not THIRD_KEY
        self::assertSame(['THIRD_KEY'], $this->empty(['api_key:THIRD_KEY' => ''], $this->provider('user-key')));
        self::assertSame([], $this->empty(['api_key:KEYED_KEY' => ''], $this->provider(null), $this->provider('user-key')), 'any of the providers');
    }

    public function testNoKeyAnywhereNamesTheVariableWithoutThePrefix(): void
    {
        self::assertSame(['KEYED_KEY'], $this->empty(['api_key:KEYED_KEY' => ''], $this->provider(null)));
        self::assertSame(['KEYED_KEY'], $this->empty(['api_key:KEYED_KEY' => ''], $this->provider('  ')));
        self::assertSame(['KEYED_KEY'], $this->empty(['api_key:KEYED_KEY' => ''], null), 'no provider service');
    }

    public function testTheEnvironmentIsEnoughWithoutAskingTheProvider(): void
    {
        $_SERVER['KEYED_KEY'] = 'env-key';

        self::assertSame([], $this->empty(['api_key:KEYED_KEY' => ''], $this->provider(null)));
    }

    public function testAPlainVariableIsNeverReplacedByTheProvider(): void
    {
        // The client reads PLAIN_KEY as it is: a provider would not be asked at the request, so the command must not count on it
        self::assertSame(['PLAIN_KEY'], $this->empty(['PLAIN_KEY' => ''], $this->provider('user-key')));
    }
}
