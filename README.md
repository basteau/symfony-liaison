# Symfony Liaison

A local Symfony bundle and Vue 3 package for Inertia v3. Symfony owns routes, authorization, input validation and DTOs. Vue pages live in `frontend/pages/`. The build writes the TypeScript contracts, UX Router data and translations to `frontend/generated/`.

Both local packages use the temporary vendor `kuleuven`. [Composer](https://getcomposer.org/doc/04-schema.md#name) uses `kuleuven/liaison-bundle` at the repository root. [npm](https://docs.npmjs.com/cli/v11/using-npm/scope/) prefixes scopes with `@`, giving [`@kuleuven/liaison-vue`](packages/vue). Both are unpublished.

## Run the example

Use PHP 8.5 with PDO SQLite, Intl and ZIP, Composer 2, Node 24.15+ LTS and pnpm 12. The included `devenv shell` provides the development tools. From the repository root run

```sh
pnpm install --frozen-lockfile
pnpm run build
pnpm run serve
```

Run `pnpm generate` from the root to build the Vue package and refresh the editor types without building the app. The fixture runs `composer install` on first use when `vendor/autoload.php` is missing. This also covers `build`, `dev` and `serve`. Run `pnpm run setup` to install both sets of PHP dependencies and rebuild the Vue package and contracts after a lockfile change.

Open [the Twig login](http://127.0.0.1:8000/login) and use `alice` with password `demo`. The second fixture user, `viewer` with password `demo`, can read projects but cannot rename them. The credentials, secret and PHP development server belong only to the fixture.

For hot reload, use `devenv up` after setup, or run `pnpm run serve` and `pnpm dev` in separate terminals. Vite watches PHP and translation sources. Use `pnpm run generate` for a standalone refresh.

## Integrate a Symfony app

1. Use a Composer path repository pointing at this checkout and depend on `kuleuven/liaison-bundle`. See the [fixture manifest](fixtures/app/composer.json). It assigns `dev-main` explicitly. Register `Kuleuven\Liaison\LiaisonBundle` alongside Twig, Reprise, UX Router and UX Translator as in [bundles.php](fixtures/app/config/bundles.php). Use Symfony 7.4 or 8.x, Serializer, Validator, a session for redirected errors, and a stateless CSRF ID. The default ID is `submit`.
2. Run `pnpm install && pnpm run build:vue` in this checkout. From the consuming app run `pnpm add file:/absolute/path/to/symfony-liaison/packages/vue` so [pnpm resolves peers from the app](https://pnpm.io/cli/link). Use the [fixture JS dependencies and scripts](fixtures/app/package.json) with Vue 3.5, Inertia v3.10+, Vite, the Vue plugin and the JS packages matching Symfony UX and Reprise.
3. Give Vue controllers one dedicated [route import](fixtures/app/config/routes.yaml). Move them out of any overlapping import. `_liaison` scopes request handling. `expose` makes the URLs available to the browser. Restrict this to routes intended for the frontend.
4. Use the [UX dump paths](fixtures/app/config/packages/liaison.yaml), [Vite setup](fixtures/app/vite.config.ts), [app entry](fixtures/app/frontend/app.ts) and [shared layout configuration](fixtures/app/frontend/liaison.ts) from the fixture. The default [Twig shell](templates/app.html.twig) uses Reprise’s `app` entry. Change `liaison.template` for a custom shell. Keep the bootstrap script, root element and CSRF meta tag. Build scripts run the UX warmers and `php bin/console liaison:generate` before Vite.

```yaml
# config/routes.yaml
frontend:
  resource: ../src/Controller/Frontend/
  type: attribute
  defaults: { _liaison: true }
  options: { expose: true }
```

### Vue imports

Use [package imports](https://nodejs.org/api/packages.html#subpath-imports) in the app’s `package.json` with [TypeScript bundler resolution](fixtures/app/tsconfig.json).

```json
{
  "imports": {
    "#liaison": "./frontend/generated/liaison.ts",
    "#liaison/api": "./frontend/generated/api.ts",
    "#liaison/types": "./frontend/generated/contracts.ts"
  }
}
```

- `#liaison` exports `defineLiaison`, `useLiaison`, `Head`, `Link`, `Deferred`, `router` and `usePage`.
- Import forms and requests from `#liaison/api` in the pages that use them. A layout importing the API would make those helpers part of startup.
- Use `import type` from `#liaison/types` for DTOs. These imports disappear from the JavaScript build.

Set the default layout once in [frontend/liaison.ts](fixtures/app/frontend/liaison.ts) with `defineLiaison({ layout: AppLayout })`. The [browser](fixtures/app/frontend/app.ts) and [SSR](fixtures/app/frontend/ssr.ts) entries share lazy page imports. Each app gets its own router and translator.

### Render a page

`return $liaison->render('About');` loads [frontend/pages/About.vue](fixtures/app/frontend/pages/About.vue). For a page with data, pass named props as an ordinary PHP array.

```php
$project = $projects->visibleProject($id);

return $liaison->render('Projects/Show', [
    'project' => $project,
    'activity' => $liaison->defer(fn() => $projects->activity($id)),
]);
```

Put public page DTOs in [src/Dto/Frontend/](fixtures/app/src/Dto/Frontend/), including subdirectories. Mapped inputs, JSON results and their nested DTOs are discovered automatically from exposed routes. Run `pnpm generate` after adding types. In Vue, describe the props the page actually reads.

```vue
<script setup lang="ts">
import { Deferred, Head } from "#liaison"
import { useProjectRenameForm } from "#liaison/api"
import type { ActivityList, ProjectView } from "#liaison/types"

const { project, activity } = defineProps<{
  project: ProjectView
  activity?: ActivityList
}>()

const { form, submit } = useProjectRenameForm({ name: project.name })
</script>

<template>
  <Head :title="project.name" />
  <form @submit.prevent="submit({ id: project.id })">
    <label for="name">Project name</label>
    <input id="name" v-model="form.name" @input="form.clearErrors('name')" />
    <p v-if="form.errors.name" role="alert">{{ form.errors.name }}</p>
    <button :disabled="form.processing">Save</button>
  </form>
  <Deferred data="activity">
    <template #fallback>Loading…</template>
    <p v-for="item in activity?.items" :key="item">{{ item }}</p>
  </Deferred>
</template>
```

The [full example](fixtures/app/frontend/pages/Projects/Show.vue) includes translations and navigation. Use `?` for props absent on the first visit and `| null` for present but nullable values. When migrating from generated page types, replace `ProjectsShowProps` with the local declaration above.

**Debugging props.** TypeScript checks DTO fields. PHP prop names and Vue declarations are independent. In development, Liaison warns about missing required props with the page path and keys received. Vue checks runtime prop types where available. Neither checks the full nested payload at runtime. Cover important response shapes in [Symfony tests](fixtures/app/tests/MixedApplicationTest.php).

### Shared props, sessions and flash

Implement [SharedProps](src/SharedProps.php) on an autoconfigured Symfony service. If your app disables autoconfiguration, tag the service `liaison.shared_props`. It runs for each Liaison page. Return closures to skip work on partial reloads. Read only the session fields intended for the browser.

```php
use Kuleuven\Liaison\SharedProps;
use Symfony\Component\HttpFoundation\Request;

final class SharedPageProps implements SharedProps
{
    public function share(Request $request): array
    {
        return [
            'theme' => static fn() => !$request->attributes->get('_stateless') && $request->hasPreviousSession()
                ? $request->getSession()->get('theme', 'light')
                : 'light',
        ];
    }
}
```

Read `usePage().props.theme` from any page or layout. Keep shared keys unique. Liaison reserves `errors` and `liaison`. Avoid session reads on stateless routes.

For a one-time notice, call `$this->addFlash('liaison', ['saved' => true]);` before redirecting. Read `usePage().flash.saved` on the next full visit. A string becomes `flash.message`. Later values replace earlier ones with the same key. Prefetches and partial reloads leave flash untouched. Other Symfony flash keys remain available to Twig.

See [the shared viewer](fixtures/app/src/SharedPageProps.php), [typed Inertia declarations](fixtures/app/frontend/inertia.d.ts) and [layout](fixtures/app/frontend/layouts/AppLayout.vue) for the complete flow.

### Translations and plurals

Use the same Symfony catalogs on both sides. The [fixture](fixtures/app/config/packages/liaison.yaml) exports `ui.*` in the `messages` domain and loads the active locale with UX Translator. Keep ordinary placeholders exactly as written. ICU variables use bare names.

```yaml
# translations/messages.en.yaml
ui.greeting: "Hello, %name%!"

# translations/messages+intl-icu.en.yaml
ui.project_count: "{count, plural, =0 {No projects} one {# project} other {# projects}}"
```

```ts
import { useLiaison } from "#liaison"

const { trans } = useLiaison()
trans("ui.greeting", { "%name%": "Ada" })
trans("ui.project_count", { count: 2 })
```

Add each locale under [translations/](fixtures/app/translations/) and run `pnpm generate`. The generated types check keys, required parameters and numeric counts. Use a normal link for a locale change so the new document loads the correct catalog. Use PHP’s Intl extension for server-side ICU formatting.

### Navigate, submit or fetch

| Task | API | Example |
| --- | --- | --- |
| Navigate with history | `<Link :href="path('project_show', { id })">` | [Project list](fixtures/app/frontend/pages/Projects/Index.vue) |
| Save then redirect | `const { form, submit } = useProjectRenameForm({ name })` followed by `submit({ id })` | [Rename](fixtures/app/frontend/pages/Projects/Show.vue) |
| Fetch without navigating | `const { http, data, failure, execute } = useProjectSearch({ q: '' })` | [Search with cancellation](fixtures/app/frontend/components/ProjectSearch.vue) |
| Update in place | `const saved = await execute()` from `useUpdatePreferences` | [Preferences](fixtures/app/frontend/pages/Projects/Index.vue) |

Forms use `MapRequestPayload` and a declared `RedirectResponse`. The app chooses the success redirect. Invalid Inertia submissions return to a same-origin participating GET page. With no valid return URL or session, Symfony keeps its original error. Each form exposes `processing`, `errors.name`, `clearErrors('name')`, `cancel()` and native visit options. A pathless validation message goes to `errors._form`. Indexed paths use `errors['members.0.email']`.

JSON endpoints declare `format: 'json'` and a concrete DTO return type. Use `MapQueryString(validationFailedStatusCode: 422)` for queries or `MapRequestPayload` for writes. `execute()` reads current inputs on every call. It resolves with the successful DTO, or `undefined` for a handled failure or cancellation. Check `http.processing`, `http.errors` and `failure.value?.status`. A connection error has a null status. Only a successful empty list means no matches. When the user edits a search, call `clearResult()` to discard the previous data, field errors and failure while keeping the new input. Cancel an active request separately with `http.cancel()`. Keep replacement and debounce policy in the component. Never automatically replay writes.

Generated input types have an `Input` suffix, for example `RenameProjectInput`. Response types keep the PHP class name. Initialize each editable field, including optional ones. If a top-level name overlaps an Inertia property such as `data`, `errors`, `processing` or `response`, give it a different wire name with Symfony’s `#[SerializedName]`.

Use one mapped DTO per endpoint. With `#[MapQueryString(key: 'filter')]`, pass `{ filter: { q: 'Vue' } }` and read `http.errors['filter.q']`. For page links, put that object under `_query`. Make the controller argument nullable or supply a default if callers can omit the query.

### CSRF and host behavior

Liaison checks unsafe main requests in the selected group with Symfony’s CSRF manager before payload mapping. The Twig shell supplies the token once. Generated bindings attach it only to same-origin writes. Symfony evaluates browser-supplied Fetch Metadata and fallback evidence. Configure the correct origin, HTTPS and trusted proxies in the host app. Keep authorization in Symfony.

If existing forms already use Symfony’s [double-submit recipe](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens), set `liaison.double_submit: true` once. The bindings then send a separate short-lived cookie and matching header per write. Match the host’s `framework.csrf_protection.check_header` setting. The [browser fixture](fixtures/app/config/packages/browser/liaison.yaml) exercises that mode. Keep Twig and nonparticipating APIs outside the route group. The [example entry point](fixtures/app/src/Security/LoginEntryPoint.php) sends expired visits to the Twig login and JSON requests to a 401.

## Optional server rendering

SSR defaults to off. A browser-rendered production app needs only the built assets and PHP. To enable server rendering, install `symfony/http-client`, build the SSR entry as well as the client, then start the renderer. From this checkout use

```sh
pnpm run build:ssr
pnpm --dir fixtures/app run ssr
# In another terminal
LIAISON_SSR=1 pnpm run serve
```

Set the default in [Symfony configuration](fixtures/app/config/packages/liaison.yaml). The app chooses its own environment variable names. Without env wiring a single `liaison: { ssr: true }` enables local SSR. The default URL is `http://127.0.0.1:13714`.

```php
return $liaison->render('Projects/Index', $props);  // inherit the app default
return $liaison->render('About', ssr: false);       // browser only
return $liaison->render('Landing', ssr: true);      // opt in on a CSR app
```

Only initial document GETs call the renderer. Inertia visits get JSON. On timeout or renderer failure PHP serves the regular browser shell. Keep the optional override on the render call so PHP can skip the network request. For one browser-only widget, import its browser dependency inside Vue’s [onMounted](https://vuejs.org/guide/scaling-up/ssr.html). This leaves the rest of the page server-rendered. See [Inertia SSR](https://laravel.com/inertia/docs/server-side-rendering).

Liaison loads page modules and translations in parallel. Each Node worker renders one page at a time because Inertia Vue shares page and head state across renders. Keep slow data fetching in Symfony or use deferred props. A slow async setup delays the next render on that worker. For more concurrency, run additional workers behind your existing service endpoint.

### Existing Docker deployments

Keep your current images, proxy and process manager. The [Node entry](fixtures/app/frontend/ssr.ts) reads the bind address at runtime. PHP needs the address it can reach from its own network.

| Existing setup | PHP environment | Renderer environment |
| --- | --- | --- |
| Same container or shared network namespace | `LIAISON_SSR=1` | Defaults to `127.0.0.1:13714` |
| Separate containers on a shared network | `LIAISON_SSR=1` and `LIAISON_SSR_URL=http://renderer:13714` | `LIAISON_SSR_HOST=0.0.0.0` |

Replace `renderer` with your [internal service name](https://docs.docker.com/compose/how-tos/networking/). For a different port, set `LIAISON_SSR_PORT` on Node and update the PHP URL. The URL is the base address. Liaison appends `/render`. Keep this port private. Pass the environment to PHP workers as well as the CLI.

Ship `public/build/` to the web tier and `var/ssr/`, the ESM package manifest and runtime dependencies to Node. Start `node var/ssr/ssr.js` from the Symfony project directory. Keep both builds on the same revision. No shared volume is required. Check the source of a direct project page for `data-server-rendered` and its title. Stop the renderer and reload to verify the CSR fallback.

## Verification and limits

- `pnpm run check` builds the packages and fixture, runs Mago and PHPUnit, checks Ultracite and Vue types, and runs Vitest. Mago downloads its native executable from GitHub on first use.
- Install Chromium with `pnpm --dir fixtures/app exec playwright install chromium`. Run `pnpm run test:browser` with ports 8137 and 13714 free. It owns its PHP and Node processes and uses a separate SQLite database.
- `pnpm run pack:local` inspects the PHP ZIP and npm tarball from committed package and fixture sources. `pnpm run release:check` adds the isolated consumer install. Neither command publishes.
- Use one HTTP method per exposed route. DTOs support public typed properties, nullable values, backed enums, Serializer `Ignore` and `SerializedName`, and PHPDoc `list<T>`. Custom serializer output may need a dedicated DTO. Generated files stay out of Git.
- The protocol implementation covers the flows above. This is a local development version. The full browser journey and Symfony version matrix remain pending.
