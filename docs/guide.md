# Liaison developer guide

[Quickstart](../README.md) · [Routing](#routing-and-imports) · [Page data](#page-data) · [Requests](#forms-and-json-requests) · [Configuration](#custom-folders-and-namespaces) · [SSR](#server-rendering) · [Upgrades](#upgrades) · [Testing](#testing-the-packages)

## Routing and imports

The installer adds `#liaison` and `#liaison/*` to your app’s `package.json`. By default, replace `App\` with `#liaison/` and change backslashes to slashes. Preserve the case of each name.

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

**Missing an import?** Run `php bin/console debug:router`. Check the controller class, `_liaison` and `expose` flags, namespace mapping and capitalization. Then run `pnpm generate` and read the generator diagnostics.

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

The generator follows mapped request DTOs, JSON return types and their nested DTOs. Put additional public page DTOs in `src/Dto/Frontend/`. It supports typed public properties, nullable values, backed enums, Serializer `Ignore` and `SerializedName`, and PHPDoc `list<T>`. Input types have an `Input` suffix in the same module.

Vue prop names and PHP array keys are declared separately. Development warnings flag missing required props. Test custom serialization and nested response shapes in [Symfony](../fixtures/app/tests/MixedApplicationTest.php).

### Shared props and flash

Implement [SharedProps](../src/SharedProps.php) on an autoconfigured service or tag it `liaison.shared_props`. Return only browser-safe data. Keep keys unique and avoid the reserved `errors` and `liaison` keys. Avoid session reads on stateless routes.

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

Configure the subscription in `frontend/liaison.ts`. This example opens one stream per topic and event on a same-origin hub. Configure private updates and subscriber permissions on the hub.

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

After installing the Composer package and **before** running `liaison:install`, configure paths relative to your project root. Use a dedicated output directory that contains no source directories. Symfony discovers controllers through its route collection.

| Setting under `liaison` | Default | Purpose |
| --- | --- | --- |
| `frontend_dir` | `frontend` | Client, SSR and TypeScript entries |
| `generated_dir` | `<frontend_dir>/generated` | Generated modules |
| `page_dirs` | `{'*': '<frontend_dir>/pages'}` | Page prefixes and Vue directories |
| `dto_dirs` | `[src/Dto/Frontend]` | Additional public DTOs, scanned recursively. Use `[]` for route DTOs only |
| `namespaces` | `{'*': App}` | Import prefixes and PHP namespaces |

For example, to keep a shared frontend and a separate Catalog module, merge these settings into `config/packages/liaison.yaml`. Match the translation path in `config/packages/ux_translator.yaml` if present.

```yaml
framework:
  csrf_protection:
    stateless_token_ids: [liaison]

liaison:
  csrf_id: liaison
  frontend_dir: assets/web
  generated_dir: assets/contracts
  page_dirs:
    '*': assets/web/screens
    Catalog: modules/Catalog/UI/Pages
  dto_dirs: [modules/Catalog/UI/View]
  namespaces:
    '*': App
    Catalog: 'Company\Catalog'

ux_translator:
  dump_directory: '%kernel.project_dir%/assets/contracts/translations'
  domains: [messages]
  keys_patterns: ['ui.*']
```

Now `render('Catalog/Show')` loads `modules/Catalog/UI/Pages/Show.vue`. Import `Company\Catalog\UI\BrowseController` from `#liaison/Catalog/UI/BrowseController`. For PHP outside `src/`, use `liaison({ watch: ['modules/**/*.php'] })` in the [Vite config](../install/vite.config.mts).

### Installation and build settings

- **Missing command.** The [Flex recipe](../recipes/kuleuven/liaison-bundle/0.1) is unpublished. Local installs rely on Flex bundle discovery. Without Flex, register the bundles as in the [fixture](../fixtures/app/config/bundles.php).
- **Existing frontend.** Rerun `php bin/console liaison:install` to add missing files. Use Inertia core and the Vue adapter at version 3.11 or later within v3. Compare warnings with the [npm defaults](../install/package.json). The installer keeps custom files and adds the output directory to its parent’s `.gitignore`. Ignore `/node_modules/` and `/public/build/` in your app too.
- **Custom shell.** Set `liaison.template` and preserve the [Twig bootstrap and CSRF meta tag](../templates/app.html.twig). The default Reprise entry is `app`.
- **Asset versions.** Liaison hashes `public/build/entrypoints.json`. If your build output moves, set `liaison.entrypoints_file` to the absolute path. Set `liaison.version` to a nonempty release ID to override the hash.

## Translations

The starter exports `ui.*` keys in the `messages` domain. Add [Symfony catalogs](../fixtures/app/translations) and run `pnpm generate`. Keep ordinary placeholders exactly as written. Use bare names for ICU parameters.

```ts
import { useTranslator } from '#liaison'

const { trans } = useTranslator()
trans('ui.greeting', { '%name%': 'Ada' })
trans('ui.project_count', { count: 2 })
```

Use a normal document link to change languages so the new locale’s catalog loads. If Vite cannot resolve `translations/loader.js`, run `php bin/console debug:config ux_translator` and verify that `dump_directory` points to `<generated_dir>/translations`.

## CSRF and authentication

Symfony checks unsafe main requests in the Liaison route group before mapping payloads. The Twig shell supplies the token. Forms and mutations send it only to the same origin. Configure HTTPS and trusted proxies in the host app, and enforce authorization in Symfony.

If your app uses Symfony’s [double-submit protection](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens), set `liaison.double_submit: true` and match `framework.csrf_protection.check_header` to your host’s policy. See the [browser configuration](../fixtures/app/config/packages/browser/liaison.yaml).

Keep unrelated APIs and Twig routes outside the Liaison group. The [example login entry point](../fixtures/app/src/Security/LoginEntryPoint.php) sends expired page visits to Twig login and returns HTTP 401 for JSON requests.

## Server rendering

SSR is off by default. In your app, install `symfony/http-client`, set `liaison.ssr: true`, run `pnpm build && pnpm run build:ssr`, then start `pnpm run ssr`. Override individual pages with `$liaison->render('About', ssr: false)`.

Only initial document GETs call the renderer. Inertia visits receive JSON. On timeout or renderer failure, PHP falls back to browser rendering.

Try SSR in the example app from the **repository root**.

```sh
pnpm run build:ssr
pnpm --dir fixtures/app run ssr
# In another terminal
LIAISON_SSR=1 pnpm run serve
```

### Deployment

Deploy `public/build/` to the web tier and `var/ssr/`, the ESM package manifest and runtime dependencies to Node from the same revision. Run `node var/ssr/ssr.js` from the app root. Keep the renderer private.

| Setup | PHP configuration | Node configuration |
| --- | --- | --- |
| Shared network namespace | Default URL `http://127.0.0.1:13714` | Defaults |
| Separate containers | `liaison.ssr_url: 'http://renderer:13714'` | `LIAISON_SSR_HOST=0.0.0.0` |

Use your internal service name in place of `renderer`. To change the port, set `LIAISON_SSR_PORT` and update the PHP URL. The [fixture configuration](../fixtures/app/config/packages/liaison.yaml) reads `LIAISON_SSR` and `LIAISON_SSR_URL` from the environment.

Each Node worker renders one page at a time because Inertia Vue shares page and head state across renders. Defer slow props or add workers for more concurrency. Check a direct page response for `data-server-rendered`, then stop the renderer and reload to verify fallback.

## Upgrades

1. Save the current package revisions, configuration and builds. Upgrade both packages together and rerun `php bin/console liaison:install`. Review warnings for custom scripts and imports.
2. Run `pnpm install` and `pnpm generate`. Custom generation scripts should run `ux:translator:warm-cache` before `liaison:generate`. Only keep `ux:router:warm-cache` if another feature needs the full route table.
3. Replace legacy API and DTO aliases with [controller and DTO imports](#routing-and-imports). Import native components from `@inertiajs/vue3` and use separate `useRouter()` and `useTranslator()` composables.
4. Run `pnpm typecheck`, `pnpm build` and, if enabled, `pnpm run build:ssr`. Deploy or roll back PHP, client assets and the renderer together.

## Testing the packages

Run checks from the repository root. Install Chromium once with `pnpm --dir fixtures/app exec playwright install chromium`. The [browser tests](../fixtures/app/tests/browser/journey.test.ts) need ports 8137 and 13714 free.

- `pnpm run pack:local` checks the PHP ZIP and npm tarball. Commit package and fixture changes first because packaging reads Git `HEAD`.
- `pnpm run release:check` also runs the test suites, installs the packages in isolation and verifies a [custom layout](../scripts/check-layout.php). Neither command publishes.
- To reproduce the Symfony 8 [CI check](../.github/workflows/verify.yml), run `pnpm run build:vue` followed by `php scripts/package.php --test --symfony8 --browser`. Omit `--symfony8` for Symfony 7.4.
