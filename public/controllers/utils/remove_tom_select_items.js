/**
 * Removes several items of a TomSelect in one pass.
 *
 * TomSelect's removeItem() — which clear() also calls for each item — rewrites the whole original <select>
 * after every item, so removing n items costs n² DOM operations: a few hundred selected structures froze the
 * page for several seconds. This does what removeItem() does, but rewrites the <select> and emits "change"
 * only once.
 *
 * Relies on TomSelect 2.x internals (items, activeItems, caretPos, controlChildren()): check it when
 * upgrading TomSelect.
 */
export function removeItems(tomselect, values) {
    const valuesToRemove = new Set(Array.from(values, String));
    const removed = [];
    let removedBeforeCaret = 0;

    tomselect.controlChildren().forEach((item, index) => {
        if (!valuesToRemove.has(item.dataset.value)) {
            return;
        }

        item.remove();
        removed.push(item);
        if (index < tomselect.caretPos) {
            removedBeforeCaret++;
        }
    });

    if (removed.length === 0) {
        return;
    }

    tomselect.items = tomselect.items.filter((value) => !valuesToRemove.has(String(value)));
    tomselect.activeItems = tomselect.activeItems.filter((item) => !valuesToRemove.has(item.dataset.value));
    tomselect.lastQuery = null;
    tomselect.setCaret(tomselect.caretPos - removedBeforeCaret);
    tomselect.updateOriginalInput();
    tomselect.refreshState();
    tomselect.positionDropdown();

    removed.forEach((item) => {
        const value = item.dataset.value;
        if (!tomselect.settings.persist && Object.hasOwn(tomselect.userOptions, value)) {
            tomselect.removeOption(value, true);
        }
        tomselect.trigger('item_remove', value, item);
    });
}

export function clearItems(tomselect) {
    removeItems(tomselect, tomselect.items);
}
