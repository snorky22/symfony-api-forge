<?php

namespace Snorky22\ApiForge\Tests\Dev\Rest;

use PHPUnit\Framework\TestCase;
use Snorky22\ApiForge\Dev\Rest\ResourceMaker;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

final class ResourceMakerTest extends TestCase
{
    public function testDefaults(): void
    {
        $maker = new ResourceMaker();

        self::assertSame('license-keys', $maker->defaultPath('App\Api\LemonSqueezy\LicenseKeys'));
        self::assertSame('lemon_squeezy.client', $maker->defaultClient('LemonSqueezy\LicenseKeys'));
        self::assertSame('search.client', $maker->defaultClient('Search'));
        self::assertSame('Price', $maker->itemType('Paddle\Prices'));
        self::assertSame('Category', $maker->itemType('Categories'));
        self::assertSame('SearchItem', $maker->itemType('Kagi\Search'));
    }

    public function testFullResourceWithEnvelope(): void
    {
        $code = (new ResourceMaker())->make('App\Api\Unsplash\Collections', 'collections', 'unsplash.client', ['delete', 'list', 'get', 'create', 'update'], 'data', 'https://unsplash.com/documentation#collections');

        self::assertStringContainsString("namespace App\\Api\\Unsplash;\n", $code);
        self::assertStringContainsString(" * @see https://unsplash.com/documentation#collections\n", $code);
        self::assertStringContainsString(" * @implements Listable<array{data: list<Collection>, ...}>\n", $code);
        self::assertStringContainsString(" * @implements Updatable<CollectionChanges, array{data: Collection, ...}>\n", $code);
        self::assertStringContainsString('final class Collections extends AbstractRestResource implements Listable, Readable, Creatable, Updatable, Deletable', $code);
        self::assertStringContainsString("    use Creates;\n    use Deletes;\n    use Lists;\n    use Reads;\n    use Updates;\n", $code);
        self::assertStringContainsString("#[Autowire(service: 'unsplash.client')]", $code);
        self::assertStringContainsString("        return 'collections';\n", $code);
    }

    public function testNoAction(): void
    {
        $code = (new ResourceMaker())->make('Search', 'search', 'kagi.client', []);

        self::assertStringNotContainsString('namespace', $code);
        self::assertStringNotContainsString('@implements', $code);
        self::assertStringContainsString("final class Search extends AbstractRestResource\n{\n    public function __construct", $code);
    }

    public function testTheCodeIsValidPhp(): void
    {
        $code = (new ResourceMaker())->make('App\Api\Probe\Widgets', 'widgets', 'probe.client', array_keys(ResourceMaker::ACTIONS), 'data');
        $file = tempnam(sys_get_temp_dir(), 'api-forge-maker-');
        file_put_contents($file, $code);

        try {
            require $file;
        } finally {
            unlink($file);
        }

        self::assertTrue(class_exists('App\Api\Probe\Widgets', false));
    }

    public function testAddingActionsGivesWhatMakeWrites(): void
    {
        $maker = new ResourceMaker();
        $code = $maker->make('App\API\Paddle\Prices', 'prices', 'paddle.client', ['list'], 'data');

        self::assertSame(['list'], $maker->implementedActions($code));
        self::assertSame('data', $maker->envelopeOf($code));
        self::assertSame(
            $maker->make('App\API\Paddle\Prices', 'prices', 'paddle.client', ['list', 'get', 'create', 'update', 'delete'], 'data'),
            $maker->addActions($code, 'App\API\Paddle\Prices', ['delete', 'update', 'get', 'create'], 'data'),
        );
    }

    public function testAddingToAClassWithoutAction(): void
    {
        $maker = new ResourceMaker();
        $code = $maker->make('App\API\Kagi\Search', 'search', 'kagi.client', []);

        self::assertSame([], $maker->implementedActions($code));
        self::assertFalse($maker->envelopeOf($code));
        self::assertSame($maker->make('App\API\Kagi\Search', 'search', 'kagi.client', ['get']), $maker->addActions($code, 'App\API\Kagi\Search', ['get']));
    }

    public function testAddingKeepsWhatWasWrittenByHand(): void
    {
        $code = <<<'PHP'
            <?php

            namespace App\API\Paddle;

            use App\Contract\Sellable;
            use Snorky22\ApiForge\Core\Rest\AbstractRestResource;
            use Snorky22\ApiForge\Core\Rest\Readable;
            use Snorky22\ApiForge\Core\Rest\Reads;

            /**
             * @phpstan-type Price array{
             *     id: string,
             *     status: string,
             *     ...
             * }
             *
             * @implements Readable<Price>
             */
            final class Prices extends AbstractRestResource implements Readable, Sellable
            {
                use Reads;

                protected function path(): string
                {
                    return 'prices';
                }
            }

            PHP;
        $maker = new ResourceMaker();

        self::assertNull($maker->envelopeOf($code));
        $added = $maker->addActions($code, 'App\API\Paddle\Prices', ['list', 'get']);

        self::assertStringContainsString("use App\\Contract\\Sellable;\nuse Snorky22\\ApiForge\\Core\\Rest\\AbstractRestResource;\nuse Snorky22\\ApiForge\\Core\\Rest\\Listable;\nuse Snorky22\\ApiForge\\Core\\Rest\\Lists;\n", $added);
        self::assertStringContainsString(" *     ...\n * }\n *\n * @implements Readable<Price>\n * @implements Listable<list<Price>>\n */", $added);
        self::assertStringContainsString('final class Prices extends AbstractRestResource implements Listable, Readable, Sellable', $added);
        self::assertStringContainsString("    use Lists;\n    use Reads;\n\n    protected function path()", $added);
    }

    public function testAddingNeedsAnAbstractRestResource(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('does not extend AbstractRestResource');

        (new ResourceMaker())->addActions("<?php\n\nfinal class Search extends AbstractResource\n{\n}\n", 'Search', ['list']);
    }

    public function testExistingNamesToSuggest(): void
    {
        $dir = sys_get_temp_dir().'/api-forge-names-'.bin2hex(random_bytes(4));
        (new Filesystem())->dumpFile($dir.'/Paddle/Prices.php', '<?php');
        (new Filesystem())->dumpFile($dir.'/Paddle/Products.php', '<?php');
        (new Filesystem())->dumpFile($dir.'/Kagi/Search.php', '<?php');
        (new Filesystem())->dumpFile($dir.'/Paddle/notes.txt', '');

        try {
            self::assertSame(['Kagi\\', 'Kagi\\Search', 'Paddle\\', 'Paddle\\Prices', 'Paddle\\Products'], (new ResourceMaker())->existingNames($dir));
            self::assertSame([], (new ResourceMaker())->existingNames($dir.'/none'));
        } finally {
            (new Filesystem())->remove($dir);
        }
    }

    public function testEndpoints(): void
    {
        $maker = new ResourceMaker();

        self::assertSame('https://api.paddle.com/prices', $maker->normalizeEndpoint(' api.paddle.com/prices '));
        self::assertSame('https://api.paddle.com/prices', $maker->normalizeEndpoint('https://api.paddle.com/prices/{price_id}?include=product#x'));
        self::assertSame('https://api.unsplash.com/collections', $maker->normalizeEndpoint('https://api.unsplash.com/collections/:id'));
        self::assertSame('https://api.example.com:8443/v1/license-keys', $maker->normalizeEndpoint('HTTPS://API.Example.com:8443/v1/license-keys/'));
        self::assertSame('prices', $maker->pathOf('https://api.paddle.com/prices'));
        self::assertSame('license-keys', $maker->pathOf('https://api.example.com/v1/license-keys'));
        self::assertNull($maker->pathOf('https://kagi.com'));
        self::assertSame('https://api.example.com/v1/', $maker->baseUri('https://api.example.com/v1/license-keys', 'license-keys'));
        self::assertSame('https://api.example.com/', $maker->baseUri('https://api.example.com/v1/license-keys', 'v1/license-keys'));
        self::assertNull($maker->baseUri('https://api.example.com/v1/license-keys', 'keys'));
        self::assertSame('LEMON_SQUEEZY_API_KEY', $maker->envVariable('lemon_squeezy.client'));
    }

    public function testTheEndpointRecordedInTheClass(): void
    {
        $maker = new ResourceMaker();
        $code = $maker->make('App\API\Paddle\Prices', 'prices', 'paddle.client', ['list'], 'data', 'https://developer.paddle.com/api-reference/prices');

        self::assertNull($maker->endpointOf($code));
        self::assertSame('prices', $maker->pathIn($code));
        self::assertSame('paddle.client', $maker->clientIn($code));
        $with = $maker->withEndpoint($code, 'https://api.paddle.com/prices');
        self::assertSame($maker->make('App\API\Paddle\Prices', 'prices', 'paddle.client', ['list'], 'data', 'https://developer.paddle.com/api-reference/prices', 'https://api.paddle.com/prices'), $with);
        self::assertSame('https://api.paddle.com/prices', $maker->endpointOf($with));
        self::assertSame('https://sandbox-api.paddle.com/prices', $maker->endpointOf($maker->withEndpoint($with, 'https://sandbox-api.paddle.com/prices')));
        self::assertSame("<?php\n\n/**\n * Endpoint: https://x.test/a\n */\nfinal class A extends AbstractRestResource\n{\n}\n", $maker->withEndpoint("<?php\n\nfinal class A extends AbstractRestResource\n{\n}\n", 'https://x.test/a'));
    }

    public function testClientConfigurationForAKeyPerCallHasNoKeyAtAll(): void
    {
        $maker = new ResourceMaker();
        $config = Yaml::parse($maker->clientConfiguration('paddle.client', 'https://api.paddle.com/', null, true, true));

        self::assertSame(['base_uri' => '%env(PADDLE_BASE_URI)%'], $config['framework']['http_client']['scoped_clients']['paddle.client']);
        self::assertSame(['env(PADDLE_BASE_URI)' => 'https://api.paddle.com/'], $config['parameters'], 'no key variable either');
    }

    public function testAKeyPerCallClientWrittenWithoutItsBaseUriCanBeFilledInLater(): void
    {
        $maker = new ResourceMaker();
        $placeholder = $maker->clientConfiguration('paddle.client', null, null, true, true);
        $filled = $maker->withBaseUri($placeholder, 'https://api.paddle.com/');

        self::assertNotNull($filled);
        self::assertSame($maker->clientConfiguration('paddle.client', 'https://api.paddle.com/', null, true, true), $filled);
    }

    public function testClientConfigurationWithAnotherKeyVariable(): void
    {
        $maker = new ResourceMaker();
        $config = Yaml::parse($maker->clientConfiguration('paddle.client', 'https://api.paddle.com/', 'MY_PADDLE_TOKEN'));

        self::assertSame('%env(api_key:MY_PADDLE_TOKEN)%', $config['framework']['http_client']['scoped_clients']['paddle.client']['auth_bearer']);
        self::assertSame(['env(PADDLE_BASE_URI)' => 'https://api.paddle.com/', 'env(MY_PADDLE_TOKEN)' => ''], $config['parameters']);
        self::assertTrue($maker->isEnvName('MY_PADDLE_TOKEN'));
        self::assertFalse($maker->isEnvName('my-token'));
        self::assertFalse($maker->isEnvName(''));
    }

    public function testWithEnvVariable(): void
    {
        $maker = new ResourceMaker();

        self::assertSame("A_KEY=abc123\n", $maker->withEnvVariable('', 'A_KEY', 'abc123'));
        self::assertSame("OTHER=1\nA_KEY=abc\n", $maker->withEnvVariable('OTHER=1', 'A_KEY', 'abc'));
        // replaced, not duplicated; the others are kept
        self::assertSame("A=1\nA_KEY=new\nB=2\n", $maker->withEnvVariable("A=1\nA_KEY=old\nB=2\n", 'A_KEY', 'new'));
        // a name that only ends the same is not touched
        self::assertSame("XA_KEY=1\nA_KEY=v\n", $maker->withEnvVariable("XA_KEY=1\n", 'A_KEY', 'v'));
        // quoted when needed
        self::assertSame("A_KEY='a b#c'\n", $maker->withEnvVariable('', 'A_KEY', 'a b#c'));
        self::assertSame("A_KEY=\"it's \\\$x\"\n", $maker->withEnvVariable('', 'A_KEY', "it's \$x"));
        // a value with "$" or "\\" replaces a line intact
        self::assertSame("A_KEY='pa\$\$\\1'\n", $maker->withEnvVariable("A_KEY=old\n", 'A_KEY', 'pa$$\\1'));
    }

    public function testClientConfiguration(): void
    {
        $maker = new ResourceMaker();
        $placeholder = $maker->clientConfiguration('lemon_squeezy.client', null);

        self::assertSame('lemon_squeezy_client.yaml', $maker->clientFile('lemon_squeezy.client'));
        self::assertSame([
            'parameters' => ['env(LEMON_SQUEEZY_BASE_URI)' => 'https://api.example.com/', 'env(LEMON_SQUEEZY_API_KEY)' => ''],
            'framework' => ['http_client' => ['scoped_clients' => ['lemon_squeezy.client' => [
                'base_uri' => '%env(LEMON_SQUEEZY_BASE_URI)%',
                'auth_bearer' => '%env(api_key:LEMON_SQUEEZY_API_KEY)%',
            ]]]],
        ], Yaml::parse($placeholder));
        self::assertStringContainsString('# TODO: the base URI of the API', $placeholder);
        $filled = (string) $maker->withBaseUri($placeholder, 'https://api.lemonsqueezy.com/v1/');
        self::assertSame($maker->clientConfiguration('lemon_squeezy.client', 'https://api.lemonsqueezy.com/v1/'), $filled);
        self::assertNull($maker->withBaseUri($filled, 'https://elsewhere.test/'));
    }

    public function testTheFileDeclaringAClient(): void
    {
        $dir = sys_get_temp_dir().'/api-forge-clients-'.bin2hex(random_bytes(4));
        (new Filesystem())->dumpFile($dir.'/framework.yaml', "framework:\n    http_client:\n        scoped_clients:\n            'kagi.client':  # search\n                base_uri: 'https://kagi.com/api/v0/'\n");
        (new Filesystem())->dumpFile($dir.'/prod/paddle.yml', "framework:\n    http_client:\n        scoped_clients:\n            paddle.client:\n                base_uri: x\n");
        $maker = new ResourceMaker();

        try {
            self::assertSame($dir.'/framework.yaml', $maker->declaringFile($dir, 'kagi.client'));
            // config/packages/prod/: that environment only, not a declaration of the client
            self::assertNull($maker->declaringFile($dir, 'paddle.client'));
            self::assertNull($maker->declaringFile($dir, 'unsplash.client'));
            self::assertNull($maker->declaringFile($dir.'/none', 'kagi.client'));
        } finally {
            (new Filesystem())->remove($dir);
        }
    }

    public function testAnEndpointNeedsAHost(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ResourceMaker())->normalizeEndpoint('prices');
    }

    public function testUnknownAction(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown action(s): remove.');

        (new ResourceMaker())->make('Prices', 'prices', 'paddle.client', ['list', 'remove']);
    }

    public function testAKeyHeaderReplacesAuthBearer(): void
    {
        $maker = new ResourceMaker();

        $config = Yaml::parse($maker->clientConfiguration('exa.client', 'https://api.exa.ai/', null, true, false, 'x-api-key'));
        self::assertSame(
            ['base_uri' => '%env(EXA_BASE_URI)%', 'headers' => ['x-api-key' => '%env(api_key:EXA_API_KEY)%']],
            $config['framework']['http_client']['scoped_clients']['exa.client'],
        );
        self::assertArrayHasKey('env(EXA_API_KEY)', $config['parameters']);

        $plain = Yaml::parse($maker->clientConfiguration('exa.client', 'https://api.exa.ai/', 'EXA_TOKEN', false, false, 'X-Api-Key'));
        self::assertSame('%env(EXA_TOKEN)%', $plain['framework']['http_client']['scoped_clients']['exa.client']['headers']['X-Api-Key']);

        // per call: no key in the client, whatever the header
        $perCall = $maker->clientConfiguration('exa.client', 'https://api.exa.ai/', null, false, true, 'x-api-key');
        self::assertSame(['base_uri' => '%env(EXA_BASE_URI)%'], Yaml::parse($perCall)['framework']['http_client']['scoped_clients']['exa.client']);
        self::assertStringContainsString("withOptions(['headers' => ['x-api-key' => \$key]])", $perCall);
    }

    public function testHeaderNamesAndHowTheKeyIsSent(): void
    {
        $maker = new ResourceMaker();

        self::assertTrue($maker->isHeaderName('x-api-key'));
        self::assertTrue($maker->isHeaderName('X-Api-Key'));
        self::assertFalse($maker->isHeaderName('x api key'));
        self::assertFalse($maker->isHeaderName('x-api-key: abc'));
        self::assertFalse($maker->isHeaderName(''));
        self::assertSame('Authorization: Bearer <key>', $maker->keySent(null));
        self::assertSame('x-api-key: <key>', $maker->keySent('x-api-key'));
        self::assertSame("['auth_bearer' => \$key]", $maker->keyOption(null));
    }
}
