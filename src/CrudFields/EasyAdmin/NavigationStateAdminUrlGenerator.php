<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\EasyAdmin;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudField;
use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\ReturnToUrl;
use CoopTilleuls\Bundle\EAExtensionsBundle\CustomizableColumns\ColumnSelectionResolver;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * EasyAdmin regenerates every action link with unsetAllExcept(filters, query, sort, page), so
 * the navigation state this bundle adds would be lost on the first click: the page size, the
 * columns picked for the list (eaColumns), the filters an embed's "see all" link forces
 * (hiddenFilters) and the returnTo URL of a page opened from an embed.
 *
 * They're kept the same way, but only while the link stays on the same CRUD controller: they
 * describe that controller's list, and would be meaningless (or misleading) on another one.
 *
 * Inside an embed, the returnTo URL kept on row links is completed with the embed's own list
 * state, so the host page restores the embed as it was left.
 *
 * The detail page of another entity opened from a list or a detail page gets a returnTo URL
 * leading back to that page (or to the embed's host page), whatever built the link: an
 * association column, a field template, the application's own code.
 */
#[AsDecorator(decorates: AdminUrlGenerator::class)]
final class NavigationStateAdminUrlGenerator implements \Stringable, AdminUrlGeneratorInterface, ResetInterface
{
    /** @var array<string, mixed> */
    private array $carriedParams = [];
    private mixed $sourceController = null;
    private bool $builtFromScratch = false;

    public function __construct(
        #[AutowireDecorated]
        private readonly AdminUrlGeneratorInterface $inner,
        private readonly RequestStack $requestStack,
        private readonly ?string $pageSizeQueryParameter = null,
    ) {
    }

    public function __toString(): string
    {
        return $this->generateUrl();
    }

    public function setDashboard(string $dashboardControllerFqcn): AdminUrlGeneratorInterface
    {
        $this->inner->setDashboard($dashboardControllerFqcn);

        return $this;
    }

    public function setController(string $crudControllerFqcn): AdminUrlGeneratorInterface
    {
        $this->inner->setController($crudControllerFqcn);

        return $this;
    }

    public function setAction(string $action): AdminUrlGeneratorInterface
    {
        $this->inner->setAction($action);

        return $this;
    }

    public function setRoute(string $routeName, array $routeParameters = []): AdminUrlGeneratorInterface
    {
        // a route outside of the CRUD controllers: there's no list state to carry to it
        $this->reset();
        $this->builtFromScratch = true;
        $this->inner->setRoute($routeName, $routeParameters);

        return $this;
    }

    public function setEntityId(mixed $entityId): AdminUrlGeneratorInterface
    {
        $this->inner->setEntityId($entityId);

        return $this;
    }

    public function get(string $paramName): mixed
    {
        return $this->inner->get($paramName);
    }

    public function set(string $paramName, mixed $paramValue): AdminUrlGeneratorInterface
    {
        $this->inner->set($paramName, $paramValue);

        return $this;
    }

    public function setAll(array $routeParameters): AdminUrlGeneratorInterface
    {
        $this->inner->setAll($routeParameters);

        return $this;
    }

    public function unset(string $paramName): AdminUrlGeneratorInterface
    {
        $this->inner->unset($paramName);

        return $this;
    }

    public function unsetAll(): AdminUrlGeneratorInterface
    {
        $this->reset();
        $this->builtFromScratch = true;
        $this->inner->unsetAll();

        return $this;
    }

    public function unsetAllExcept(string ...$namesOfParamsToKeep): AdminUrlGeneratorInterface
    {
        $this->builtFromScratch = false;
        $this->sourceController = $this->inner->get(EA::CRUD_CONTROLLER_FQCN);
        $carriedParams = array_values(array_diff(
            array_filter([$this->pageSizeQueryParameter, ColumnSelectionResolver::QUERY_PARAM, CrudField::QUERY_PARAM_HIDDEN_FILTERS, ReturnToUrl::QUERY_PARAM]),
            $namesOfParamsToKeep,
        ));

        $this->inner->unsetAllExcept(...$namesOfParamsToKeep, ...$carriedParams);
        $this->carryReturnTo();

        // what is carried is remembered by value: a parameter the caller sets afterwards is its own
        $this->carriedParams = [];
        foreach ($carriedParams as $paramName) {
            $this->carriedParams[$paramName] = $this->inner->get($paramName);
        }

        return $this;
    }

    public function generateUrl(): string
    {
        try {
            // only what was carried over is dropped, not a value the caller set after unsetAllExcept()
            if ([] !== $this->carriedParams && $this->inner->get(EA::CRUD_CONTROLLER_FQCN) !== $this->sourceController) {
                foreach ($this->carriedParams as $paramName => $carriedValue) {
                    if ($this->inner->get($paramName) === $carriedValue) {
                        $this->inner->unset($paramName);
                    }
                }
            }

            // a list opened from a page reached through an embed isn't that embed: inheriting returnTo
            // there would make every page opened from that list lead back to the embed's host.
            // Inside an embed (its own pagination, sort...), returnTo is what it must keep; and one
            // the caller set itself is left alone.
            $request = $this->requestStack->getCurrentRequest();
            if (null !== $request
                && Action::INDEX === $this->inner->get(EA::CRUD_ACTION)
                && !$request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT)
                && $this->inner->get(ReturnToUrl::QUERY_PARAM) === $request->query->get(ReturnToUrl::QUERY_PARAM)
            ) {
                $this->inner->unset(ReturnToUrl::QUERY_PARAM);
            }

            if (null !== $request) {
                $this->leadBackToTheList($request);
            }

            return $this->inner->generateUrl();
        } finally {
            $this->reset();
        }
    }

    /**
     * The service is shared: what unsetAllExcept() records is meant for the URL being built, and
     * must not outlive it when that URL is never generated (an exception, an abandoned builder),
     * nor the request in a long-running worker.
     */
    public function reset(): void
    {
        $this->carriedParams = [];
        $this->sourceController = null;
        $this->builtFromScratch = false;
    }

    /**
     * A returnTo carried into another page must be safe, and inside an embed it gets the embed's
     * list state so that coming back restores it.
     */
    private function carryReturnTo(): void
    {
        $returnTo = $this->inner->get(ReturnToUrl::QUERY_PARAM);
        if (null === $returnTo) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        if (null !== $request && $this->isFullPageList($request)) {
            $this->inner->unset(ReturnToUrl::QUERY_PARAM);

            return;
        }

        if (!ReturnToUrl::isSafe($returnTo)) {
            $this->inner->unset(ReturnToUrl::QUERY_PARAM);

            return;
        }

        $embedKey = $request?->query->get(ReturnToUrl::QUERY_PARAM_EMBED_KEY);
        if (null !== $request && \is_string($embedKey) && '' !== $embedKey) {
            $this->inner->set(ReturnToUrl::QUERY_PARAM, ReturnToUrl::withEmbedState(
                $returnTo,
                $embedKey,
                ReturnToUrl::listState($request, $this->pageSizeQueryParameter),
            ));
        }
    }

    /**
     * The detail page of another entity opened from a list or a detail page (an association
     * column, a link built by the application) leads back to that page, as it was left, rather
     * than to the list of the entity it shows. Inside an embed, the page to come back to is the
     * embed's host page. A detail page reached with a returnTo of its own doesn't pass it on:
     * the way back is one level deep.
     *
     * Everything the link inherited from the current request that describes this list (its page
     * size, its columns, the embed it's shown in) is dropped: it would be applied to the other
     * entity's pages. Parameters the caller set itself are left alone, as is a returnTo it chose.
     *
     * A URL built from scratch (unsetAll()) is a fresh start, not a way out of this list: the menu
     * items, for instance, are built that way on every page.
     */
    private function leadBackToTheList(Request $request): void
    {
        $context = $request->attributes->get(EA::CONTEXT_REQUEST_ATTRIBUTE);
        if ($this->builtFromScratch
            || !$context instanceof AdminContext
            || !\in_array($context->getCrud()?->getCurrentPage(), [Crud::PAGE_INDEX, Crud::PAGE_DETAIL], true)
            || Action::DETAIL !== $this->inner->get(EA::CRUD_ACTION)
            || $this->inner->get(EA::CRUD_CONTROLLER_FQCN) === $context->getCrud()->getControllerFqcn()
        ) {
            return;
        }

        $inheritedReturnTo = $request->query->get(ReturnToUrl::QUERY_PARAM);
        $returnTo = $this->inner->get(ReturnToUrl::QUERY_PARAM);

        $listParams = array_filter([
            $this->pageSizeQueryParameter,
            ColumnSelectionResolver::QUERY_PARAM,
            CrudField::QUERY_PARAM_HIDDEN_FILTERS,
            CrudField::QUERY_PARAM_CLEAN_LAYOUT,
            ReturnToUrl::QUERY_PARAM_EMBED_KEY,
            ReturnToUrl::QUERY_PARAM_EMBED_STATES,
        ]);
        $query = $request->query->all();
        foreach ($listParams as $paramName) {
            if (null !== $this->inner->get($paramName) && $this->inner->get($paramName) === ($query[$paramName] ?? null)) {
                $this->inner->unset($paramName);
            }
        }

        if (null !== $returnTo && $returnTo !== $inheritedReturnTo) {
            return;
        }

        $listUrl = $this->listUrl($request);
        if (null === $listUrl) {
            $this->inner->unset(ReturnToUrl::QUERY_PARAM);

            return;
        }

        $this->inner->set(ReturnToUrl::QUERY_PARAM, $listUrl);
    }

    /**
     * The URL to come back to the current page: the page itself, or the host page with the
     * embed's state inside an embed. An embed reached without a valid host has none.
     */
    private function listUrl(Request $request): ?string
    {
        if (!$request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT)) {
            return ReturnToUrl::currentPage($request);
        }

        $hostUrl = ReturnToUrl::fromRequest($request);
        $embedKey = $request->query->get(ReturnToUrl::QUERY_PARAM_EMBED_KEY);
        if (null === $hostUrl || !\is_string($embedKey) || '' === $embedKey) {
            return $hostUrl;
        }

        return ReturnToUrl::withEmbedState($hostUrl, $embedKey, ReturnToUrl::listState($request, $this->pageSizeQueryParameter));
    }

    /**
     * A list shown as a full page rather than inside an embed: the pages opened from it lead back
     * to it, whatever returnTo it was itself reached with.
     */
    private function isFullPageList(Request $request): bool
    {
        $context = $request->attributes->get(EA::CONTEXT_REQUEST_ATTRIBUTE);

        return $context instanceof AdminContext
            && Crud::PAGE_INDEX === $context->getCrud()?->getCurrentPage()
            && !$request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT);
    }
}
