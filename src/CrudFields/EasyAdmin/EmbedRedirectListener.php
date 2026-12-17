<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\EasyAdmin;

use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudField;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * An eager embed is rendered by a sub-request, which fails on a redirect. EasyAdmin redirects its
 * list when the requested page no longer exists (to the last one): it happens when an embed is
 * restored on the page it was left on after rows were deleted. That redirect, staying on the same
 * CRUD page, is followed here once, as a lazy embed's fetch() would.
 */
final readonly class EmbedRedirectListener
{
    private const string FOLLOWED_ATTRIBUTE = '_ea_extensions_embed_redirect_followed';

    public function __construct(
        private HttpKernelInterface $httpKernel,
    ) {
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if ($event->isMainRequest()
            || !$response instanceof RedirectResponse
            || !$request->query->getBoolean(CrudField::QUERY_PARAM_CLEAN_LAYOUT)
            || $request->attributes->getBoolean(self::FOLLOWED_ATTRIBUTE)
            || !$this->staysOnTheSamePage($request, $response->getTargetUrl())
        ) {
            return;
        }

        $subRequest = Request::create($response->getTargetUrl(), Request::METHOD_GET, [], $request->cookies->all(), [], $request->server->all());
        if ($request->hasSession()) {
            $subRequest->setSession($request->getSession());
        }
        $subRequest->attributes->set(self::FOLLOWED_ATTRIBUTE, true);

        $event->setResponse($this->httpKernel->handle($subRequest, HttpKernelInterface::SUB_REQUEST, false));
    }

    /**
     * Same path, and the same values for the query parameters that identify the page without
     * pretty URLs: a redirect elsewhere (a login page, another controller...) is left to fail.
     */
    private function staysOnTheSamePage(Request $request, string $url): bool
    {
        if (parse_url($url, \PHP_URL_PATH) !== $request->getPathInfo()
            && parse_url($url, \PHP_URL_PATH) !== $request->getBaseUrl().$request->getPathInfo()
        ) {
            return false;
        }

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        foreach ([EA::CRUD_CONTROLLER_FQCN, EA::CRUD_ACTION] as $paramName) {
            if (($query[$paramName] ?? null) !== $request->query->get($paramName)) {
                return false;
            }
        }

        return true;
    }
}
