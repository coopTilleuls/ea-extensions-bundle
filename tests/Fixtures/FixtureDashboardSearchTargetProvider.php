<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures;

use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTarget;
use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetProviderInterface;
use CoopTilleuls\Bundle\EAExtensionsBundle\MenuOverrides\MenuItemTag;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Bundle\SecurityBundle\Security;

final class FixtureDashboardSearchTargetProvider implements DashboardSearchTargetProviderInterface
{
    public const array TITLE_FILTER = ['title' => ['comparison' => '=', 'value' => 'foo']];
    public const string UNROUTED_TARGET_ROLE = 'ROLE_UNROUTED_TARGET';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function getTargets(): iterable
    {
        if (null === $this->security->getUser()) {
            return;
        }

        yield new DashboardSearchTarget('fixtures', 'Fixtures', FixtureCrudController::class);

        if ($this->security->isGranted('ROLE_ADMIN')) {
            yield new DashboardSearchTarget('filtered', 'Filtered fixtures', FixtureCrudController::class, [
                EA::FILTERS => self::TITLE_FILTER,
                MenuItemTag::QUERY_PARAMETER => 'filtered',
            ]);
        }

        if ($this->security->isGranted(self::UNROUTED_TARGET_ROLE)) {
            yield new DashboardSearchTarget('unrouted', 'Not a CRUD controller', \stdClass::class);
        }
    }
}
