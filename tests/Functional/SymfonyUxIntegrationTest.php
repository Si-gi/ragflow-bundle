<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Tests\Functional;

use SiGi\RagflowBundle\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\StimulusBundle\AssetMapper\ControllersMapGenerator;

/**
 * The widget's Stimulus controller and CSS must be found by StimulusBundle + AssetMapper
 * from the application's assets/controllers.json, as for any Symfony UX package.
 */
final class SymfonyUxIntegrationTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testControllerAndCssAreMappedFromControllersJson(): void
    {
        self::bootKernel();
        $generator = self::getContainer()->get('stimulus.asset_mapper.controllers_map_generator');
        self::assertInstanceOf(ControllersMapGenerator::class, $generator);

        $controllers = $generator->getControllersMap();

        self::assertArrayHasKey('si-gi--ragflow-bundle--chat', $controllers);
        $controller = $controllers['si-gi--ragflow-bundle--chat'];
        self::assertSame('@si-gi/ragflow-bundle/controller.js', $controller->asset->logicalPath);
        self::assertFalse($controller->isLazy);
        self::assertCount(1, $controller->autoImports);
        self::assertStringEndsWith('assets/src/ragflow-chat.css', $controller->autoImports[0]->path);
    }
}
