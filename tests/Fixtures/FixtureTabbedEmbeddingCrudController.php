<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudField;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureEntity;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * A detail page holding an embed in its second tab: the pages opened from the embed's rows must
 * lead back to this page, on that tab.
 *
 * @extends AbstractCrudController<FixtureEntity>
 */
final class FixtureTabbedEmbeddingCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return FixtureEntity::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addTab('General');
        yield TextField::new('title');

        if (Crud::PAGE_DETAIL !== $pageName) {
            return;
        }

        yield FormField::addTab('Related items');
        yield CrudField::new('embedRelated', 'Related')
            ->setController(FixtureEmbeddedTargetCrudController::class)
        ;
    }
}
