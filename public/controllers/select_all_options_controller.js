import { Controller } from '@hotwired/stimulus';

/**
 * Selects every available option on a TomSelect-enhanced field, from a sibling button.
 *
 * I/O:
 *   action:
 *      - `data-action="click-><identifier>#selectAll"` on a button that's a sibling of the
 *        `<select>` (same parent element) — this controller has no targets/values of its own,
 *        `data-controller` just needs to be on an ancestor of that button (its own field row is
 *        enough, see the example below).
 *
 * For a locally-populated field, every already-known option is selected directly. For a
 * TomSelect autocomplete field (remote results), the empty query is loaded page after page
 * through the field's own `load` (EasyAdmin's, or a refresh-* controller's), each page being
 * selected before the next one loads, until the endpoint has no next page.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    async selectAll(event) {
        event.preventDefault();

        const element = event.currentTarget.parentElement.querySelector('select');
        if (element.disabled) {
            return;
        }

        const { tomselect } = element;

        // A field can carry `data-ea-widget="ea-autocomplete"` (TomSelect-enhanced UI) while
        // still being backed by a fixed, local choice list rather than a remote endpoint — a
        // plain `ChoiceField::autocomplete()` is exactly that case. Only a field with an actual
        // endpoint URL has a TomSelect `load` callback capable of returning anything from an
        // empty-query fetch; branch on that presence, not on the widget marker.
        if (!element.dataset.eaAutocompleteEndpointUrl) {
            addKnownOptions(tomselect);
            tomselect.updateOriginalInput();

            return;
        }

        // Flagged on the element: a second click while the pages load would start a second loop.
        if (element.classList.contains('select-all-pending-load')) {
            return;
        }

        element.classList.add('select-all-pending-load');
        try {
            await selectEveryPage(tomselect);
        } finally {
            element.classList.remove('select-all-pending-load');
            tomselect.close();
        }
    }
}

/**
 * The options on offer may be a stale search, or only the server-rendered selection: the empty
 * query is loaded again from its first page, bypassing TomSelect's cache of loaded searches and
 * the `virtual_scroll` pagination of an earlier load, both of which would block it. While the
 * plugin stores a next page for the empty query, `canLoad('')` stays true and the next
 * `load('')` fetches that page; selected options survive the plugin's reset of the list between
 * two pages.
 */
async function selectEveryPage(tomselect) {
    delete tomselect.loadedSearches?.[''];
    tomselect.clearPagination?.();

    let knownCount = -1;
    while (tomselect.canLoad('')) {
        await loadEmptyQuery(tomselect);
        addKnownOptions(tomselect);

        // A `load` that stores no next page (a refresh-* controller's, without the plugin) never
        // marks the search as loaded: stop once a page brings nothing new.
        const count = Object.keys(tomselect.options).length;
        if (count === knownCount) {
            break;
        }
        knownCount = count;
    }

    // Selected silently page after page: listeners (refresh-* controllers) refresh only once.
    tomselect.updateOriginalInput();
}

function loadEmptyQuery(tomselect) {
    return new Promise((resolve) => {
        const onLoad = () => {
            tomselect.off('load', onLoad);
            resolve();
        };
        tomselect.on('load', onLoad);
        tomselect.load('');
    });
}

/**
 * addItem() re-renders the dropdown and syncs the `<select>` on every item: quadratic over
 * hundreds of options, enough to freeze the page. `isPending` defers that work to the end of the
 * batch.
 */
function addKnownOptions(tomselect) {
    tomselect.isPending = true;
    try {
        Object.keys(tomselect.options).forEach((value) => tomselect.addItem(value, true));
    } finally {
        tomselect.isPending = false;
    }

    tomselect.refreshState();
}
