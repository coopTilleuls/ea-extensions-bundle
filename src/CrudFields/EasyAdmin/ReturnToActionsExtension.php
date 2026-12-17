<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\EasyAdmin;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudField;
use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\ReturnToUrl;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Action\ActionsExtensionInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\ActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\ActionGroupDto;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * On any page opened from an embed (detail, edit, a custom action...), the "back to the list"
 * action leads to the page holding the embed (returnTo) rather than to the entity's own list. Its default label is renamed "Back"
 * accordingly; a label the CRUD controller set itself is left alone.
 */
final class ReturnToActionsExtension implements ActionsExtensionInterface
{
    /**
     * @param AdminContext<object> $context
     */
    public function supports(AdminContext $context): bool
    {
        $request = $context->getRequest();

        return !$request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT)
            && null !== ReturnToUrl::fromRequest($request);
    }

    /**
     * @param AdminContext<object> $context
     */
    public function extend(Actions $actions, AdminContext $context): void
    {
        $returnTo = ReturnToUrl::fromRequest($context->getRequest());
        if (null === $returnTo) {
            return;
        }

        /** @var array<string, array<string, ActionDto|ActionGroupDto>> $actionsByPage */
        $actionsByPage = $actions->getAsDto(null)->getActions();
        foreach ($actionsByPage as $pageName => $pageActions) {
            $index = $pageActions[Action::INDEX] ?? null;
            if (!$index instanceof ActionDto) {
                continue;
            }

            $label = $index->getLabel();
            $hasDefaultLabel = $label instanceof TranslatableMessage
                && 'action.index' === $label->getMessage()
                && 'EasyAdminBundle' === $label->getDomain();

            $actions->update($pageName, Action::INDEX, static function (Action $action) use ($returnTo, $hasDefaultLabel): Action {
                $action->linkToUrl($returnTo);

                return $hasDefaultLabel ? $action->setLabel(t('crud_fields.back', domain: 'EAExtensionsBundle')) : $action;
            });
        }
    }
}
