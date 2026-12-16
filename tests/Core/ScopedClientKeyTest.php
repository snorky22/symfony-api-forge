<?php

namespace Snorky22\ApiForge\Tests\Core;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Dev\Rest\ResourceMaker;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\ScopingHttpClient;
use Symfony\Component\Yaml\Yaml;

/**
 * A key given to a scoped client with withOptions() is NOT sent when the scope has its own auth_bearer. The clients of
 * `framework.http_client.scoped_clients` are ScopingHttpClient objects, which a plain MockHttpClient does not imitate:
 * these tests use the real class, and the configuration written by api-forge:make:resource.
 */
final class ScopedClientKeyTest extends TestCase
{
    /** @return list<string> the Authorization headers of the requests the mock received */
    private function authorizationSentThrough(callable $scope, ?string $keyOfTheCall): array
    {
        $sent = [];
        $mock = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent[] = $options['normalized_headers']['authorization'][0] ?? '(none)';

            return new MockResponse('{}');
        });
        $client = $scope($mock);
        if (null !== $keyOfTheCall) {
            $client = $client->withOptions(['auth_bearer' => $keyOfTheCall]);
        }
        $client->request('GET', 'prices')->getContent();

        return $sent;
    }

    public function testAScopeWithItsOwnKeyOverridesTheKeyOfTheCall(): void
    {
        $withKey = static fn (MockHttpClient $mock) => ScopingHttpClient::forBaseUri($mock, 'https://api.example.com/', ['auth_bearer' => 'key-of-the-application']);

        self::assertSame(['Authorization: Bearer key-of-the-application'], $this->authorizationSentThrough($withKey, 'key-of-the-user'), 'the trap: the key of the call is lost');
    }

    public function testAScopeWithoutAKeySendsTheKeyOfTheCall(): void
    {
        $withoutKey = static fn (MockHttpClient $mock) => ScopingHttpClient::forBaseUri($mock, 'https://api.example.com/');

        self::assertSame(['Authorization: Bearer key-of-the-user'], $this->authorizationSentThrough($withoutKey, 'key-of-the-user'));
    }

    public function testTheClientWrittenForAKeyPerCallSendsTheKeyOfTheCall(): void
    {
        $config = Yaml::parse((new ResourceMaker())->clientConfiguration('paddle.client', 'https://api.paddle.com/', null, true, true));
        $options = $config['framework']['http_client']['scoped_clients']['paddle.client'];
        unset($options['base_uri']);
        $scope = static fn (MockHttpClient $mock) => ScopingHttpClient::forBaseUri($mock, 'https://api.paddle.com/', $options);

        self::assertSame(['Authorization: Bearer key-of-the-user'], $this->authorizationSentThrough($scope, 'key-of-the-user'));
    }

    /** @return string the x-api-key header the mock received */
    private function keyHeaderSentThrough(callable $scope, ?string $keyOfTheCall): string
    {
        $sent = '(none)';
        $mock = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = $options['normalized_headers']['x-api-key'][0] ?? '(none)';

            return new MockResponse('{}');
        });
        $client = $scope($mock);
        if (null !== $keyOfTheCall) {
            $client = $client->withOptions(['headers' => ['x-api-key' => $keyOfTheCall]]);
        }
        $client->request('POST', 'search')->getContent();

        return $sent;
    }

    public function testAKeyHeaderOfTheScopeOverridesTheKeyOfTheCallToo(): void
    {
        foreach (['key-of-the-application' => 'x-api-key: key-of-the-application', '' => 'x-api-key: '] as $own => $sent) {
            $withKey = static fn (MockHttpClient $mock) => ScopingHttpClient::forBaseUri($mock, 'https://api.exa.ai/', ['headers' => ['x-api-key' => $own]]);

            self::assertSame($sent, $this->keyHeaderSentThrough($withKey, 'key-of-the-user'), 'the trap, for a header: the key of the call is lost');
        }
    }

    public function testTheClientWrittenForAKeyHeaderPerCallSendsTheKeyOfTheCall(): void
    {
        $config = Yaml::parse((new ResourceMaker())->clientConfiguration('exa.client', 'https://api.exa.ai/', null, false, true, 'x-api-key'));
        $options = $config['framework']['http_client']['scoped_clients']['exa.client'];
        unset($options['base_uri']);
        $scope = static fn (MockHttpClient $mock) => ScopingHttpClient::forBaseUri($mock, 'https://api.exa.ai/', $options);

        self::assertSame('x-api-key: key-of-the-user', $this->keyHeaderSentThrough($scope, 'key-of-the-user'));
    }
}
