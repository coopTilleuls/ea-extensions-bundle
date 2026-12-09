<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Functional;

use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\DisabledNotificationsKernel;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * {@see DisabledNotificationsKernel} leaves the feature out of its config: its search route must
 * not exist there, or every app would expose it just by installing the bundle.
 */
final class DashboardSearchRegistrationTest extends TestCase
{
    private const string ROUTE = 'admin_ea_extensions_dashboard_search';

    public function testRouteIsCreatedUnderTheDashboardWhenEnabled(): void
    {
        self::assertSame('/admin/_ea-extensions/dashboard-search', self::routePath(new Kernel('test', false)));
    }

    public function testRouteDoesNotExistByDefault(): void
    {
        self::assertNull(self::routePath(new DisabledNotificationsKernel('test', false)));
    }

    private static function routePath(KernelInterface $kernel): ?string
    {
        $kernel->boot();

        try {
            /** @var RouterInterface $router */
            $router = $kernel->getContainer()->get('router');

            return $router->getRouteCollection()->get(self::ROUTE)?->getPath();
        } finally {
            $kernel->shutdown();
        }
    }
}
