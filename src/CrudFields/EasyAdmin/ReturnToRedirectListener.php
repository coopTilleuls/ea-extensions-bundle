<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\EasyAdmin;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudField;
use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\ReturnToUrl;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A page opened from an embed leads back to the embed's host page, including when EasyAdmin
 * redirects on its own: after saving ("save and return", creating) or deleting, it redirects to
 * the entity's list. That redirect is sent to returnTo instead.
 *
 * Only redirects to the list of the current CRUD controller are replaced: one the application
 * sends elsewhere (to the detail page, another controller...) is deliberate and left alone.
 */
final readonly class ReturnToRedirectListener
{
    public function __construct(
        private AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $request = $event->getRequest();
        if (!$event->isMainRequest()
            || !$response instanceof RedirectResponse
            || $request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT)
        ) {
            return;
        }

        $returnTo = ReturnToUrl::fromRequest($request);
        $context = $request->attributes->get(EA::CONTEXT_REQUEST_ATTRIBUTE);
        $controllerFqcn = $context instanceof AdminContext ? $context->getCrud()?->getControllerFqcn() : null;
        if (null === $returnTo || null === $controllerFqcn) {
            return;
        }

        $indexUrl = $this->adminUrlGenerator->unsetAll()->setController($controllerFqcn)->setAction(Action::INDEX)->generateUrl();
        if ($this->isSamePage($response->getTargetUrl(), $indexUrl)) {
            $response->setTargetUrl($returnTo);
        }
    }

    /**
     * Same path, and the same values for the query parameters that identify the page without
     * pretty URLs (crudControllerFqcn, crudAction): the list state the redirect may carry doesn't
     * matter.
     */
    private function isSamePage(string $url, string $pageUrl): bool
    {
        if (parse_url($url, \PHP_URL_PATH) !== parse_url($pageUrl, \PHP_URL_PATH)) {
            return false;
        }

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        parse_str((string) parse_url($pageUrl, \PHP_URL_QUERY), $pageQuery);

        return array_intersect_key($query, $pageQuery) == $pageQuery;
    }
}
