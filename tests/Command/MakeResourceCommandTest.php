<?php

namespace Snorky22\ApiForge\Tests\Command;

use Snorky22\ApiForge\Core\Auth\ApiKeyEnvVarProcessor;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

final class MakeResourceCommandTest extends KernelTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/api-forge-make-resource-'.bin2hex(random_bytes(4));
        // Warnings raised in the Console component (e.g. a choice question with a default it can't show) are not
        // reported by PHPUnit (restrictWarnings): make them fail here
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }, \E_WARNING | \E_NOTICE | \E_USER_WARNING);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        (new Filesystem())->remove($this->dir);
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::bootKernel()))->find('api-forge:make:resource'));
    }

    public function testAsksWhatIsMissing(): void
    {
        $tester = $this->tester();
        // class, key (default: global), how it is sent (default: bearer), endpoint, path (default), client (default), actions, envelope, docs (none)
        $tester->setInputs(['Paddle\Prices', '', '', 'api.paddle.com/prices/{price_id}', '', '', 'list,get,update', 'data', '']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        $code = (string) file_get_contents($this->dir.'/test-API/src/API/Paddle/Prices.php');
        self::assertStringContainsString("namespace App\\API\\Paddle;\n", $code);
        self::assertStringContainsString('implements Listable, Readable, Updatable', $code);
        self::assertStringContainsString("#[Autowire(service: 'paddle.client')]", $code);
        self::assertStringContainsString(" * @implements Readable<array{data: Price, ...}>\n", $code);
        self::assertStringContainsString("        return 'prices';\n", $code);
        self::assertStringNotContainsString('@see', $code);
        $client = (string) file_get_contents($this->dir.'/test-API/config/packages/paddle_client.yaml');
        self::assertStringContainsString("            paddle.client:\n                base_uri: '%env(PADDLE_BASE_URI)%'\n                auth_bearer: '%env(api_key:PADDLE_API_KEY)%'\n", $client);
        self::assertStringContainsString("    env(PADDLE_BASE_URI): 'https://api.paddle.com/'\n    env(PADDLE_API_KEY): ''\n", $client);
        self::assertStringContainsString('PADDLE_API_KEY=...', $tester->getDisplay());
    }

    public function testAsksTheKeyVariableAndStoresTheKey(): void
    {
        $tester = $this->tester();
        (new Filesystem())->dumpFile($this->dir.'/.env.local', "OTHER=1\n");
        // class, key (global), how it is sent (bearer), endpoint, path, client, actions, envelope, docs, then the variable of the key and the key
        $tester->setInputs(['Paddle\Prices', 'global', 'bearer', 'api.paddle.com/prices', '', '', 'list', '', '', 'MY_PADDLE_TOKEN', 'pdl_secret value']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        $client = (string) file_get_contents($this->dir.'/test-API/config/packages/paddle_client.yaml');
        self::assertStringContainsString("auth_bearer: '%env(api_key:MY_PADDLE_TOKEN)%'", $client);
        self::assertStringContainsString("    env(MY_PADDLE_TOKEN): ''\n", $client);
        self::assertStringNotContainsString('PADDLE_API_KEY', $client);
        self::assertSame("OTHER=1\nMY_PADDLE_TOKEN='pdl_secret value'\n", file_get_contents($this->dir.'/.env.local'));
        self::assertStringContainsString('Authorization: Bearer <MY_PADDLE_TOKEN>', $tester->getDisplay());
        self::assertStringContainsString('.env.local is not in .gitignore', $tester->getDisplay());
        // the key itself is never printed
        self::assertStringNotContainsString('pdl_secret', $tester->getDisplay());
    }

    public function testAnEmptyKeyIsLeftToTheUser(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['Paddle\Prices', '', '', 'api.paddle.com/prices', '', '', 'list', '', '', '', '']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        self::assertFileDoesNotExist($this->dir.'/.env.local');
        self::assertStringContainsString('PADDLE_API_KEY=...', $tester->getDisplay());
        self::assertStringContainsString('api-forge:call refuses to send a request while it is empty', $tester->getDisplay());
    }

    public function testKeyVariableAsAnOption(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--key-env' => 'ACME_TOKEN', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString("auth_bearer: '%env(api_key:ACME_TOKEN)%'", (string) file_get_contents($this->dir.'/test-API/config/packages/acme_client.yaml'));
        self::assertFileDoesNotExist($this->dir.'/.env.local');

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Beta\Orders', '--key-env' => 'not valid', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString('"not valid" is not an environment variable name', $tester->getDisplay());
        self::assertStringContainsString("auth_bearer: '%env(api_key:BETA_API_KEY)%'", (string) file_get_contents($this->dir.'/test-API/config/packages/beta_client.yaml'));
    }

    public function testAWiderPathShortensTheBaseUri(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\LicenseKeys', '--endpoint' => 'https://api.acme.test/v1/license-keys', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString("return 'license-keys';", (string) file_get_contents($this->dir.'/test-API/src/API/Acme/LicenseKeys.php'));
        self::assertStringContainsString("env(ACME_BASE_URI): 'https://api.acme.test/v1/'\n", (string) file_get_contents($this->dir.'/test-API/config/packages/acme_client.yaml'));

        $tester->setInputs(['', '', 'v1/orders']);
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--endpoint' => 'api.acme.test/v1/orders', '--client' => 'shop.client', '--actions' => 'list', '--envelope' => '', '--docs' => '', '--output' => $this->dir]));
        self::assertStringContainsString("return 'v1/orders';", (string) file_get_contents($this->dir.'/test-API/src/API/Acme/Orders.php'));
        self::assertStringContainsString("env(SHOP_BASE_URI): 'https://api.acme.test/'\n", (string) file_get_contents($this->dir.'/test-API/config/packages/shop_client.yaml'));

        // A client declared already: left as it is
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Items', '--endpoint' => 'api.acme.test/v1/items', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString('The scoped client "acme.client" is declared in', $tester->getDisplay());
    }

    public function testAnEndpointWithoutHostIsRejected(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['class' => 'Acme\Orders', '--endpoint' => 'orders', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString('is not an endpoint URL', $tester->getDisplay());
        self::assertFileDoesNotExist($this->dir.'/test-API/src/API/Acme/Orders.php');
    }

    public function testDefaultActions(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['Unsplash\Photos', '', '', '', '', '', '', '', '']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        self::assertStringContainsString('[list  ] GET {path}', $tester->getDisplay());
        self::assertStringContainsString('implements Listable, Readable', (string) file_get_contents($this->dir.'/test-API/src/API/Unsplash/Photos.php'));
    }

    public function testWithoutInteractionUsesOptionsAndDefaults(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Kagi\Search', '--actions' => '', '--output' => $this->dir], ['interactive' => false]));
        $code = (string) file_get_contents($this->dir.'/test-API/src/API/Kagi/Search.php');
        self::assertStringContainsString("final class Search extends AbstractRestResource\n", $code);
        self::assertStringContainsString("#[Autowire(service: 'kagi.client')]", $code);
        self::assertStringContainsString('fill the TODOs of Search.php', $tester->getDisplay());
    }

    public function testWarnsWhenTheDirectoryOnlyDiffersByCase(): void
    {
        (new Filesystem())->mkdir($this->dir.'/test-API/src/Api');
        if (!is_dir($this->dir.'/test-API/src/API')) {
            self::markTestSkipped('The file system is case-sensitive: API and Api are two directories.');
        }
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Paddle\Prices', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString('The directory is "test-API/src/Api", not "test-API/src/API"', $tester->getDisplay());
    }

    public function testAddsTheMissingActionsToAnExistingClass(): void
    {
        $file = $this->dir.'/test-API/src/API/Paddle/Prices.php';
        $this->tester()->execute(['class' => 'Paddle\Prices', '--actions' => 'list', '--envelope' => 'data', '--output' => $this->dir], ['interactive' => false]);
        // A shape filled in by hand, and a method of its own
        file_put_contents($file, str_replace(
            [' * @phpstan-type Price array<string, mixed>', '    protected function path()'],
            [' * @phpstan-type Price array{id: string, status: string, ...}', "    public function mine(): void\n    {\n    }\n\n    protected function path()"],
            (string) file_get_contents($file),
        ));
        $tester = $this->tester();
        // endpoint (none), actions
        $tester->setInputs(['', 'get,create']);

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Paddle\Prices', '--output' => $this->dir]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('Prices.php exists, with: list; endpoint: none.', $display);
        self::assertStringContainsString('[get   ] GET {path}/{id}', $display);
        self::assertStringNotContainsString('[list  ]', $display);
        $code = (string) file_get_contents($file);
        self::assertStringContainsString('implements Listable, Readable, Creatable', $code);
        self::assertStringContainsString(' * @phpstan-type Price array{id: string, status: string, ...}', $code);
        self::assertStringContainsString(' * @implements Readable<array{data: Price, ...}>', $code);
        self::assertStringContainsString("    use Creates;\n    use Lists;\n    use Reads;\n", $code);
        self::assertStringContainsString('public function mine(): void', $code);
    }

    public function testAnExistingClassWithoutEndpointIsAskedForIt(): void
    {
        $file = $this->dir.'/test-API/src/API/Paddle/Prices.php';
        $this->tester()->execute(['class' => 'Paddle\Prices', '--actions' => 'list', '--envelope' => 'data', '--output' => $this->dir], ['interactive' => false]);
        $tester = $this->tester();
        // endpoint, actions (none)
        $tester->setInputs(['api.paddle.com/prices/{price_id}', '']);

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Paddle\Prices', '--output' => $this->dir]));
        self::assertStringContainsString('Added the endpoint to', $tester->getDisplay());
        // The client written without its base URI when the class was made: filled in
        self::assertStringContainsString('Base URI of the scoped client "paddle.client" filled in', $tester->getDisplay());
        self::assertStringContainsString("env(PADDLE_BASE_URI): 'https://api.paddle.com/'\n", (string) file_get_contents($this->dir.'/test-API/config/packages/paddle_client.yaml'));
        $code = (string) file_get_contents($file);
        self::assertStringContainsString("/**\n * Endpoint: https://api.paddle.com/prices\n *\n * TODO:", $code);
        self::assertStringContainsString('implements Listable', $code);

        // Recorded: not asked again
        $tester->setInputs(['get']);
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Paddle\Prices', '--output' => $this->dir]));
        self::assertStringContainsString('endpoint: https://api.paddle.com/prices.', $tester->getDisplay());
        self::assertStringNotContainsString('Endpoint of the resource', $tester->getDisplay());
        self::assertStringContainsString('Added get to', $tester->getDisplay());
    }

    public function testTheEndpointOfAnExistingClassAsAnOption(): void
    {
        $file = $this->dir.'/test-API/src/API/Acme/Orders.php';
        $this->tester()->execute(['class' => 'Acme\Orders', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]);
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--endpoint' => 'api.acme.test/v2/items', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString(' * Endpoint: https://api.acme.test/v2/items', (string) file_get_contents($file));
        self::assertStringContainsString('does not end with the path "orders"', $tester->getDisplay());
    }

    public function testExistingClassWithoutInteractionAddsNoAction(): void
    {
        (new Filesystem())->dumpFile($this->dir.'/test-API/src/API/Paddle/Prices.php', $mine = "<?php\n\nfinal class Prices extends AbstractRestResource\n{\n}\n");
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Paddle\Prices', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString('--actions', $tester->getDisplay());
        self::assertStringContainsString('Nothing to change in the class.', $tester->getDisplay());
        self::assertSame($mine, file_get_contents($this->dir.'/test-API/src/API/Paddle/Prices.php'));
    }

    public function testNothingToAdd(): void
    {
        $tester = $this->tester();
        $tester->execute(['class' => 'Paddle\Prices', '--actions' => 'list,get,create,update,delete', '--output' => $this->dir], ['interactive' => false]);
        $before = file_get_contents($this->dir.'/test-API/src/API/Paddle/Prices.php');

        $tester->setInputs(['']);
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Paddle\Prices', '--output' => $this->dir]));
        self::assertStringContainsString('It has all the actions.', $tester->getDisplay());
        self::assertStringContainsString('Nothing to change in the class.', $tester->getDisplay());
        self::assertSame($before, file_get_contents($this->dir.'/test-API/src/API/Paddle/Prices.php'));
    }

    public function testReusesTheClientOfAGeneratedFile(): void
    {
        (new Filesystem())->dumpFile($this->dir.'/test-API/config/packages/api_lemonsqueezy.yaml', "# Generated by api-forge:generate from config/api/lemonsqueezy.\nframework:\n    http_client:\n        scoped_clients:\n            lemonsqueezy.client:\n                base_uri: 'https://api.lemonsqueezy.com/v1/'\n    webhook:\n        routing:\n            lemonsqueezy: { service: App\\Parser, secret: s }\n");
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'LemonSqueezy\Customers', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString("#[Autowire(service: 'lemonsqueezy.client')]", (string) file_get_contents($this->dir.'/test-API/src/API/LemonSqueezy/Customers.php'));
        self::assertStringContainsString('The scoped client "lemonsqueezy.client" is declared in', $tester->getDisplay());
        self::assertFileDoesNotExist($this->dir.'/test-API/config/packages/lemon_squeezy_client.yaml');
        self::assertFileDoesNotExist($this->dir.'/test-API/config/packages/lemonsqueezy_client.yaml');
    }

    public function testWritesTheKeyProviderOfTheApiAndTheProcessorRegistration(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Kagi\Search', '--endpoint' => 'https://kagi.com/api/v1/search', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]));
        $provider = $this->dir.'/test-API/src/API/Kagi/KagiApiKeyProvider.php';
        self::assertFileExists($provider);
        $code = (string) file_get_contents($provider);
        self::assertStringContainsString("namespace App\\API\\Kagi;\n", $code);
        self::assertStringContainsString('final class KagiApiKeyProvider implements ApiKeyProviderInterface', $code);
        self::assertStringContainsString("'KAGI_API_KEY'", $code);
        self::assertStringContainsString('TODO', $code);
        self::assertSame(0, $this->lint($provider), 'the generated provider is valid PHP');
        $registration = (string) file_get_contents($this->dir.'/test-API/config/packages/api_forge_key_processor.yaml');
        self::assertStringContainsString(ApiKeyEnvVarProcessor::class, $registration);
        self::assertStringContainsString("auth_bearer: '%env(api_key:KAGI_API_KEY)%'", (string) file_get_contents($this->dir.'/test-API/config/packages/kagi_client.yaml'));

        // Another API: its own provider, the registration is there once for all
        $registrationBefore = $registration;
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]));
        self::assertFileExists($this->dir.'/test-API/src/API/Acme/AcmeApiKeyProvider.php');
        self::assertSame($registrationBefore, file_get_contents($this->dir.'/test-API/config/packages/api_forge_key_processor.yaml'));

        // The provider the user has filled in is never overwritten, even by a new client in the same directory
        file_put_contents($provider, '<?php // mine');
        unlink($this->dir.'/test-API/config/packages/kagi_client.yaml');
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Kagi\Extract', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]));
        self::assertSame('<?php // mine', file_get_contents($provider));
        self::assertStringContainsString('exists already', $tester->getDisplay());
    }

    public function testNoKeyProviderLeavesTheEnvironmentAlone(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--actions' => 'list', '--no-key-provider' => true, '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString("auth_bearer: '%env(ACME_API_KEY)%'", (string) file_get_contents($this->dir.'/test-API/config/packages/acme_client.yaml'));
        self::assertFileDoesNotExist($this->dir.'/test-API/src/API/Acme/AcmeApiKeyProvider.php');
        self::assertFileDoesNotExist($this->dir.'/test-API/config/packages/api_forge_key_processor.yaml');
    }

    public function testKeyPerCallWritesAClientWithoutAnyKey(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--actions' => 'list', '--key-per-call' => true, '--output' => $this->dir], ['interactive' => false]));
        $config = Yaml::parseFile($this->dir.'/test-API/config/packages/acme_client.yaml');
        self::assertSame(['base_uri' => '%env(ACME_BASE_URI)%'], $config['framework']['http_client']['scoped_clients']['acme.client']);
        self::assertArrayNotHasKey('env(ACME_API_KEY)', $config['parameters']);
        self::assertFileDoesNotExist($this->dir.'/test-API/src/API/Acme/AcmeApiKeyProvider.php');
        self::assertFileDoesNotExist($this->dir.'/test-API/config/packages/api_forge_key_processor.yaml');
        self::assertStringContainsString('Give the key with each call', $tester->getDisplay());
        self::assertStringNotContainsString('ACME_API_KEY', $tester->getDisplay(), 'no key variable is mentioned');
    }

    public function testTheFirstQuestionLetsChooseAKeyPerCall(): void
    {
        $tester = $this->tester();
        // class, key (per-call), how it is sent (bearer), endpoint, path, client, actions, envelope, docs: no question about the variable or the key
        $tester->setInputs(['Acme\Orders', 'per-call', 'bearer', 'api.acme.test/orders', '', '', 'list', '', '']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        self::assertStringContainsString('Where does the API key come from?', $tester->getDisplay());
        $config = Yaml::parseFile($this->dir.'/test-API/config/packages/acme_client.yaml');
        self::assertSame(['base_uri' => '%env(ACME_BASE_URI)%'], $config['framework']['http_client']['scoped_clients']['acme.client']);
        self::assertSame('https://api.acme.test/', $config['parameters']['env(ACME_BASE_URI)']);
        self::assertFileDoesNotExist($this->dir.'/test-API/src/API/Acme/AcmeApiKeyProvider.php');
        self::assertFileDoesNotExist($this->dir.'/.env.local');
        self::assertStringContainsString('Give the key with each call', $tester->getDisplay());
        self::assertStringNotContainsString('ACME_API_KEY', $tester->getDisplay());
    }

    public function testTheFirstQuestionIsNotAskedWhenAnOptionOrTheClientAnswersIt(): void
    {
        $question = 'Where does the API key come from?';

        foreach ([['--key-env' => 'ACME_TOKEN'], ['--key-per-call' => true], ['--no-key-provider' => true]] as $i => $option) {
            $tester = $this->tester();
            // class, endpoint, path, client, actions, envelope, docs, then possibly the key question of the global mode
            $tester->setInputs(['Acme\Orders'.$i, 'api.acme.test/orders'.$i, '', 'acme'.$i.'.client', 'list', '', '', '', '']);
            self::assertSame(Command::SUCCESS, $tester->execute($option + ['--output' => $this->dir]));
            self::assertStringNotContainsString($question, $tester->getDisplay(), array_key_first($option));
        }

        // A client declared already: its configuration is not written again, so nothing to ask
        $this->tester()->execute(['class' => 'Beta\Orders', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]);
        $tester = $this->tester();
        $tester->setInputs(['Beta\Items', 'api.beta.test/items', '', '', 'list', '', '']);
        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        self::assertStringNotContainsString($question, $tester->getDisplay());
    }

    public function testTheProcessorRegisteredInAnotherFileIsNotRegisteredTwice(): void
    {
        (new Filesystem())->dumpFile($this->dir.'/test-API/config/packages/services.yaml', "services:\n    mine:\n        class: ".str_replace('\\', '\\\\', ApiKeyEnvVarProcessor::class)."\n        tags: ['container.env_var_processor']\n");
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Acme\Orders', '--actions' => 'list', '--output' => $this->dir], ['interactive' => false]));
        self::assertFileExists($this->dir.'/test-API/src/API/Acme/AcmeApiKeyProvider.php');
        self::assertFileDoesNotExist($this->dir.'/test-API/config/packages/api_forge_key_processor.yaml');
    }

    private function lint(string $file): int
    {
        exec(\escapeshellarg(\PHP_BINARY).' -l '.\escapeshellarg($file).' 2>&1', $output, $status);

        return $status;
    }

    public function testRejectsAnInvalidClassNameOrAction(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['class' => 'paddle/prices', '--output' => $this->dir], ['interactive' => false]));
        self::assertSame(Command::FAILURE, $tester->execute(['class' => 'Paddle\Prices', '--actions' => 'list,remove', '--output' => $this->dir], ['interactive' => false]));
        self::assertFileDoesNotExist($this->dir.'/test-API/src/API/Paddle/Prices.php');
    }

    public function testKeyHeaderAsAnOption(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Exa\Search', '--actions' => 'list', '--key-header' => 'x-api-key', '--output' => $this->dir], ['interactive' => false]));
        $client = Yaml::parseFile($this->dir.'/test-API/config/packages/exa_client.yaml')['framework']['http_client']['scoped_clients']['exa.client'];
        self::assertSame(['x-api-key' => '%env(api_key:EXA_API_KEY)%'], $client['headers']);
        self::assertArrayNotHasKey('auth_bearer', $client);
        self::assertFileExists($this->dir.'/test-API/src/API/Exa/ExaApiKeyProvider.php');

        // with a key per call: nothing in the client, the hint shows the header
        self::assertSame(Command::SUCCESS, $tester->execute(['class' => 'Beta\Search', '--actions' => 'list', '--key-per-call' => true, '--key-header' => 'x-api-key', '--output' => $this->dir], ['interactive' => false]));
        self::assertSame(['base_uri' => '%env(BETA_BASE_URI)%'], Yaml::parseFile($this->dir.'/test-API/config/packages/beta_client.yaml')['framework']['http_client']['scoped_clients']['beta.client']);
        self::assertStringContainsString("withOptions(['headers' => ['x-api-key' => \$key]])", $tester->getDisplay());
    }

    public function testAnInvalidKeyHeaderIsRejected(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['class' => 'Exa\Search', '--key-header' => 'x api key', '--output' => $this->dir], ['interactive' => false]));
        self::assertStringContainsString('is not a header name', $tester->getDisplay());
        self::assertFileDoesNotExist($this->dir.'/test-API/src/API/Exa/Search.php');
    }

    public function testTheSecondQuestionLetsChooseTheHeaderOfTheKey(): void
    {
        $tester = $this->tester();
        // class, key (global), how it is sent (x-api-key, listed), endpoint, path, client, actions, envelope, docs, variable (default), key (none)
        $tester->setInputs(['Exa\Search', 'global', 'x-api-key', 'api.exa.ai/search', '', '', 'list', '', '', '', '']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        self::assertStringContainsString('How is the API key sent?', $tester->getDisplay());
        $client = Yaml::parseFile($this->dir.'/test-API/config/packages/exa_client.yaml')['framework']['http_client']['scoped_clients']['exa.client'];
        self::assertSame(['x-api-key' => '%env(api_key:EXA_API_KEY)%'], $client['headers']);
        self::assertStringContainsString('sent as "x-api-key: <key>"', $tester->getDisplay());

        // another header: its name is asked
        $tester = $this->tester();
        // class, key (global), how it is sent (other), its name, endpoint, path, client, actions, envelope, docs, variable, key
        $tester->setInputs(['Gamma\Search', '', 'other', 'X-Gamma-Token', 'api.gamma.test/search', '', '', 'list', '', '', '', '']);
        self::assertSame(Command::SUCCESS, $tester->execute(['--output' => $this->dir]));
        self::assertSame(['X-Gamma-Token' => '%env(api_key:GAMMA_API_KEY)%'], Yaml::parseFile($this->dir.'/test-API/config/packages/gamma_client.yaml')['framework']['http_client']['scoped_clients']['gamma.client']['headers']);

        // not asked with --key-header
        $tester = $this->tester();
        $tester->setInputs(['Beta\Search', '', 'api.beta.test/search', '', '', 'list', '', '', '', '']);
        self::assertSame(Command::SUCCESS, $tester->execute(['--key-header' => 'X-Token', '--output' => $this->dir]));
        self::assertStringNotContainsString('How is the API key sent?', $tester->getDisplay());
        self::assertSame(['X-Token' => '%env(api_key:BETA_API_KEY)%'], Yaml::parseFile($this->dir.'/test-API/config/packages/beta_client.yaml')['framework']['http_client']['scoped_clients']['beta.client']['headers']);
    }
}
