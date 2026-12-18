<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures;

use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;

/**
 * A list linking to another CRUD controller's detail page: through an association column, and
 * through links the application builds itself, kept (unsetAllExcept()) or from scratch
 * (unsetAll()), shown as text.
 *
 * @extends AbstractCrudController<FixtureItem>
 */
final class FixtureItemWithParentCrudController extends AbstractCrudController
{
    public function __construct(private readonly AdminUrlGeneratorInterface $adminUrlGenerator)
    {
    }

    public static function getEntityFqcn(): string
    {
        return FixtureItem::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('parent')->setCrudController(FixtureEmbeddedTargetCrudController::class);
        yield TextField::new('name', 'Kept link')
            ->setMaxLength(1024)
            ->formatValue(fn (): string => $this->adminUrlGenerator->unsetAllExcept()->setController(FixtureEmbeddedTargetCrudController::class)->setAction(Action::DETAIL)->setEntityId(1)->generateUrl());
        yield Field::new('amount', 'Fresh link')
            ->formatValue(fn (): string => $this->adminUrlGenerator->unsetAll()->setController(FixtureEmbeddedTargetCrudController::class)->setAction(Action::DETAIL)->setEntityId(1)->generateUrl());
    }
}
