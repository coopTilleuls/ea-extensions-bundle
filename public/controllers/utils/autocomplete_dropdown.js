import '../../styles/autocomplete_dropdown.css';

/**
 * Opens a TomSelect dropdown above its field when it doesn't fit below it.
 *
 * TomSelect (EasyAdmin's autocomplete widget) always opens its dropdown below the field. On a
 * field near the bottom of the page, the dropdown ends up half off-screen, and since it is
 * absolutely positioned, it also stretches the page past its layout (the sidebar no longer
 * covers the whole height). Like a native select, it now opens above the field when there isn't
 * enough room below and there is more room above.
 *
 * The direction is chosen when the dropdown opens, then checked again after each load: a remote
 * autocomplete opens nearly empty ("loading") and grows once its results arrive, or when the next
 * page is appended on scroll. While it stays open, it only ever moves up: moving back down as
 * results narrow down would make it jump while the user types.
 */

export const OPENS_ABOVE_CLASS = 'ea-extensions-dropdown-above';

const watched = new WeakSet();

export function opensAbove(wrapperRect, dropdownHeight, viewportHeight) {
    const below = viewportHeight - wrapperRect.bottom;

    return dropdownHeight > below && wrapperRect.top > below;
}

export function watchDropdownPosition(tomselect) {
    // With a dropdownParent, TomSelect positions the dropdown itself, against the page.
    if (watched.has(tomselect) || tomselect.settings?.dropdownParent) {
        return;
    }
    watched.add(tomselect);

    const { dropdown } = tomselect;
    const place = () => {
        if (!tomselect.isOpen || dropdown.classList.contains(OPENS_ABOVE_CLASS)) {
            return;
        }

        const above = opensAbove(
            tomselect.wrapper.getBoundingClientRect(),
            dropdown.offsetHeight,
            document.documentElement.clientHeight,
        );
        dropdown.classList.toggle(OPENS_ABOVE_CLASS, above);
    };

    tomselect.on('dropdown_open', () => {
        dropdown.classList.remove(OPENS_ABOVE_CLASS);
        place();
    });
    tomselect.on('load', place);
    tomselect.on('dropdown_close', () => dropdown.classList.remove(OPENS_ABOVE_CLASS));
}

/**
 * The original field of a TomSelect wrapper: TomSelect inserts its wrapper next to it.
 */
function tomselectOf(wrapper) {
    return [...(wrapper.parentElement?.children ?? [])]
        .find((element) => element.tomselect?.wrapper === wrapper)
        ?.tomselect;
}

function watchWrappersIn(node) {
    if (!(node instanceof Element)) {
        return;
    }

    const wrappers = node.matches('.ts-wrapper') ? [node] : node.querySelectorAll('.ts-wrapper');
    wrappers.forEach((wrapper) => {
        const tomselect = tomselectOf(wrapper);
        if (tomselect) {
            watchDropdownPosition(tomselect);
        }
    });
}

/**
 * Watches every TomSelect of the page, including the ones EasyAdmin creates later (on page load,
 * in a collection item, in a form loaded afterwards): each one inserts its wrapper in the DOM.
 */
export function watchAutocompleteDropdowns(root = document.body) {
    watchWrappersIn(root);

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => mutation.addedNodes.forEach(watchWrappersIn));
    });
    observer.observe(root, { childList: true, subtree: true });

    return observer;
}
