<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle;

use SiGi\Ragflow\Endpoint\ApiVersion;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Configuration root: "si_gi_ragflow".
 */
final class SiGiRagflowBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('base_url')
                    ->info('URL of your RAGFlow instance, e.g. https://ragflow.example.com')
                    ->isRequired()->cannotBeEmpty()
                ->end()
                ->scalarNode('api_key')
                    ->info('RAGFlow API key. Never exposed to the browser.')
                    ->isRequired()->cannotBeEmpty()
                ->end()
                ->enumNode('api_version')
                    ->info('"1.0" for RAGFlow >= 1.0, "legacy" for 0.x instances.')
                    ->values(array_map(static fn (ApiVersion $v): string => $v->value, ApiVersion::cases()))
                    ->defaultValue(ApiVersion::V1->value)
                ->end()
                ->arrayNode('http')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->floatNode('timeout')->defaultValue(120)->info('Idle timeout in seconds (LLM answers can be slow).')->end()
                        ->booleanNode('verify_peer')->defaultTrue()->end()
                    ->end()
                ->end()
                ->booleanNode('hide_reasoning')->defaultTrue()->info('Hide the <think> part of reasoning models.')->end()
                ->scalarNode('default_assistant')->defaultValue('default')->end()
                ->arrayNode('assistants')
                    ->info('Named assistants. The browser only knows the name, never the RAGFlow id.')
                    ->useAttributeAsKey('name')
                    ->requiresAtLeastOneElement()
                    ->arrayPrototype()
                        ->children()
                            ->enumNode('type')->values(['chat', 'agent'])->defaultValue('chat')->end()
                            ->scalarNode('id')->isRequired()->cannotBeEmpty()->info('Chat assistant id or agent id in RAGFlow.')->end()
                            ->scalarNode('title')->defaultNull()->end()
                            ->scalarNode('welcome_message')->defaultNull()->end()
                            ->scalarNode('placeholder')->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('security')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('role')->defaultNull()->info('e.g. ROLE_USER. Requires symfony/security-bundle.')->end()
                        ->integerNode('max_question_length')->defaultValue(4000)->min(1)->end()
                    ->end()
                ->end()
                ->arrayNode('widget')
                    ->info('Default widget options, overridable per call in Twig. Null texts use the translations.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('title')->defaultNull()->end()
                        ->scalarNode('welcome_message')->defaultNull()->end()
                        ->scalarNode('placeholder')->defaultNull()->end()
                        ->enumNode('mode')->values(['floating', 'inline'])->defaultValue('floating')->end()
                        ->enumNode('position')->values(['bottom-right', 'bottom-left'])->defaultValue('bottom-right')->end()
                        ->scalarNode('primary_color')->defaultValue('#2563eb')->end()
                        ->booleanNode('show_references')->defaultTrue()->end()
                        ->booleanNode('stream')->defaultTrue()->end()
                        ->booleanNode('open')->defaultFalse()->info('Floating mode: open the panel on page load.')->end()
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $c): bool => !isset($c['assistants'][$c['default_assistant']]))
                ->thenInvalid('si_gi_ragflow.default_assistant must reference a key of si_gi_ragflow.assistants.')
            ->end();
    }

    /**
     * Symfony UX convention: exposes assets/src to AssetMapper as "@si-gi/ragflow-bundle",
     * so that assets/controllers.json can load the Stimulus controller and its CSS.
     * With Webpack Encore, the same files are installed through npm instead.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$this->isAssetMapperAvailable($builder)) {
            return;
        }

        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [$this->getPath().'/assets/src' => '@si-gi/ragflow-bundle'],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('si_gi_ragflow.base_url', $config['base_url'])
            ->set('si_gi_ragflow.api_key', $config['api_key'])
            ->set('si_gi_ragflow.http.timeout', $config['http']['timeout'])
            ->set('si_gi_ragflow.http.verify_peer', $config['http']['verify_peer'])
            ->set('si_gi_ragflow.hide_reasoning', $config['hide_reasoning'])
            ->set('si_gi_ragflow.default_assistant', $config['default_assistant'])
            ->set('si_gi_ragflow.assistants', $config['assistants'])
            ->set('si_gi_ragflow.security.role', $config['security']['role'])
            ->set('si_gi_ragflow.security.max_question_length', $config['security']['max_question_length'])
            ->set('si_gi_ragflow.widget', $config['widget']);

        $container->import('../config/services.php');

        // One class per API version (open/closed): only the matching one is registered.
        $container->services()->get('si_gi_ragflow.endpoints')
            ->class(ApiVersion::from($config['api_version'])->endpoints()::class);
    }

    private function isAssetMapperAvailable(ContainerBuilder $builder): bool
    {
        if (!interface_exists(AssetMapperInterface::class)) {
            return false;
        }

        // Same check as symfony/stimulus-bundle: AssetMapper has its own bundle since Symfony 8.2,
        // and was configured by FrameworkBundle before.
        $bundlesMetadata = $builder->getParameter('kernel.bundles_metadata');
        if (!\is_array($bundlesMetadata) || !isset($bundlesMetadata['FrameworkBundle']['path']) || !\is_string($bundlesMetadata['FrameworkBundle']['path'])) {
            return false;
        }

        return isset($bundlesMetadata['AssetMapperBundle'])
            || is_file($bundlesMetadata['FrameworkBundle']['path'].'/Resources/config/asset_mapper.php');
    }
}
