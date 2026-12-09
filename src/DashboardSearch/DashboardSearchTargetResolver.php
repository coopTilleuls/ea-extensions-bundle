<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;

final class DashboardSearchTargetResolver
{
    /**
     * @param iterable<DashboardSearchTargetProviderInterface> $providers
     * @param list<class-string>                               $dashboards empty: every dashboard
     */
    public function __construct(
        #[AutowireIterator(DashboardSearchTargetProviderInterface::class)]
        private readonly iterable $providers,
        private readonly RequestStack $requestStack,
        #[Autowire(param: 'coop_tilleuls_ea_extensions.dashboard_search.dashboards')]
        private readonly array $dashboards = [],
    ) {
    }

    /**
     * @return list<DashboardSearchTarget>
     */
    public function resolve(): array
    {
        if (!$this->isCurrentDashboardSearchable()) {
            return [];
        }

        $targets = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->getTargets() as $target) {
                $targets[] = $target;
            }
        }

        return $targets;
    }

    public function find(string $key): ?DashboardSearchTarget
    {
        return array_find($this->resolve(), static fn (DashboardSearchTarget $target): bool => $target->key === $key);
    }

    private function isCurrentDashboardSearchable(): bool
    {
        return [] === $this->dashboards
            || \in_array($this->requestStack->getMainRequest()?->attributes->get(EA::DASHBOARD_CONTROLLER_FQCN), $this->dashboards, true);
    }
}
