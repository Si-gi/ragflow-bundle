<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use SiGi\Ragflow\CatalogClient;
use SiGi\Ragflow\CatalogClientInterface;
use SiGi\Ragflow\ConversationClient;
use SiGi\Ragflow\ConversationClientInterface;
use SiGi\Ragflow\Endpoint\EndpointsInterface;
use SiGi\Ragflow\Endpoint\V1Endpoints;
use SiGi\Ragflow\Http\ApiTransport;
use SiGi\RagflowBundle\Assistant\AssistantRegistry;
use SiGi\RagflowBundle\Command\CheckCommand;
use SiGi\RagflowBundle\Controller\ChatController;
use SiGi\RagflowBundle\Controller\ChatPageController;
use SiGi\RagflowBundle\Conversation\ConversationStoreInterface;
use SiGi\RagflowBundle\Conversation\SessionConversationStore;
use SiGi\RagflowBundle\Security\ChatAccessChecker;
use SiGi\RagflowBundle\Twig\RagflowExtension;
use SiGi\RagflowBundle\Widget\WidgetConfigFactory;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // --- API client (si-gi/ragflow-client)
    $services->set('si_gi_ragflow.transport', ApiTransport::class)
        ->args([
            service('http_client'),
            param('si_gi_ragflow.base_url'),
            param('si_gi_ragflow.api_key'),
            param('si_gi_ragflow.http.timeout'),
            param('si_gi_ragflow.http.verify_peer'),
        ]);
    $services->alias(ApiTransport::class, 'si_gi_ragflow.transport');

    // Class replaced by SiGiRagflowBundle::loadExtension() according to "api_version".
    $services->set('si_gi_ragflow.endpoints', V1Endpoints::class);
    $services->alias(EndpointsInterface::class, 'si_gi_ragflow.endpoints');

    $services->set('si_gi_ragflow.conversation_client', ConversationClient::class)
        ->args([service('si_gi_ragflow.transport'), service('si_gi_ragflow.endpoints'), param('si_gi_ragflow.hide_reasoning')]);
    $services->alias(ConversationClientInterface::class, 'si_gi_ragflow.conversation_client');

    $services->set('si_gi_ragflow.catalog_client', CatalogClient::class)
        ->args([service('si_gi_ragflow.transport'), service('si_gi_ragflow.endpoints')]);
    $services->alias(CatalogClientInterface::class, 'si_gi_ragflow.catalog_client');

    // --- Symfony integration
    $services->set('si_gi_ragflow.assistant_registry', AssistantRegistry::class)
        ->args([param('si_gi_ragflow.assistants'), param('si_gi_ragflow.default_assistant')]);
    $services->alias(AssistantRegistry::class, 'si_gi_ragflow.assistant_registry');

    $services->set('si_gi_ragflow.conversation_store.session', SessionConversationStore::class)
        ->args([service('request_stack')]);
    $services->alias('si_gi_ragflow.conversation_store', 'si_gi_ragflow.conversation_store.session');
    $services->alias(ConversationStoreInterface::class, 'si_gi_ragflow.conversation_store');

    $services->set('si_gi_ragflow.access_checker', ChatAccessChecker::class)
        ->args([param('si_gi_ragflow.security.role'), service('security.authorization_checker')->nullOnInvalid()]);

    $services->set('si_gi_ragflow.widget_config_factory', WidgetConfigFactory::class)
        ->args([service('si_gi_ragflow.assistant_registry'), service('router'), service('translator'), param('si_gi_ragflow.widget')]);
    $services->alias(WidgetConfigFactory::class, 'si_gi_ragflow.widget_config_factory');

    $services->set('si_gi_ragflow.controller.chat', ChatController::class)
        ->public()
        ->args([
            service('si_gi_ragflow.conversation_client'),
            service('si_gi_ragflow.assistant_registry'),
            service('si_gi_ragflow.conversation_store'),
            service('si_gi_ragflow.access_checker'),
            service('translator'),
            param('si_gi_ragflow.security.max_question_length'),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('controller.service_arguments')
        ->tag('monolog.logger', ['channel' => 'si_gi_ragflow']);

    $services->set('si_gi_ragflow.controller.page', ChatPageController::class)
        ->public()
        ->args([service('si_gi_ragflow.assistant_registry'), service('si_gi_ragflow.access_checker'), service('twig')])
        ->tag('controller.service_arguments');

    $services->set('si_gi_ragflow.twig_extension', RagflowExtension::class)
        ->args([service('si_gi_ragflow.widget_config_factory')])
        ->tag('twig.extension');

    $services->set('si_gi_ragflow.command.check', CheckCommand::class)
        ->args([service('si_gi_ragflow.catalog_client'), service('si_gi_ragflow.conversation_client'), service('si_gi_ragflow.assistant_registry')])
        ->tag('console.command');
};
