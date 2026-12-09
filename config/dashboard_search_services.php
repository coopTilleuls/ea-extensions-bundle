<?php

declare(strict_types=1);

use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\Controller\DashboardSearchController;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
    ;

    $services->load('CoopTilleuls\\Bundle\\EAExtensionsBundle\\DashboardSearch\\', __DIR__.'/../src/DashboardSearch/')
        ->exclude([
            __DIR__.'/../src/DashboardSearch/Controller',
            __DIR__.'/../src/DashboardSearch/DashboardSearchTarget.php',
        ])
    ;

    $services->set(DashboardSearchController::class)
        ->tag('controller.service_arguments')
        ->public()
    ;
};
