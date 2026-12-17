import {
    OPENS_ABOVE_CLASS,
    opensAbove,
    watchAutocompleteDropdowns,
    watchDropdownPosition,
} from '../../public/controllers/utils/autocomplete_dropdown';
import { clearDOM, mountDOM } from './stimulus-helpers';

const VIEWPORT_HEIGHT = 800;

/**
 * A TomSelect whose field sits at `fieldTop` in the viewport, with a dropdown of `dropdownHeight`.
 */
function createTomSelect({ fieldTop, dropdownHeight, settings = {} }) {
    const listeners = {};
    const wrapper = document.createElement('div');
    wrapper.className = 'ts-wrapper';
    wrapper.getBoundingClientRect = () => ({ top: fieldTop, bottom: fieldTop + 40 });
    const dropdown = document.createElement('div');
    wrapper.append(dropdown);
    let height = dropdownHeight;
    Object.defineProperty(dropdown, 'offsetHeight', { get: () => height });

    const tomselect = {
        wrapper,
        dropdown,
        settings,
        isOpen: false,
        on: vi.fn((event, handler) => {
            listeners[event] = [...(listeners[event] ?? []), handler];
        }),
        open() {
            tomselect.isOpen = true;
            (listeners.dropdown_open ?? []).forEach((handler) => handler());
        },
        close() {
            tomselect.isOpen = false;
            (listeners.dropdown_close ?? []).forEach((handler) => handler());
        },
        // Results rendered by TomSelect's load callback, which then triggers "load".
        loadResults(value) {
            height = value;
            (listeners.load ?? []).forEach((handler) => handler());
        },
    };

    return tomselect;
}

const isAbove = (tomselect) => tomselect.dropdown.classList.contains(OPENS_ABOVE_CLASS);

describe('autocomplete dropdown position', () => {
    beforeEach(() => {
        Object.defineProperty(document.documentElement, 'clientHeight', { configurable: true, value: VIEWPORT_HEIGHT });
    });

    afterEach(() => {
        clearDOM();
    });

    describe('opensAbove', () => {
        it('keeps the dropdown below when it fits there', () => {
            expect(opensAbove({ top: 500, bottom: 540 }, 250, VIEWPORT_HEIGHT)).toBe(false);
        });

        it('opens above when the dropdown does not fit below and there is more room above', () => {
            expect(opensAbove({ top: 700, bottom: 740 }, 250, VIEWPORT_HEIGHT)).toBe(true);
        });

        it('keeps the dropdown below when there is even less room above', () => {
            expect(opensAbove({ top: 100, bottom: 140 }, 900, VIEWPORT_HEIGHT)).toBe(false);
        });
    });

    describe('watchDropdownPosition', () => {
        it('opens above a field near the bottom of the viewport', () => {
            const tomselect = createTomSelect({ fieldTop: 700, dropdownHeight: 250 });
            watchDropdownPosition(tomselect);

            tomselect.open();

            expect(isAbove(tomselect)).toBe(true);
        });

        it('opens below a field with room under it', () => {
            const tomselect = createTomSelect({ fieldTop: 200, dropdownHeight: 250 });
            watchDropdownPosition(tomselect);

            tomselect.open();

            expect(isAbove(tomselect)).toBe(false);
        });

        it('moves up once the loaded results no longer fit below', () => {
            const tomselect = createTomSelect({ fieldTop: 600, dropdownHeight: 40 });
            watchDropdownPosition(tomselect);
            tomselect.open();
            expect(isAbove(tomselect)).toBe(false);

            tomselect.loadResults(250);

            expect(isAbove(tomselect)).toBe(true);
        });

        it('does not move back down while open as the results narrow down', () => {
            const tomselect = createTomSelect({ fieldTop: 700, dropdownHeight: 250 });
            watchDropdownPosition(tomselect);
            tomselect.open();

            tomselect.loadResults(40);

            expect(isAbove(tomselect)).toBe(true);
        });

        it('starts over from below on the next opening', () => {
            const tomselect = createTomSelect({ fieldTop: 700, dropdownHeight: 250 });
            watchDropdownPosition(tomselect);
            tomselect.open();
            tomselect.close();
            expect(isAbove(tomselect)).toBe(false);

            tomselect.loadResults(40);
            tomselect.open();

            expect(isAbove(tomselect)).toBe(false);
        });

        it('ignores a load while the dropdown is closed', () => {
            const tomselect = createTomSelect({ fieldTop: 600, dropdownHeight: 40 });
            watchDropdownPosition(tomselect);
            tomselect.open();
            tomselect.close();

            tomselect.loadResults(250);

            expect(isAbove(tomselect)).toBe(false);
        });

        it('leaves alone a dropdown positioned by TomSelect itself', () => {
            const tomselect = createTomSelect({ fieldTop: 700, dropdownHeight: 250, settings: { dropdownParent: 'body' } });
            watchDropdownPosition(tomselect);

            tomselect.open();

            expect(tomselect.on).not.toHaveBeenCalled();
            expect(isAbove(tomselect)).toBe(false);
        });

        it('watches a TomSelect only once', () => {
            const tomselect = createTomSelect({ fieldTop: 700, dropdownHeight: 250 });
            watchDropdownPosition(tomselect);
            watchDropdownPosition(tomselect);

            expect(tomselect.on).toHaveBeenCalledTimes(3);
        });
    });

    describe('watchAutocompleteDropdowns', () => {
        const attach = (container, fieldTop) => {
            const tomselect = createTomSelect({ fieldTop, dropdownHeight: 250 });
            const select = document.createElement('select');
            select.tomselect = tomselect;
            const row = document.createElement('div');
            row.append(select);
            container.append(row);
            row.append(tomselect.wrapper);

            return tomselect;
        };

        it('watches the TomSelects already in the page and the ones created afterwards', async () => {
            const container = mountDOM('<div></div>');
            const existing = attach(container, 700);
            const observer = watchAutocompleteDropdowns(container);

            const created = attach(container, 700);
            await new Promise((resolve) => setTimeout(resolve));

            existing.open();
            created.open();
            expect(isAbove(existing)).toBe(true);
            expect(isAbove(created)).toBe(true);
            observer.disconnect();
        });

        it('ignores a wrapper whose TomSelect is not found', () => {
            const container = mountDOM('<div><div class="ts-wrapper"></div></div>');

            expect(() => watchAutocompleteDropdowns(container).disconnect()).not.toThrow();
        });
    });
});
