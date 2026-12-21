<?php

namespace Snorky22\ApiForge\Tests\Dev;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Dev\Api\Docs\DocsEntry;
use Snorky22\ApiForge\Dev\ArrayShapeGenerator;
use Snorky22\ApiForge\Dev\LenientJsonDecoder;

final class ArrayShapeGeneratorTest extends TestCase
{
    private function generate(string $json): string
    {
        return (new ArrayShapeGenerator())->generate(json_decode($json, false, 512, \JSON_THROW_ON_ERROR));
    }

    public function testScalarsAndNestedShape(): void
    {
        $expected = <<<'SHAPE'
            array{
                id: int,
                price: float,
                name: string,
                paid: bool,
                deleted_at: mixed,
                urls: array{
                    receipt: string,
                },
            }
            SHAPE;

        self::assertSame($expected, $this->generate('{"id": 1, "price": 9.99, "name": "x", "paid": true, "deleted_at": null, "urls": {"receipt": "u"}}'));
    }

    public function testListElementsAreMerged(): void
    {
        $expected = <<<'SHAPE'
            list<array{
                a: int|string,
                b: ?string,
                c?: int,
            }>
            SHAPE;

        self::assertSame($expected, $this->generate('[{"a": 1, "b": null, "c": 1}, {"a": "x", "b": "y"}]'));
    }

    public function testEmptyContainers(): void
    {
        self::assertSame("array{\n    o: array<string, mixed>,\n    l: list<mixed>,\n}", $this->generate('{"o": {}, "l": []}'));
    }

    public function testNullableShape(): void
    {
        self::assertSame("list<array{\n    a: int,\n}|null>", $this->generate('[{"a": 1}, null]'));
    }

    public function testKeysThatAreNotIdentifiersAreQuoted(): void
    {
        $expected = <<<'SHAPE'
            array{
                'order-items': int,
                42: int,
                'it\'s': int,
            }
            SHAPE;

        self::assertSame($expected, $this->generate(<<<'JSON'
            {"order-items": 1, "42": 2, "it's": 3}
            JSON));
    }

    public function testDocBlock(): void
    {
        $expected = <<<'DOC'
            /**
             * @phpstan-type Item array{
             *     id: int,
             * }
             */
            DOC;

        self::assertSame($expected, (new ArrayShapeGenerator())->docBlock(json_decode('{"id": 1}'), 'phpstan-type Item'));
    }

    public function testDocumentationDecidesOptionalNullEnumAndUnknownTypes(): void
    {
        $decoder = new LenientJsonDecoder();
        $entry = static fn (string $name, string $type, bool $nullable = false, bool $required = true, ?array $values = null) => new DocsEntry($name, $type, $nullable, $required, null, $values, \count($values ?? []), [], 1);
        $docs = [
            'data' => $entry('data', 'array'),
            'data[].kind' => $entry('kind', 'string', values: ['a', "it's"]),
            'data[].name' => $entry('name', 'string', nullable: true),
            'data[].note' => $entry('note', 'string', required: false),
            'data[].custom_data' => $entry('custom_data', 'object', nullable: true),
            'data[].rate' => $entry('rate', 'number', nullable: true),
            'data[].tags' => $entry('tags', 'array'),
            'data[].count' => $entry('count', 'integer'),
        ];
        $json = '{"data": [{"kind": "a", "name": "x", "note": "n", "custom_data": null, "rate": null, "tags": [], "count": 1}, {"kind": "a", "name": "y", "note": "m", "custom_data": [], "rate": null, "tags": [], "count": 2}]}';

        $shape = (new ArrayShapeGenerator())->generate($decoder->decode($json, false), false, $docs);

        self::assertSame(<<<'SHAPE'
            array{
                data: list<array{
                    kind: 'a'|'it\'s',
                    name: ?string,
                    note?: string,
                    custom_data: array<string, mixed>|null,
                    rate: int|float|null,
                    tags: list<mixed>,
                    count: int,
                }>,
            }
            SHAPE, $shape);
    }

    public function testDocumentationMakesAKeyRequiredEvenWhenAnExampleLacksIt(): void
    {
        $docs = ['data[].a' => new DocsEntry('a', 'string', false, true, null, null, 0, [], 1)];
        $shape = (new ArrayShapeGenerator())->generate((new LenientJsonDecoder())->decode('{"data": [{"a": "x"}, {"b": 1}]}', false), false, $docs);

        self::assertStringContainsString("a: string,\n", $shape);
        self::assertStringContainsString("b?: int,\n", $shape);
    }

    public function testTwoRequiredKeysEachMissingFromSomeItemsAreAlternatives(): void
    {
        // The Paddle items: a catalog price id, or a non-catalog price, each "required" in its own form
        $docs = [
            'items[].price_id' => new DocsEntry('price_id', 'string', false, true, null, null, 0, [], 1),
            'items[].price' => new DocsEntry('price', 'object', false, true, null, null, 0, [], 2),
            'items[].quantity' => new DocsEntry('quantity', 'integer', false, true, null, null, 0, [], 3),
        ];
        $shape = (new ArrayShapeGenerator())->generate((new LenientJsonDecoder())->decode('{"items": [{"quantity": 1, "price_id": "pri_1"}, {"quantity": 1, "price": {"name": "Pro"}}]}', false), false, $docs);

        self::assertStringContainsString("price_id?: string,\n", $shape);
        self::assertStringContainsString("price?: array{\n", $shape);
        self::assertStringContainsString("quantity: int,\n", $shape);
    }

    public function testTheItemTypeOfAnArrayTypesAnEmptyList(): void
    {
        $docs = [
            'ids' => new DocsEntry('ids', 'array', false, true, null, null, 0, [], 1, 'string'),
            'tags' => new DocsEntry('tags', 'array', false, true, null, null, 0, [], 1),
            'rows' => new DocsEntry('rows', 'array', false, true, null, null, 0, [], 1, 'object'),
        ];

        $shape = (new ArrayShapeGenerator())->generate((new LenientJsonDecoder())->decode('{"ids": [], "tags": [], "rows": []}', false), false, $docs);

        self::assertStringContainsString('ids: list<string>,', $shape);
        self::assertStringContainsString('tags: list<mixed>,', $shape);
        self::assertStringContainsString('rows: list<array<string, mixed>>,', $shape);
    }

    private function reuse(string $json, array $names = [], string $tag = 'phpstan-type Price'): string
    {
        return (new ArrayShapeGenerator())->docBlock(json_decode($json, false, 512, \JSON_THROW_ON_ERROR), $tag, true, $names);
    }

    public function testARepeatedStructureIsWrittenOnceAndNamedAfterItsKey(): void
    {
        $json = '{"unit_price": {"amount": "1", "currency_code": "USD"}, "overrides": [{"unit_price": {"amount": "2", "currency_code": "EUR"}}, {"unit_price": {"amount": "3", "currency_code": "GBP"}}]}';

        $expected = <<<'DOC'
            /**
             * @phpstan-type UnitPrice array{
             *     amount: string,
             *     currency_code: string,
             * }
             * @phpstan-type Price array{
             *     unit_price: UnitPrice,
             *     overrides: list<array{
             *         unit_price: UnitPrice,
             *     }>,
             * }
             */
            DOC;

        self::assertSame($expected, $this->reuse($json));
    }

    public function testTheNamesAreChosenByKey(): void
    {
        $json = '{"a": {"x": 1, "y": 2}, "b": {"x": 1, "y": 2}}';

        self::assertStringContainsString('@phpstan-type Money array{', $this->reuse($json, ['a' => 'Money']));
        self::assertStringContainsString("a: Money,\n", $this->reuse($json, ['a' => 'Money']));
        self::assertStringContainsString("b: Money,\n", $this->reuse($json, ['a' => 'Money']));
    }

    public function testAStructureThatAppearsOnceStaysInline(): void
    {
        $json = '{"a": {"x": 1, "y": 2}, "b": {"x": "1", "y": 2}, "c": {"only": 1}, "d": {"only": 1}}';

        $doc = $this->reuse($json);
        self::assertStringNotContainsString('@phpstan-type A ', $doc);
        self::assertStringNotContainsString('@phpstan-type B ', $doc);
        // One key: not worth a name
        self::assertStringNotContainsString('@phpstan-type C ', $doc);
        self::assertSame(1, substr_count($doc, '@phpstan-type'));
    }

    public function testAStructureRepeatedOnlyInsideARepeatedStructureIsNotNamedOnItsOwn(): void
    {
        $json = '{"first": {"price": {"amount": "1", "currency": "USD"}, "label": "a"}, "second": {"price": {"amount": "1", "currency": "USD"}, "label": "a"}}';

        $doc = $this->reuse($json);
        self::assertStringContainsString('@phpstan-type First array{', $doc);
        self::assertSame(2, substr_count($doc, '@phpstan-type'));
        self::assertStringContainsString("price: array{\n", $doc);
    }

    public function testANameNeverCollidesWithTheMainTypeOrAnotherName(): void
    {
        $json = '{"price": {"a": 1, "b": 2}, "price2": {"a": 1, "b": 2}, "prices": [{"c": 1, "d": 2}, {"c": 1, "d": 2}], "again": {"a": "x", "b": "y"}, "again2": {"a": "x", "b": "y"}}';

        $doc = $this->reuse($json, ['again' => 'Price']);
        self::assertStringContainsString('@phpstan-type Price2 array{', $doc);
        self::assertStringContainsString('@phpstan-type Price3 array{', $doc);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function keyNames(): iterable
    {
        yield 'list of structures' => ['unit_price_overrides', 'UnitPriceOverride'];
        yield 'plural' => ['prices', 'Price'];
        yield 'ies' => ['currencies', 'Currency'];
        yield 'status stays' => ['status', 'Status'];
        yield 'address stays' => ['address', 'Address'];
        yield 'camel case' => ['billingCycle', 'BillingCycle'];
        yield 'dashes' => ['order-items', 'OrderItem'];
        yield 'digits only' => ['404', 'Shape404'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('keyNames')]
    public function testNamesFromKeys(string $key, string $name): void
    {
        $json = \sprintf('{%s: [{"a": 1, "b": 2}], "other": {"a": 1, "b": 2}}', json_encode($key));

        self::assertStringContainsString('@phpstan-type '.$name.' array{', $this->reuse($json));
    }

    public function testWithoutReuseTheShapeIsUnchanged(): void
    {
        $json = '{"a": {"x": 1, "y": 2}, "b": {"x": 1, "y": 2}}';
        $data = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('@phpstan-type', (new ArrayShapeGenerator())->docBlock($data, 'var'));
    }
}
