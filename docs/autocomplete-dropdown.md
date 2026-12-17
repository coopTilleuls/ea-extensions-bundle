# Autocomplete dropdown position

TomSelect, the widget behind EasyAdmin's autocomplete fields, always opens its dropdown below the
field. On a field near the bottom of the page, the dropdown ends up half off-screen: the page has
to be scrolled before the list can be. Being absolutely positioned, it also stretches the page
past its layout, so a sidebar sized on the layout no longer covers the whole page height.

Like a native select, the dropdown now opens **above** the field when it doesn't fit below it in
the viewport and there is more room above.

## Behavior

- The direction is chosen when the dropdown opens, then checked again after each load (TomSelect's
  `load` event): a remote autocomplete opens nearly empty and grows once its results arrive, or when
  the next page is appended on scroll.
- While it stays open, the dropdown only ever moves up: moving back down as the results narrow
  down would make it jump while the user types. It starts over from below on the next opening.
- Opened above, the dropdown gets the `ea-extensions-dropdown-above` class, which positions it
  (`public/styles/autocomplete_dropdown.css`). Override that class to restyle it.
- A TomSelect with a `dropdownParent` (positioned by TomSelect itself, against the page) is left
  alone.
