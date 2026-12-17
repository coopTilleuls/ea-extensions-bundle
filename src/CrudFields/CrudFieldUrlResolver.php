<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields;

use CoopTilleuls\Bundle\EAExtensionsBundle\CustomizableColumns\ColumnSelectionResolver;

/**
 * Resolves the embed's fetch URL and "voir tout" URL. Consolidated here (rather than split
 * across a Twig filter and the field configurator) specifically so the "voir tout" URL always
 * stays consistent with whatever filter the fetch URL applies — see resolveSeeAllUrl().
 */
final class CrudFieldUrlResolver
{
    /**
     * @param list<string>         $crudColumns
     * @param array<string, mixed> $listState   the embed's own page/sort/filters/search, as it was left (see {@see ReturnToUrl})
     */
    public function resolveFetchUrl(string $baseUrl, bool $hideGlobalActions, bool $hideEntityActions, bool $showFilters, array $crudColumns = [], array $listState = []): string
    {
        $params = [CrudField::QUERY_PARAM_CLEAN_LAYOUT => '1'];

        if ($hideGlobalActions) {
            $params[CrudField::QUERY_PARAM_HIDE_GLOBAL_ACTIONS] = '1';
        }

        if ($hideEntityActions) {
            $params[CrudField::QUERY_PARAM_HIDE_ENTITY_ACTIONS] = '1';
        }

        if ([] !== $crudColumns) {
            $params[ColumnSelectionResolver::QUERY_PARAM] = implode(',', $crudColumns);
        }

        if ($showFilters) {
            $params[CrudField::QUERY_PARAM_SHOW_FILTERS] = '1';

            // Filters already baked into $baseUrl (e.g. via overrideIndexUrl()) are "forced":
            // the user didn't apply them and shouldn't be able to remove them via the embed's
            // own filter UI, so they're excluded from the "applied filters" count/reset link.
            $forcedFilters = self::filterKeys($baseUrl);
            if ([] !== $forcedFilters) {
                $params[CrudField::QUERY_PARAM_HIDDEN_FILTERS] = $forcedFilters;
            }
        }

        // Applied after the forced filters were read from $baseUrl: the restored filters hold the
        // user's own ones too, which must stay removable.
        return self::mergeQuery(self::appendQuery($baseUrl, $params), $listState);
    }

    /**
     * Sets (or replaces) query parameters of a URL, keeping its fragment.
     *
     * @param array<string, mixed> $params
     */
    public static function mergeQuery(string $url, array $params): string
    {
        if ([] === $params) {
            return $url;
        }

        $fragmentStart = strpos($url, '#');
        $fragment = false !== $fragmentStart ? substr($url, $fragmentStart) : '';
        $url = false !== $fragmentStart ? substr($url, 0, $fragmentStart) : $url;

        $queryStart = strpos($url, '?');
        parse_str(false !== $queryStart ? substr($url, $queryStart + 1) : '', $query);
        $path = false !== $queryStart ? substr($url, 0, $queryStart) : $url;

        return $path.'?'.http_build_query(array_replace($query, $params)).$fragment;
    }

    /**
     * Defaults "voir tout" to whatever overrideIndexUrl() resolved to (so it reflects the same
     * business filter as the embed's fetch), falling back to the bare unfiltered index only
     * when overrideIndexUrl() was never called. setSeeAllUrl() always takes precedence, for the
     * cases where the two genuinely should differ.
     */
    public function resolveSeeAllUrl(?string $explicitSeeAllUrl, ?string $overrideIndexUrl, string $bareIndexUrl, bool $forceFilters = false): string
    {
        $url = $explicitSeeAllUrl ?? $overrideIndexUrl ?? $bareIndexUrl;

        $forcedFilters = $forceFilters ? self::filterKeys($url) : [];
        if ([] === $forcedFilters) {
            return $url;
        }

        return self::appendQuery($url, [CrudField::QUERY_PARAM_HIDDEN_FILTERS => $forcedFilters]);
    }

    /**
     * @return list<string>
     */
    private static function filterKeys(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        if (empty($params['filters']) || !is_array($params['filters'])) {
            return [];
        }

        return array_map(strval(...), array_keys($params['filters']));
    }

    /**
     * @param array<string, string|list<string>> $params
     */
    private static function appendQuery(string $url, array $params): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.http_build_query($params);
    }
}
