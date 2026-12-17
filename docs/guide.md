# Liaison developer guide

[Quickstart](../README.md) · [Routing](#routing-and-imports) · [Page data](#page-data) · [Requests](#forms-and-json-requests) · [Configuration](#custom-folders-and-namespaces) · [SSR](#server-rendering) · [Upgrades](migration.md) · [Testing](#testing)

## Routing and imports

Run PHP commands from the Symfony root and npm commands from `liaison/frontend`. Symfony owns all routes. Set `defaults: { _liaison: true }` to enable request handling and `options: { expose: true }` to generate a Vue binding. Apply both to a [dedicated import](../fixtures/app/config/routes.yaml) or individual routes. Keep unrelated Twig pages and APIs outside that import.

Use a normal `<a>` to cross between Twig and Vue. For the [quickstart](../README.md) page, use this link from another Vue page.

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import demo from '#liaison/Controller/LiaisonDemoController'

const { path } = useRouter()
</script>

<template>
  <Link :href="path(demo)">About</Link>
</template>
```

Invokable controllers use a default export. Other methods use named exports. [TypeScript paths](../liaison/frontend/tsconfig.json) map these imports to generated files. By default, replace `App\` with `#liaison/` and change backslashes to slashes. Preserve the case of each name.

Call composables in Vue setup. These examples use the fixture’s [ProjectsController](../fixtures/app/src/Controller/Projects/ProjectsController.php).

```ts
import { router } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'

const { path, url, action } = useRouter()
const open = (id: string) => router.visit(path(Projects.show, { id }))

path(Projects.index, { query: { page: 2 }, fragment: 'results' })
path(Projects.show, { id: '42' }, { fragment: 'activity' })
url(Projects.show, { id: '42' })
action(Projects.show, { id: '42' }) // { method: 'get', url: '/projects/42' }
```

- Pass path and host variables first, then options. For static routes, pass options directly. If all variables have defaults, use `{}` before options.
- Put extra parameters in `query`. Use `locale` only on localized routes.
- A single route can change its name without breaking the method import. If several routes share a method, select one by name, such as `Projects.show['project_archive']`.
- `action()` returns a method and URL. Use a form or mutation to send a write with CSRF protection.

**Missing an import?** Run `php bin/console debug:router`. Check the controller class, `_liaison` and `expose` flags, namespace mapping and capitalization. Then run `npm run generate` and read the diagnostics. Symfony enforces route requirements. Without the PHP UX Router normalizer, the client leaves regex checks to Symfony.

**Custom routes.** Check `php bin/console router:match /your/path` for prefixes, locale and catch-all order. Avoid importing the same action twice. For service IDs, give the generator a class to inspect while keeping the existing service and URL.

```yaml
catalog_show:
  path: /store/{id}
  methods: [GET]
  controller: catalog.browser::show
  defaults: { _liaison: true }
  options: { expose: true, liaison_controller: 'Company\Catalog\UI\BrowseController::show' }
```

Use a class with the signature Symfony actually calls. For closures or dynamic handlers without a stable signature, omit `expose` and pass a URL from PHP.

## Page data

Pass named props to `render()`. A closure lets Symfony skip unrequested data on partial reloads. Wrap it in `defer()` to fetch it after the first render. Check authorization before returning the page.

```php
return $liaison->render('Projects/Show', [
    'project' => $projects->visibleProject($id),
    'activity' => $liaison->defer(fn() => $projects->activity($id)),
]);
```

In [Show.vue](../fixtures/app/frontend/pages/Projects/Show.vue), mark deferred props optional and use Inertia’s `<Deferred>` for the loading state. Use `| null` for a value that can be present but null.

```ts
import type { ActivityList } from '#liaison/Dto/Frontend/ActivityList'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'

const { project, activity } = defineProps<{
  project: ProjectView
  activity?: ActivityList
}>()
```

The generator follows mapped request DTOs, JSON return types and their nested DTOs. For extra public page DTOs set `liaison.dto_dirs: [src/Dto/Frontend]`. It supports typed public properties, nullable values, backed enums, Serializer `Ignore` and `SerializedName`, and PHPDoc `list<T>`. Input types have an `Input` suffix in the same module.

Vue prop names and PHP array keys are declared separately. Development warnings flag missing required props. Test custom serialization and nested response shapes in [Symfony](../fixtures/app/tests/MixedApplicationTest.php).

### Shared props and flash

Implement [SharedProps](../liaison/src/SharedProps.php) on an autoconfigured service or tag it `liaison.shared_props`. Return only browser-safe data. Keep keys unique and avoid the reserved `errors` and `liaison` keys. Avoid session reads on stateless routes.

Before a redirect, call `$this->addFlash('liaison', ['saved' => true])`. Read `usePage().flash.saved` on the next full visit. Strings appear as `flash.message`. Prefetches and partial reloads leave flash untouched.

See the [shared viewer](../fixtures/app/src/SharedPageProps.php), [Inertia types](../fixtures/app/frontend/inertia.d.ts) and [persistent layout](../fixtures/app/frontend/layouts/AppLayout.vue). Set a default layout with `defineLiaison({ layout: AppLayout })` in [frontend/liaison.ts](../fixtures/app/frontend/liaison.ts).

### Polling and live updates

For periodic updates, use `usePoll<Props>(30_000, { only: ['projects'] })`. Polling pauses in hidden tabs and waits the full interval after each response. It stops on unmount and stays idle during SSR. Read `polling` for timer state and `useProp('projects').loading` for request state. See [Index.vue](../fixtures/app/frontend/pages/Projects/Index.vue).

If your app already publishes events, use [Inertia live props](https://laravel.com/inertia/docs/live-props) instead of polling the same data. For [Mercure](https://symfony.com/doc/current/mercure.html), match the publisher’s topic and event.

```php
return $liaison->render('Projects/Show', [
    'project' => $projects->visibleProject($id),
    'activity' => $liaison->live(
        $liaison->defer(fn() => $projects->activity($id)),
        channel: "https://example.org/projects/$id",
        event: 'message',
    ),
]);
```

Configure the subscription in `liaison/frontend/liaison.ts`. This example opens one stream per topic and event on a same-origin hub. Configure private updates and subscriber permissions on the hub.

```ts
import { defineLiaison } from '#liaison'

export default defineLiaison({
  live: {
    subscribe(channel, event, notify) {
      const hub = new URL('/.well-known/mercure', window.location.origin)
      hub.searchParams.set('topic', channel.name)
      const stream = new EventSource(hub)
      stream.addEventListener(event, () => notify(null))
      return () => stream.close()
    },
  },
})
```

## Forms and JSON requests

Declare one HTTP method and one mapped input per route for typed requests. A route with ambiguous inputs, multiple verbs or an opaque response can still generate a URL.

| Helper | Symfony declaration | When it runs |
| --- | --- | --- |
| `useForm` | Write with `#[MapRequestPayload]` returning `RedirectResponse` | On `form.submit()` |
| `useQuery` | GET with `format: 'json'`, `#[MapQueryString]` and a result DTO | After mount and when the URL changes |
| `useMutation` | Write with `format: 'json'`, `#[MapRequestPayload]` and a result DTO | On `mutate()` |

### Submit a form

Initialize each editable field, including optional fields whose initial value is `undefined`. Inertia tracks only initialized fields in `data()` and `isDirty`. Avoid names that conflict with Inertia form properties.

```ts
import { useForm } from '#liaison'
import { rename } from '#liaison/Controller/Projects/ProjectsController'

const form = useForm(rename, { name: project.name })
const save = () => form.submit({ id: project.id }, { preserveScroll: true })
```

Bind the input with `v-model="form.name"` and clear stale errors with `@input="form.clearErrors('name')"`. Invalid submissions require a session and a same-origin Liaison GET page to receive redirected errors. Otherwise Symfony keeps its original error response.

### Search as you type

```ts
import { ref } from 'vue'
import { useQuery } from '#liaison'
import { search } from '#liaison/Controller/Projects/ProjectsController'

const term = ref('')
const { data, errors, failure, isLoading, refetch } = useQuery(search, {
  query: () => ({ q: term.value.trim() }),
  enabled: () => term.value.trim() !== '',
  debounce: 250,
})
```

Pass values, refs or getters for `params`, `query` and `enabled`. A changed URL or disabled query clears stale results. `refetch()` skips the debounce delay and reuses an identical request in progress. See [ProjectSearch.vue](../fixtures/app/frontend/components/ProjectSearch.vue).

For `#[MapQueryString(key: 'filter')]`, pass `query: { filter: { q: 'Vue' } }` and read `errors.value['filter.q']`. Nullable or defaulted controller arguments make the query optional.

### Save without navigating

```ts
import { useMutation } from '#liaison'
import { updatePreferences } from '#liaison/Controller/Projects/ProjectsController'

const { mutate, isLoading, errors, failure } = useMutation(updatePreferences)
const save = (compact: boolean) => mutate({ compact })
```

Keep the draft separate from the [last saved value](../fixtures/app/frontend/pages/Projects/Index.vue). The same mutation refuses overlapping submissions. Unmounting leaves writes in progress. Writes never retry automatically.

### Validation and failures

| State in setup | Form | Query or mutation |
| --- | --- | --- |
| Loading | `form.processing` | `isLoading.value` |
| Field invalid | `form.errors.name` | `errors.value.q` |
| Whole input invalid | `form.errors._form` | `errors.value._form` |
| HTTP or network failure | `form.failure?.status` | `failure.value?.status` |

Vue unwraps refs in templates. Mapped validation errors expose the first message per field. Network failures have status `null`. Handled JSON failures and superseded reads resolve to `undefined`. A successful JSON `null` is a valid result.

To report form failures inline, return `false` from `onHttpException` and `onNetworkError` to suppress the global notice, as in the [rename form](../fixtures/app/frontend/pages/Projects/Show.vue).

## Custom folders and namespaces

Paths in Symfony config are relative to `kernel.project_dir`. Run `php bin/console debug:config liaison` to see the merged settings. Keep generated files in a dedicated directory. The generator tracks its files in `.liaison-manifest.json` and refuses symlinks or conflicting files.

| Change | Update together |
| --- | --- |
| Move `liaison/` | Composer PSR-4 path, config import and `liaison.frontend_dir` (default `liaison/frontend`). Keep `src/` and `templates/` together. Exclude the copied PHP from broad host service scans. |
| Move the frontend | `frontend_dir`, relative console path in [package.json](../liaison/frontend/package.json), Vite output and `liaison({ projectDir: '../..' })`. Pages default to `<frontend_dir>/pages`. |
| Move generated code | `generated_dir` (default `<frontend_dir>/generated`), TypeScript paths, ignore rules and any translation dump path. |
| Change public paths | [Vite](../liaison/frontend/vite.config.mts) Reprise `outputPath` and `publicPath`, the ignored directory and `liaison.entrypoints_file` (default `%kernel.project_dir%/public/liaison/entrypoints.json`). Use a dedicated URL prefix. |

### Pages in a separate module

Keep the existing Composer mapping for `Company\` to `modules/`. Add to `config/packages/liaison.yaml` alongside the import.

```yaml
liaison:
  page_dirs:
    '*': liaison/frontend/pages
    Catalog: modules/Catalog/UI/Pages
  dto_dirs: [modules/Catalog/UI/View]
```

Now `render('Catalog/Show')` loads `modules/Catalog/UI/Pages/Show.vue`. Merge these entries into `compilerOptions.paths` in the frontend tsconfig and add `../../modules/**/*.vue` to its `include` array.

```json
{
  "#liaison/Catalog/*": ["./generated/Company/Catalog/*.ts"],
  "vue": ["./node_modules/vue"],
  "@inertiajs/vue3": ["./node_modules/@inertiajs/vue3"]
}
```

For this isolated build, create `modules/tsconfig.json` with `{"extends":"../liaison/frontend/tsconfig.json"}`. If modules already share a workspace, merge the relevant aliases into their existing config and resolve one copy of Vue and Inertia. Import `show` from `#liaison/Catalog/UI/BrowseController`. Pass `liaison({ watch: ['src', 'modules', 'config', 'translations'] })` to Vite to watch the module too.

### Existing workflows

- **Without Flex** register the bundle in your kernel, load the equivalent of [config.yaml](../liaison/config.yaml) and enable Symfony’s serializer, validator, CSRF and Twig services. Register your controller and route through your usual loaders.
- **Existing builds** can run `npm --prefix liaison/frontend ci` and `npm --prefix liaison/frontend run build` as separate steps after Composer install. For a shared Vite build see the [fixture config](../fixtures/app/vite.config.ts) and [aliases](../fixtures/app/tsconfig.json). Keep the `liaison` entry, adjust the runtime paths and omit the fixture’s graph check. Avoid duplicate aliases in `package.json#imports`.
- **Custom generation** can run `php bin/console liaison:generate` anywhere in the pipeline before Vite and type checking. For a different runner pass `liaison({ command: ['pnpm', 'run', 'generate'] })` or remove the watcher and run your own. Restart Vite after changing its config.
- **Custom Twig shell** set `liaison.template`, preserving the [bootstrap and CSRF tag](../liaison/templates/app.html.twig). If the shell supplies its own assets, set `entrypoints_file: ''` and set `version` to a release ID. Otherwise the manifest hash versions Inertia visits. Run `npm run build` if the manifest is missing or points to a stopped Vite server.

## Translations

The default build sends no catalogs. For Symfony UX Translator 3 on PHP 8.4+, run `composer require symfony/translation 'symfony/ux-translator:^3.9'` and `npm install '@symfony/ux-translator@^3.9'` in their respective directories. Check Flex changes to your import map and register the bundle as in the [fixture](../fixtures/app/config/bundles.php) if needed.

Set `liaison.translations: true`. Edit the existing `ux_translator` config so there is one dump path. Only export public messages.

```yaml
ux_translator:
  dump_directory: '%kernel.project_dir%/liaison/frontend/generated/translations'
  domains: [messages]
  keys_patterns: ['ui.*']
```

Add [catalogs](../fixtures/app/translations) and change the frontend `generate` script to `php ../../bin/console ux:translator:warm-cache && php ../../bin/console liaison:generate`. Run `npm run build`. Keep ordinary placeholders exactly as written. Use bare names for ICU parameters.

```ts
import { useTranslator } from '#liaison'

const { trans } = useTranslator()
trans('ui.greeting', { '%name%': 'Ada' })
trans('ui.project_count', { count: 2 })
```

Use a normal document link to change languages so the new locale’s catalog loads. If Vite cannot resolve `translations/loader.js`, run `php bin/console debug:config ux_translator` and verify that `dump_directory` points to `<generated_dir>/translations`.

## CSRF and authentication

The [defaults](../liaison/config.yaml) use a dedicated stateless token. To merge manually, append `liaison` to `framework.csrf_protection.stateless_token_ids` and set `liaison.csrf_id: liaison`. For session-backed CSRF, use an enabled session and a token ID outside that list.

Symfony checks unsafe main requests in the Liaison route group before mapping payloads. The Twig shell supplies the token. Forms and mutations send it only to the same origin. Configure HTTPS and trusted proxies in the host app, and enforce authorization in Symfony.

If your app uses Symfony’s [double-submit protection](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens), set `liaison.double_submit: true` and match `framework.csrf_protection.check_header` to your host’s policy. See the [browser configuration](../fixtures/app/config/packages/browser/liaison.yaml).

Keep unrelated APIs and Twig routes outside the Liaison group. The [example login entry point](../fixtures/app/src/Security/LoginEntryPoint.php) sends expired page visits to Twig login and returns HTTP 401 for JSON requests.

## Server rendering

SSR is off by default. In your app, install `symfony/http-client`, set `liaison.ssr: true`, run `npm run build && npm run build:ssr`, then start `npm run ssr`. Override individual pages with `$liaison->render('About', ssr: false)`.

Only initial document GETs call the renderer. Inertia visits receive JSON. On timeout or renderer failure, PHP falls back to browser rendering.

Try SSR in the example app from the **repository root**.

```sh
pnpm run build:ssr
pnpm --dir fixtures/app run ssr
# In another terminal
LIAISON_SSR=1 pnpm run serve
```

### Deployment

Deploy `public/liaison/` including the manifest to the web tier. For SSR deploy `liaison/frontend/dist/`, the frontend package files and runtime dependencies from the same revision. Run `node dist/ssr.js` from `liaison/frontend`. Keep the renderer private.

| Setup | PHP configuration | Node configuration |
| --- | --- | --- |
| Shared network namespace | Default URL `http://127.0.0.1:13714` | Defaults |
| Separate containers | `liaison.ssr_url: 'http://renderer:13714'` | `LIAISON_SSR_HOST=0.0.0.0` |

Use your internal service name in place of `renderer`. To change the port, set `LIAISON_SSR_PORT` and update the PHP URL. The [fixture configuration](../fixtures/app/config/packages/liaison.yaml) reads `LIAISON_SSR` and `LIAISON_SSR_URL` from the environment.

Each Node worker renders one page at a time because Inertia Vue shares page and head state across renders. Defer slow props or add workers for more concurrency. Check a direct page response for `data-server-rendered`, then stop the renderer and reload to verify fallback.

## Testing

From the repository root follow [the example setup](../README.md#run-the-example). Use `pnpm run check` for lint, type checks, PHP and Vue tests. Install Chromium once with `pnpm --dir fixtures/app exec playwright install chromium`. The [browser suite](../fixtures/app/tests/browser/journey.test.ts) uses ports 8137 and 13714.

Run `pnpm run release:check` for all suites including a [fresh Symfony 7.4 app](../scripts/check-copy.sh). Run `bash scripts/check-copy.sh 8.2` for Symfony 8.2. These checks download public dependencies and publish nothing.
