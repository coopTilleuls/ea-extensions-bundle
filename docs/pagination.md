# Configurable pagination

Lets users pick how many rows show per page on any CRUD's index page, via a `<select>`
next to the pagination links. Works on any `AbstractCrudController` — no trait, no base
class, no per-controller code required. Disabled by default; enable via:

```yaml
# config/packages/coop_tilleuls_ea_extensions.yaml
coop_tilleuls_ea_extensions:
    pagination:
        enabled: true
```

## Configuration

```yaml
coop_tilleuls_ea_extensions:
    pagination:
        query_parameter: itemsPerPage   # the query-string key read/written by the selector
        default_page_size: 25           # applied when a controller declares no default of its own
        available_page_sizes: [10, 25, 50, 100]
        max_page_size: null             # optional hard cap; any requested/declared value above it is clamped
        autocomplete_page_size: null    # page size of autocomplete requests, see "Autocomplete requests" below
        embedded_page_size: null        # page size of embedded CrudFields listings, see "Interaction with CrudFields" below
```

`default_page_size` must be one of `available_page_sizes` — otherwise the selector never shows
the size that's actually applied (no `<option>` matches it), and the bundle refuses to boot
with an `InvalidConfigurationException`.

No preference is persisted between requests — same request-driven behavior on every page
load, nothing stored per user or per session. A requested page size that isn't a positive
integer (missing, negative, zero, non-numeric) is ignored and the resolved default applies
instead — it never reaches EasyAdmin's own paginator, which would otherwise throw.

## Consumer app setup (one-time)

The page-size `<select>` is driven by a Stimulus controller, so this feature needs the
[shared setup](../README.md#setup-one-time-shared-by-every-feature) (Twig and JavaScript). On top
of it, create these two plain Symfony bundle-template overrides in your app. Neither involves PHP:
each is a one-liner pointing at a template this bundle ships.

```twig
{# templates/bundles/EasyAdminBundle/crud/paginator.html.twig #}
{{ include('@EAExtensions/pagination/paginator.html.twig') }}
```

```twig
{# templates/bundles/EasyAdminBundle/components/Pagination.html.twig #}
{% extends '@EAExtensions/pagination/Pagination.html.twig' %}
```

Twig resolves `@EasyAdmin/crud/paginator.html.twig` (the template EasyAdmin's own
`crud/index.html.twig` includes) and `@EasyAdmin/components/Pagination.html.twig` (the
`<twig:ea:Pagination>` component's own template) by checking your app's
`templates/bundles/EasyAdminBundle/` directory first — the same mechanism used for
overriding any vendor bundle template. This is the same category of one-time, app-wide setup as the importmap entry
required by `customizable-columns` (see
[`docs/customizable-columns.md`](customizable-columns.md)) — not something every
CrudController needs to declare.

## Optional per-controller fine-tuning

Each of the two settings has its own interface, so a controller only declares what it changes:

- `CoopTilleuls\Bundle\EAExtensionsBundle\Pagination\DefaultPageSizeProviderInterface` for
  `getDefaultPageSize()`, the page size applied when the request doesn't ask for one;
- `CoopTilleuls\Bundle\EAExtensionsBundle\Pagination\AvailablePageSizesProviderInterface` for
  `getAvailablePageSizes()`, the sizes offered in the selector.

To change only the default:

```php
final class JournalCrudController extends AbstractCrudController implements DefaultPageSizeProviderInterface
{
    public static function getDefaultPageSize(AdminContext $context): ?int
    {
        return 50;
    }
}
```

To change both, implement `PaginationConfigurationInterface`, which extends the two:

```php
final class JournalCrudController extends AbstractCrudController implements PaginationConfigurationInterface
{
    public static function getDefaultPageSize(AdminContext $context): ?int
    {
        return 50;
    }

    public static function getAvailablePageSizes(AdminContext $context): ?array
    {
        return [50, 100, 200];
    }
}
```

Both methods receive the current `AdminContext`, so a controller can vary its answer by
request. For example, a bigger page size only when acting as an autocomplete source:

```php
public static function getDefaultPageSize(AdminContext $context): ?int
{
    return 'autocomplete' === $context->getCrud()?->getCurrentAction() ? 1000 : null;
}
```

Not implementing an interface, or returning `null` from its method, falls back to the
bundle-wide config value. Returning an **empty array** from `getAvailablePageSizes()` locks
the page size: the selector is hidden and the query-string override is ignored, so the
controller's own `getDefaultPageSize()` (or the bundle default, if there's none) always
applies.

A controller default must be one of the available sizes: the controller's own list, or the
bundle-wide one when it declares none. The bundle-wide config follows the same rule. Since
either method can vary its answer, the check runs on every request, and a mismatch throws a
`LogicException` naming the controller. A locked (empty) list skips the check.

### Autocomplete requests

When the controller serves as the autocomplete source of an `AssociationField`, the page size
comes from, in order:

1. the controller's `getDefaultPageSize()`, if it implements `DefaultPageSizeProviderInterface`
   and the method returns a value;
2. `autocomplete_page_size`, if set;
3. EasyAdmin's own `Crud::setPaginatorPageSize()` (20 unless configured).

The bundle-wide `default_page_size` never applies to autocompletes, and neither does any list
of available sizes: the autocomplete dropdown has no selector, so its page size can be any
value, such as 1000. The `itemsPerPage` query parameter is ignored there, and `max_page_size`
still caps the value.

## Keeping the page size while navigating

EasyAdmin's own links (a row's detail or edit page, "back to the list") only keep the filters,
search, sort and page of the list. The page size query parameter is kept too, as long as the
link stays on the same CRUD controller, so coming back to the list shows it with the size it
was left with.

## Interaction with CrudFields

The selector automatically hides itself inside an embedded CrudFields listing (the same
`cleanLayout` query flag used to detect an embed) — no configuration needed to combine the
two features.

An embed's page size comes from, in order:

1. the `itemsPerPage` query parameter, e.g. set on the URL passed to `overrideIndexUrl()`
   (ignored when the controller locks its page size);
2. `embedded_page_size`, if set;
3. the controller's `getDefaultPageSize()`, then the bundle-wide `default_page_size`.

`embedded_page_size` wins over the controller default because that default is meant for the
controller's own full-page index: a detail page embedding a few short listings usually wants
fewer rows than that. Like autocompletes, an embed has no selector, so `embedded_page_size`
doesn't have to be one of the available sizes. `max_page_size` still caps it.
