import { Application } from '@hotwired/stimulus';
import { fireEvent, waitFor } from '@testing-library/dom';
import { clearDOM, mountDOM } from '../stimulus-helpers';
import Controller from '../../../public/controllers/select_all_options_controller';

const IDENTIFIER = 'coop-tilleuls--ea-extensions--select-all-options';

/**
 * TomSelect, with the behavior of the virtual_scroll plugin EasyAdmin enables on remote
 * autocompletes: each load('') replaces the unselected options with the next page, and
 * canLoad('') stays true while a next page is stored. Without `paginated`, the load stores no
 * next page, like a refresh-* controller's load when the plugin is missing.
 */
function createMockTomSelect({ options = {}, pages = [], paginated = true, loadedSearches = {} } = {}) {
    const listeners = {};
    let pageIndex = 0;
    let hasPagination = false;

    const tomSelect = {
        options,
        items: [],
        loadedSearches,
        isPending: false,
        addItem: vi.fn((value) => {
            if (!tomSelect.items.includes(value)) {
                tomSelect.items.push(value);
            }
        }),
        refreshState: vi.fn(),
        updateOriginalInput: vi.fn(),
        close: vi.fn(),
        on: vi.fn((event, handler) => {
            if (!listeners[event]) listeners[event] = [];
            listeners[event].push(handler);
        }),
        off: vi.fn((event, handler) => {
            if (listeners[event]) {
                listeners[event] = listeners[event].filter((h) => h !== handler);
            }
        }),
        clearPagination: vi.fn(() => {
            hasPagination = false;
            pageIndex = 0;
        }),
        canLoad: vi.fn((query) => (hasPagination ? pageIndex < pages.length : !(query in tomSelect.loadedSearches))),
        load: vi.fn((query) => {
            if (!tomSelect.canLoad(query)) {
                return;
            }

            const page = pages[Math.min(pageIndex, pages.length - 1)] ?? [];
            pageIndex++;
            Object.keys(tomSelect.options)
                .filter((value) => !tomSelect.items.includes(value))
                .forEach((value) => delete tomSelect.options[value]);
            page.forEach((value) => {
                tomSelect.options[value] = {};
            });
            if (paginated) {
                hasPagination = true;
                tomSelect.loadedSearches[query] = true;
            }

            setTimeout(() => (listeners['load'] ?? []).forEach((h) => h()));
        }),
    };

    return tomSelect;
}

describe('select-all-options controller', () => {
    let application;

    afterEach(() => {
        application?.stop();
        application = undefined;
        clearDOM();
        vi.restoreAllMocks();
    });

    function mount({ disabled = false, eaWidget = null, endpointUrl = null } = {}) {
        const container = mountDOM(`
            <div data-controller="${IDENTIFIER}">
                <select ${disabled ? 'disabled' : ''}
                        ${eaWidget ? `data-ea-widget="${eaWidget}"` : ''}
                        ${endpointUrl ? `data-ea-autocomplete-endpoint-url="${endpointUrl}"` : ''}></select>
                <button type="button" data-action="click->${IDENTIFIER}#selectAll">Select all</button>
            </div>
        `);
        const selectElement = container.querySelector('select');
        const button = container.querySelector('button');

        return { container, selectElement, button };
    }

    async function start() {
        application = Application.start();
        application.register(IDENTIFIER, Controller);
        await waitFor(() => expect(application.controllers.length).toBeGreaterThan(0));
    }

    it('selects every known option directly for a locally-populated field', async () => {
        const { selectElement, button } = mount();
        const tomSelect = createMockTomSelect({ options: { 1: {}, 2: {}, 3: {} } });
        selectElement.tomselect = tomSelect;

        await start();
        fireEvent.click(button);

        await waitFor(() => expect(tomSelect.updateOriginalInput).toHaveBeenCalledTimes(1));
        expect(tomSelect.items).toEqual(['1', '2', '3']);
        expect(tomSelect.addItem).toHaveBeenCalledWith('1', true);
        expect(tomSelect.isPending).toBe(false);
        expect(tomSelect.load).not.toHaveBeenCalled();
    });

    it('does nothing when the field is disabled', async () => {
        const { selectElement, button } = mount({ disabled: true });
        const tomSelect = createMockTomSelect({ options: { 1: {} } });
        selectElement.tomselect = tomSelect;

        await start();
        fireEvent.click(button);

        await new Promise((resolve) => setTimeout(resolve, 20));
        expect(tomSelect.addItem).not.toHaveBeenCalled();
    });

    it('selects every known option directly for a locally-populated ChoiceField, even when EasyAdmin marks it as an autocomplete widget', async () => {
        // Regression test: EasyAdmin sets data-ea-widget="ea-autocomplete" on a plain
        // ChoiceField::autocomplete() with fixed local choices too, not just on a real remote
        // endpoint field. Branching on that widget marker alone (instead of the endpoint URL's
        // presence) used to call tomselect.load(''), which silently no-ops when there's no
        // remote `load` callback configured — "select all" did nothing, with no error at all.
        const { selectElement, button } = mount({ eaWidget: 'ea-autocomplete' });
        const tomSelect = createMockTomSelect({ options: { fiction: {}, poetry: {} } });
        selectElement.tomselect = tomSelect;

        await start();
        fireEvent.click(button);

        await waitFor(() => expect(tomSelect.items).toEqual(['fiction', 'poetry']));
        expect(tomSelect.load).not.toHaveBeenCalled();
    });

    describe('autocomplete field with a remote endpoint', () => {
        const endpointUrl = 'https://example.com/autocomplete';

        it('selects every page of the empty query, not only the loaded one', async () => {
            const { selectElement, button } = mount({ eaWidget: 'ea-autocomplete', endpointUrl });
            const tomSelect = createMockTomSelect({ pages: [['1', '2'], ['3', '4'], ['5']] });
            selectElement.tomselect = tomSelect;

            await start();
            fireEvent.click(button);

            await waitFor(() => expect(tomSelect.close).toHaveBeenCalled());
            expect(tomSelect.load).toHaveBeenCalledTimes(3);
            expect(tomSelect.load).toHaveBeenCalledWith('');
            expect(tomSelect.items).toEqual(['1', '2', '3', '4', '5']);
            expect(tomSelect.updateOriginalInput).toHaveBeenCalledTimes(1);
            expect(selectElement.classList.contains('select-all-pending-load')).toBe(false);
        });

        it('reloads the empty query even when it was already loaded, without selecting the options of an earlier search', async () => {
            // The empty query may already be cached (or its pagination over): TomSelect would
            // refuse to load it, and only the options on offer, a stale search's, would be selected.
            const { selectElement, button } = mount({ eaWidget: 'ea-autocomplete', endpointUrl });
            const tomSelect = createMockTomSelect({
                options: { stale: {} },
                pages: [['1', '2']],
                loadedSearches: { '': true, partial: true },
            });
            selectElement.tomselect = tomSelect;

            await start();
            fireEvent.click(button);

            await waitFor(() => expect(tomSelect.close).toHaveBeenCalled());
            expect(tomSelect.clearPagination).toHaveBeenCalled();
            expect(tomSelect.items).toEqual(['1', '2']);
        });

        it('stops when a load stores no next page', async () => {
            const { selectElement, button } = mount({ eaWidget: 'ea-autocomplete', endpointUrl });
            const tomSelect = createMockTomSelect({ pages: [['1', '2']], paginated: false });
            selectElement.tomselect = tomSelect;

            await start();
            fireEvent.click(button);

            await waitFor(() => expect(tomSelect.close).toHaveBeenCalled());
            expect(tomSelect.items).toEqual(['1', '2']);
            expect(tomSelect.load).toHaveBeenCalledTimes(2);
        });

        it('ignores a second click while the pages load', async () => {
            const { selectElement, button } = mount({ eaWidget: 'ea-autocomplete', endpointUrl });
            const tomSelect = createMockTomSelect({ pages: [['1'], ['2']] });
            selectElement.tomselect = tomSelect;

            await start();
            fireEvent.click(button);
            fireEvent.click(button);

            await waitFor(() => expect(tomSelect.close).toHaveBeenCalled());
            await new Promise((resolve) => setTimeout(resolve, 20));
            expect(tomSelect.load).toHaveBeenCalledTimes(2);
            expect(tomSelect.items).toEqual(['1', '2']);
        });
    });
});
