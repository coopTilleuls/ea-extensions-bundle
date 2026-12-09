<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Functional;

use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\DashboardSearchOtherDashboardKernel;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class DashboardSearchOtherDashboardTest extends AbstractFunctionalTestCase
{
    protected static function getKernelClass(): string
    {
        return DashboardSearchOtherDashboardKernel::class;
    }

    public function testFormIsNotRenderedInADashboardOutsideTheConfiguredOnes(): void
    {
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));

        $this->client->request('GET', '/admin/dashboard-search-page');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form.ea-extensions-dashboard-search');
    }

    public function testSearchIsNotFoundInADashboardOutsideTheConfiguredOnes(): void
    {
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));

        $this->client->request('GET', '/admin/_ea-extensions/dashboard-search', ['target' => 'fixtures', 'query' => 'foo']);

        self::assertResponseStatusCodeSame(404);
    }
}
