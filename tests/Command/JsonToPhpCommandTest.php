<?php

namespace Snorky22\ApiForge\Tests\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class JsonToPhpCommandTest extends KernelTestCase
{
    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::bootKernel()))->find('api-forge:json-to-php'));
    }

    public function testConvertsDocumentationExampleFile(): void
    {
        $tester = $this->tester();
        $tester->execute(['file' => __DIR__.'/../Fixtures/json-example.json', '--shape' => true]);

        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        self::assertStringContainsString(" *     data: list<array{\n", $display);
        self::assertStringContainsString(" *             refunded_at: mixed,\n", $display);
        self::assertStringContainsString(" *             'order-items': array{\n", $display);
        self::assertStringContainsString("            'user_email' => 'johndoe@example.com',\n", $display);
        self::assertStringEndsWith("];\n", $display);
    }

    public function testReadsStdin(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['{"a": 1,}']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame("[\n    'a' => 1,\n];\n", $tester->getDisplay());
    }

    public function testShapeOnly(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['{"a": 1}']);
        $tester->execute(['--shape-only' => true, '--tag' => 'return']);

        self::assertSame("/**\n * @return array{\n *     a: int,\n * }\n */\n", $tester->getDisplay());
    }

    public function testFailsOnInvalidJson(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['{"a": }']);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Invalid JSON', $tester->getDisplay());
    }

    public function testReuseWritesARepeatedStructureOnce(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['{"a": {"x": 1, "y": 2}, "b": {"x": 1, "y": 2}}']);
        $tester->execute(['--shape-only' => true, '--reuse' => true, '--tag' => 'phpstan-type Item', '--name' => ['a=Pair']]);

        $tester->assertCommandIsSuccessful();
        self::assertSame("/**\n * @phpstan-type Pair array{\n *     x: int,\n *     y: int,\n * }\n * @phpstan-type Item array{\n *     a: Pair,\n *     b: Pair,\n * }\n */\n", $tester->getDisplay());
    }

    public function testNameNeedsReuseAndAValidPair(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['{"a": 1}']);
        self::assertSame(Command::FAILURE, $tester->execute(['--shape-only' => true, '--name' => ['a=Pair']]));
        self::assertStringContainsString('--name needs --reuse', $tester->getDisplay());

        $tester = $this->tester();
        $tester->setInputs(['{"a": 1}']);
        self::assertSame(Command::FAILURE, $tester->execute(['--shape-only' => true, '--reuse' => true, '--name' => ['a']]));
        self::assertStringContainsString('not a key and a name', $tester->getDisplay());
    }
}
