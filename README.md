# Symfony Liaison

Build Vue 3 pages in a Symfony app with Inertia v3. Write the route, validation and DTOs in PHP, then import the controller method in Vue. Renaming a Symfony route keeps that import working as long as the method has one route.

| What do you need? | Start here |
| --- | --- |
| Data for the first render | [Page props and deferred props](#render-a-page) |
| A link or visit | [`useRouter()`](#build-a-link) |
| Save and follow a redirect | [`useForm(Projects.rename, initial)`](#render-a-page) |
| JSON when a value changes | [`useQuery(Projects.search, options)`](#search-as-you-type) |
| JSON after a button click | [`useMutation(Projects.updatePreferences)`](#save-without-navigating) |

[Run the fixture](#run-the-example) · [Install in your app](#add-liaison-to-a-symfony-app-with-flex) · [Choose your folders](#choose-your-folders) · [Upgrade](#upgrade-an-existing-app)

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

## Add Liaison to a Symfony app with Flex

The fixture uses Symfony 7.4. Start with Flex, PHP 8.5 and a session for redirected form errors. Existing frontends need Inertia core and Vue adapter 3.11 or newer within v3. With this checkout next to your app, run these commands **from the app root**. For a different folder structure, [configure it](#choose-your-folders) before `liaison:install`.

```sh
pnpm --dir ../symfony-liaison install --frozen-lockfile
pnpm --dir ../symfony-liaison run build:vue
composer config repositories.liaison path ../symfony-liaison
composer require 'kuleuven/liaison-bundle:*@dev'
php bin/console liaison:install
pnpm install
pnpm build
```

Composer brings in Reprise, UX Router, UX Translator and Twig. Flex handles bundle registration. The installer connects the local Vue package, adds missing npm scripts and imports, and creates the [frontend starter](install/frontend), [Vite config](install/vite.config.mts) and [Symfony settings](install/config/packages/liaison.yaml). The starter uses its own stateless CSRF ID `liaison`. It exports only `ui.*` messages by default.

Run `php bin/console liaison:install` again to fill in missing files. The installer preserves custom settings, scripts, imports, pages and dependencies. Resolve reported conflicts against the [npm defaults](install/package.json) and [Vite config](install/vite.config.mts) before building. The default [Twig shell](templates/app.html.twig) expects the Reprise entry `app` to load `frontend/app.ts`. Use `liaison.template` for a custom shell.

### Try the first page

Setup leaves your routes alone. With Symfony’s usual attribute route import, save this as `src/Controller/AboutController.php`.

```php
<?php

namespace App\Controller;

use Kuleuven\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_liaison' => true], options: ['expose' => true])]
final class AboutController
{
    #[Route('/about', name: 'about', methods: ['GET'])]
    public function __invoke(Liaison $liaison): Response
    {
        return $liaison->render('About');
    }
}
```

Run `pnpm generate`, then `pnpm typecheck`. Open `/about` on your Symfony server: the starter page says “Symfony and Vue are connected.” To link to it from another page, import the invokable controller as a default export:

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import about from '#liaison/Controller/AboutController'

const { path } = useRouter()
</script>

<template><Link :href="path(about)">About</Link></template>
```

`_liaison` enables Liaison request handling. `expose` makes a route available in JavaScript. For a whole controller directory, set those two options once on a [dedicated route import](fixtures/app/config/routes.yaml) instead of each class. Exclude that directory from overlapping imports.

### How local Flex installs work

The [Flex recipe](recipes/kuleuven/liaison-bundle/0.1) is source for a [recipe repository](https://symfony.com/doc/current/setup/flex_private_recipes.html). It is unpublished. A Composer path repository alone does not distribute recipes. The recipe registers the bundle and supplies the Symfony defaults. Local installs use Flex’s bundle discovery. In both cases `liaison:install` creates the frontend after reading the configured paths. Ignore `/node_modules/` and `/public/build/` in the host app if needed. The installer adds the generated directory to its parent’s `.gitignore` and keeps existing rules.

If the command is missing, check that Flex is active and compare your bundle registrations with [the example](fixtures/app/config/bundles.php). In an app without Flex, register Liaison, Reprise, UX Router, UX Translator and Twig there before running the installer.

### Choose your folders

Controllers can live anywhere Symfony registers routes. Liaison reads the final route collection and follows mapped inputs and JSON return types through Composer. You only need to list directories for **additional page DTOs**. Keep those directories specific to public data: each concrete class there becomes a TypeScript type.

| Setting under `liaison` | Default | What it controls |
| --- | --- | --- |
| `frontend_dir` | `frontend` | Starter entries, app configuration and TypeScript project |
| `generated_dir` | `<frontend_dir>/generated` | Generated modules, relative to the project root |
| `page_dirs` | `{'*': '<frontend_dir>/pages'}` | Page name prefix → Vue directory, loaded lazily |
| `dto_dirs` | `[src/Dto/Frontend]` | Directories scanned recursively; `[]` for route DTOs only |
| `namespaces` | `{'*': App}` | Import prefix → PHP namespace; `'*'` means no extra prefix |

For a conventional Symfony app, keep the defaults. For a layered or DDD app with a single namespace, point `dto_dirs` at the public view models, for example `[src/Sales/Application/View, src/Support/Application/View]`. Keep `page_dirs` at its default if the Vue pages live together. Controllers don’t need a directory setting.

For vertical slices, keep a shared UI in `assets/web` and put each feature’s pages and read models together. Use project-relative paths, with no leading slash or `..`. Give generated files a dedicated directory that contains no frontend, page or DTO source directories. After installing the Composer package and **before** running `liaison:install`, merge these keys into the app’s configuration:

```yaml
# config/packages/liaison.yaml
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
    Orders: modules/Orders/UI/Pages
  dto_dirs: [modules/Catalog/UI/View, modules/Orders/UI/View]
  namespaces:
    '*': App
    Catalog: 'Company\Catalog'
    Orders: 'Company\Orders'

ux_translator:
  dump_directory: '%kernel.project_dir%/assets/contracts/translations'
  domains: [messages]
  keys_patterns: ['ui.*']
```

`$liaison->render('Catalog/Show')` now loads `modules/Catalog/UI/Pages/Show.vue`. Import `Company\Catalog\UI\BrowseController` from `#liaison/Catalog/UI/BrowseController`. The module path follows the namespace even if the class lives in a different folder. Keep your Composer autoloading, service definitions and Symfony route imports in charge of finding PHP classes.

Run `php bin/console liaison:install` to create missing files and package imports. With no `'*'` page directory the starter writes `About.vue` in the first configured directory, so include its prefix in `render()`, for example `render('Catalog/About')`.

For PHP outside `src/`, add `liaison({ watch: ['modules/**/*.php'] })` in place of `liaison()` in your Vite plugins. Use `pnpm generate` to refresh manually. If you move an existing project, move your own files, adjust the client and SSR entries and `tsconfig.json`, and reconcile installer warnings in `package.json`. Point UX Translator at `<generated_dir>/translations` and ignore the generated directory in Git. The installer preserves existing files.

If you build outside `public/build`, set `liaison.entrypoints_file` to the absolute path of your Reprise entrypoints file, for example `'%kernel.project_dir%/public/dist/entrypoints.json'`. Liaison hashes it for Inertia asset version checks. Set `liaison.version` to a nonempty release ID to override the hash. Configure the output directory in your build tooling separately.

### Vue imports

The installer sets up [package imports](https://nodejs.org/api/packages.html#subpath-imports) in `package.json` and [TypeScript bundler resolution](install/frontend/tsconfig.json).

```json
{
  "imports": {
    "#liaison": "./frontend/generated/liaison.ts",
    "#liaison/*": "./frontend/generated/App/*.ts"
  }
}
```

Replace `App\` with `#liaison/`, change backslashes to slashes and keep the case. Import one method by name or use a namespace for several. The examples below use the fixture’s [ProjectsController](fixtures/app/src/Controller/Projects/ProjectsController.php). Keep static references like `Projects.show` so the bundler can drop unused methods.

```ts
import { Link, Head, Deferred, router, usePage, useProp } from '@inertiajs/vue3'
import { useRouter, useTranslator, useForm, useQuery, useMutation, usePoll, defineLiaison } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'
```

Keep this map in `package.json` only. Edit `frontend/liaison.ts` for app settings. `frontend/generated/` is build output. `pnpm generate` works without Vite; `pnpm dev` also watches PHP, configuration and translation changes.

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
import { Deferred, Head } from '@inertiajs/vue3'
import { useForm } from '#liaison'
import { rename } from '#liaison/Controller/Projects/ProjectsController'
import type { ActivityList } from '#liaison/Dto/Frontend/ActivityList'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'

const { project, activity } = defineProps<{
  project: ProjectView
  activity?: ActivityList
}>()

const form = useForm(rename, { name: project.name })
</script>

<template>
  <Head :title="project.name" />
  <form @submit.prevent="form.submit({ id: project.id }, { preserveScroll: true })">
    <label for="name">Project name</label>
    <input id="name" v-model="form.name" @input="form.clearErrors('name')" />
    <p v-if="form.errors.name" role="alert">{{ form.errors.name }}</p>
    <p v-if="form.errors._form" role="alert">{{ form.errors._form }}</p>
    <button :disabled="form.processing">Save</button>
  </form>
  <Deferred data="activity">
    <template #fallback>Loading…</template>
    <p v-for="item in activity?.items" :key="item">{{ item }}</p>
  </Deferred>
</template>
```

The [full example](fixtures/app/frontend/pages/Projects/Show.vue) includes translations, inline failure reporting and navigation. Use `?` for props absent on the first visit and `| null` for present but nullable values. Keep shared props and flash types in your [Inertia augmentation](fixtures/app/frontend/inertia.d.ts).

For a redirecting write, declare `RedirectResponse` and map the body with `#[MapRequestPayload]`. Initialize every required field and every optional field you intend to edit, even if its initial value is `undefined`. Inertia tracks only seeded fields in `data()` and `isDirty`. Use `form.submit()` or `form.submit(options)` for a static route. The form also exposes `progress`, `wasSuccessful`, `recentlySuccessful`, `reset()`, `clearErrors()` and `cancel()`. Keep the method and URL on the server.

**Debugging props.** TypeScript checks DTO fields. PHP prop names and Vue declarations are independent. In development, Liaison warns about missing required props with the page path and keys received. Vue checks runtime prop types where available. Neither checks the full nested payload at runtime. Cover important response shapes in [Symfony tests](fixtures/app/tests/MixedApplicationTest.php).

### Keep page props current

Use a partial reload when the data already belongs to the page. Return expensive props as closures so Symfony can skip work for unrequested keys. Keep authorization checks outside those closures.

**Poll when there is no event source.** The [project list](fixtures/app/frontend/pages/Projects/Index.vue) refreshes in place, keeping local edits and scroll position.

```ts
import { useProp } from '@inertiajs/vue3'
import { usePoll } from '#liaison'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'

interface Props {
  projects: ProjectView[]
  compact: boolean
}

const props = defineProps<Props>()
const { loading } = useProp("projects")
const { start, stop, polling } = usePoll<Props>(30_000, { only: ["projects"] })
```

`polling` tells you whether the timer is enabled. `loading` tells you when Inertia is fetching the prop. Keep rendering `props.projects` during refresh and bind `loading` to `aria-busy`. The generic checks top-level keys in `only` and `except`. Omit it for an unrestricted path.

Liaison pauses polling in hidden tabs and waits the full interval after each response. The third argument accepts [Inertia poll options](https://laravel.com/inertia/docs/polling), including `{ autoStart: false }`. The poll stops on unmount and never registers in an SSR worker. Prefer `only` to avoid full visits that consume flash messages.

**Use live props when an event already exists.** Inertia 3.11+ can refresh a prop after a broadcast. Choose one refresh mechanism per prop. For example, to refresh project activity with [Symfony Mercure](https://symfony.com/doc/current/mercure.html), use the same topic URL as the publisher and the default SSE event name.

```php
return $liaison->render('Projects/Show', [
    'project' => $project,
    'activity' => $liaison->live(
        $liaison->defer(fn() => $projects->activity($id)),
        channel: "https://example.org/projects/$id",
        event: 'message',
    ),
]);
```

Pass a plain closure in place of `defer(...)` to include the initial value immediately. Configure the [Inertia transport](https://laravel.com/inertia/docs/live-props) once in `frontend/liaison.ts`. This small adapter assumes a same-origin Mercure hub and treats each message as a signal to reload through Symfony.

```ts
import { defineLiaison } from "#liaison"

export default defineLiaison({
  live: {
    subscribe(channel, event, notify) {
      const hub = new URL("/.well-known/mercure", window.location.origin)
      hub.searchParams.set("topic", channel.name)
      const stream = new EventSource(hub)
      stream.addEventListener(event, () => notify(null))
      return () => stream.close()
    },
  },
})
```

The example opens one stream per subscribed topic and event. Use a shared transport for many subscriptions. The app supplies the hub, authorization and publisher. The channel type defaults to `private` and is metadata for the transport. Configure private updates and subscriber permissions on the hub. Without a transport the page still loads, with no automatic event updates.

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
import { useTranslator } from '#liaison'

const { trans } = useTranslator()
trans("ui.greeting", { "%name%": "Ada" })
trans("ui.project_count", { count: 2 })
```

Add each locale under [translations/](fixtures/app/translations/) and run `pnpm generate`. The generated types check keys, required parameters and numeric counts. Use a normal link for a locale change so the new document loads the correct catalog. Use PHP’s Intl extension for server-side ICU formatting.

### Build a link

Call the composables in setup. You can then use the returned functions in templates and event handlers. Symfony supplies the request origin, base path and locale to both the browser and the SSR renderer.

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

In a template, use `<Link :href="path(Projects.show, { id: project.id })">{{ project.name }}</Link>`. Pass path and host variables first, then options. For a route with only defaulted variables, omit the parameter object or pass `{}` before options. For static routes, options come first. Only declared variables enter the path. Put extra values in `query`; use `locale` only for localized routes. A language switch that needs a different catalog requires a full document navigation.

`action` describes a known HTTP method and URL. It does not send a request or add CSRF headers. Use a bound form or mutation to write. If several routes point to one method, select a canonical name explicitly: `Projects.show['project_archive']`. For a single route, inspect `Projects.show.name` and `Projects.show.method`.

### Search as you type

For [project search](fixtures/app/frontend/components/ProjectSearch.vue), the controller declares a GET with `format: 'json'`, maps [SearchProjects](fixtures/app/src/Dto/SearchProjects.php) with `#[MapQueryString(validationFailedStatusCode: 422)]` and returns [SearchResults](fixtures/app/src/Dto/SearchResults.php). Symfony validates even a one-character term.

```vue
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useQuery } from '#liaison'
import { search } from '#liaison/Controller/Projects/ProjectsController'

const term = ref('')
const trimmed = computed(() => term.value.trim())
const { data, errors, failure, isLoading, refetch } = useQuery(search, {
  query: () => ({ q: trimmed.value }),
  enabled: () => trimmed.value !== '',
  debounce: 250,
})
</script>

<template>
  <form role="search" @submit.prevent="refetch()">
    <input v-model="term" type="search" aria-label="Search projects" />
    <button :disabled="isLoading">{{ failure ? 'Try again' : 'Search' }}</button>
  </form>
  <p v-if="errors.q || errors._form" role="alert">{{ errors.q || errors._form }}</p>
  <p v-else-if="failure" role="alert">Search failed. Try again.</p>
  <p v-else-if="isLoading" role="status">Searching…</p>
  <p v-else-if="data?.items.length === 0">No matches</p>
  <ul v-else-if="data">
    <li v-for="item in data.items" :key="item.id">{{ item.name }}</li>
  </ul>
</template>
```

With no required inputs, `useQuery(search)` fetches once after mount. Reads stay idle during SSR and hydration. Pass values, refs or getters for `params`, `query` and `enabled`. For a nested route, use `params: () => ({ id: project.id })`. A new URL or disabled query clears stale results immediately. Debounce delays only the next start; `isLoading` tracks the request itself. Enter and the button skip the delay and reuse any identical in-flight read in this component.

### Save without navigating

Use a JSON write with `#[MapRequestPayload]` and a concrete response DTO. Keep the editable draft separate from the last saved value, as in [project preferences](fixtures/app/frontend/pages/Projects/Index.vue).

```ts
import { ref } from 'vue'
import { useMutation } from '#liaison'
import { updatePreferences } from '#liaison/Controller/Projects/ProjectsController'

const props = defineProps<{ compact: boolean }>()
const current = ref(props.compact)
const draft = ref(props.compact)
const { mutate, isLoading, errors, failure } = useMutation(updatePreferences)
const save = async () => {
  const saved = await mutate({ compact: draft.value })
  if (saved !== undefined) current.value = saved.compact
}
```

Bind the checkbox to `draft` and disable Save while `isLoading || draft === current`. Route inputs are resolved when you call `mutate`. Use `mutate()` for an empty payload. The same mutation refuses concurrent submissions. Leaving the component does not cancel a write, and writes never retry automatically.

### Validation, loading and retry

| State | Redirecting form | JSON query or mutation (in setup) |
| --- | --- | --- |
| In progress | `form.processing` | `isLoading.value` |
| Field invalid | `form.errors.name` | `errors.value.q` or `errors.value.compact` |
| Whole input invalid | `form.errors._form` | `errors.value._form` |
| HTTP or network failure | `form.failure?.status` | `failure.value?.status` |
| Try again | `form.submit({ id })` | `await refetch()` or `await mutate(body)` |

Vue unwraps refs in templates. A failure carries the HTTP status, or `null` for a network failure. Mapped 422 errors use the first message for each field. Handled failures and superseded reads resolve to `undefined`; a successful JSON `null` is a result. For `#[MapQueryString(key: 'filter')]`, pass `query: { filter: { q: 'Vue' } }` and read `errors.value['filter.q']`. A nullable or defaulted controller argument makes the query optional.

Invalid redirecting forms return to a same-origin Liaison GET page. Without a valid return URL or session, Symfony keeps its original error. Use `form.clearErrors('name')` when a field changes. To show failures inline, return `false` from `onHttpException` and `onNetworkError` to suppress the layout’s global notice. See the [rename form](fixtures/app/frontend/pages/Projects/Show.vue).

### Upgrade an existing app

1. Save your current Composer and npm revisions, app configuration and builds. Upgrade both packages together and rerun `php bin/console liaison:install`. The installer removes the old exact API and types imports only when they still point to the previous defaults. Resolve warnings for custom mappings and scripts. If you maintain your own `generate` script, keep `ux:translator:warm-cache` followed by `liaison:generate`. Liaison no longer needs `ux:router:warm-cache`; keep it only if another part of your app needs the full table.
2. Check the [import map](#vue-imports), then run `pnpm generate`. Move DTO imports to PHP paths and native components to Inertia. Replace the old combined composable with `useRouter()` and `useTranslator()`. Replace route strings and generated hooks with method imports and the helpers above. Move special URL keys into `query`, `fragment` and `locale` options.
3. Run `pnpm typecheck`, `pnpm build` and, if enabled, `pnpm run build:ssr`. Deploy PHP, assets and renderer together. To roll back, restore both package revisions and the matching consumer source, configuration and builds. Regenerate in a clean build directory.

**Missing an import?** Check both route flags, the registered controller class, the [namespace mapping](#choose-your-folders) and capitalization. Run `php bin/console debug:router` and `pnpm generate`. A route with no single verb or an opaque response still has a URL; the generator explains which declaration is missing. Multiple mapped inputs, including a query and body on one write, have no typed transport. Broken DTOs stop generation. Input types use the suffix `Input` in the same file as the DTO, for example `import type { RenameProjectInput } from '#liaison/Dto/RenameProject'`. Only form fields must avoid Inertia form property names.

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
- `pnpm run pack:local` inspects the PHP ZIP and npm tarball from committed package and fixture sources. `pnpm run release:check` adds the isolated consumer install. Commit changes to the packages and fixture first: the smoke test archives Git `HEAD`. Neither command publishes.
- To reproduce the Symfony 8 consumer check, run `pnpm run build:vue` and then `php scripts/package.php --test --symfony8 --browser` from the root. Omit `--symfony8` for Symfony 7.4. The [CI matrix](.github/workflows/verify.yml) runs both with Node 24.15 and 26. The [layout check](scripts/check-layout.php) installs twice and builds both client and SSR with a separate Catalog module.
- Use one HTTP method per exposed route. DTOs support public typed properties, nullable values, backed enums, Serializer `Ignore` and `SerializedName`, and PHPDoc `list<T>`. Custom serializer output may need a dedicated DTO. Generated files stay out of Git.
- The [browser journey](fixtures/app/tests/browser/journey.test.ts) covers login, redirects, validation, search, saves, hydration and renderer fallback. The production fixture build checks which route data each page loads and that translation catalogs stay lazy.
