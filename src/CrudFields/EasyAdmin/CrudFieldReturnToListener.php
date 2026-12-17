<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\EasyAdmin;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudField;
use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudFieldUrlResolver;
use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\ReturnToUrl;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterCrudActionEvent;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds to each embed's fetch URL the page that holds it (with the tab the embed sits in), so
 * the pages opened from the embed's rows can lead back there instead of to their own list.
 *
 * Runs after the action rather than in the field configurator: tab ids only exist once
 * EasyAdmin has laid out the fields, which happens after every configurator has run.
 */
#[AsEventListener(event: AfterCrudActionEvent::class)]
final class CrudFieldReturnToListener
{
    public function __invoke(AfterCrudActionEvent $event): void
    {
        $request = $event->getAdminContext()?->getRequest();
        // An embed's own page (or a page opened in an embed's modal) isn't a page the user can
        // come back to: only the page around it is.
        if (null === $request || $request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT)) {
            return;
        }

        $entity = $event->getResponseParameters()->get('entity');
        if (!$entity instanceof EntityDto || null === $fields = $entity->getFields()) {
            return;
        }

        $hostUrl = ReturnToUrl::currentPage($request);
        $tabId = null;
        foreach ($fields as $field) {
            if ($field->isFormTab()) {
                $tabId = $field->getCustomOption(FormField::OPTION_TAB_ID);

                continue;
            }

            $fetchUrl = $field->getCustomOption(CrudFieldConfigurator::OPTION_RESOLVED_FETCH_URL);
            $embedKey = $field->getCustomOption(CrudFieldConfigurator::OPTION_EMBED_KEY);
            if (CrudField::class !== $field->getFieldFqcn() || !\is_string($fetchUrl) || !\is_string($embedKey)) {
                continue;
            }

            $field->setCustomOption(CrudFieldConfigurator::OPTION_RESOLVED_FETCH_URL, CrudFieldUrlResolver::mergeQuery($fetchUrl, [
                ReturnToUrl::QUERY_PARAM => $hostUrl.(\is_string($tabId) ? '#'.$tabId : ''),
                ReturnToUrl::QUERY_PARAM_EMBED_KEY => $embedKey,
            ]));
        }
    }
}
