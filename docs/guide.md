# Liaison developer guide

Start with the [six-step quickstart](../README.md#add-one-page). Run PHP commands from your Symfony project root and frontend commands from `frontend/` unless stated otherwise. The [example app](../README.md#run-the-example) has its own instructions.

- **Integrate** — [Routing](#routing-and-imports) · [Custom paths](#custom-folders-and-namespaces) · [Existing workflows](#existing-workflows) · [CSRF](#csrf-and-authentication)
- **Build pages** — [Page data](#page-data) · [Forms and JSON](#forms-and-json-requests) · [Translations](#translations) · [Server rendering](#server-rendering)
- **Verify** — [Routes](#check-a-route) · [Build](#check-the-build) · [Deployment](#deployment) · [Tests](#testing)

## Routing and imports

Keep your existing Symfony routes. Choose which actions participate with two route settings.

| Setting | Effect |
| --- | --- |
| `defaults: { _liaison: true }` | Enable Liaison request handling, including CSRF checks on writes. |
| `options: { expose: true }` | Generate a TypeScript import when `_liaison` is also enabled. |

Set both flags on individual routes or a [dedicated route import](../fixtures/app/config/routes.yaml). Keep unrelated Twig pages and APIs outside that import. Continue to enforce permissions in Symfony.

Use an ordinary link between Twig and Vue pages so the browser loads the new layout. If you use Symfony UX Turbo, disable Turbo on links to Vue pages.

```twig
<a href="{{ path('liaison_demo') }}" data-turbo="false">About</a>
```

Between Vue pages, use Inertia’s `Link` with the generated controller import.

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

Invokable controllers use a default export. Other methods use named exports. By default, replace `App\` with `#liaison/` and change backslashes to slashes. Preserve the case of each name.

If your app uses another namespace, update the `#liaison/*` mapping in [frontend/tsconfig.json](../frontend/tsconfig.json). For `Company\Portal\Controller\`, use `["./generated/Company/Portal/*.ts"]` to keep the import above. If your controllers live outside `src/`, add their directory to the [Vite watcher](#pages-in-a-separate-module).

### Use YAML routes

1. Remove the quickstart controller’s `#[Route(...)]` attribute and its `use` statement.
2. Import `Symfony\Component\HttpKernel\Attribute\AsController` and add `#[AsController]` above the class so Symfony can inject the action argument. For manually registered services, use the `controller.service_arguments` tag.
3. Add the route to `config/routes.yaml` before any matching catch-all route.

```yaml
liaison_demo:
  path: /liaison-demo
  controller: App\Controller\LiaisonDemoController
  methods: [GET]
  defaults: { _liaison: true }
  options: { expose: true }
```

### Generate URLs

The project examples below use the demo’s [ProjectsController](../fixtures/app/src/Controller/Projects/ProjectsController.php) and [DTOs](../fixtures/app/src/Dto). The starter frontend includes only the About page. Put the TypeScript examples in Vue’s `<script setup lang="ts">` block.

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
- A single route can change its name without breaking the method import. If several routes share a method, select the route by name with `Projects.show[routeName]`.
- `action()` returns a method and URL. Use a form or mutation to send a write with CSRF protection.

### Check a route

- **Missing route** — Run `php bin/console debug:router`. Check that your app loads the controller’s directory and route attributes, or [register the route in YAML](#use-yaml-routes). Use the final name and path, including any prefixes or locale.
- **Wrong controller** — Run `php bin/console router:match /liaison-demo` with the actual path. Move catch-all routes after specific routes or give the specific attribute route a higher `priority`. Load each route once.
- **Missing import** — Check both flags and the controller name with `php bin/console debug:router liaison_demo`. Run `pnpm run generate` from `frontend/` when Vite is stopped. Check the generated path and capitalization against your TypeScript aliases.
- **Invalid URL** — Symfony enforces route requirements. Without the PHP UX Router normalizer, the client skips regular expression checks.

### Use a controller service ID

If a route uses a service ID, set `liaison_controller` to the class and method the service calls. The generator inspects the signature. Symfony continues to invoke the existing service.

This example assumes you registered `catalog.browser` and mapped `Company\` to `modules/`. Add the route to `config/routes.yaml` or your usual route file.

```yaml
catalog_show:
  path: /store/{id}
  methods: [GET]
  controller: catalog.browser::show
  defaults: { _liaison: true }
  options: { expose: true, liaison_controller: 'Company\Catalog\UI\BrowseController::show' }
```

For a closure or dynamic handler without a stable signature, omit `expose` and pass a URL from PHP.

## Page data

Check access before returning a page. Pass named props to `render()`, as in the demo’s `show()` action. A closure lets Symfony skip unrequested data on partial reloads. Wrap it in `defer()` to fetch it after the first render.

```php
return $liaison->render('Projects/Show', [
    'project' => $projects->visibleProject($id),
    'activity' => $liaison->defer(fn() => $projects->activity($id)),
]);
```

In [Show.vue](../fixtures/app/frontend/pages/Projects/Show.vue), mark deferred props optional and use Inertia’s `<Deferred>` for the loading state. Use `| null` for values that can be present but null.

The demo registers its page data transfer objects (DTOs) with `dto_dirs: [src/Dto/Frontend]` under `liaison` in [its configuration](../fixtures/app/config/packages/liaison.yaml). Configure your own public DTO directories before importing those types.

```ts
import type { ActivityList } from '#liaison/Dto/Frontend/ActivityList'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'

const { project, activity } = defineProps<{
  project: ProjectView
  activity?: ActivityList
}>()
```

The generator follows mapped request DTOs, JSON return types, and nested DTOs automatically. It supports typed public properties, nullable values, backed enums, Serializer `Ignore` and `SerializedName`, and PHPDoc `list<T>`. Input types have an `Input` suffix in the same module.

Keep Vue prop names in sync with the keys in `render()`. Development warnings flag missing required props. Test custom serialization and nested responses in [Symfony](../fixtures/app/tests/MixedApplicationTest.php).

### Shared props and flash

Implement [SharedProps](../liaison/src/SharedProps.php) on an autoconfigured service or tag it `liaison.shared_props`. Return only browser-safe data. Keep keys unique and avoid the reserved `errors` and `liaison` keys. Avoid session reads on stateless routes.

In a controller that extends `AbstractController`, call `$this->addFlash('liaison', ['saved' => true])` before redirecting. Import `usePage` from `@inertiajs/vue3`. Read `usePage().flash.saved` on the next full visit. Strings appear as `flash.message`. Prefetches and partial reloads leave flash untouched.

See the [shared viewer](../fixtures/app/src/SharedPageProps.php), [Inertia types](../fixtures/app/frontend/inertia.d.ts) and [persistent layout](../fixtures/app/frontend/layouts/AppLayout.vue). In `frontend/liaison.ts`, [import your layout](../fixtures/app/frontend/liaison.ts) and pass it to `defineLiaison({ layout: AppLayout })`.

### Polling and live updates

For periodic updates, import `usePoll` from `#liaison`. In a page with a `Props` type, call `usePoll<Props>(30_000, { only: ['projects'] })`. Polling pauses in hidden tabs and waits the full interval after each response. It stops on unmount and stays idle during SSR.

Read `polling` from the returned object for timer state. Import `useProp` from `@inertiajs/vue3` for `useProp('projects').loading`. See [Index.vue](../fixtures/app/frontend/pages/Projects/Index.vue).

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

Declare one HTTP method and a concrete return type per route. Map at most one input DTO. A route with ambiguous inputs, multiple verbs, or an unspecified response type can still generate a URL.

These examples use the demo’s [controller actions](../fixtures/app/src/Controller/Projects/ProjectsController.php). For writes, use POST, PUT, PATCH, or DELETE.

| Helper | Symfony declaration | When it runs |
| --- | --- | --- |
| `useForm` | Write with `#[MapRequestPayload]` returning `RedirectResponse` | On `form.submit()` |
| `useQuery` | GET with `format: 'json'`, `#[MapQueryString]`, and a result DTO | After mount and when the URL changes |
| `useMutation` | Write with `format: 'json'`, `#[MapRequestPayload]`, and a result DTO | On `mutate()` |

### Submit a form

This example uses the `project` prop from [Page data](#page-data). Initialize every editable field, including optional fields that start as `undefined`. Inertia tracks only initialized fields in `data()` and `isDirty`. Avoid names that conflict with Inertia form properties.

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

Pass values, refs, or getters for `params`, `query`, and `enabled`. A changed URL or disabled query clears stale results. `refetch()` skips the debounce delay and reuses an identical request in progress. See [ProjectSearch.vue](../fixtures/app/frontend/components/ProjectSearch.vue).

For `#[MapQueryString(key: 'filter')]`, pass `query: { filter: { q: 'Vue' } }` and read `errors.value['filter.q']`. A nullable query DTO or one with a default value makes the query optional.

### Save without navigating

```ts
import { useMutation } from '#liaison'
import { updatePreferences } from '#liaison/Controller/Projects/ProjectsController'

const { mutate, isLoading, errors, failure } = useMutation(updatePreferences)
const save = (compact: boolean) => mutate({ compact })
```

Keep the draft separate from the [last saved value](../fixtures/app/frontend/pages/Projects/Index.vue). While a write is pending, another call to the same `mutate()` returns `undefined`. Unmounting leaves writes in progress. Writes never retry automatically.

### Validation and failures

| State in setup | Rename form | Search query |
| --- | --- | --- |
| Loading | `form.processing` | `isLoading.value` |
| Field invalid | `form.errors.name` | `errors.value.q` |
| Whole input invalid | `form.errors._form` | `errors.value._form` |
| HTTP or network failure | `form.failure?.status` | `failure.value?.status` |

For the preferences mutation, the field error is `errors.value.compact`. Vue unwraps refs in templates.

Mapped validation errors expose the first message per field. Network failures have status `null`. Handled JSON failures and superseded reads resolve to `undefined`. A successful JSON `null` is a valid result.

To report form failures inline, return `false` from `onHttpException` and `onNetworkError` to suppress the global notice, as in the [rename form](../fixtures/app/frontend/pages/Projects/Show.vue).

## Custom folders and namespaces

Set `frontend_dir`, `page_dirs`, `generated_dir` and `dto_dirs` relative to the Symfony project root. The default page and output directories are `frontend/pages` and `frontend/generated`.

### Use a different frontend directory

If `frontend/` is taken, copy [`frontend/`](../frontend) as `web/` or another unused directory outside the public web root. Set `frontend_dir` in `config/packages/liaison.yaml` alongside the quickstart import.

```yaml
imports: [{ resource: '../../liaison/config.yaml' }]

liaison:
  frontend_dir: web
```

Use `web/` wherever this guide says `frontend/`, including in CI and translation paths. The default page and generated directories follow `frontend_dir` automatically. Check the configuration with `php bin/console debug:config liaison`.

For a nested directory such as `ui/web/`, set `frontend_dir: ui/web` and adjust the paths back to the Symfony root.

- In [package.json](../frontend/package.json), use `php ../../bin/console liaison:generate` for `generate`.
- In [vite.config.mts](../frontend/vite.config.mts), set `outputPath: "../../public/liaison"` and use `liaison({ projectDir: "../.." })`.

### Other paths

| Change | Settings to update |
| --- | --- |
| Move `liaison/` | Update the Composer mapping and config import. Run `composer dump-autoload`. Keep `src/` and `templates/` together. Exclude the copied PHP from broad service scans. |
| Move generated code | Update `generated_dir` (default `<frontend_dir>/generated`), [TypeScript paths](../frontend/tsconfig.json), ignore rules, and any translation dump path. |
| Change public paths | Update Reprise’s `outputPath` and `publicPath` in [Vite](../frontend/vite.config.mts), your ignore rule, and `entrypoints_file` (default `%kernel.project_dir%/public/liaison/entrypoints.json`). |

Use a dedicated directory for generated files. The generator tracks them in `.liaison-manifest.json`. It refuses symlinks and stops if a new filename conflicts with an existing file outside that manifest.

### Pages in a separate module

For the [catalog controller](#use-a-controller-service-id), you can keep the Vue page and its DTOs in `modules/Catalog/UI/`.

1. Map page names and DTO directories in `config/packages/liaison.yaml`. The `*` entry keeps the original pages available.

   ```yaml
   liaison:
     page_dirs:
       '*': frontend/pages
       Catalog: modules/Catalog/UI/Pages
     dto_dirs: [modules/Catalog/UI/View]
   ```

2. Add `../modules/**/*.vue` to `include` in `frontend/tsconfig.json`. Merge these entries into `compilerOptions.paths`.

   ```json
   {
     "#liaison/Catalog/*": ["./generated/Company/Catalog/*.ts"],
     "vue": ["./node_modules/vue"],
     "@inertiajs/vue3": ["./node_modules/@inertiajs/vue3"]
   }
   ```

3. Create `modules/tsconfig.json` with `{"extends":"../frontend/tsconfig.json"}`. If you already have a workspace configuration, merge the aliases there. Resolve one copy of Vue and Inertia across both directories.
4. In `frontend/vite.config.mts`, replace `liaison()` with `liaison({ watch: ['src', 'modules', 'config', 'translations'] })`. Restart Vite to watch PHP changes in the module.

Create `modules/Catalog/UI/Pages/Show.vue`. Call `$liaison->render('Catalog/Show')` from the controller. After `pnpm run build`, you can import `show` from `#liaison/Catalog/UI/BrowseController`. Run `pnpm run typecheck` to verify the aliases.

## Package managers

The [frontend scripts](../frontend/package.json) work with pnpm, npm, Yarn and Bun. Keep Node.js installed for builds and development. For example, with npm, run `npm install` and `npm run build` from your frontend directory.

If the Symfony project already has a JavaScript workspace, choose one approach.

- **Keep the frontend independent.** With a parent `pnpm-workspace.yaml`, run `pnpm install --ignore-workspace` in `frontend/`. Use the same flag for `pnpm add` and CI installs. Commit `frontend/pnpm-lock.yaml`. For Yarn, create an empty `frontend/yarn.lock` before the first install.
- **Join the workspace.** Include `frontend` in the workspace packages, install from the workspace root and commit its lockfile. Run the build and type check from `frontend/`.

## Existing workflows

**With AssetMapper, Encore or another Vite build**, keep your Twig layout and build commands. Liaison uses its own [Twig template](../liaison/templates/app.html.twig) and reads the Reprise manifest in `public/liaison/` directly. Run both builds when deploying.

**With PHP in Docker**, change the `generate` script in `frontend/package.json` to use your usual console command. For example, `docker compose exec -T php php bin/console liaison:generate` assumes a running service named `php` with the project root as its working directory. Both environments need access to the same frontend files.

**Without Flex**, register the bundle in your kernel. Load the equivalent of [config.yaml](../liaison/config.yaml) and enable Symfony’s serializer, validator, CSRF, and Twig services. Register your controller and route through your usual loaders.

### Build in CI

For a standalone frontend, run these commands from the Symfony project root after `composer install`. Use the same [workspace settings](#package-managers) as in development. Set `APP_ENV=prod` for production builds so Symfony loads the production routes and bundles.

```sh
pnpm --dir frontend install --frozen-lockfile
pnpm --dir frontend run build
pnpm --dir frontend run typecheck
```

If PHP and Node run in separate stages, generate files before handing off to Node.

1. In the PHP stage, warm the translation cache if you use [translations](#translations), then run `php bin/console liaison:generate`.
2. Pass `frontend/generated/` along with the frontend sources to the Node stage.
3. In `frontend/`, run `pnpm install --frozen-lockfile`, `pnpm exec vite build` and `pnpm run typecheck`. Calling Vite directly skips the PHP step in `pnpm run build`.

### Customize the build or layout

**To share a Vite build**, adapt the demo’s [Vite configuration](../fixtures/app/vite.config.ts) and [TypeScript aliases](../fixtures/app/tsconfig.json). Keep the `liaison` entry. Adjust the runtime paths and omit the demo’s `verifyGraph` plugin. Define each alias once in TypeScript to avoid conflicts with `package.json` imports.

**To customize generation**, run `php bin/console liaison:generate` before Vite and type checking. For a different watcher command, use `liaison({ command: ['pnpm', 'run', 'generate'] })`. Remove the `liaison()` plugin if your own watcher runs generation.

**To use your own Twig layout**, set `template` under `liaison`. Preserve the [bootstrap script, app element, and CSRF tag](../liaison/templates/app.html.twig). If the layout loads its own assets, set `entrypoints_file: ''` and use a release ID for `version`. Otherwise, Liaison uses the manifest hash to detect asset changes.

### Check the build

| Symptom | What to check |
| --- | --- |
| `php` or `bin/console` not found | Run `php bin/console liaison:generate` from the Symfony root. Check the relative path in [package.json](../frontend/package.json) or use your [container command](#existing-workflows). |
| Unknown `liaison` command or configuration | Check the Composer mapping and bundle registration for the current environment. Run `composer dump-autoload` and `php bin/console cache:clear`. |
| Missing `entrypoints.json` or a stopped Vite server | Run `pnpm run build` from `frontend/`. Check that PHP can read `public/liaison/entrypoints.json`. |
| Blank page or missing scripts | Open the Symfony URL. Check the browser console and network requests. Verify the [public path](#other-paths) and that the server serves the built files. |
| Works with built assets but fails with Vite | Check that the browser can reach Vite at the URL in the manifest. For HTTPS or custom hosts, configure [Vite’s server options](https://vite.dev/config/server-options) for your origin. |

## Translations

Translations are optional. Symfony UX Translator 3 requires PHP 8.4 or later. These steps export public `ui.*` messages for Vue.

1. Install the dependencies from your Symfony project root. Apply your [workspace settings](#package-managers) to `pnpm add`.

   ```sh
   composer require symfony/translation 'symfony/ux-translator:^3.9'
   pnpm --dir frontend add '@symfony/ux-translator@^3.9'
   ```

2. Review Flex changes to `importmap.php`. Without Flex, [register the translator bundle](../fixtures/app/config/bundles.php). In `config/packages/liaison.yaml`, add `translations: true` under `liaison`.
3. Edit `config/packages/ux_translator.yaml`. Replace the default dump path so Vite can find the generated loader.

   ```yaml
   ux_translator:
     dump_directory: '%kernel.project_dir%/frontend/generated/translations'
     domains: [messages]
     keys_patterns: ['ui.*']
   ```

4. Add `ui.greeting: "Hello, %name%!"` to `translations/messages.en.yaml` for English. Add the same key to your other [message catalogs](../fixtures/app/translations).
5. In `frontend/package.json`, update the `generate` script to warm the translation cache first.

   ```json
   {
     "generate": "php ../bin/console ux:translator:warm-cache && php ../bin/console liaison:generate"
   }
   ```

Try this in `frontend/pages/About.vue`. Run `pnpm run build` and `pnpm run typecheck` from `frontend`. Open the English page and look for **Hello, Ada!**

```vue
<script setup lang="ts">
import { useTranslator } from '#liaison'

const { trans } = useTranslator()
</script>

<template>
  <h1>{{ trans('ui.greeting', { '%name%': 'Ada' }) }}</h1>
</template>
```

Keep the percent signs for ordinary placeholders. For [ICU messages](../fixtures/app/translations/messages+intl-icu.en.yaml), use bare names such as `{ count: 2 }`. Use a regular link to change languages so the new document loads the correct catalog.

If Vite can’t resolve `translations/loader.js`, run `php bin/console debug:config ux_translator`. Check that `dump_directory` points to `<generated_dir>/translations` and rerun the build.

## CSRF and authentication

The [quickstart import](../liaison/config.yaml) adds `liaison` to Symfony’s stateless token IDs and enables [double-submit protection](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens) for Liaison writes. Keep the import if you use Symfony’s standard `csrf_protection_controller.js`. Keep your existing `check_header` setting. Verify the combined settings with `php bin/console debug:config framework csrf_protection`.

Symfony remembers successful CSRF checks in the session. Mixing strategies can cause a 403 after a Twig form submission or login. Match the strategy your other forms use.

- **Stateless forms using only origin checks** — Keep the import and add `liaison: { double_submit: false }` below it in `config/packages/liaison.yaml`.
- **Session-backed protection for Liaison** — Replace the import with `liaison: { csrf_id: liaison_form, double_submit: false }`. Enable sessions and CSRF protection. Keep `liaison_form` out of `stateless_token_ids`.

Symfony checks writes before mapping payloads. Forms and mutations send the token only to the same origin. If you get a 403, check the CSRF meta tag in the [Twig template](../liaison/templates/app.html.twig), the request origin and your trusted proxy settings. Test a Twig form and a Liaison write in the same session.

For expired sessions, the [demo login entry point](../fixtures/app/src/Security/LoginEntryPoint.php) sends page visits to Twig login and returns HTTP 401 for JSON requests.

## Server rendering

Server-side rendering (SSR) is optional. Only initial document GET requests call the renderer. Inertia visits receive JSON. If the renderer times out or fails, PHP falls back to browser rendering.

1. Run `composer require symfony/http-client` from your Symfony project root.
2. Set `ssr: true` under `liaison` in `config/packages/liaison.yaml`.
3. From `frontend`, build both targets and start the renderer.

   ```sh
   pnpm run build
   pnpm run build:ssr
   pnpm run ssr
   ```

Open `/liaison-demo` directly and check the page source for `data-server-rendered`. Stop the renderer and reload to verify fallback. To skip SSR for a page, return `$liaison->render('About', ssr: false)`.

To try SSR in the [demo](../README.md#run-the-example), stop the existing PHP server first. From the repository root, run `pnpm run build:ssr`, then `pnpm --dir fixtures/app run ssr`. In a second terminal, run `LIAISON_SSR=1 pnpm run serve`. Sign in and open `/projects`.

## Deployment

Deploy `public/liaison/`, including the manifest, to your web server. If the manifest is missing or points to a stopped Vite server, run `pnpm run build` again.

For SSR, deploy `frontend/dist/`, the frontend package files, and runtime dependencies from the same revision. Run `node dist/ssr.js` from `frontend`. Keep the renderer private.

| Setup | Symfony setting under `liaison` | Node environment |
| --- | --- | --- |
| Same host | Default URL `http://127.0.0.1:13714` | Defaults |
| Separate containers | `ssr_url: 'http://renderer:13714'` | `LIAISON_SSR_HOST=0.0.0.0` |

Replace `renderer` with your internal service name. To change the port, set `LIAISON_SSR_PORT` and update `ssr_url`. Each Node worker renders one page at a time because Inertia Vue shares page and head state across renders.

## Update your copy

Record the Liaison revision you copied in your app’s commit message. When you want an update, [compare revisions on GitHub](https://github.com/basteau/symfony-liaison/compare) and review changes under `liaison/` and `frontend/`. Merge the changes you need, then [rebuild and verify](../README.md#6-build-and-verify) your app.

## Testing

Follow the [example setup](../README.md#run-the-example). Run these checks from this repository’s root with pnpm. Run `pnpm run check` for lint, type checks, and PHP and Vue tests.

For the [browser suite](../fixtures/app/tests/browser/journey.test.ts), keep ports 8137 and 13714 free. Install Chromium once with `pnpm --dir fixtures/app exec playwright install chromium`.

| Command from the repository root | Coverage |
| --- | --- |
| `pnpm run test:browser` | Login, navigation, validation, JSON requests, SSR, and fallback |
| `pnpm run release:check` | All checks above and a [fresh Symfony 7.4 app](../scripts/check-copy.sh) |
| `bash scripts/check-copy.sh 8.2` | The same quickstart in a fresh Symfony 8.2 app |

The fresh-app checks download dependencies and compare an existing Twig page before and after the integration.
