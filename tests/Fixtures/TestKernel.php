<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Tests\Fixtures;

use SiGi\RagflowBundle\SiGiRagflowBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\AssetMapper\AssetMapperBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\StimulusBundle\StimulusBundle;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $ragflowConfig merged into the default test configuration
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly array $ragflowConfig = [])
    {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        if (class_exists(AssetMapperBundle::class)) {
            yield new AssetMapperBundle(); // Symfony >= 8.2
        }
        yield new TwigBundle();
        yield new StimulusBundle();
        yield new SiGiRagflowBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/si-gi-ragflow-bundle-tests/cache/'.md5(__DIR__.serialize($this->ragflowConfig));
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/si-gi-ragflow-bundle-tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test',
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'http_client' => ['mock_response_factory' => FakeRagflowServer::class],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
            'asset_mapper' => ['paths' => ['assets/']],
        ]);
        $container->extension('si_gi_ragflow', array_replace_recursive([
            'base_url' => 'https://rag.example.com',
            'api_key' => 'test-key',
            'assistants' => [
                'default' => ['id' => 'secret-chat-id', 'title' => 'Support'],
                'rh' => ['type' => 'agent', 'id' => 'agent-1'],
            ],
        ], $this->ragflowConfig));

        $services = $container->services();
        $services->set(FakeRagflowServer::class)->public();
        $services->set(HomeController::class)->autowire()->public()->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@SiGiRagflowBundle/config/routes.php')->prefix('/ragflow');
        $routes->add('home', '/{_locale}')->controller(HomeController::class)->defaults(['_locale' => 'en']);
    }
}
