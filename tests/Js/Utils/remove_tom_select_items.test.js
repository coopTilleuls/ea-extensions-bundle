import { clearItems, removeItems } from '../../../public/controllers/utils/remove_tom_select_items';

// Only the TomSelect internals the helper touches: items rendered in the control, and the methods
// removeItem() calls after removing one.
function createTomSelect(values, { caretPos = values.length, activeValues = [], userOptions = {} } = {}) {
    const control = document.createElement('div');
    values.forEach((value) => {
        const item = document.createElement('div');
        item.dataset.tsItem = '';
        item.dataset.value = value;
        control.append(item);
    });

    const tomselect = {
        items: [...values],
        caretPos,
        lastQuery: 'previous',
        settings: { persist: false },
        userOptions,
        controlChildren: () => Array.from(control.querySelectorAll('[data-ts-item]')),
        setCaret: vi.fn((position) => {
            tomselect.caretPos = position;
        }),
        updateOriginalInput: vi.fn(),
        refreshState: vi.fn(),
        positionDropdown: vi.fn(),
        removeOption: vi.fn(),
        trigger: vi.fn(),
    };
    tomselect.activeItems = tomselect.controlChildren().filter((item) => activeValues.includes(item.dataset.value));

    return tomselect;
}

const renderedValues = (tomselect) => tomselect.controlChildren().map((item) => item.dataset.value);

describe('removeItems', () => {
    it('removes the given items and keeps the others in order', () => {
        const tomselect = createTomSelect(['1', '2', '3', '4']);

        removeItems(tomselect, ['2', '4']);

        expect(tomselect.items).toEqual(['1', '3']);
        expect(renderedValues(tomselect)).toEqual(['1', '3']);
        expect(tomselect.lastQuery).toBeNull();
        expect(tomselect.refreshState).toHaveBeenCalled();
    });

    it('rewrites the original select once, and emits a single change, whatever the number of removed items', () => {
        const values = Array.from({ length: 500 }, (_, index) => String(index));
        const tomselect = createTomSelect(values);

        removeItems(tomselect, values);

        expect(tomselect.items).toEqual([]);
        expect(tomselect.updateOriginalInput).toHaveBeenCalledExactlyOnceWith();
    });

    it('leaves the TomSelect untouched when no value is selected', () => {
        const tomselect = createTomSelect(['1', '2']);

        removeItems(tomselect, ['9']);

        expect(tomselect.items).toEqual(['1', '2']);
        expect(tomselect.updateOriginalInput).not.toHaveBeenCalled();
        expect(tomselect.trigger).not.toHaveBeenCalled();
    });

    it('moves the caret back by the items removed before it', () => {
        const tomselect = createTomSelect(['1', '2', '3', '4'], { caretPos: 3 });

        removeItems(tomselect, ['1', '4']);

        expect(tomselect.setCaret).toHaveBeenCalledWith(2);
    });

    it('drops the removed items from the active ones', () => {
        const tomselect = createTomSelect(['1', '2', '3'], { activeValues: ['2', '3'] });

        removeItems(tomselect, ['2']);

        expect(tomselect.activeItems.map((item) => item.dataset.value)).toEqual(['3']);
    });

    it('removes the options created by the user, and reports every removed item', () => {
        const tomselect = createTomSelect(['1', '2', '3'], { userOptions: { 2: { value: '2' } } });

        removeItems(tomselect, ['2', '3']);

        expect(tomselect.removeOption).toHaveBeenCalledExactlyOnceWith('2', true);
        expect(tomselect.trigger.mock.calls.map(([event, value]) => [event, value])).toEqual([
            ['item_remove', '2'],
            ['item_remove', '3'],
        ]);
    });

    it('keeps the options created by the user when TomSelect persists them', () => {
        const tomselect = createTomSelect(['1', '2'], { userOptions: { 2: { value: '2' } } });
        tomselect.settings.persist = true;

        removeItems(tomselect, ['2']);

        expect(tomselect.removeOption).not.toHaveBeenCalled();
    });
});

describe('clearItems', () => {
    it('removes every item', () => {
        const tomselect = createTomSelect(['1', '2', '3']);

        clearItems(tomselect);

        expect(tomselect.items).toEqual([]);
        expect(renderedValues(tomselect)).toEqual([]);
        expect(tomselect.updateOriginalInput).toHaveBeenCalledExactlyOnceWith();
    });
});
