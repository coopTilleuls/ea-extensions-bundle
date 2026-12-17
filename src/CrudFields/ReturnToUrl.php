<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Component\HttpFoundation\Request;

/**
 * The "returnTo" URL a page opened from an embed goes back to: the page holding the embed, on the
 * tab that holds it, with the embed's own list state (page, sort, filters, search) stored under
 * its key so the embed can be restored as it was left.
 */
final class ReturnToUrl
{
    public const QUERY_PARAM = 'returnTo';
    public const QUERY_PARAM_EMBED_KEY = 'embedKey';
    public const QUERY_PARAM_EMBED_STATES = 'embeds';

    public const LIST_STATE_PARAMS = [EA::FILTERS, EA::QUERY, EA::SORT, EA::PAGE];

    /**
     * Only a path on the current host is followed: the value comes from the query string, and
     * anything else would turn every page into an open redirect. Browsers read a backslash as a
     * slash and drop tabs and line breaks anywhere in a URL ("/\t/evil.example" becomes
     * "//evil.example"), so neither those nor any other control character or space is accepted.
     */
    public static function isSafe(mixed $url): bool
    {
        return \is_string($url)
            && str_starts_with($url, '/')
            && !str_starts_with($url, '//')
            && 1 !== preg_match('/[\x00-\x20\x7F\\\\]/', $url);
    }

    public static function fromRequest(Request $request): ?string
    {
        $url = $request->query->get(self::QUERY_PARAM);

        return self::isSafe($url) ? $url : null;
    }

    /**
     * The current page as a returnTo URL. Its own returnTo is dropped: the way back is one level
     * deep, a page opened from an embed whose host was itself opened from an embed only leads back
     * to that host, which then leads back to its own list. Nesting them would make the URL grow
     * with every level, each one encoding the previous.
     */
    public static function currentPage(Request $request): string
    {
        $query = $request->query->all();
        unset($query[self::QUERY_PARAM]);

        return $request->getBaseUrl().$request->getPathInfo().([] !== $query ? '?'.http_build_query($query) : '');
    }

    /**
     * @return array<string, mixed>
     */
    public static function listState(Request $request, ?string $pageSizeQueryParameter = null): array
    {
        return self::filterListState($request->query->all(), $pageSizeQueryParameter);
    }

    /**
     * The state of the embed identified by $embedKey, as stored in the current page's URL.
     *
     * @return array<string, mixed>
     */
    public static function embedState(Request $request, string $embedKey, ?string $pageSizeQueryParameter = null): array
    {
        $states = $request->query->all()[self::QUERY_PARAM_EMBED_STATES] ?? null;
        $state = \is_array($states) ? ($states[$embedKey] ?? null) : null;

        return \is_array($state) ? self::filterListState($state, $pageSizeQueryParameter) : [];
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    private static function filterListState(array $params, ?string $pageSizeQueryParameter): array
    {
        $names = self::LIST_STATE_PARAMS;
        if (null !== $pageSizeQueryParameter) {
            $names[] = $pageSizeQueryParameter;
        }

        return array_intersect_key($params, array_flip($names));
    }

    /**
     * @param array<string, mixed> $state
     */
    public static function withEmbedState(string $url, string $embedKey, array $state): string
    {
        $fragment = parse_url($url, \PHP_URL_FRAGMENT);
        $path = (string) parse_url($url, \PHP_URL_PATH);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        $states = \is_array($query[self::QUERY_PARAM_EMBED_STATES] ?? null) ? $query[self::QUERY_PARAM_EMBED_STATES] : [];
        if ([] === $state) {
            unset($states[$embedKey]);
        } else {
            $states[$embedKey] = $state;
        }

        unset($query[self::QUERY_PARAM_EMBED_STATES]);
        if ([] !== $states) {
            $query[self::QUERY_PARAM_EMBED_STATES] = $states;
        }

        return $path
            .([] !== $query ? '?'.http_build_query($query) : '')
            .(null !== $fragment && '' !== $fragment ? '#'.$fragment : '');
    }
}
