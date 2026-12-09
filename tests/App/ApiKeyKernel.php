<?php

namespace Snorky22\ApiForge\Tests\App;

use Snorky22\ApiForge\Core\Auth\ApiKeyEnvVarProcessor;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as a real one uses the api_key env var processor, without the bundle (which may be enabled in dev
 * only): a scoped client authenticating with `%env(api_key:KEYED_API_KEY)%`, the processor registered by the
 * application, and one key provider per API, found without any alias. Requests are recorded by RequestRecorder instead of being sent.
 */
final class ApiKeyKernel extends Kernel
{
    use MicroKernelTrait;

    /** @var array<string, string> what the providers answer, by name */
    public static array $providerKeys = [];
    /** @var list<string> the names the provider was asked for */
    public static array $asked = [];

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/symfony-api-forge-tests/cache/api-key/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/symfony-api-forge-tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_client' => [
                'mock_response_factory' => RequestRecorder::class,
                'scoped_clients' => [
                    'keyed.client' => [
                        'base_uri' => 'https://api.example.com/',
                        'auth_bearer' => '%env(api_key:KEYED_API_KEY)%',
                    ],
                    'other.client' => [
                        'base_uri' => 'https://api.other.example/',
                        'auth_bearer' => '%env(api_key:OTHER_API_KEY)%',
                    ],
                ],
            ],
        ]);
        $container->parameters()->set('env(KEYED_API_KEY)', '');
        $container->parameters()->set('env(OTHER_API_KEY)', '');

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        $services->set(RequestRecorder::class)->public();
        $services->set(ApiKeyEnvVarProcessor::class);
        // No alias: any service implementing the interface is found (the attribute of the interface tags it)
        $services->set(StubApiKeyProvider::class);
        $services->set(OtherApiKeyProvider::class);
        $services->alias('test.keyed_client', 'keyed.client')->public();
        $services->alias('test.other_client', 'other.client')->public();
    }
}
