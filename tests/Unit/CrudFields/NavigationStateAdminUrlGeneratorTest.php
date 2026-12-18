<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Unit\CrudFields;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\EasyAdmin\NavigationStateAdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class NavigationStateAdminUrlGeneratorTest extends TestCase
{
    public function testKeepsTheNavigationStateOnTheSameController(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20', 'eaColumns' => 'title,isbn', 'hiddenFilters' => ['title'], 'returnTo' => '/host', 'other' => 'x']);

        $params = $this->decode($generator->unsetAllExcept()->setController('App\\FooCrud')->setAction('detail')->generateUrl());

        self::assertSame('20', $params['itemsPerPage'] ?? null);
        self::assertSame('title,isbn', $params['eaColumns'] ?? null);
        self::assertSame(['title'], $params['hiddenFilters'] ?? null);
        self::assertSame('/host', $params['returnTo'] ?? null);
        self::assertArrayNotHasKey('other', $params);
    }

    public function testDropsTheNavigationStateOnAnotherController(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20', 'eaColumns' => 'title,isbn', 'hiddenFilters' => ['title'], 'returnTo' => '/host']);

        $params = $this->decode($generator->unsetAllExcept()->setController('App\\BarCrud')->generateUrl());

        self::assertSame(['crudControllerFqcn' => 'App\\BarCrud'], $params);
    }

    public function testWhatTheCallerSetsAfterwardsIsNotDroppedOnAnotherController(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20', 'returnTo' => '/host']);

        $params = $this->decode($generator->unsetAllExcept()->set('returnTo', '/page#tab-related')->setController('App\\BarCrud')->generateUrl());

        self::assertSame('/page#tab-related', $params['returnTo'] ?? null);
        self::assertArrayNotHasKey('itemsPerPage', $params);
    }

    public function testParametersTheCallerAskedToKeepAreNeverDropped(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20']);

        $params = $this->decode($generator->unsetAllExcept('itemsPerPage')->setController('App\\BarCrud')->generateUrl());

        self::assertSame('20', $params['itemsPerPage'] ?? null);
    }

    public function testUnsafeReturnToIsDropped(): void
    {
        $generator = $this->generator(['returnTo' => 'https://evil.example']);

        self::assertArrayNotHasKey('returnTo', $this->decode($generator->unsetAllExcept()->setController('App\\FooCrud')->generateUrl()));
    }

    public function testInsideAnEmbedReturnToReceivesTheEmbedListState(): void
    {
        $generator = $this->generator(
            ['returnTo' => '/host?page=2#tab-related'],
            new Request(['embedKey' => 'Related', 'page' => '3', 'sort' => ['title' => 'ASC'], 'cleanLayout' => '1', 'itemsPerPage' => '20']),
        );

        $params = $this->decode($generator->unsetAllExcept()->setController('App\\FooCrud')->generateUrl());

        self::assertSame('/host?page=2&embeds%5BRelated%5D%5Bpage%5D=3&embeds%5BRelated%5D%5Bsort%5D%5Btitle%5D=ASC&embeds%5BRelated%5D%5BitemsPerPage%5D=20#tab-related', $params['returnTo'] ?? null);
    }

    public function testResetForgetsWhatAnAbandonedBuilderRecorded(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20']);
        $generator->unsetAllExcept();

        $generator->reset();
        $params = $this->decode($generator->setController('App\\BarCrud')->set('itemsPerPage', '50')->generateUrl());

        self::assertSame('50', $params['itemsPerPage'] ?? null);
    }

    public function testSetRouteForgetsTheCarriedParameters(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20']);
        $generator->unsetAllExcept();

        $params = $this->decode($generator->setRoute('app_custom')->set('itemsPerPage', '50')->setController('App\\BarCrud')->generateUrl());

        self::assertSame('50', $params['itemsPerPage'] ?? null);
    }

    public function testUnsetAllForgetsTheCarriedParameters(): void
    {
        $generator = $this->generator(['itemsPerPage' => '20']);
        $generator->unsetAllExcept();

        $params = $this->decode($generator->unsetAll()->setController('App\\BarCrud')->set('itemsPerPage', '50')->generateUrl());

        self::assertSame('50', $params['itemsPerPage'] ?? null);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function generator(array $params, ?Request $request = null): NavigationStateAdminUrlGenerator
    {
        $requestStack = new RequestStack();
        $requestStack->push($request ?? new Request());

        return new NavigationStateAdminUrlGenerator(
            new InMemoryAdminUrlGenerator([EA::CRUD_CONTROLLER_FQCN => 'App\\FooCrud', ...$params]),
            $requestStack,
            'itemsPerPage',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $url): array
    {
        return json_decode($url, true, flags: \JSON_THROW_ON_ERROR);
    }
}

/**
 * Keeps route parameters in memory and "generates" them as JSON, like EasyAdmin's generator
 * minus the routing.
 */
final class InMemoryAdminUrlGenerator implements AdminUrlGeneratorInterface
{
    /**
     * @param array<string, mixed> $params
     */
    public function __construct(private array $params)
    {
    }

    public function setDashboard(string $dashboardControllerFqcn): AdminUrlGeneratorInterface
    {
        return $this;
    }

    public function setController(string $crudControllerFqcn): AdminUrlGeneratorInterface
    {
        return $this->set(EA::CRUD_CONTROLLER_FQCN, $crudControllerFqcn);
    }

    public function setAction(string $action): AdminUrlGeneratorInterface
    {
        return $this->set(EA::CRUD_ACTION, $action);
    }

    public function setRoute(string $routeName, array $routeParameters = []): AdminUrlGeneratorInterface
    {
        return $this;
    }

    public function setEntityId(mixed $entityId): AdminUrlGeneratorInterface
    {
        return $this->set(EA::ENTITY_ID, $entityId);
    }

    public function get(string $paramName): mixed
    {
        return $this->params[$paramName] ?? null;
    }

    public function set(string $paramName, mixed $paramValue): AdminUrlGeneratorInterface
    {
        $this->params[$paramName] = $paramValue;

        return $this;
    }

    public function setAll(array $routeParameters): AdminUrlGeneratorInterface
    {
        $this->params = [...$this->params, ...$routeParameters];

        return $this;
    }

    public function unset(string $paramName): AdminUrlGeneratorInterface
    {
        unset($this->params[$paramName]);

        return $this;
    }

    public function unsetAll(): AdminUrlGeneratorInterface
    {
        $this->params = [];

        return $this;
    }

    public function unsetAllExcept(string ...$namesOfParamsToKeep): AdminUrlGeneratorInterface
    {
        $this->params = array_intersect_key($this->params, array_flip($namesOfParamsToKeep));

        return $this;
    }

    public function generateUrl(): string
    {
        return json_encode($this->params, \JSON_THROW_ON_ERROR);
    }
}
