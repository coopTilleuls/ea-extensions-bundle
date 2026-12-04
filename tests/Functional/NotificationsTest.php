<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Functional;

use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\EasyAdmin\NotificationCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Entity\Notification;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Manager\NotificationManager;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Recipient\NotificationRecipientInterface;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Repository\NotificationRepository;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureNotificationRecipient;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\RecordingNotificationEventListener;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class NotificationsTest extends AbstractFunctionalTestCase
{
    public function testIndexOnlyShowsTheCurrentRecipientsNotifications(): void
    {
        $admin = $this->createRecipient('admin');
        $someoneElse = $this->createRecipient('someone-else');

        $this->sendNotification('information', 'For admin', [$admin]);
        $this->sendNotification('information', 'For someone else', [$someoneElse]);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', $this->crudUrl(NotificationCrudController::class));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('For admin', $crawler->text());
        self::assertStringNotContainsString('For someone else', $crawler->text());
    }

    public function testIndexCanBeSortedByTreatment(): void
    {
        $admin = $this->createRecipient('admin');

        /** @var NotificationManager $manager */
        $manager = static::getContainer()->get(NotificationManager::class);
        $manager->send(new Notification('validation', 'Needs action')->addTreatment(), [$admin], flush: true);
        $this->sendNotification('information', 'Nothing to treat', [$admin]);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', $this->crudUrl(NotificationCrudController::class), [
            'sort' => [NotificationCrudController::ACTION_TREATMENT => 'DESC'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Needs action', $crawler->text());
        self::assertStringContainsString('Nothing to treat', $crawler->text());
    }

    public function testUnreadCountRouteReflectsOnlyTheCurrentRecipientsUnreadNotifications(): void
    {
        $admin = $this->createRecipient('admin');
        $someoneElse = $this->createRecipient('someone-else');

        $this->sendNotification('information', 'One', [$admin]);
        $this->sendNotification('information', 'Two', [$admin]);
        $this->sendNotification('information', 'Someone else', [$someoneElse]);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $this->client->request('GET', $this->unreadCountUrl());

        self::assertResponseIsSuccessful();
        self::assertSame('2', $this->client->getResponse()->getContent());
    }

    public function testUnreadCountIsZeroWhenTheCurrentUserResolvesNoRecipient(): void
    {
        $admin = $this->createRecipient('admin');
        $this->sendNotification('information', 'One', [$admin]);

        // "unknown" has no matching FixtureNotificationRecipient row.
        $this->client->loginUser(new InMemoryUser('unknown', 'unknown', ['ROLE_ADMIN']));
        $this->client->request('GET', $this->unreadCountUrl());

        self::assertResponseIsSuccessful();
        self::assertSame('0', $this->client->getResponse()->getContent());
    }

    public function testViewingTheDetailPageMarksTheNotificationAsReadAndDispatchesTheEvent(): void
    {
        $admin = $this->createRecipient('admin');
        $notification = $this->sendNotification('information', 'Some notification', [$admin]);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $this->client->request('GET', $this->crudUrl(NotificationCrudController::class, Action::DETAIL, ['entityId' => (string) $notification->getId()]));

        self::assertResponseIsSuccessful();

        /** @var NotificationRepository $repository */
        $repository = static::getContainer()->get(NotificationRepository::class);
        $reloaded = $repository->find($notification->getId());
        self::assertNotNull($reloaded);
        self::assertTrue($reloaded->isRead());

        /** @var RecordingNotificationEventListener $listener */
        $listener = static::getContainer()->get(RecordingNotificationEventListener::class);
        self::assertCount(1, $listener->markedAsReadEvents);
    }

    public function testMarkingANotificationAsTreatedFromItsDetailPageDispatchesTheEvent(): void
    {
        $admin = $this->createRecipient('admin');
        /** @var NotificationManager $manager */
        $manager = static::getContainer()->get(NotificationManager::class);
        [$sent] = $manager->send(new Notification('validation', 'Needs action')->addTreatment(), [$admin], flush: true);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', $this->crudUrl(NotificationCrudController::class, Action::DETAIL, ['entityId' => (string) $sent->getId()]));
        $this->client->submit($crawler->filter('form[action*="mark-as-treated"]')->form());

        self::assertResponseRedirects();
        /** @var NotificationRepository $repository */
        $repository = static::getContainer()->get(NotificationRepository::class);
        self::assertFalse($repository->find($sent->getId())?->getTreatment()?->isPending());
        /** @var RecordingNotificationEventListener $listener */
        $listener = static::getContainer()->get(RecordingNotificationEventListener::class);
        self::assertCount(1, $listener->treatmentChangedEvents);
    }

    public function testResendingTheSameTreatmentStateDispatchesNothing(): void
    {
        $admin = $this->createRecipient('admin');
        /** @var NotificationManager $manager */
        $manager = static::getContainer()->get(NotificationManager::class);
        [$sent] = $manager->send(new Notification('validation', 'Needs action')->addTreatment(), [$admin], flush: true);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', $this->crudUrl(NotificationCrudController::class, Action::DETAIL, ['entityId' => (string) $sent->getId()]));
        $form = $crawler->filter('form[action*="mark-as-treated"]')->form();
        $this->client->submit($form);
        $this->client->submit($form);

        /** @var RecordingNotificationEventListener $listener */
        $listener = static::getContainer()->get(RecordingNotificationEventListener::class);
        self::assertCount(0, $listener->treatmentChangedEvents);
    }

    public function testBatchActionsOnlyUpdateTheCurrentRecipientsNotifications(): void
    {
        $admin = $this->createRecipient('admin');
        $mine = $this->sendNotification('information', 'Mine', [$admin]);
        $someoneElses = $this->sendNotification('information', 'Not mine', [$this->createRecipient('someone-else')]);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', $this->crudUrl(NotificationCrudController::class));
        $button = $crawler->filter('[data-action-name="'.NotificationCrudController::ACTION_MARK_AS_READ.'"]');
        $batch = fn (Notification ...$notifications): Crawler => $this->client->request('POST', (string) $button->attr('data-action-url'), [
            EA::BATCH_ACTION_CSRF_TOKEN => $button->attr('data-action-csrf-token'),
            EA::BATCH_ACTION_ENTITY_IDS => array_map(static fn (Notification $notification): ?int => $notification->getId(), $notifications),
        ]);

        $batch($mine, $someoneElses);
        self::assertResponseStatusCodeSame(403);

        $batch($mine);
        self::assertResponseRedirects();
        /** @var NotificationRepository $repository */
        $repository = static::getContainer()->get(NotificationRepository::class);
        self::assertTrue($repository->find($mine->getId())?->isRead());
    }

    public function testAPendingNotificationCannotBeDeleted(): void
    {
        $admin = $this->createRecipient('admin');
        /** @var NotificationManager $manager */
        $manager = static::getContainer()->get(NotificationManager::class);
        [$sent] = $manager->send(new Notification('validation', 'Needs action')->addTreatment(), [$admin], flush: true);

        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_ADMIN']));
        $crawler = $this->client->request('GET', $this->crudUrl(NotificationCrudController::class, Action::DETAIL, ['entityId' => (string) $sent->getId()]));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.action-delete'));
    }

    public function testNotificationsWaitForTheDigestOnlyForRecipientsWhoReceiveOne(): void
    {
        $digest = $this->createRecipient('digest', digest: true);
        $instant = $this->createRecipient('instant');

        $this->sendNotification('information', 'First', [$digest, $instant]);
        $this->sendNotification('information', 'Second', [$digest]);

        /** @var NotificationRepository $repository */
        $repository = static::getContainer()->get(NotificationRepository::class);

        self::assertSame([$digest->getId()], $repository->findRecipientIdsPendingDigest());
        self::assertSame(['First', 'Second'], array_map(static fn (Notification $notification): string => $notification->getTitle(), $repository->findPendingDigest($digest->getId())));
        self::assertSame([], $repository->findPendingDigest($instant->getId()));
    }

    private function unreadCountUrl(): string
    {
        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);

        return $router->generate('ea_extensions_notifications_unread_count');
    }

    private function createRecipient(string $username, bool $digest = false): FixtureNotificationRecipient
    {
        $recipient = new FixtureNotificationRecipient($username, $digest);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($recipient);
        $entityManager->flush();

        return $recipient;
    }

    /**
     * @param list<NotificationRecipientInterface> $recipients
     */
    private function sendNotification(string $type, string $title, array $recipients): Notification
    {
        /** @var NotificationManager $manager */
        $manager = static::getContainer()->get(NotificationManager::class);
        [$sent] = $manager->send(new Notification($type, $title), $recipients, flush: true);

        return $sent;
    }
}
