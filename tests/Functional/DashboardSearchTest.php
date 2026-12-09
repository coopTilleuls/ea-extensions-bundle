<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Functional;

use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureEntity;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureDashboardSearchTargetProvider;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class DashboardSearchTest extends AbstractFunctionalTestCase
{
    private const string PAGE_PATH = '/admin/dashboard-search-page';
    private const string SEARCH_PATH = '/admin/_ea-extensions/dashboard-search';
    private const string FORM = 'form.ea-extensions-dashboard-search';

    public function testFormListsTheTargetsOfTheCurrentUser(): void
    {
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));

        $crawler = $this->client->request('GET', self::PAGE_PATH);

        self::assertResponseIsSuccessful();
        self::assertSame(['fixtures', 'filtered'], $crawler->filter(self::FORM.' select[name="target"] option')->each(
            static fn ($option): string => (string) $option->attr('value'),
        ));
        self::assertSame(self::SEARCH_PATH, $crawler->filter(self::FORM)->attr('action'));
        self::assertSelectorExists(self::FORM.' input[name="query"][placeholder="Title, description…"]');
    }

    public function testTargetsDependOnTheCurrentUser(): void
    {
        $this->client->loginUser(new InMemoryUser('user', 'user', ['ROLE_USER']));

        $crawler = $this->client->request('GET', self::PAGE_PATH);

        self::assertSame(['fixtures'], $crawler->filter(self::FORM.' select[name="target"] option')->each(
            static fn ($option): string => (string) $option->attr('value'),
        ));
    }

    public function testFormIsNotRenderedWithoutAnyTarget(): void
    {
        $this->client->request('GET', self::PAGE_PATH);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(self::FORM);
    }

    /**
     * @param array<string, mixed> $expectedExtraParameters
     */
    #[DataProvider('provideSearches')]
    public function testSearchRedirectsToTheTargetIndex(string $target, string $query, array $expectedExtraParameters): void
    {
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));

        $this->client->request('GET', self::SEARCH_PATH, ['target' => $target, 'query' => $query]);

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertSame(parse_url($this->crudUrl(FixtureCrudController::class), \PHP_URL_PATH), parse_url($location, \PHP_URL_PATH));
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $parameters);
        self::assertEquals($expectedExtraParameters, $parameters);
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'query' => ['fixtures', 'foo', ['query' => 'foo']];
        yield 'trimmed query' => ['fixtures', '  foo  ', ['query' => 'foo']];
        yield 'blank query: index without search' => ['fixtures', '   ', []];
        yield 'extra parameters of the target' => ['filtered', 'foo', [
            'filters' => FixtureDashboardSearchTargetProvider::TITLE_FILTER,
            'menuEntry' => 'filtered',
            'query' => 'foo',
        ]];
    }

    public function testSearchedIndexAppliesTheQuery(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        foreach (['Needle', 'Haystack'] as $title) {
            $entity = new FixtureEntity();
            $entity->setTitle($title);
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $this->client->followRedirects();

        $crawler = $this->client->request('GET', self::SEARCH_PATH, ['target' => 'fixtures', 'query' => 'Needle']);

        self::assertResponseIsSuccessful();
        self::assertSame(Action::INDEX, $this->client->getRequest()->attributes->get(EA::CRUD_ACTION));
        self::assertStringContainsString('Needle', $crawler->filter('table.datagrid tbody')->text());
        self::assertStringNotContainsString('Haystack', $crawler->filter('table.datagrid tbody')->text());
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('provideUnavailableTargets')]
    public function testUnavailableTargetIsNotFound(array $parameters): void
    {
        $this->client->loginUser(new InMemoryUser('user', 'user', ['ROLE_USER']));

        $this->client->request('GET', self::SEARCH_PATH, $parameters);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideUnavailableTargets(): iterable
    {
        yield 'unknown target' => [['target' => 'unknown', 'query' => 'foo']];
        yield 'target the user may not search in' => [['target' => 'filtered', 'query' => 'foo']];
        yield 'no target' => [['query' => 'foo']];
        yield 'malformed target' => [['target' => ['fixtures'], 'query' => 'foo']];
    }

    public function testTargetWithoutIndexPageInTheDashboardFails(): void
    {
        $this->client->catchExceptions(false);
        $this->client->loginUser(new InMemoryUser('unrouted', 'unrouted', [FixtureDashboardSearchTargetProvider::UNROUTED_TARGET_ROLE]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('which has no index page in the');

        $this->client->request('GET', self::SEARCH_PATH, ['target' => 'unrouted', 'query' => 'foo']);
    }
}
