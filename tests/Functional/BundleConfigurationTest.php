<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Tests\Functional;

use PHPUnit\Framework\TestCase;
use SiGi\Ragflow\CatalogClientInterface;
use SiGi\Ragflow\ConversationClientInterface;
use SiGi\Ragflow\Endpoint\LegacyEndpoints;
use SiGi\Ragflow\Endpoint\V1Endpoints;
use SiGi\RagflowBundle\Conversation\SessionConversationStore;
use SiGi\RagflowBundle\Tests\Fixtures\TestKernel;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class BundleConfigurationTest extends TestCase
{
    public function testDefaultServices(): void
    {
        $container = $this->boot([]);

        self::assertInstanceOf(V1Endpoints::class, $container->get('si_gi_ragflow.endpoints'));
        self::assertInstanceOf(ConversationClientInterface::class, $container->get('si_gi_ragflow.conversation_client'));
        self::assertInstanceOf(CatalogClientInterface::class, $container->get('si_gi_ragflow.catalog_client'));
        self::assertInstanceOf(SessionConversationStore::class, $container->get('si_gi_ragflow.conversation_store'));
    }

    public function testLegacyApiVersion(): void
    {
        self::assertInstanceOf(LegacyEndpoints::class, $this->boot(['api_version' => 'legacy'])->get('si_gi_ragflow.endpoints'));
    }

    public function testDefaultAssistantMustExist(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->boot(['default_assistant' => 'nope']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config): ContainerInterface
    {
        $kernel = new TestKernel('test', true, $config);
        $kernel->boot();

        return $kernel->getContainer()->get('test.service_container');
    }
}
