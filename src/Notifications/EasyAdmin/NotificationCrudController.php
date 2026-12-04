<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\EasyAdmin;

use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Entity\Notification;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Manager\NotificationManager;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Recipient\NotificationRecipientResolverInterface;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Repository\NotificationRepository;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\Security\NotificationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Ready to use out of the box — no subclassing required. Add it to your Dashboard's menu with
 * `MenuItem::linkToCrud(...)->setController(NotificationCrudController::class)`. To customize
 * beyond what {@see NotificationRecipientResolverInterface} and template overrides allow (see
 * docs/notifications.md), write your own CRUD controller reusing this bundle's repository,
 * manager, filter, and voter as plain services instead of extending this class.
 *
 * @extends AbstractCrudController<Notification>
 */
final class NotificationCrudController extends AbstractCrudController
{
    public const ACTION_TREATMENT = 'treatment.pending';
    public const ACTION_MARK_AS_READ = 'markAsRead';
    public const ACTION_MARK_AS_UNREAD = 'markAsUnread';
    public const ACTION_MARK_AS_TREATED = 'markAsTreated';
    public const ACTION_MARK_AS_PENDING = 'markAsPending';

    /**
     * @param array<string, string> $types
     */
    public function __construct(
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly RequestStack $requestStack,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly NotificationRepository $notificationRepository,
        private readonly NotificationRecipientResolverInterface $recipientResolver,
        private readonly NotificationManager $notificationManager,
        #[Autowire(param: 'coop_tilleuls_ea_extensions.notifications.types')]
        private readonly array $types = [],
        #[Autowire(param: 'coop_tilleuls_ea_extensions.notifications.timezone')]
        private readonly ?string $timezone = null,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Notification::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        // Captured before overriding "crud/index" below, so notifications/crud/index.html.twig
        // can still extend whichever crud/index would otherwise have been used (vendor's, or a
        // theme's) — see NotificationIndexTemplateExtension.
        $this->requestStack->getCurrentRequest()?->attributes->set(
            NotificationIndexTemplateExtension::REQUEST_ATTRIBUTE_PARENT_INDEX_TEMPLATE,
            $crud->getAsDto()->getOverriddenTemplates()['crud/index'] ?? '@EasyAdmin/crud/index.html.twig',
        );

        if (null !== $this->timezone) {
            $crud->setTimezone($this->timezone);
        }

        return $crud
            ->setEntityLabelInSingular('Notification')
            ->setEntityLabelInPlural('Notifications')
            ->setPageTitle(Crud::PAGE_INDEX, 'Mes notifications')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Notification')
            ->setDefaultSort(['date' => 'DESC'])
            ->overrideTemplate('crud/index', '@EAExtensions/notifications/crud/index.html.twig')
            ->overrideTemplate('crud/detail', '@EAExtensions/notifications/crud/detail.html.twig')
        ;
    }

    public function configureActions(Actions $actions): Actions
    {
        return parent::configureActions($actions)
            ->disable(Action::NEW, Action::EDIT)
            ->addBatchAction($this->statusAction(self::ACTION_MARK_AS_TREATED, 'fa fa-check'))
            ->addBatchAction($this->statusAction(self::ACTION_MARK_AS_PENDING, 'fa fa-rotate-left'))
            ->addBatchAction($this->statusAction(self::ACTION_MARK_AS_READ, 'fa fa-envelope-open'))
            ->addBatchAction($this->statusAction(self::ACTION_MARK_AS_UNREAD, 'fa fa-envelope'))
            ->add(Crud::PAGE_DETAIL, $this->detailStatusAction(self::ACTION_MARK_AS_TREATED, 'fa fa-check')->displayIf(static fn (Notification $notification): bool => true === $notification->getTreatment()?->isPending()))
            ->add(Crud::PAGE_DETAIL, $this->detailStatusAction(self::ACTION_MARK_AS_PENDING, 'fa fa-rotate-left')->displayIf(static fn (Notification $notification): bool => false === $notification->getTreatment()?->isPending()))
            ->add(Crud::PAGE_DETAIL, $this->detailStatusAction(self::ACTION_MARK_AS_UNREAD, 'fa fa-envelope'))
            ->reorder(Crud::PAGE_DETAIL, [Action::DELETE, self::ACTION_MARK_AS_TREATED, self::ACTION_MARK_AS_PENDING, self::ACTION_MARK_AS_UNREAD])
            ->setPermissions([
                Action::DETAIL => NotificationVoter::IS_RELATED,
                // also checked by EasyAdmin on each notification of a batch deletion
                Action::DELETE => new Expression('is_granted("'.NotificationVoter::IS_RELATED.'", subject) and not (subject.getTreatment()?.isPending() ?? false)'),
            ])
        ;
    }

    public function configureFilters(Filters $filters): Filters
    {
        $filters = parent::configureFilters($filters);

        return $filters
            ->add(DateTimeFilter::new('date', 'Date')->setFormTypeOption('value_type', DateType::class))
            ->add([] === $this->types ? TextFilter::new('type', 'Type') : ChoiceFilter::new('type', 'Type')->setChoices(array_flip($this->types)))
            ->add(CaseInsensitiveTextFilter::new('title', 'Titre'))
            ->add(BooleanFilter::new('read', 'Statut')->setFormTypeOption('choices', [
                'Lu' => true,
                'Non lu' => false,
            ]))
            ->add(NotificationTreatmentFilter::new('Traitement'))
        ;
    }

    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('date', 'Date')
            ->setFormat("dd/MM/yyyy - HH'h'mm");
        yield [] === $this->types ? TextField::new('type', 'Type') : ChoiceField::new('type', 'Type')->setChoices(array_flip($this->types));
        yield TextField::new('title', 'Titre');
        yield Field::new(self::ACTION_TREATMENT, 'Traitement')
            ->setTemplatePath('@EAExtensions/notifications/fields/treatment.html.twig');
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $qb = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        // sorting on the "treatment.pending" column already makes EasyAdmin join it under this alias
        if (!\in_array('treatment', $qb->getAllAliases(), true)) {
            $qb->leftJoin($qb->getRootAliases()[0].'.treatment', 'treatment');
        }
        $qb->addSelect('treatment');

        return $this->notificationRepository->forRecipients($qb, $this->recipientResolver->resolveCurrentRecipients());
    }

    /**
     * @param Notification $entityInstance
     */
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $treatment = $entityInstance->getTreatment();
        parent::deleteEntity($entityManager, $entityInstance);
        if (null === $treatment) {
            return;
        }

        $entityManager->refresh($treatment);
        if (!$treatment->isPending() && $treatment->getNotifications()->isEmpty()) {
            $entityManager->remove($treatment);
            $entityManager->flush();
        }
    }

    #[AdminRoute('/mark-as-read', name: 'mark_as_read', options: ['methods' => ['POST']])]
    public function markAsRead(Request $request): RedirectResponse
    {
        $this->notificationManager->setRead(true, ...$this->notificationsToUpdate($request, self::ACTION_MARK_AS_READ));

        return $this->redirectBack($request);
    }

    #[AdminRoute('/mark-as-unread', name: 'mark_as_unread', options: ['methods' => ['POST']])]
    public function markAsUnread(Request $request): RedirectResponse
    {
        $this->notificationManager->setRead(false, ...$this->notificationsToUpdate($request, self::ACTION_MARK_AS_UNREAD));

        // back on the detail page, it would be read again
        return $this->redirect($this->adminUrlGenerator->unsetAll()->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }

    #[AdminRoute('/mark-as-treated', name: 'mark_as_treated', options: ['methods' => ['POST']])]
    public function markAsTreated(Request $request): RedirectResponse
    {
        $this->notificationManager->setTreatmentPending(false, ...$this->notificationsToUpdate($request, self::ACTION_MARK_AS_TREATED));

        return $this->redirectBack($request);
    }

    #[AdminRoute('/mark-as-pending', name: 'mark_as_pending', options: ['methods' => ['POST']])]
    public function markAsPending(Request $request): RedirectResponse
    {
        $this->notificationManager->setTreatmentPending(true, ...$this->notificationsToUpdate($request, self::ACTION_MARK_AS_PENDING));

        return $this->redirectBack($request);
    }

    private function statusAction(string $name, string $icon): Action
    {
        return Action::new($name, new TranslatableMessage('notifications.actions.'.$name, domain: 'EAExtensionsBundle'), $icon)
            ->linkToCrudAction($name)
            ->asPrimaryAction()
        ;
    }

    /**
     * Posts the same CSRF token as the batch action of the same name.
     */
    private function detailStatusAction(string $name, string $icon): Action
    {
        return $this->statusAction($name, $icon)
            ->linkToUrl(fn (Notification $notification): string => $this->adminUrlGenerator
                ->unsetAll()
                ->setController(self::class)
                ->setAction($name)
                ->setEntityId($notification->getId())
                ->set(EA::BATCH_ACTION_CSRF_TOKEN, $this->csrfTokenManager->getToken($this->csrfTokenId($name))->getValue())
                ->generateUrl())
            ->renderAsForm()
        ;
    }

    /**
     * The notifications of a batch action, or the one of the detail page.
     *
     * @return list<Notification>
     */
    private function notificationsToUpdate(Request $request, string $action): array
    {
        $token = $request->request->getString(EA::BATCH_ACTION_CSRF_TOKEN, $request->query->getString(EA::BATCH_ACTION_CSRF_TOKEN));
        if (!$this->isCsrfTokenValid($this->csrfTokenId($action), $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $ids = $request->request->all(EA::BATCH_ACTION_ENTITY_IDS) ?: [$request->query->get(EA::ENTITY_ID)];
        $notifications = $this->notificationRepository->findBy(['id' => $ids]);
        foreach ($notifications as $notification) {
            $this->denyAccessUnlessGranted(NotificationVoter::IS_RELATED, $notification);
        }

        return $notifications;
    }

    private function csrfTokenId(string $action): string
    {
        return 'ea-batch-action-'.$action.'-'.Notification::class;
    }

    private function redirectBack(Request $request): RedirectResponse
    {
        return $this->redirect($request->headers->get('referer') ?? $this->adminUrlGenerator->unsetAll()->setController(self::class)->setAction(Action::INDEX)->generateUrl());
    }
}
