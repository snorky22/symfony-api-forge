<?php

namespace Snorky22\ApiForge\Tests\Dev\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Dev\Api\Naming;

final class NamingTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function singulars(): iterable
    {
        yield 'plain s' => ['overrides', 'override'];
        yield 'prices' => ['prices', 'price'];
        yield 'ies' => ['currencies', 'currency'];
        yield 'sses' => ['addresses', 'address'];
        yield 'xes' => ['taxes', 'tax'];
        yield 'ches' => ['branches', 'branch'];
        yield 'status stays' => ['status', 'status'];
        yield 'address stays' => ['address', 'address'];
        yield 'analysis stays' => ['analysis', 'analysis'];
        yield 'already singular' => ['item', 'item'];
        yield 'upper case' => ['ITEMS', 'ITEM'];
    }

    #[DataProvider('singulars')]
    public function testSingular(string $word, string $expected): void
    {
        self::assertSame($expected, Naming::singular($word));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function itemClassNames(): iterable
    {
        yield 'snake case' => ['unit_price_overrides', 'UnitPriceOverride'];
        yield 'camel case' => ['unitPriceOverrides', 'UnitPriceOverride'];
        yield 'dashes' => ['order-items', 'OrderItem'];
        yield 'one word' => ['prices', 'Price'];
        yield 'singular key' => ['status', 'Status'];
    }

    #[DataProvider('itemClassNames')]
    public function testItemClassName(string $key, string $expected): void
    {
        self::assertSame($expected, Naming::itemClassName($key));
    }
}
