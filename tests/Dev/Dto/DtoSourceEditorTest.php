<?php

namespace Snorky22\ApiForge\Tests\Dev\Dto;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Dev\Dto\DtoSourceEditor;
use Snorky22\ApiForge\Dev\Dto\DtoWriter;
use Symfony\Component\Filesystem\Filesystem;

final class DtoSourceEditorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/api-forge-dto-editor-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    /**
     * @return array{string, \ReflectionClass<object>} the source of a class that is loaded, and its reflection
     */
    private function loaded(string $body): array
    {
        $name = 'Edited'.bin2hex(random_bytes(4));
        $code = "<?php\n\nnamespace Snorky22\\ApiForge\\Tests\\Gen;\n\nfinal class {$name}\n{\n{$body}}\n";
        file_put_contents($this->dir.'/'.$name.'.php', $code);
        require_once $this->dir.'/'.$name.'.php';

        return [$code, new \ReflectionClass('Snorky22\ApiForge\Tests\Gen\\'.$name)];
    }

    private static function block(string $body = '    public function toArray(): array { return []; }'): string
    {
        return '    '.DtoWriter::START." Generated\n\n".$body."\n    ".DtoWriter::END."\n";
    }

    public function testTheBlockGoesBeforeTheClosingBraceAfterAnEmptyLine(): void
    {
        [$code, $class] = $this->loaded("    public string \$a;\n");

        $new = (new DtoSourceEditor())->apply($code, $class, self::block());

        self::assertStringContainsString("    public string \$a;\n\n    // <api-forge:dto> Generated\n\n    public function toArray()", $new);
        self::assertStringEndsWith("    // </api-forge:dto>\n}\n", $new);
        self::assertSame(1, substr_count($new, '<api-forge:dto>'));
    }

    public function testAnEmptyClassGetsNoBlankLineAfterItsBrace(): void
    {
        [$code, $class] = $this->loaded('');

        self::assertStringContainsString("{\n    // <api-forge:dto>", (new DtoSourceEditor())->apply($code, $class, self::block()));
    }

    public function testTheBlockOfAPreviousRunIsReplacedAndTheRestIsKept(): void
    {
        [$code, $class] = $this->loaded("    public string \$a;\n\n".self::block('    // old')."\n    public function mine(): void {}\n");

        $new = (new DtoSourceEditor())->apply($code, $class, self::block('    // new'));

        self::assertStringContainsString('// new', $new);
        self::assertStringNotContainsString('// old', $new);
        self::assertStringContainsString("    public string \$a;\n", $new);
        self::assertStringContainsString("    public function mine(): void {}\n", $new);
        self::assertSame(1, substr_count($new, '<api-forge:dto>'));
        // Same block: same file
        self::assertSame($new, (new DtoSourceEditor())->apply($new, $class, self::block('    // new')));
    }

    public function testRefusesAClassWithItsOwnMethod(): void
    {
        [$code, $class] = $this->loaded("    public string \$a;\n    public static function fromArray(array \$d): static { return new static(); }\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has its own fromArray(): remove it, api-forge writes it.');
        (new DtoSourceEditor())->apply($code, $class, self::block());
    }

    public function testRefusesAnUnfinishedBlock(): void
    {
        [$code, $class] = $this->loaded("    public string \$a;\n    // <api-forge:dto> lost the end\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has the start marker of the generated methods but not the end marker');
        (new DtoSourceEditor())->apply($code, $class, self::block());
    }

    public function testRefusesAClosingBraceThatIsNotAlone(): void
    {
        $name = 'Edited'.bin2hex(random_bytes(4));
        $code = "<?php\nnamespace Snorky22\\ApiForge\\Tests\\Gen;\nfinal class {$name} { public string \$a; }\n";
        file_put_contents($this->dir.'/'.$name.'.php', $code);
        require_once $this->dir.'/'.$name.'.php';

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('closing brace');
        (new DtoSourceEditor())->apply($code, new \ReflectionClass('Snorky22\ApiForge\Tests\Gen\\'.$name), self::block());
    }
}
