<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Unit\DashboardSearch;

use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTarget;
use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetProviderInterface;
use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetResolver;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class DashboardSearchTargetResolverTest extends TestCase
{
    public function testResolvesTheTargetsOfEveryProviderInOrder(): void
    {
        $resolver = new DashboardSearchTargetResolver([
            $this->createProvider(['a', 'b']),
            $this->createProvider(['c']),
        ], new RequestStack());

        self::assertSame(['a', 'b', 'c'], array_map(static fn (DashboardSearchTarget $target): string => $target->key, $resolver->resolve()));
    }

    public function testResolvesNoTargetWithoutProvider(): void
    {
        self::assertSame([], new DashboardSearchTargetResolver([], new RequestStack())->resolve());
    }

    public function testFindsATargetByItsKey(): void
    {
        $resolver = new DashboardSearchTargetResolver([$this->createProvider(['a', 'b'])], new RequestStack());

        self::assertSame('b', $resolver->find('b')?->key);
        self::assertNull($resolver->find('unknown'));
        self::assertNull($resolver->find(''));
    }

    /**
     * @param list<class-string> $dashboards
     * @param list<string>       $expectedKeys
     */
    #[DataProvider('provideDashboardRestrictions')]
    public function testResolvesTargetsOnlyInTheConfiguredDashboards(array $dashboards, ?string $currentDashboard, array $expectedKeys): void
    {
        $requestStack = new RequestStack();
        if (null !== $currentDashboard) {
            $requestStack->push(new Request(attributes: [EA::DASHBOARD_CONTROLLER_FQCN => $currentDashboard]));
        }
        $resolver = new DashboardSearchTargetResolver([$this->createProvider(['a'])], $requestStack, $dashboards);

        self::assertSame($expectedKeys, array_map(static fn (DashboardSearchTarget $target): string => $target->key, $resolver->resolve()));
        self::assertSame([] === $expectedKeys, null === $resolver->find('a'));
    }

    /**
     * @return iterable<string, array{list<class-string>, ?string, list<string>}>
     */
    public static function provideDashboardRestrictions(): iterable
    {
        yield 'no restriction' => [[], FixtureDashboardController::class, ['a']];
        yield 'no restriction, outside any dashboard' => [[], null, ['a']];
        yield 'current dashboard allowed' => [[FixtureDashboardController::class], FixtureDashboardController::class, ['a']];
        yield 'current dashboard not allowed' => [[\stdClass::class], FixtureDashboardController::class, []];
        yield 'restricted, outside any dashboard' => [[FixtureDashboardController::class], null, []];
    }

    /**
     * @param list<string> $keys
     */
    private function createProvider(array $keys): DashboardSearchTargetProviderInterface
    {
        $provider = $this->createStub(DashboardSearchTargetProviderInterface::class);
        $provider->method('getTargets')->willReturnCallback(static function () use ($keys): iterable {
            foreach ($keys as $key) {
                yield new DashboardSearchTarget($key, ucfirst($key), FixtureCrudController::class);
            }
        });

        return $provider;
    }
}
