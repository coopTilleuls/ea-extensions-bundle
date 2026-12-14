import { Controller } from '@hotwired/stimulus';
import { removeItems } from './utils/remove_tom_select_items.js';
import waitForTomSelect from './utils/wait_for_tom_select.js';
import { fetchAllPages, reloadFirstPage } from './utils/autocomplete_pagination.js';

/**
 * Refreshes a TomSelect-enhanced autocomplete field's choices whenever one or more other
 * fields change, intersecting each listened field's own API results.
 *
 * I/O:
 *   targets:
 *      - field: the autocomplete select to refresh
 *   values:
 *      - listen (Array, required): related field names which should trigger a refresh; each
 *        entry is matched against the DOM by name (`foo` matches `form[foo]`, `form[foo][]`,
 *        `form[foo][autocomplete]` or `form[foo][autocomplete][]`)
 *      - filterName (String, optional, default "filtered_id[]"): query-string key sent with
 *        each listened field's selected id(s) when fetching the target's options
 *      - comparisonEqual (String, optional): when set, also sends `?<comparisonEqual>=%3D` on
 *        every fetch
 *
 * Each listened field's results are fetched page after page (the endpoint's `next_page`) before
 * being intersected: the target offers the whole intersection, without loading more on scroll.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static values = {
        listen: Array,
        filterName: { type: String, default: 'filtered_id[]' },
        comparisonEqual: String,
    };
    static targets = ['field'];

    initialize() {
        this.fields = [];
        this.fetchedFilteredResults = Array.from(this.fieldTarget.options)
            .filter((option) => option.value)
            .map((option) => ({
                entityId: option.value,
                text: option.textContent,
            }));
    }

    async fieldTargetConnected() {
        if (!this.listenValue || this.listenValue.length === 0) {
            throw new Error('The "listen" value must be defined and non-empty.');
        }

        // Wait for the target's own TomSelect before touching it below (enable/disable,
        // add/remove options...) — EasyAdmin's autocomplete initialization isn't ordered
        // relative to Stimulus controller connection, so it may not have run yet.
        await waitForTomSelect(this.fieldTarget);

        for (const fieldName of this.listenValue) {
            const fieldToListen = this.findField(fieldName);
            if (!fieldToListen) {
                console.warn(`No field found for name "${fieldName}"`);
                continue;
            }

            this.fields.push({ fieldName, element: fieldToListen });

            const listenTomSelect = await waitForTomSelect(fieldToListen);
            listenTomSelect.on('change', () => {
                this.refreshOptions();
            });

            const fieldToListenValue = Array.isArray(listenTomSelect.getValue())
                ? listenTomSelect.getValue()
                : [listenTomSelect.getValue()];
            listenTomSelect.trigger('change', fieldToListenValue);
        }

        this.refreshIsEnabled();

        // TomSelect loads the typed query itself through settings.load: reloading here would race
        // with it and mix unfiltered results into the search ones.
        this.fieldTarget.tomselect.on('type', (str) => {
            if (str === '') {
                this.resetTomSelect();
            }
        });

        this.fieldTarget.tomselect.on('blur', () => this.resetTomSelect());
    }

    findField(fieldName) {
        return document.querySelector(
            `[name$="[${fieldName}]"], [name$="[${fieldName}][]"], [name$="[${fieldName}][autocomplete][]"], [name$="[${fieldName}][autocomplete]"]`
        );
    }

    resetTarget() {
        this.fetchedFilteredResults = [];
        this.disableTarget();
    }

    refreshIsEnabled() {
        this.fetchedFilteredResults.length > 0
            ? this.enableTarget()
            : this.disableTarget();
    }

    enableTarget(resetChoices = true) {
        this.fieldTarget.tomselect.enable();
        this.toggleSelectAllButton(true);

        if (resetChoices) {
            this.removeOldItems(this.fetchedFilteredResults);
        }
    }

    disableTarget() {
        this.removeOldItems();
        this.fieldTarget.tomselect.disable();
        this.toggleSelectAllButton();
    }

    resetTomSelect() {
        this.fieldTarget.tomselect.clearOptions();
        reloadFirstPage(this.fieldTarget.tomselect);
    }

    refreshOptions() {
        this.resetChoicesOnLoad = true;

        this.fieldTarget.tomselect.settings.load = async (query, callback) => {
            const url = new URL(this.fieldTarget.dataset.eaAutocompleteEndpointUrl);
            url.searchParams.delete(this.filterNameValue);

            if (this.comparisonEqualValue) {
                url.searchParams.append(this.comparisonEqualValue, '=');
            }

            if (query) {
                // URLSearchParams.append() already percent-encodes the value — encoding it here
                // too would double-encode (a space becomes "%2520" instead of "%20").
                url.searchParams.append('query', query);
            } else {
                url.searchParams.delete('query');
            }

            const allResults = [];

            for (const field of this.fields) {
                url.searchParams.delete(this.filterNameValue);

                if (Array.isArray(field.element.tomselect.items) && field.element.tomselect.items.length === 0) {
                    this.resetTarget();
                    callback([]);

                    return;
                }

                field.element.tomselect.items.forEach((item) => url.searchParams.append(this.filterNameValue, item));

                try {
                    // Intersecting first pages only would drop entities listed further on.
                    const json = await fetchAllPages(url.toString());

                    if (query === undefined && (!json.results || json.results.length === 0)) {
                        this.resetTarget();
                        callback([]);
                        return;
                    }

                    if (json?.results?.length) {
                        allResults.push(json.results);
                    }
                } catch (e) {
                    console.error('Error fetching results:', e);
                    callback([]);

                    return;
                }
            }

            let intersection = [];
            if (allResults.length > 0) {
                intersection = allResults
                    .map((results) => results.map((r) => r.entityId))
                    .reduce((acc, ids) => acc.filter((id) => ids.includes(id)));
            }

            this.fetchedFilteredResults = allResults.length > 0
                ? allResults[0].filter((r) => intersection.includes(r.entityId))
                : [];

            // Search results are partial: only an unfiltered load may drop the selected items no
            // longer allowed.
            const resetChoices = this.resetChoicesOnLoad && !query;
            if (!query) {
                this.resetChoicesOnLoad = false;
            }

            this.enableTarget(resetChoices);
            callback(this.fetchedFilteredResults);
        };

        reloadFirstPage(this.fieldTarget.tomselect);
    }

    removeOldItems(newOptions = []) {
        if (!this.fieldTarget) {
            return;
        }

        const newIds = new Set(newOptions.map((option) => option.entityId));
        const values = Array.isArray(this.fieldTarget.tomselect.getValue())
            ? this.fieldTarget.tomselect.getValue()
            : [this.fieldTarget.tomselect.getValue()];

        // Removed first, so that clearOptions(), which keeps the options of selected items, drops theirs.
        removeItems(this.fieldTarget.tomselect, values.filter((item) => !newIds.has(item)));
        this.fieldTarget.tomselect.clearOptions();
        this.fieldTarget.tomselect.addOptions(newOptions);
    }

    toggleSelectAllButton(active = false) {
        const button = this.fieldTarget.parentElement.querySelector('.select-all');
        if (button) {
            button.disabled = !active;
        }
    }
}
