# CrudFields

Embeds another CrudController's index listing inside the current page — typically a detail
page, e.g. a Book's "Reviews" tab showing the review list filtered by that book. Works on any
target `AbstractCrudController` — no trait, no base class, no per-controller code required,
including hiding that controller's own actions (see below).

## Consumer app setup (one-time)

On top of the [shared setup](../README.md#setup-one-time-shared-by-every-feature) (Twig and JavaScript):

Call `CrudFieldLayout::applyIfEmbedded()` once from your `DashboardController`'s own
   `configureCrud()`, so an embed's fetch strips the sidebar/topbar/full-page chrome while
   keeping the target controller's own `crud/index` template (vendor's, or your theme's own
   override) rendering 100% normally — table, action buttons/dropdowns, pagination and filters
   button all keep their real markup/CSS/icons. This is a one-time, app-wide setup step — not
   something every embeddable CrudController needs to declare:
   ```php
   use CoopTilleuls\Bundle\EAExtensionsBundle\CrudFields\CrudFieldLayout;

   final class DashboardController extends AbstractDashboardController
   {
       public function __construct(private readonly RequestStack $requestStack) {}

       public function configureCrud(): Crud
       {
           return CrudFieldLayout::applyIfEmbedded(Crud::new(), $this->requestStack->getCurrentRequest());
       }
   }
   ```

## Naming an embed

The first argument of `CrudField::new()` names the embed rather than a property of the entity:
the field carries no value of its own. It becomes the id of the rendered block —
`CrudField::new('reviews', …)` renders inside `#crudReviews` — which is what lets a deep link,
a stylesheet or a test address one embed among several.

Left empty, the id falls back to the target controller's own name. Two embeds of the same
controller on one page would then share it, so name them:

```php
CrudField::new('pendingReviews', 'Pending')->setController(ReviewCrudController::class);
CrudField::new('publishedReviews', 'Published')->setController(ReviewCrudController::class);
```

## Basic usage

```php
CrudField::new('reviews', 'Reviews')
    ->setController(ReviewCrudController::class)
    ->lazy()
    ->onlyOnDetail();
```

## Filtering the embed's fetch and the "voir tout" link

`overrideIndexUrl()` filters the embed's own fetch (e.g. by the current entity).
`addIndexAction()` adds a "Voir tout" link to the embed's header. By default "Voir tout"
reuses whatever `overrideIndexUrl()` resolved to, not the bare unfiltered index — so it always
shows "the rest of what you're already looking at". Use `setSeeAllUrl()` when the two should
genuinely differ:

```php
CrudField::new('reviews', 'Reviews')
    ->setController(ReviewCrudController::class)
    ->overrideIndexUrl(
        $this->adminUrlGenerator
            ->setController(ReviewCrudController::class)
            ->setAction(Crud::PAGE_INDEX)
            // EasyAdmin's own comparison-based filters (EntityFilter, TextFilter, NumericFilter,
            // DateTimeFilter...) expect this {comparison, value} shape, not a flat scalar.
            ->set('filters[book]', ['comparison' => '=', 'value' => $book->getId()])
            ->generateUrl()
    )
    ->addIndexAction();
```

On the full-page index, the filters of the "voir tout" URL show up as regular filters: the user
sees them in the "Filtrer" modal and can remove them. Pass `forceFilters: true` when they have
no visible equivalent on that index and must stay applied:

```php
    ->addIndexAction(forceFilters: true);
```

They are then hidden from the modal (and kept when it's submitted), and neither counted nor
removed by the reset link — the same treatment the embed itself gives them. This relies on
`CrudFieldLayout::applyIfEmbedded()`, already called from your dashboard's `configureCrud()`.

## Adding domain actions

`addAction(?Action $action)` appends an arbitrary EasyAdmin action to the embed's header.
Passing `null` is a no-op, so a condition can be inlined: `->addAction($canAdd ? $action : null)`.

## Hiding actions on the embedded controller — with zero changes to that controller

`hideGlobalActions()`/`hideEntityActions()` hide the embed's global/batch actions or
per-row actions. This works automatically on **any** target controller, driven purely by two
query flags the embed's fetch URL carries — no interface, no `configureActions()` change,
nothing to declare on the target controller.

## Display options

- `displayAsCard()` — wraps the embed in a bootstrap card.
- `lazy()` — defers loading until the embed becomes visible (or "Charger" is clicked), with a
  spinner and a tab-visibility-aware fallback.
- `showFilters()` — surfaces the target controller's own filters inside the embed, applied via
  AJAX without leaving the page. The "Filtrer" button/reset link are relocated into the
  CrudField's own header, next to "Voir tout"/`addAction()` buttons, rather than staying inside
  the part of the embed that gets replaced wholesale on each refresh.

## Opening action links in a modal

`openActionsInModal()` opens the embed's own action links (new/edit, or any custom action added
via `addAction()`) in a modal instead of navigating away, submitting them via AJAX and
refreshing the embed in place on success — with, as with the rest of this feature, zero changes
required on the target controller:

```php
CrudField::new('reviews', 'Reviews')
    ->setController(ReviewCrudController::class)
    ->openActionsInModal();
```

Detail always navigates normally (it's meant to open the full page), "voir tout" always
navigates to the full index, and delete keeps using EasyAdmin's own native confirmation-modal
flow — none of those three are affected by this option.

## Coming back from a page opened in an embed

Opening a row of an embed (its detail page, its edit form, a custom action) leaves the page
holding the embed. On any page reached that way, the "back to the list" action (`Action::INDEX`)
then leads back to the host page instead of to the entity's own list: same URL (so the host's own list state is kept), on the tab holding
the embed. Its default label becomes "Back"; a label your controller set itself is kept.

The same goes for EasyAdmin's own redirects to the entity's list, after saving ("save and
return", creating) or deleting: they lead back to the host page. A redirect your controller sends
elsewhere (e.g. to the detail page after saving) is left alone.

The embed itself is restored as it was left: page, sort, filters and search. Nothing to
configure, and nothing in JavaScript:

- the embed's fetch URL carries the host page (`returnTo`, with `#tab-…` when the embed sits in
  a tab) and the embed's name (`embedKey`, see [Naming an embed](#naming-an-embed));
- the embed's row links keep `returnTo`, completed with the embed's list state under
  `embeds[<embedKey>]`;
- back on the host, each embed reads its own `embeds[<embedKey>]` entry and applies it to its
  fetch URL.

The way back is one level deep: a host page that was itself opened from an embed doesn't pass
its own `returnTo` on. From the innermost page, "Back" leads to that host, whose own "back to the
list" then leads to its entity's list rather than to the first host. This keeps URLs from growing
with every level.

`returnTo` is only followed when it's a path on the current host (`/…`); any other value is
ignored. Like `itemsPerPage` and `hiddenFilters`, it's kept on EasyAdmin's links while they stay
on the same CRUD controller (detail → edit → detail…) and dropped as soon as a link leads to
another one, or to a full-page list. A link the app builds itself keeps it the same way when generated with
`unsetAllExcept()`, but loses it with `unsetAll()`.

## Coming back from another entity

A list or a detail page often links to the detail page of another entity: an `AssociationField`,
a field template, a link built by the app. On that detail page, "back to the list" leads back to
the page the link was clicked in, as it was left (for a list: page, sort, filters, search,
columns, page size), rather than to the other entity's own list. Its label becomes "Back", and the redirects after saving or
deleting follow it, as for a page opened from an embed.

Inside an embed, the way back is the embed's host page, with the embed's state, like its row
links.

Any link to another CRUD controller's detail page generated from a list or a detail page gets it, as long as
it goes through EasyAdmin's `AdminUrlGenerator` (`ea_url()` in Twig included) and isn't built from
scratch:

```twig
{# leads back to the list #}
{{ ea_url().unsetAllExcept().setController(crudController).setAction('detail').setEntityId(id) }}
{# a fresh start, like the menu items: no way back #}
{{ ea_url().unsetAll().setController(crudController).setAction('detail').setEntityId(id) }}
```

The parameters the link inherited from the list (`itemsPerPage`, `eaColumns`, `hiddenFilters`,
the embed's `cleanLayout` and `embedKey`) are dropped from it, since they describe that list. A
`returnTo` the app set on the link itself is kept.

The way back is one level deep: a detail page reached with a `returnTo` of its own leads its links
back to itself, not to where it came from. It doesn't know which tab a link sits in either: coming
back lands on the first tab. Edit and creation forms add no way back, and URLs written by hand
(Twig's `path()`) aren't affected.

## Restricting columns

`setCrudColumns(['title', 'author'])` restricts which columns the embed renders, by delegating
to the [customizable columns](customizable-columns.md) feature's own `eaColumns` query
contract. If that feature is disabled, this degrades gracefully to no column filtering — it's
not a hard dependency.
