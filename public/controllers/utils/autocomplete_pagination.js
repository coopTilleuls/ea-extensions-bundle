/**
 * Pagination helpers for a controller that overrides an EasyAdmin autocomplete's TomSelect `load`.
 *
 * EasyAdmin enables TomSelect's `virtual_scroll` plugin on every remote autocomplete: when the
 * dropdown is scrolled to its end, the plugin loads `getUrl(query)`, i.e. the next page stored by
 * `setNextUrl(query, url)` from the endpoint's `next_page`. A `load` override that skips this only
 * ever offers the endpoint's first page. Every helper degrades to a single, unpaginated fetch when
 * the plugin isn't there.
 */

/**
 * URL to fetch for a `load(query)` call: the first page of `buildFirstUrl(query)` for a fresh load
 * (`query === undefined`, as the controllers trigger it), the stored next page when the plugin
 * loads more results for the query it already has.
 */
export function resolvePageUrl(tomselect, query, buildFirstUrl) {
    tomselect.settings.firstUrl = buildFirstUrl;

    if (undefined === query || 'function' !== typeof tomselect.getUrl) {
        tomselect.clearPagination?.();

        return buildFirstUrl(query);
    }

    return tomselect.getUrl(query);
}

/**
 * Stores the page following `json`'s results. Must run before
 * TomSelect's `load` callback, which renders the "loading more" footer from it. A fresh load is
 * stored under the empty query, the one the plugin asks for when the dropdown is scrolled without
 * any search typed.
 */
export function storeNextPageUrl(tomselect, query, json) {
    tomselect.setNextUrl?.(query ?? '', json?.next_page);
}

/**
 * Replaces the options with a fresh first page. Pages stored for the previous filter must not be
 * appended to the new ones, and TomSelect's preload on focus would otherwise load the stored next
 * page as if it were a first one (the controllers already loaded the options it would preload).
 */
export function reloadFirstPage(tomselect) {
    tomselect.clearPagination?.();
    tomselect.wrapper?.classList.add('preloaded');
    tomselect.load();
}

/**
 * Fetches every page of an autocomplete endpoint, for callers that need the whole result set (an
 * intersection between endpoints can't be computed page by page). Returns the first page's JSON
 * with every page's results. A page that fails rejects the whole fetch: results missing a page
 * would silently drop entities from the intersection.
 */
export async function fetchAllPages(url) {
    const firstPage = await fetchJson(url);
    if (!Array.isArray(firstPage?.results)) {
        return firstPage;
    }

    const results = [...firstPage.results];
    const visited = new Set([url]);
    let nextUrl = firstPage.next_page;
    while (nextUrl && !visited.has(nextUrl)) {
        visited.add(nextUrl);
        const page = await fetchJson(nextUrl);
        results.push(...(page?.results ?? []));
        nextUrl = page?.next_page;
    }

    return { ...firstPage, results, next_page: null };
}

async function fetchJson(url) {
    const response = await fetch(url);
    if (!response.ok) {
        throw new Error(`The autocomplete endpoint answered ${response.status} for ${url}.`);
    }

    return response.json();
}
