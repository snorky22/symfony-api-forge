<?php

namespace Snorky22\ApiForge\Tests\App;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Records the Authorization header of the requests of ApiKeyKernel (framework.http_client.mock_response_factory).
 */
final class RequestRecorder
{
    /** @var list<?string> */
    public array $authorizations = [];

    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->authorizations[] = $options['normalized_headers']['authorization'][0] ?? null;

        return new JsonMockResponse(['data' => []]);
    }
}
