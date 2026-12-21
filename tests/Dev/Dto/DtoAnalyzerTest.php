<?php

namespace Snorky22\ApiForge\Tests\Dev\Dto;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Dev\Dto\DtoAnalyzer;
use Snorky22\ApiForge\Dev\Dto\DtoField;
use Symfony\Component\Filesystem\Filesystem;

final class DtoAnalyzerTest extends TestCase
{
    private string $dir;
    private string $namespace;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/api-forge-dto-'.bin2hex(random_bytes(4));
        $this->namespace = 'Snorky22\ApiForge\Tests\Gen\N'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    /**
     * Writes and loads a class of the test namespace.
     *
     * @return class-string
     */
    private function declare(string $name, string $body, string $header = ''): string
    {
        $file = $this->dir.'/'.$name.'.php';
        file_put_contents($file, "<?php\n\nnamespace {$this->namespace};\n\n{$header}\nfinal class {$name}\n{\n{$body}\n}\n");
        require_once $file;

        return $this->namespace.'\\'.$name;
    }

    /**
     * @return list<DtoField>
     */
    private function fields(string $class): array
    {
        $classes = (new DtoAnalyzer('/nonexistent'))->analyze($class);

        return end($classes)->fields;
    }

    private function assertRefused(string $class, string $message): void
    {
        try {
            (new DtoAnalyzer('/nonexistent'))->analyze($class);
            self::fail('No exception');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testScalarsAndTheirJsonKeys(): void
    {
        $fields = $this->fields($this->declare('A', '    public string $id;
    public string $currencyCode;
    public int $frequency;
    public float $ratio;
    public bool $paid;
    public int|string $either;
    public mixed $anything;
    public string $line1;'));

        self::assertSame(['id', 'currency_code', 'frequency', 'ratio', 'paid', 'either', 'anything', 'line1'], array_map(static fn (DtoField $f): string => $f->key, $fields));
        self::assertSame(['id', 'currencyCode', 'frequency', 'ratio', 'paid', 'either', 'anything', 'line1'], array_map(static fn (DtoField $f): string => $f->property, $fields));
        self::assertSame([['string'], ['string'], ['int'], ['float'], ['bool'], ['string', 'int'], [], ['string']], array_map(static fn (DtoField $f): array => $f->types, $fields));
        self::assertSame(DtoField::MIXED, $fields[6]->kind);
    }

    public function testNullableAndOptional(): void
    {
        $fields = $this->fields($this->declare('A', '    public string $required;
    public ?string $nullable;
    public ?string $optional = null;
    public string|int|null $union;'));

        self::assertFalse($fields[0]->allowsNull());
        self::assertTrue($fields[1]->nullable);
        self::assertFalse($fields[1]->optional);
        self::assertTrue($fields[2]->optional);
        self::assertTrue($fields[2]->allowsNull());
        self::assertTrue($fields[3]->nullable);
        self::assertSame(['string', 'int'], $fields[3]->types);
    }

    public function testAKeyAttributeSetsTheJsonKey(): void
    {
        $fields = $this->fields($this->declare('A', "    #[\\Snorky22\\ApiForge\\Core\\Dto\\Key('order-items')]\n    public array \$orderItems;"));

        self::assertSame('order-items', $fields[0]->key);
        self::assertSame('orderItems', $fields[0]->property);
    }

    public function testObjectsAreReadBeforeTheClassThatUsesThem(): void
    {
        $money = $this->declare('Money', '    public string $amount;');
        $trial = $this->declare('Trial', '    public ?Money $price;');
        $price = $this->declare('Price', '    public Money $unitPrice;
    public ?Trial $trial;');

        $classes = (new DtoAnalyzer('/nonexistent'))->analyze($price);

        self::assertSame([$money, $trial, $price], array_map(static fn ($c): string => $c->class, $classes));
        self::assertSame('Price', $classes[2]->shortName);
        self::assertSame($money, $classes[2]->fields[0]->class);
        self::assertSame(DtoField::OBJECT, $classes[2]->fields[1]->kind);
        self::assertTrue($classes[2]->fields[1]->nullable);
    }

    public function testAClassMayHoldItself(): void
    {
        $category = $this->declare('Tree', '    public string $name;
    public ?Tree $parent = null;
    /** @var list<Tree> */
    public ?array $children = null;');

        $classes = (new DtoAnalyzer('/nonexistent'))->analyze($category);

        self::assertCount(1, $classes);
        self::assertSame($category, $classes[0]->fields[1]->class);
        self::assertSame($category, $classes[0]->fields[2]->class);
    }

    public function testListsComeFromTheVar(): void
    {
        $header = "use {$this->namespace}\\Item as Thing;";
        $this->declare('Item', '    public int $n;');
        $fields = $this->fields($this->declare('A', '    /** @var list<string> */
    public array $names;
    /** @var Item[] */
    public ?array $items = null;
    /** @var non-empty-list<Thing> */
    public array $things;
    /** @var list<\\'.$this->namespace.'\Item>|null */
    public ?array $full;
    /** @var array<string, mixed> */
    public array $free;
    /** @var list<mixed> */
    public array $anything;
    public array $plain;', $header));

        self::assertSame([DtoField::SCALAR_LIST, DtoField::OBJECT_LIST, DtoField::OBJECT_LIST, DtoField::OBJECT_LIST, DtoField::ARRAY, DtoField::ARRAY, DtoField::ARRAY], array_map(static fn (DtoField $f): string => $f->kind, $fields));
        self::assertSame(['string'], $fields[0]->types);
        self::assertSame($this->namespace.'\Item', $fields[1]->class);
        self::assertSame($this->namespace.'\Item', $fields[2]->class);
        self::assertSame($this->namespace.'\Item', $fields[3]->class);
        self::assertTrue($fields[1]->optional);
        self::assertTrue($fields[3]->nullable);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no type' => ['    public $x;', '::$x: the property has no type.'];
        yield 'not public' => ['    private string $x;', '::$x: the property is not public.'];
        yield 'a default value' => ['    public int $x = 3;', '::$x: only "= null" is supported'];
        yield 'a union of objects' => ['    public \stdClass|string $x;', '::$x: the type "stdClass|string" mixes types'];
        yield 'iterable' => ['    public iterable $x;', '::$x: the type "iterable" is not supported'];
        yield 'object' => ['    public object $x;', '::$x: the type "object" is not supported'];
        yield 'a PHP class' => ['    public \DateTimeImmutable $x;', 'DateTimeImmutable (used by'];
        yield 'static' => ['    public static string $x;', 'has no property'];
        yield 'an unknown class in a list' => ["    /** @var list<Nope> */\n    public array \$x;", '::$x: the class "Nope" of the @var is not found'];
        yield 'nullable items' => ["    /** @var list<?int> */\n    public array \$x;", '::$x: the items of a list cannot be null.'];
        yield 'items that are not a class' => ["    /** @var list<list<int>> */\n    public array \$x;", 'are not supported: a scalar or a class'];
        yield 'a constructor' => ['    public string $x;
    public function __construct(public int $y) {}', 'has a constructor with required arguments'];
    }

    #[DataProvider('refused')]
    public function testWhatItCannotReadIsAnErrorThatNamesTheProperty(string $body, string $message): void
    {
        $this->assertRefused($this->declare('Bad', $body), $message);
    }

    public function testRefusesTheClassesItShouldNotWriteIn(): void
    {
        $this->assertRefused($this->namespace.'\Nothing', 'is not found: check its namespace');
        $this->assertRefused(\DateTimeImmutable::class, 'is a PHP class');

        $enum = $this->namespace.'\Color';
        file_put_contents($this->dir.'/Color.php', "<?php\nnamespace {$this->namespace};\nenum Color: string { case Red = 'red'; }\n");
        require_once $this->dir.'/Color.php';
        $this->assertRefused($enum, 'is an enum');

        // The classes of vendor/ are never written
        try {
            (new DtoAnalyzer(\dirname(__DIR__, 3)))->analyze(\Symfony\Component\Filesystem\Filesystem::class);
            self::fail('No exception');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('is in vendor/', $e->getMessage());
        }

        $this->assertRefused($this->declare('Hollow', ''), 'has no property');
    }
}
