<?php

namespace Snorky22\ApiForge\Tests\Core\Dto;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Core\Dto\DtoException;
use Snorky22\ApiForge\Core\Dto\Json;

final class JsonTest extends TestCase
{
    public function testEncodeWritesCompactJsonWithReadableCharacters(): void
    {
        self::assertSame('{"name":"Café","url":"https://x.test/a","n":[1,2],"o":{"k":null}}', Json::encode(['name' => 'Café', 'url' => 'https://x.test/a', 'n' => [1, 2], 'o' => ['k' => null]]));
    }

    public function testAnObjectWithNoKeyIsAnObjectNotAList(): void
    {
        self::assertSame('{}', Json::encode([]));
    }

    public function testDecodeGivesTheKeysAsAnArray(): void
    {
        self::assertSame(['a' => 1, 'b' => ['c' => [1, 2]]], Json::decode('{"a":1,"b":{"c":[1,2]}}', 'Price'));
        self::assertSame([], Json::decode('{}', 'Price'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'not JSON' => ['{"a":', 'Price: invalid JSON: Syntax error'];
        yield 'empty text' => ['', 'Price: invalid JSON:'];
        yield 'a list' => ['[1,2]', 'Price: expected a JSON object, got a list'];
        yield 'a string' => ['"x"', 'Price: expected a JSON object, got string'];
        yield 'a number' => ['12', 'Price: expected a JSON object, got int'];
        yield 'null' => ['null', 'Price: expected a JSON object, got null'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refused')]
    public function testDecodeRefusesWhatIsNotAJsonObject(string $json, string $message): void
    {
        $this->expectException(DtoException::class);
        $this->expectExceptionMessage($message);

        Json::decode($json, 'Price');
    }
}
