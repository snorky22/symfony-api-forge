<?php

namespace Snorky22\ApiForge\Tests\Core\Dto;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Core\Dto\DtoException;
use Snorky22\ApiForge\Core\Dto\Fields;

final class FieldsTest extends TestCase
{
    public function testScalarReadsTheKey(): void
    {
        self::assertSame('x', Fields::scalar(['a' => 'x'], 'a', ['string']));
        self::assertSame(3, Fields::scalar(['a' => 3], 'a', ['int']));
        self::assertTrue(Fields::scalar(['a' => true], 'a', ['bool']));
        self::assertSame(1.5, Fields::scalar(['a' => 1.5], 'a', ['float']));
    }

    public function testAnIntegerIsAcceptedWhereAFloatIsExpected(): void
    {
        self::assertSame(10.0, Fields::scalar(['a' => 10], 'a', ['float']));
        // ... but it stays an integer when the shape allows one
        self::assertSame(10, Fields::scalar(['a' => 10], 'a', ['float', 'int']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>, string}>
     */
    public static function wrongScalars(): iterable
    {
        yield 'int for a string' => [['a' => 5], ['string'], 'a: expected string, got int'];
        yield 'string for an int' => [['a' => '5'], ['int'], 'a: expected int, got string'];
        yield 'float for an int' => [['a' => 5.5], ['int'], 'a: expected int, got float'];
        yield 'null' => [['a' => null], ['string'], 'a: is null'];
        yield 'missing' => [[], ['string'], 'a: is missing'];
        yield 'union' => [['a' => []], ['int', 'string'], 'a: expected int|string, got array'];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $types
     */
    #[DataProvider('wrongScalars')]
    public function testScalarRefusesWhatTheShapeDoesNotAllow(array $data, array $types, string $message): void
    {
        $this->expectException(DtoException::class);
        $this->expectExceptionMessage($message);

        Fields::scalar($data, 'a', $types);
    }

    public function testNullableAndOptional(): void
    {
        self::assertNull(Fields::scalar(['a' => null], 'a', ['string'], nullable: true));
        self::assertNull(Fields::scalar([], 'a', ['string'], optional: true));
        // An optional key that is null is accepted
        self::assertNull(Fields::scalar(['a' => null], 'a', ['string'], optional: true));
        // A nullable key must be there
        $this->expectExceptionMessage('a: is missing');
        Fields::scalar([], 'a', ['string'], nullable: true);
    }

    public function testMixedKeepsTheValue(): void
    {
        self::assertSame(['x'], Fields::mixed(['a' => ['x']], 'a'));
        self::assertNull(Fields::mixed(['a' => null], 'a'));
        self::assertNull(Fields::mixed([], 'a', optional: true));
        $this->expectExceptionMessage('a: is missing');
        Fields::mixed([], 'a');
    }

    public function testArrayKeepsTheValueAsItIs(): void
    {
        self::assertSame(['k' => 1], Fields::array(['a' => ['k' => 1]], 'a'));
        self::assertNull(Fields::array(['a' => null], 'a', nullable: true));
        $this->expectExceptionMessage('a: expected array, got string');
        Fields::array(['a' => 'x'], 'a');
    }

    public function testObjectBuildsTheDtoAndSaysWhereItWentWrong(): void
    {
        $object = Fields::object(['a' => ['n' => 4]], 'a', Counter::class);
        self::assertInstanceOf(Counter::class, $object);
        self::assertSame(4, $object->n);
        self::assertNull(Fields::object(['a' => null], 'a', Counter::class, nullable: true));

        try {
            Fields::object(['a' => ['n' => 'four']], 'a', Counter::class);
            self::fail('No exception');
        } catch (DtoException $e) {
            self::assertSame('a > Counter > n: expected int, got string', $e->getMessage());
        }
        $this->expectExceptionMessage('a: expected object, got string');
        Fields::object(['a' => 'x'], 'a', Counter::class);
    }

    public function testAClassWithoutFromArrayIsExplained(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has no fromArray(): run api-forge:make:dto on it.');
        Fields::object(['a' => []], 'a', NoMethods::class);
    }

    public function testScalarList(): void
    {
        self::assertSame(['a', 'b'], Fields::scalarList(['l' => ['a', 'b']], 'l', ['string']));
        self::assertSame([], Fields::scalarList(['l' => []], 'l', ['string']));
        self::assertNull(Fields::scalarList([], 'l', ['string'], optional: true));

        try {
            Fields::scalarList(['l' => ['a', 2]], 'l', ['string']);
            self::fail('No exception');
        } catch (DtoException $e) {
            self::assertSame('l[1]: expected string, got int', $e->getMessage());
        }
        $this->expectExceptionMessage('l: expected list, got array');
        Fields::scalarList(['l' => ['k' => 'a']], 'l', ['string']);
    }

    public function testObjectList(): void
    {
        $list = Fields::objectList(['l' => [['n' => 1], ['n' => 2]]], 'l', Counter::class);
        self::assertSame([1, 2], array_map(static fn (Counter $c): int => $c->n, $list ?? []));

        try {
            Fields::objectList(['l' => [['n' => 1], ['n' => 'x']]], 'l', Counter::class);
            self::fail('No exception');
        } catch (DtoException $e) {
            self::assertSame('l[1] > Counter > n: expected int, got string', $e->getMessage());
        }
        $this->expectExceptionMessage('l[0]: expected object, got string');
        Fields::objectList(['l' => ['x']], 'l', Counter::class);
    }
}

/**
 * @internal
 */
final readonly class Counter
{
    public function __construct(public int $n)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        try {
            return new static(Fields::scalar($data, 'n', ['int']));
        } catch (DtoException $e) {
            throw $e->in('Counter');
        }
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return ['n' => $this->n];
    }
}

/**
 * @internal
 */
final class NoMethods
{
}
