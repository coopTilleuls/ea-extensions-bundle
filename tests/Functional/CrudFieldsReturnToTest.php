<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Functional;

use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureEntity;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureItem;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureEmbeddedTargetCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureItemWithParentCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureTabbedEmbeddingCrudController;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class CrudFieldsReturnToTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
    }

    public function testEmbedFetchUrlCarriesTheHostPageWithItsStateAndTab(): void
    {
        $hostId = $this->persistFixtureEntity('host');
        $hostUrl = $this->crudUrl(FixtureTabbedEmbeddingCrudController::class, Action::DETAIL, ['entityId' => (string) $hostId, 'page' => '2']);

        $crawler = $this->client->request('GET', $hostUrl);

        self::assertResponseIsSuccessful();
        $fetchQuery = $this->query((string) $crawler->filter('#crudEmbedRelated [data-ea-extensions--crud-field-eager-crud-path-value]')->attr('data-ea-extensions--crud-field-eager-crud-path-value'));
        self::assertSame($this->relative($hostUrl).'#tab-related-items', $fetchQuery['returnTo'] ?? null);
        self::assertSame('EmbedRelated', $fetchQuery['embedKey'] ?? null);
    }

    public function testTheWayBackIsOneLevelDeep(): void
    {
        $hostId = $this->persistFixtureEntity('host');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureTabbedEmbeddingCrudController::class, Action::DETAIL, [
            'entityId' => (string) $hostId,
            'returnTo' => '/admin/previous-host#tab-x',
        ]));

        self::assertResponseIsSuccessful();
        $fetchQuery = $this->query((string) $crawler->filter('#crudEmbedRelated [data-ea-extensions--crud-field-eager-crud-path-value]')->attr('data-ea-extensions--crud-field-eager-crud-path-value'));
        self::assertIsString($fetchQuery['returnTo'] ?? null);
        self::assertStringNotContainsString('previous-host', $fetchQuery['returnTo']);
        self::assertStringEndsWith('#tab-related-items', $fetchQuery['returnTo']);
    }

    public function testEmbedRowLinksLeadBackToTheHostWithTheEmbedState(): void
    {
        $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, extraParams: [
            'cleanLayout' => '1',
            'returnTo' => '/admin/host?page=2#tab-related',
            'embedKey' => 'EmbedRelated',
            'sort' => ['title' => 'DESC'],
        ]));

        self::assertResponseIsSuccessful();
        $editQuery = $this->query((string) $crawler->filter('.action-edit')->first()->attr('href'));
        self::assertSame('/admin/host?page=2&embeds%5BEmbedRelated%5D%5Bsort%5D%5Btitle%5D=DESC#tab-related', $editQuery['returnTo'] ?? null);
        self::assertArrayNotHasKey('embedKey', $editQuery);
        self::assertArrayNotHasKey('cleanLayout', $editQuery);
    }

    public function testHostRestoresTheEmbedStateItWasLeftWith(): void
    {
        $hostId = $this->persistFixtureEntity('host');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureTabbedEmbeddingCrudController::class, Action::DETAIL, [
            'entityId' => (string) $hostId,
            'embeds' => ['EmbedRelated' => ['sort' => ['title' => 'DESC'], 'cleanLayout' => '0']],
        ]));

        self::assertResponseIsSuccessful();
        $fetchQuery = $this->query((string) $crawler->filter('#crudEmbedRelated [data-ea-extensions--crud-field-eager-crud-path-value]')->attr('data-ea-extensions--crud-field-eager-crud-path-value'));
        self::assertSame(['title' => 'DESC'], $fetchQuery['sort'] ?? null);
        // only list state is restored: anything else in the stored state is ignored
        self::assertSame('1', $fetchQuery['cleanLayout'] ?? null);
    }

    public function testDetailOpenedFromAnEmbedLeadsBackToItsHost(): void
    {
        $entityId = $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, Action::DETAIL, [
            'entityId' => (string) $entityId,
            'returnTo' => '/admin/host?page=2#tab-related',
        ]));

        self::assertResponseIsSuccessful();
        $index = $crawler->filter('.page-actions .action-index');
        self::assertSame('/admin/host?page=2#tab-related', $index->attr('href'));
        self::assertSame('Back', trim($index->text()));
    }

    public function testAnyPageOpenedFromAnEmbedLeadsBackToItsHost(): void
    {
        $entityId = $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, Action::EDIT, [
            'entityId' => (string) $entityId,
            'returnTo' => '/admin/host?page=2#tab-related',
        ]));

        self::assertResponseIsSuccessful();
        $index = $crawler->filter('.page-actions .action-index');
        self::assertSame('/admin/host?page=2#tab-related', $index->attr('href'));
        self::assertSame('Back', trim($index->text()));
    }

    public function testSavingAPageOpenedFromAnEmbedLeadsBackToItsHost(): void
    {
        $entityId = $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, Action::EDIT, [
            'entityId' => (string) $entityId,
            'returnTo' => '/admin/host?page=2#tab-related',
        ]));
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('button[value="saveAndReturn"]')->form());

        self::assertResponseRedirects('/admin/host?page=2#tab-related');
    }

    public function testSaveAndContinueStaysOnTheFormAndKeepsTheWayBack(): void
    {
        $entityId = $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, Action::EDIT, [
            'entityId' => (string) $entityId,
            'returnTo' => '/admin/host',
        ]));
        $this->client->submit($crawler->filter('button[value="saveAndContinue"]')->form());

        self::assertResponseRedirects();
        self::assertSame('/admin/host', $this->query((string) $this->client->getResponse()->headers->get('Location'))['returnTo'] ?? null);
    }

    public function testDeletingAnEntityOpenedFromAnEmbedLeadsBackToItsHost(): void
    {
        $entityId = $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, Action::DETAIL, [
            'entityId' => (string) $entityId,
            'returnTo' => '/admin/host#tab-related',
        ]));
        self::assertResponseIsSuccessful();

        $this->client->request('POST', (string) $crawler->filter('.page-actions .action-delete')->attr('href'), [
            'token' => $crawler->filter('input[name="token"]')->attr('value'),
        ]);

        self::assertResponseRedirects('/admin/host#tab-related');
    }

    public function testAListReachedFromAPageOpenedFromAnEmbedDoesNotInheritItsWayBack(): void
    {
        $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, extraParams: [
            'returnTo' => '/admin/host',
        ]));
        self::assertResponseIsSuccessful();

        self::assertArrayNotHasKey('returnTo', $this->query((string) $crawler->filter('.action-edit')->first()->attr('href')));
    }

    public function testDetailOfAnotherEntityOpenedFromAListLeadsBackToThatList(): void
    {
        $this->persistFixtureItem('item', $this->persistFixtureEntity('parent'));
        $listUrl = $this->crudUrl(FixtureItemWithParentCrudController::class, extraParams: ['query' => 'item', 'sort' => ['name' => 'DESC']]);

        $crawler = $this->client->request('GET', $listUrl);

        self::assertResponseIsSuccessful();
        $link = $crawler->filter('tbody td.field-association a')->first();
        self::assertSame($this->relative($listUrl), $this->query((string) $link->attr('href'))['returnTo'] ?? null);

        $crawler = $this->client->click($link->link());

        self::assertResponseIsSuccessful();
        $index = $crawler->filter('.page-actions .action-index');
        self::assertSame($this->relative($listUrl), $index->attr('href'));
        self::assertSame('Back', trim($index->text()));
    }

    public function testDetailOfAnotherEntityOpenedFromAnEmbedLeadsBackToItsHost(): void
    {
        $this->persistFixtureItem('item', $this->persistFixtureEntity('parent'));

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureItemWithParentCrudController::class, extraParams: [
            'cleanLayout' => '1',
            'returnTo' => '/admin/host#tab-items',
            'embedKey' => 'EmbedItems',
            'sort' => ['name' => 'DESC'],
        ]));

        self::assertResponseIsSuccessful();
        $linkQuery = $this->query((string) $crawler->filter('tbody td.field-association a')->first()->attr('href'));
        self::assertSame('/admin/host?embeds%5BEmbedItems%5D%5Bsort%5D%5Bname%5D=DESC#tab-items', $linkQuery['returnTo'] ?? null);
        self::assertArrayNotHasKey('cleanLayout', $linkQuery);
        self::assertArrayNotHasKey('embedKey', $linkQuery);
    }

    public function testOnlyLinksBuiltFromTheListLeadBackToIt(): void
    {
        $this->persistFixtureItem('item', $this->persistFixtureEntity('parent'));
        $listUrl = $this->crudUrl(FixtureItemWithParentCrudController::class, extraParams: ['query' => 'item']);

        $crawler = $this->client->request('GET', $listUrl);

        self::assertResponseIsSuccessful();
        // a link kept from the list (unsetAllExcept()) leads back to it, one built from scratch
        // (unsetAll(), like the menu items) doesn't
        self::assertSame($this->relative($listUrl), $this->query(trim($crawler->filter('tbody td[data-column="name"]')->text()))['returnTo'] ?? null);
        self::assertArrayNotHasKey('returnTo', $this->query(trim($crawler->filter('tbody td[data-column="amount"]')->text())));
    }

    public function testDetailOfAnotherEntityOpenedFromADetailPageLeadsBackToIt(): void
    {
        $itemId = $this->persistFixtureItem('item', $this->persistFixtureEntity('parent'));
        // reached from a list: its own way back isn't passed on, it's one level deep
        $detailUrl = $this->crudUrl(FixtureItemWithParentCrudController::class, Action::DETAIL, ['entityId' => (string) $itemId]);

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureItemWithParentCrudController::class, Action::DETAIL, [
            'entityId' => (string) $itemId,
            'returnTo' => '/admin/previous-list',
        ]));

        self::assertResponseIsSuccessful();
        $link = $crawler->filter('.field-association a')->first();
        self::assertSame($this->relative($detailUrl), $this->query((string) $link->attr('href'))['returnTo'] ?? null);

        $crawler = $this->client->click($link->link());

        self::assertSame($this->relative($detailUrl), $crawler->filter('.page-actions .action-index')->attr('href'));
    }

    public function testAnEmbedRestoredOnAPageThatNoLongerExistsShowsItsLastPage(): void
    {
        $hostId = $this->persistFixtureEntity('only row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureTabbedEmbeddingCrudController::class, Action::DETAIL, [
            'entityId' => (string) $hostId,
            'embeds' => ['EmbedRelated' => ['page' => '5']],
        ]));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('only row', $crawler->filter('#crudEmbedRelated')->text());
    }

    public function testExternalReturnToIsIgnored(): void
    {
        $entityId = $this->persistFixtureEntity('row');

        $crawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, Action::DETAIL, [
            'entityId' => (string) $entityId,
            'returnTo' => '//evil.example/admin',
        ]));

        self::assertResponseIsSuccessful();
        $index = $crawler->filter('.page-actions .action-index');
        self::assertStringNotContainsString('evil.example', (string) $index->attr('href'));
        self::assertStringNotContainsString('returnTo', (string) $index->attr('href'));
    }

    public function testPageSizeAndForcedFiltersSurviveTheRoundTripThroughTheDetailPage(): void
    {
        $this->persistFixtureEntity('row');

        $indexCrawler = $this->client->request('GET', $this->crudUrl(FixtureEmbeddedTargetCrudController::class, extraParams: [
            'itemsPerPage' => '20',
            'hiddenFilters' => ['title'],
            'filters' => ['title' => ['comparison' => '=', 'value' => 'row']],
        ]));
        self::assertResponseIsSuccessful();

        $editQuery = $this->query((string) $indexCrawler->filter('.action-edit')->first()->attr('href'));
        self::assertSame('20', $editQuery['itemsPerPage'] ?? null);
        self::assertSame(['title'], $editQuery['hiddenFilters'] ?? null);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function query(string $url): array
    {
        parse_str(html_entity_decode((string) parse_url($url, \PHP_URL_QUERY)), $query);

        return $query;
    }

    private function relative(string $url): string
    {
        $query = parse_url($url, \PHP_URL_QUERY);

        return parse_url($url, \PHP_URL_PATH).(null !== $query ? '?'.$query : '');
    }

    private function persistFixtureItem(string $name, int $parentId): int
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $item = new FixtureItem();
        $item->name = $name;
        $item->parent = $entityManager->getReference(FixtureEntity::class, $parentId);
        $entityManager->persist($item);
        $entityManager->flush();

        return (int) $item->id;
    }

    private function persistFixtureEntity(string $title): int
    {
        $entity = new FixtureEntity();
        $entity->setTitle($title);
        $entity->setDescription('Description');
        $entity->setNote('Note');

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($entity);
        $entityManager->flush();

        return $entity->getId() ?? throw new \LogicException('Fixture entity was not assigned an id after flush.');
    }
}
