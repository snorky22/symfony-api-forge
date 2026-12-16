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
}
