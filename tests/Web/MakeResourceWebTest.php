<?php

namespace Snorky22\ApiForge\Tests\Web;

use Snorky22\ApiForge\Web\CommandRunner;
use Snorky22\ApiForge\Web\Request;
use Snorky22\ApiForge\Web\Response;
use Snorky22\ApiForge\Web\WebApp;
use Snorky22\ApiForge\Web\WebConfig;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * The form of a hand-written resource runs api-forge:make:resource. The runner here is the real command (in the test
 * kernel, writing to a temporary project), so that the options the form builds are the ones the command accepts.
 */
final class MakeResourceWebTest extends KernelTestCase
{
    private const HOST = '127.0.0.1:8765';

    private string $project;

    /** @var list<list<string>> */
    private array $commands = [];

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir().'/api-forge-web-resource-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->project.'/config/api');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    private function app(bool $real = true): WebApp
    {
        $command = (new Application(self::bootKernel()))->find('api-forge:make:resource');
        $runner = new class($command, $this->project, $real, $this->commands) extends CommandRunner {
            public function __construct(private readonly object $command, private readonly string $project, private readonly bool $real, private array &$commands)
            {
            }

            public function run(array $command, string $cwd, int $timeout = 60): array
            {
                $this->commands[] = $command;
                if (!$this->real) {
                    return [0, "stub\n"];
                }
                // ["php", "bin/console", "api-forge:make:resource", ...arguments]: what follows the console, in the temporary
                // project (the application's definition takes the command name as its first argument)
                $arguments = \array_slice($command, 2);
                $output = new BufferedOutput();
                $input = new ArgvInput(['console', ...array_diff($arguments, ['--no-ansi', '--no-interaction']), '--output='.$this->project]);
                // --no-interaction is read by the Application, which this test does not run
                $input->setInteractive(false);
                $code = $this->command->run($input, $output);

                return [$code, $output->fetch()];
            }
        };

        return new WebApp(new WebConfig($this->project, $this->project.'/config/api', 'App\\Api', 'src/Api', 'config/packages', ['php', 'bin/console'], 'secret', [self::HOST]), $runner);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(WebApp $app, array $data): Response
    {
        return $app->handle(new Request('POST', '/resource', [], $data + ['_token' => $app->token()], self::HOST));
    }

    public function testTheFormIsOnTheHomePageAndAnswers(): void
    {
        $app = $this->app();
        $home = $app->handle(new Request('GET', '/', [], [], self::HOST))->body;
        $form = $app->handle(new Request('GET', '/resource', [], [], self::HOST));

        self::assertStringContainsString('href="/resource">New hand-written resource', $home);
        self::assertSame(200, $form->status);
        foreach (['name="class"', 'name="actions[]" value="list" checked', 'name="actions[]" value="delete">', 'value="x-api-key"', 'value="per-call"'] as $expected) {
            self::assertStringContainsString($expected, $form->body);
        }
    }

    public function testMakesAResourceWithAKeyInAHeader(): void
    {
        $app = $this->app();

        $response = $this->post($app, ['class' => 'Exa\Search', 'endpoint' => 'api.exa.ai/search', 'actions' => ['list'], 'key_origin' => 'global', 'key_sent' => 'x-api-key', 'key_provider' => '1']);

        self::assertStringContainsString('The command ran.', $response->body);
        self::assertStringContainsString('Written:', $response->body);
        self::assertStringContainsString('api-forge:make:resource', $response->body);
        $client = Yaml::parseFile($this->project.'/test-API/config/packages/exa_client.yaml')['framework']['http_client']['scoped_clients']['exa.client'];
        self::assertSame(['x-api-key' => '%env(api_key:EXA_API_KEY)%'], $client['headers']);
        self::assertFileExists($this->project.'/test-API/src/API/Exa/Search.php');
        self::assertFileExists($this->project.'/test-API/src/API/Exa/ExaApiKeyProvider.php');
        self::assertStringContainsString('implements Listable', (string) file_get_contents($this->project.'/test-API/src/API/Exa/Search.php'));
        // No key is asked or written here
        self::assertFileDoesNotExist($this->project.'/.env.local');
    }

    public function testAKeyPerCallWritesAClientWithoutKey(): void
    {
        $app = $this->app();

        $response = $this->post($app, ['class' => 'Acme\Orders', 'actions' => ['list', 'get'], 'key_origin' => 'per-call', 'key_sent' => 'header', 'key_header' => 'X-Acme-Token', 'key_env' => 'IGNORED', 'key_provider' => '1']);

        self::assertStringContainsString('The command ran.', $response->body);
        $client = Yaml::parseFile($this->project.'/test-API/config/packages/acme_client.yaml')['framework']['http_client']['scoped_clients']['acme.client'];
        self::assertSame(['base_uri' => '%env(ACME_BASE_URI)%'], $client);
        self::assertFileDoesNotExist($this->project.'/test-API/src/API/Acme/AcmeApiKeyProvider.php');
        self::assertStringContainsString("['headers' => ['X-Acme-Token' => \$key]]", html_entity_decode($response->body, \ENT_QUOTES));
    }

    public function testTheVariableAndNoProviderOptionsGoToTheCommand(): void
    {
        $app = $this->app(false);

        $this->post($app, ['class' => 'Paddle\Prices', 'endpoint' => 'api.paddle.com/prices', 'path' => 'prices', 'client' => 'paddle.client', 'envelope' => 'data', 'docs' => 'https://docs.test', 'actions' => ['get', 'list'], 'key_origin' => 'global', 'key_sent' => 'bearer', 'key_env' => 'MY_TOKEN', 'key_provider' => '']);

        self::assertSame([
            'php', 'bin/console', 'api-forge:make:resource', 'Paddle\Prices',
            '--endpoint=api.paddle.com/prices', '--path=prices', '--envelope=data', '--docs=https://docs.test', '--client=paddle.client',
            '--actions=list,get', '--key-env=MY_TOKEN', '--no-key-provider', '--no-ansi', '--no-interaction',
        ], $this->commands[0]);

        // No action: none (the command would default to list,get otherwise)
        $this->post($app, ['class' => 'Paddle\Prices']);
        self::assertContains('--actions=', $this->commands[1]);
    }

    public function testWhatIsNotAnAnswerIsRefusedBeforeAnythingRuns(): void
    {
        $app = $this->app(false);

        foreach ([
            ['class' => '--help'],
            ['class' => 'lower\case'],
            ['class' => 'Paddle\Prices', 'client' => 'a b'],
            ['class' => 'Paddle\Prices', 'key_env' => 'not valid'],
            ['class' => 'Paddle\Prices', 'key_sent' => 'header', 'key_header' => 'x api key'],
            ['class' => 'Paddle\Prices', 'key_sent' => 'header', 'key_header' => ''],
        ] as $data) {
            $response = $this->post($app, $data);
            self::assertStringContainsString('alert-danger', $response->body, json_encode($data));
        }
        self::assertSame([], $this->commands, 'nothing ran');

        // A value that looks like an option stays the value of its own option
        $this->post($app, ['class' => 'Paddle\Prices', 'endpoint' => '--output=/tmp/elsewhere']);
        self::assertContains('--endpoint=--output=/tmp/elsewhere', $this->commands[0]);
        self::assertNotContains('--output=/tmp/elsewhere', $this->commands[0]);
    }

    public function testTheFailureOfTheCommandIsShown(): void
    {
        $app = $this->app();

        $response = $this->post($app, ['class' => 'Acme\Orders', 'endpoint' => 'orders']);

        self::assertStringContainsString('The command failed (exit code 1)', $response->body);
        self::assertStringContainsString('is not an endpoint URL', $response->body);
    }

    public function testThePostNeedsTheToken(): void
    {
        $app = $this->app(false);

        self::assertSame(403, $app->handle(new Request('POST', '/resource', [], ['class' => 'Acme\Orders'], self::HOST))->status);
        self::assertSame([], $this->commands);
    }
}
