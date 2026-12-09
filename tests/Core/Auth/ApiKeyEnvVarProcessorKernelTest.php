<?php

namespace Snorky22\ApiForge\Tests\Core\Auth;

use Snorky22\ApiForge\Tests\App\ApiKeyKernel;
use Snorky22\ApiForge\Tests\App\RequestRecorder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The processor through the real container: the placeholder in a scoped client's configuration, the processor
 * registered by the application (no bundle), the provider service.
 */
final class ApiKeyEnvVarProcessorKernelTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return ApiKeyKernel::class;
    }

    protected function setUp(): void
    {
        ApiKeyKernel::$providerKeys = [];
        ApiKeyKernel::$asked = [];
        unset($_SERVER['KEYED_API_KEY'], $_ENV['KEYED_API_KEY'], $_SERVER['OTHER_API_KEY'], $_ENV['OTHER_API_KEY']);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['KEYED_API_KEY'], $_ENV['KEYED_API_KEY'], $_SERVER['OTHER_API_KEY'], $_ENV['OTHER_API_KEY']);
        parent::tearDown();
    }

    /**
     * @return list<?string> the Authorization headers sent with one request
     */
    private function send(): array
    {
        self::bootKernel();
        $client = self::getContainer()->get('test.keyed_client');
        self::assertInstanceOf(HttpClientInterface::class, $client);
        $client->request('GET', 'things')->getContent();
        $recorder = self::getContainer()->get(RequestRecorder::class);
        self::assertInstanceOf(RequestRecorder::class, $recorder);

        return $recorder->authorizations;
    }

    public function testTheKeyOfTheProviderIsSentWhenTheEnvironmentHasNone(): void
    {
        ApiKeyKernel::$providerKeys['KEYED_API_KEY'] = 'user-key';

        self::assertSame(['Authorization: Bearer user-key'], $this->send());
        self::assertSame(['KEYED_API_KEY'], ApiKeyKernel::$asked);
    }

    public function testEachApiGetsTheKeyOfItsOwnProviderWithoutAnyAlias(): void
    {
        ApiKeyKernel::$providerKeys = ['KEYED_API_KEY' => 'keyed-key', 'OTHER_API_KEY' => 'other-key'];
        self::bootKernel();
        $recorder = self::getContainer()->get(RequestRecorder::class);
        self::assertInstanceOf(RequestRecorder::class, $recorder);

        self::getContainer()->get('test.keyed_client')->request('GET', 'things')->getContent();
        self::getContainer()->get('test.other_client')->request('GET', 'things')->getContent();

        self::assertSame(['Authorization: Bearer keyed-key', 'Authorization: Bearer other-key'], $recorder->authorizations);
    }

    public function testTheEnvironmentVariableWinsOverTheProvider(): void
    {
        $_SERVER['KEYED_API_KEY'] = 'env-key';
        ApiKeyKernel::$providerKeys['KEYED_API_KEY'] = 'user-key';

        self::assertSame(['Authorization: Bearer env-key'], $this->send());
        self::assertSame([], ApiKeyKernel::$asked);
    }

    public function testTheProviderIsAskedWhenTheEnvironmentIsEmpty(): void
    {
        $_SERVER['KEYED_API_KEY'] = '';
        ApiKeyKernel::$providerKeys['KEYED_API_KEY'] = 'user-key';

        self::assertSame(['Authorization: Bearer user-key'], $this->send());
    }

    public function testTheKeyIsResolvedOncePerContainerAndAFreshContainerAsksAgain(): void
    {
        ApiKeyKernel::$providerKeys['KEYED_API_KEY'] = 'first-user';
        self::assertSame(['Authorization: Bearer first-user'], $this->send());

        // A second request of the same container: the same key (the documented limit of a long-running process)
        ApiKeyKernel::$providerKeys['KEYED_API_KEY'] = 'second-user';
        $client = self::getContainer()->get('test.keyed_client');
        $client->request('GET', 'things')->getContent();
        $recorder = self::getContainer()->get(RequestRecorder::class);
        self::assertSame(['Authorization: Bearer first-user', 'Authorization: Bearer first-user'], $recorder->authorizations);

        // A new request of the application is a new container
        self::assertSame(['Authorization: Bearer second-user'], $this->send());
    }
}
