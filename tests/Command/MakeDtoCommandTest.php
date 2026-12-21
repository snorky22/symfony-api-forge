<?php

namespace Snorky22\ApiForge\Tests\Command;

use Snorky22\ApiForge\Command\MakeDtoCommand;
use Snorky22\ApiForge\Core\Dto\DtoException;
use Snorky22\ApiForge\Dev\Dto\DtoAnalyzer;
use Snorky22\ApiForge\Dev\Dto\DtoSourceEditor;
use Snorky22\ApiForge\Dev\Dto\DtoWriter;
use Snorky22\ApiForge\Dev\Rest\ResourceMaker;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandCompletionTester;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class MakeDtoCommandTest extends KernelTestCase
{
    private string $dir;
    private string $namespace;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/api-forge-make-dto-'.bin2hex(random_bytes(4));
        $this->namespace = 'Snorky22\ApiForge\Tests\Gen\C'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    /**
     * Writes and loads a class of the test namespace; returns its name.
     */
    private function write(string $name, string $body, string $header = ''): string
    {
        $file = $this->dir.'/'.$name.'.php';
        file_put_contents($file, "<?php\n\nnamespace {$this->namespace};\n\n{$header}\nfinal class {$name}\n{\n{$body}\n}\n");
        require_once $file;

        return $this->namespace.'\\'.$name;
    }

    private function price(): string
    {
        $this->write('Money', '    public string $amount;
    public ?string $currencyCode = null;');
        $this->write('Override', '    /** @var list<string> */
    public array $countryCodes;
    public Money $unitPrice;');
        $this->write('Trial', '    public string $interval;
    public int $frequency;
    public ?Money $unitPrice;
    /** @var list<Override> */
    public ?array $overrides = null;');

        return $this->write('Price', '    public string $id;
    public Money $unitPrice;
    public ?Trial $trialPeriod;
    #[\Snorky22\ApiForge\Core\Dto\Key(\'order-items\')]
    public ?array $orderItems = null;');
    }

    private function make(?string $class, bool $interactive = false): CommandTester
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('api-forge:make:dto'));
        $tester->execute(null === $class ? [] : ['class' => $class], ['interactive' => $interactive]);

        return $tester;
    }

    public function testSuggestsTheNamespacesAndClassesOfTheApis(): void
    {
        mkdir($this->dir.'/src/API/Paddle', 0o777, true);
        touch($this->dir.'/src/API/Paddle/Prices.php');
        touch($this->dir.'/src/API/Paddle/UnitPrice.php');
        touch($this->dir.'/src/API/Other.php');
        $command = new MakeDtoCommand(new DtoAnalyzer($this->dir), new DtoWriter(), new DtoSourceEditor(), new ResourceMaker(), $this->dir, 'App\\API', 'src/API');

        self::assertSame(
            ['App\\API\\', 'App\\API\\Other', 'App\\API\\Paddle\\', 'App\\API\\Paddle\\Prices', 'App\\API\\Paddle\\UnitPrice'],
            $command->suggestions(),
        );

        self::assertSame(['App\\API\\Other', 'App\\API\\Paddle\\Prices', 'App\\API\\Paddle\\UnitPrice'], $command->knownClasses());

        $nothing = new MakeDtoCommand(new DtoAnalyzer($this->dir), new DtoWriter(), new DtoSourceEditor(), new ResourceMaker(), $this->dir.'/none', 'App\\API', 'src/API');
        self::assertSame(['App\\API\\'], $nothing->suggestions());
        self::assertSame([], $nothing->knownClasses());
    }

    public function testTheShellCompletesTheClassArgument(): void
    {
        $command = (new Application(self::bootKernel()))->find('api-forge:make:dto');

        // The shell filters by what was typed: the command gives the whole list, the namespace of the APIs first
        self::assertContains('App\\API\\', (new CommandCompletionTester($command))->complete(['App']));
    }

    public function testAsksForTheClassWhenNoneIsGiven(): void
    {
        $money = $this->write('Money', '    public string $amount;');

        $tester = new CommandTester((new Application(self::bootKernel()))->find('api-forge:make:dto'));
        $tester->setInputs([$money]);
        $tester->execute([], ['interactive' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('// <api-forge:dto>', (string) file_get_contents($this->dir.'/Money.php'));
    }

    public function testAddsTheMethodsToTheClassAndToTheClassesItUses(): void
    {
        $price = $this->price();

        $tester = $this->make($price);

        $tester->assertCommandIsSuccessful();
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '';
        foreach (['Money', 'Override', 'Trial', 'Price'] as $name) {
            self::assertMatchesRegularExpression('/added '.preg_quote($this->namespace.'\\'.$name, '/').'/', $display);
            self::assertStringContainsString('// <api-forge:dto>', (string) file_get_contents($this->dir.'/'.$name.'.php'));
        }
        self::assertStringContainsString('in 4 classes', $display);
        $code = (string) file_get_contents($this->dir.'/Price.php');
        // The class as the user wrote it is kept
        self::assertStringContainsString("    public string \$id;\n    public Money \$unitPrice;", $code);
        self::assertStringContainsString("Fields::object(\$data, 'unit_price', \\{$this->namespace}\\Money::class)", $code);
        self::assertStringContainsString("Fields::object(\$data, 'trial_period', \\{$this->namespace}\\Trial::class, nullable: true)", $code);
        self::assertStringContainsString("if (\\array_key_exists('order-items', \$data)) {", $code);
        self::assertStringContainsString('public static function fromJson(string $json): static', $code);
        self::assertStringContainsString('public function toJson(): string', $code);
    }

    public function testTheGeneratedMethodsReadAndWriteTheJson(): void
    {
        $this->make($this->price())->assertCommandIsSuccessful();
        // The classes are loaded already: the new code runs under another namespace
        $run = $this->namespace.'Run';
        foreach (['Money', 'Override', 'Trial', 'Price'] as $name) {
            $code = str_replace($this->namespace, $run, (string) file_get_contents($this->dir.'/'.$name.'.php'));
            eval('?>'.$code);
        }

        $price = $run.'\Price';
        $json = [
            'id' => 'pri_1',
            'unit_price' => ['amount' => '1000', 'currency_code' => 'USD'],
            'trial_period' => ['interval' => 'day', 'frequency' => 14, 'unit_price' => null, 'overrides' => [['country_codes' => ['FR', 'DE'], 'unit_price' => ['amount' => '0']]]],
            'order-items' => [1, 2],
        ];
        $dto = $price::fromArray($json + ['not_a_property' => true]);

        self::assertSame('1000', $dto->unitPrice->amount);
        self::assertSame('USD', $dto->unitPrice->currencyCode);
        self::assertNull($dto->trialPeriod->unitPrice);
        self::assertSame(['FR', 'DE'], $dto->trialPeriod->overrides[0]->countryCodes);
        self::assertNull($dto->trialPeriod->overrides[0]->unitPrice->currencyCode);
        self::assertSame([1, 2], $dto->orderItems);
        // The optional currency_code that is null is left out, and so is the absent key
        self::assertSame($json, $dto->toArray());

        $minimal = ['id' => 'x', 'unit_price' => ['amount' => '1'], 'trial_period' => null];
        $other = $price::fromArray($minimal);
        self::assertNull($other->trialPeriod);
        self::assertNull($other->orderItems);
        self::assertSame($minimal, $other->toArray());

        $this->expectException(DtoException::class);
        $this->expectExceptionMessage('Price > trial_period > Trial > overrides[0] > Override > country_codes[1]: expected string, got int');
        $price::fromArray(['trial_period' => ['overrides' => [['country_codes' => ['FR', 1], 'unit_price' => ['amount' => '0']]]] + $json['trial_period']] + $json);
    }

    public function testToJsonAndFromJsonAreTheTextOfTheSameObject(): void
    {
        $this->make($this->price())->assertCommandIsSuccessful();
        $run = $this->namespace.'JsonRun';
        foreach (['Money', 'Override', 'Trial', 'Price'] as $name) {
            eval('?>'.str_replace($this->namespace, $run, (string) file_get_contents($this->dir.'/'.$name.'.php')));
        }
        $price = $run.'\Price';

        $json = '{"id":"pri_é","unit_price":{"amount":"1000","currency_code":"USD"},"trial_period":{"interval":"day","frequency":14,"unit_price":null,"overrides":[{"country_codes":["FR"],"unit_price":{"amount":"0"}}]},"order-items":[1,2]}';
        $dto = $price::fromJson($json);

        self::assertSame('pri_é', $dto->id);
        self::assertSame(['FR'], $dto->trialPeriod->overrides[0]->countryCodes);
        // What goes into the column comes back the same, byte for byte
        self::assertSame($json, $dto->toJson());
        self::assertSame($json, $price::fromJson($dto->toJson())->toJson());
        self::assertSame($dto->toArray(), json_decode($dto->toJson(), true));

        foreach (['{"id":' => 'Price: invalid JSON', '[1]' => 'Price: expected a JSON object, got a list', '{"id":"x"}' => 'Price > unit_price: is missing'] as $bad => $message) {
            try {
                $price::fromJson($bad);
                self::fail('No exception for '.$bad);
            } catch (DtoException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
        $money = $run.'\Money';
        self::assertSame('Money: invalid JSON', substr((function () use ($money): string {
            try {
                $money::fromJson('nope');
            } catch (DtoException $e) {
                return $e->getMessage();
            }

            return '';
        })(), 0, 19));
    }

    public function testAnObjectWithNoKeyIsStoredAsAnObject(): void
    {
        $name = $this->write('Settings', '    public ?string $theme = null;');
        $this->make($name)->assertCommandIsSuccessful();
        $run = $this->namespace.'EmptyRun';
        eval('?>'.str_replace($this->namespace, $run, (string) file_get_contents($this->dir.'/Settings.php')));
        $settings = $run.'\Settings';

        self::assertSame('{}', $settings::fromJson('{}')->toJson());
        self::assertSame('{"theme":"dark"}', $settings::fromJson('{"theme":"dark"}')->toJson());
    }

    public function testRunningItAgainChangesNothingAndAStaleBlockIsReplaced(): void
    {
        $money = $this->write('Money', '    public string $amount;');
        $this->make($money)->assertCommandIsSuccessful();
        $first = (string) file_get_contents($this->dir.'/Money.php');
        self::assertStringContainsString('unchanged', $this->make($money)->getDisplay());
        self::assertSame($first, file_get_contents($this->dir.'/Money.php'));

        // A class that carries the block of an earlier version: only the block changes
        $stale = $this->write('Stale', "    public string \$amount;\n    public string \$extra;\n\n    // <api-forge:dto> old\n    // </api-forge:dto>\n\n    public function mine(): void {}");
        $tester = $this->make($stale);

        $tester->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression('/updated\s+'.preg_quote($stale, '/').'/', $tester->getDisplay());
        $code = (string) file_get_contents($this->dir.'/Stale.php');
        self::assertStringContainsString("Fields::scalar(\$data, 'extra', ['string'])", $code);
        self::assertStringNotContainsString('// <api-forge:dto> old', $code);
        self::assertStringContainsString('public function mine(): void {}', $code);
    }

    public function testNothingIsWrittenWhenAClassCannotBeRead(): void
    {
        $this->write('Fine', '    public string $a;');
        $bad = $this->write('Broken', '    public Fine $fine;
    public $untyped;');

        $tester = $this->make($bad);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('::$untyped: the property has no type.', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        self::assertStringNotContainsString('api-forge:dto', (string) file_get_contents($this->dir.'/Fine.php'));
    }

    public function testRefusesAClassWithItsOwnMethodWithoutTouchingTheOthers(): void
    {
        $this->write('Part', '    public string $a;');
        $mine = $this->write('Mine', '    public Part $part;
    public static function fromArray(array $data): static { return new static(); }');
        $other = $this->write('Other', '    public Part $part;
    public function toJson(): string { return "{}"; }');

        $tester = $this->make($mine);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('has its own fromArray()', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        self::assertStringNotContainsString('api-forge:dto', (string) file_get_contents($this->dir.'/Part.php'));
        self::assertStringContainsString('has its own toJson()', preg_replace('/\s+/', ' ', $this->make($other)->getDisplay()) ?? '');
    }

    public function testTheClassIsAskedInATerminal(): void
    {
        $money = $this->write('Money', '    public string $amount;');
        $tester = new CommandTester((new Application(self::bootKernel()))->find('api-forge:make:dto'));
        $tester->setInputs([$money]);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('// <api-forge:dto>', (string) file_get_contents($this->dir.'/Money.php'));
    }

    public function testTheClassIsRequiredAndMustExist(): void
    {
        $tester = $this->make(null);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('The class is required', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');

        $tester = $this->make('App\Nowhere\Missing');
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('is not found', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');

        // A name the shell stripped of its backslashes gets a hint, one with backslashes does not
        $tester = $this->make('AppAPIPaddleMoney');
        self::assertStringContainsString('shell removes the backslashes', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
        $tester = $this->make('App\Nowhere\Missing');
        self::assertStringNotContainsString('shell removes', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');

        // A leading backslash is fine
        $money = $this->write('Money', '    public string $amount;');
        self::assertSame(Command::SUCCESS, $this->make('\\'.$money)->getStatusCode());
    }
}
