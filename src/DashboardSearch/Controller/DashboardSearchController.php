<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\Controller;

use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetResolver;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Router\AdminRouteGeneratorInterface;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminRouteGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An admin route rather than a plain route: EasyAdmin then creates it under every dashboard, and
 * the redirect stays in the dashboard the search was submitted from, which AdminUrlGenerator
 * cannot guess on its own when the app has several dashboards.
 */
#[AdminRoute('/_ea-extensions/dashboard-search', name: 'ea_extensions_dashboard_search', options: ['methods' => ['GET']])]
final class DashboardSearchController
{
    public function __construct(
        private readonly DashboardSearchTargetResolver $targetResolver,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        // EasyAdmin registers it under its class name only, without an alias for the interface
        #[Autowire(service: AdminRouteGenerator::class)]
        private readonly AdminRouteGeneratorInterface $adminRouteGenerator,
    ) {
    }

    public function __invoke(
        Request $request,
        #[MapQueryParameter]
        string $target = '',
        #[MapQueryParameter]
        string $query = '',
    ): RedirectResponse {
        $searchTarget = $this->targetResolver->find($target)
            ?? throw new NotFoundHttpException(\sprintf('No dashboard search target "%s" is available.', $target));

        // Without an index route in this dashboard, AdminUrlGenerator would silently fall back to
        // the dashboard's home page.
        $dashboardFqcn = $request->attributes->getString(EA::DASHBOARD_CONTROLLER_FQCN);
        if (null === $this->adminRouteGenerator->findRouteName($dashboardFqcn, $searchTarget->crudControllerFqcn, Action::INDEX)) {
            throw new \LogicException(\sprintf('The dashboard search target "%s" points to "%s", which has no index page in the "%s" dashboard.', $searchTarget->key, $searchTarget->crudControllerFqcn, $dashboardFqcn));
        }

        $urlGenerator = $this->adminUrlGenerator
            ->unsetAll()
            ->setController($searchTarget->crudControllerFqcn)
            ->setAction(Action::INDEX)
        ;

        foreach ($searchTarget->queryParameters as $name => $value) {
            $urlGenerator->set($name, $value);
        }

        $query = trim($query);
        if ('' !== $query) {
            $urlGenerator->set(EA::QUERY, $query);
        }

        return new RedirectResponse($urlGenerator->generateUrl());
    }
}
