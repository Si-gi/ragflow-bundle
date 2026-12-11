<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Import in your app (config/routes/si_gi_ragflow.yaml):
 *
 *   si_gi_ragflow:
 *       resource: '@SiGiRagflowBundle/config/routes.php'
 *       prefix: /ragflow
 */
return static function (RoutingConfigurator $routes): void {
    $requirements = ['assistant' => '[A-Za-z0-9_\-]+'];

    $routes->add('si_gi_ragflow_message', '/{assistant}/messages')
        ->controller('si_gi_ragflow.controller.chat::message')
        ->methods(['POST'])
        ->requirements($requirements);

    $routes->add('si_gi_ragflow_history', '/{assistant}/history')
        ->controller('si_gi_ragflow.controller.chat::history')
        ->methods(['GET'])
        ->requirements($requirements);

    $routes->add('si_gi_ragflow_reset', '/{assistant}/session')
        ->controller('si_gi_ragflow.controller.chat::reset')
        ->methods(['DELETE'])
        ->requirements($requirements);

    $routes->add('si_gi_ragflow_page', '/chat/{assistant}')
        ->controller('si_gi_ragflow.controller.page')
        ->methods(['GET'])
        ->defaults(['assistant' => null])
        ->requirements($requirements);
};
