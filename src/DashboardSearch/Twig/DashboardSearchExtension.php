<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\Twig;

use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetResolver;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class DashboardSearchExtension extends AbstractExtension
{
    public function __construct(
        private readonly DashboardSearchTargetResolver $targetResolver,
    ) {
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('ea_extensions_dashboard_search_targets', $this->targetResolver->resolve(...)),
        ];
    }
}
