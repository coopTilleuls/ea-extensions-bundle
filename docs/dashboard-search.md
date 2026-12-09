# Dashboard search

A search form for a dashboard page: a select listing the entities the current user may search in
("In: Members"), a text input and a "Search" button. Submitting it opens the index page of
the chosen entity's CRUD controller, with EasyAdmin's own search applied to the text. Disabled by
default; enable via:

```yaml
# config/packages/coop_tilleuls_ea_extensions.yaml
coop_tilleuls_ea_extensions:
    dashboard_search:
        enabled: true
        # optional: limit the search to these dashboards (default: every dashboard)
        dashboards:
            - App\Controller\Admin\DashboardController
```

## Consumer app setup (one-time)

On top of the [Twig setup](../README.md#twig):

1. Declare the search targets in a service implementing
   `CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetProviderInterface`
   (see [Targets](#targets) below). Autoconfiguration registers it, nothing else to declare.
2. Include the form in your dashboard template:
   ```twig
   {{ include('@EAExtensions/dashboard_search/form.html.twig', {placeholder: 'admin.dashboard_search.placeholder'}) }}
   ```
   `placeholder` is optional, a translation key of the `messages` domain or a text. The form renders nothing when the current
   user has no target. It must be rendered in a dashboard page, since it submits to the current
   dashboard.

There is no route to import. The search controller declares an `#[AdminRoute]`, so EasyAdmin
creates its route under every dashboard (`<dashboard route name>_ea_extensions_dashboard_search`,
e.g. `/admin/_ea-extensions/dashboard-search`), behind the same firewall and `access_control`
rules as the dashboard itself. The redirect then stays in the dashboard the form was submitted
from, even when the app has several dashboards.

EasyAdmin creates the route under every dashboard, a public one included. With `dashboards` set,
the form renders nothing in the other dashboards and their search route answers 404, whatever the
providers return.

## Targets

A provider returns the targets the **current user** may search in: checking permissions is the
app's job, since the bundle can't know them. A target key the providers don't return answers
404, so a user can't reach a forbidden target by typing its URL either.

```php
use App\Controller\Admin\MemberCrudController;
use App\Controller\Admin\MandateCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTarget;
use CoopTilleuls\Bundle\EAExtensionsBundle\DashboardSearch\DashboardSearchTargetProviderInterface;
use CoopTilleuls\Bundle\EAExtensionsBundle\MenuOverrides\MenuItemTag;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Bundle\SecurityBundle\Security;

final class AppDashboardSearchTargetProvider implements DashboardSearchTargetProviderInterface
{
    public function __construct(private readonly Security $security) {}

    public function getTargets(): iterable
    {
        if ($this->security->isGranted('ROLE_MEMBERS')) {
            yield new DashboardSearchTarget('member', 'admin.menu.members', MemberCrudController::class, [
                // same default filter and menu item as the "Members" menu entry
                EA::FILTERS => ['status' => ['comparison' => '=', 'value' => 'active']],
                MenuItemTag::QUERY_PARAMETER => 'members',
            ]);
        }

        if ($this->security->isGranted('ROLE_MANDATES')) {
            yield new DashboardSearchTarget('mandate', 'admin.menu.mandates', MandateCrudController::class);
        }
    }
}
```

`DashboardSearchTarget` takes:

| Argument | Meaning |
|---|---|
| `key` | identifies the target in the search URL (`target` parameter) |
| `label` | translation key of the `messages` domain or text, shown in the select as "In: <label>" |
| `crudControllerFqcn` | the CRUD controller whose index page is searched |
| `queryParameters` | optional, added to the index URL: a default filter, a [menu item tag](menu-overrides.md) so that the matching menu entry is highlighted, etc. |

The select lists the targets in the order the providers return them. When an app has several
providers, their targets add up, in the order of the services; with the same key in two of them,
the first target wins.

## Search URL

The form sends `GET <dashboard path>/_ea-extensions/dashboard-search?target=<key>&query=<text>`.
The controller redirects to the target's index page with the target's `queryParameters` and the
text as EasyAdmin's `query` parameter, trimmed. A blank text opens the index page without a
search. A missing, unknown or not returned `target` answers 404.

A target whose CRUD controller has no index page in the current dashboard throws a `LogicException`
(a 500 error) instead of redirecting to the dashboard's home page: the provider returns a target
the dashboard can't open.

## Texts

The form's texts are translated in the `EAExtensionsBundle` domain, in English and French. Override
them in your app's `translations/EAExtensionsBundle.<locale>.yaml`:

| Key | English | French |
|---|---|---|
| `dashboard_search.target` | `In: %target%` | `Dans : %target%` |
| `dashboard_search.target_label` | `Search in` (select's `aria-label`) | `Rechercher dans` |
| `dashboard_search.query_label` | `Search` (input's `aria-label`) | `Rechercher` |
| `dashboard_search.submit` | `Search` | `Rechercher` |
