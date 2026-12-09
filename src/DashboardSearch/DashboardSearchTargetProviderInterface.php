<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface DashboardSearchTargetProviderInterface
{
    /**
     * @return iterable<DashboardSearchTarget> only the targets the current user may search in
     */
    public function getTargets(): iterable;
}
