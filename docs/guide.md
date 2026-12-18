# Liaison developer guide

Complete [Getting started](getting-started.md) first. This guide covers follow-up features, customization and deployment. Run PHP commands from the Symfony root and frontend commands from `frontend/` unless noted.

[Routes](#routing-and-imports) · [Page data](#page-data) · [Forms and JSON](#forms-and-json-requests) · [Configuration](#custom-folders-and-namespaces) · [Builds](#existing-workflows) · [Translations](#translations) · [SSR](#server-rendering)

For optional settings, create `config/packages/liaison.yaml` and group them under `liaison`.

## Routing and imports

Set these flags per route or on a [dedicated route import](../fixtures/app/config/routes.yaml). Keep permission checks in Symfony.

- `defaults: { _liaison: true }` enables Liaison, including CSRF checks on writes.
- `options: { expose: true }` also generates a TypeScript import for that route.

Use a normal link between Twig and Vue so the browser loads the new layout.

```twig
<a href="{{ path('liaison_demo') }}">About</a>
```

> If your existing app uses Symfony UX Turbo, add `data-turbo="false"` to links to Vue pages so Turbo does not intercept them. Liaison does not include or require Turbo.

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

With the default `App\` namespace, replace `App\` with `#liaison/` and change backslashes to slashes for imports. For another application namespace, [update the TypeScript alias](#custom-folders-and-namespaces). Invokable controllers use a default export. Other methods use named exports. Alias reserved names in imports, for example `delete as remove`. If several routes share a method, select one with `show[routeName]`.

Pass route variables before options, as in `path(show, { id: '42' }, { query: { page: 2 } })`. For static routes, pass options directly. Use `url()` for an absolute URL or `action()` for the HTTP method and URL.

### Use YAML routes

For the [first-page controller](getting-started.md#2-create-the-symfony-route), remove the method’s `#[Route]` attribute, replace the `Route` import with `Symfony\Component\HttpKernel\Attribute\AsController`, and add `#[AsController]` above the class. In `config/routes.yaml`, place this route before any catch-all.

```yaml
liaison_demo:
  path: /liaison-demo
  controller: App\Controller\LiaisonDemoController
  methods: [GET]
  defaults: { _liaison: true }
  options: { expose: true }
```

For a service ID, keep your `controller` and set `liaison_controller` in `options` to the actual class and method, e.g. `App\Controller\CatalogController::show`. For a closure, omit `expose` and pass the URL from PHP.

### Check a route

- **Missing route** — Run `php bin/console debug:router`. Check the controller directory, route loader, prefixes and locale.
- **Wrong controller** — Run `php bin/console router:match /liaison-demo` with the actual path. Check route order and catch-alls.
- **Missing import** — Check both flags with `php bin/console debug:router liaison_demo`. Run `pnpm run generate` and compare the generated path with your [TypeScript aliases](../frontend/tsconfig.json).

## Page data

In the demo, `render('Projects/Show')` loads [frontend/pages/Projects/Show.vue](../fixtures/app/frontend/pages/Projects/Show.vue). Match the prop names in `defineProps` to the keys passed by the [controller](../fixtures/app/src/Controller/Projects/ProjectsController.php).

```php
return $liaison->render('Projects/Show', [
    'project' => $projects->visibleProject($id),
    'activity' => $liaison->defer(fn() => $projects->activity($id)),
]);
```

A closure skips work on partial reloads that omit the prop. `defer()` loads it after the first render. Mark deferred props optional in `defineProps` and wrap their content in Inertia’s `<Deferred>`.

- **Types** — Set `dto_dirs: [src/Dto/Frontend]` under `liaison` for [page DTOs](../fixtures/app/src/Dto/Frontend). Use typed public properties. Annotate arrays with `list<Item>` or `list<\App\Dto\Item>` if an import fails to resolve. Mapped request DTOs and JSON return types are discovered automatically.
- **Shared data** — Implement [SharedProps](../liaison/src/SharedProps.php) on an autoconfigured service. Share only browser-safe values. Reserve `errors` and `liaison`.
- **Flash** — Before redirecting, call `$this->addFlash('liaison', ['saved' => true])` in an `AbstractController`. Read `usePage().flash.saved` on the next full visit.
- **Layout** — Register a [persistent layout](../fixtures/app/frontend/layouts/AppLayout.vue) with [`defineLiaison({ layout: AppLayout })`](../fixtures/app/frontend/liaison.ts) in `frontend/liaison.ts`.
- **Polling** — [Refresh selected props](../fixtures/app/frontend/pages/Projects/Index.vue) with `usePoll<Props>(30_000, { only: ['projects'] })`.
- **Live updates** — Pair `$liaison->live($provider, $channel, $event)` with Inertia’s [`live.subscribe`](https://laravel.com/inertia/docs/live-props) in `frontend/liaison.ts`.

## Forms and JSON requests

Declare one HTTP method, at most one mapped input and a concrete return type per route. Import helpers from `#liaison`. The examples below use the demo’s [ProjectsController](../fixtures/app/src/Controller/Projects/ProjectsController.php).

| Task | Symfony action | Vue example |
| --- | --- | --- |
| Submit and redirect | Write with `#[MapRequestPayload]` returning `RedirectResponse` | [`useForm`](../fixtures/app/frontend/pages/Projects/Show.vue) |
| Search as you type | GET with `#[MapQueryString]` returning a DTO | [`useQuery`](../fixtures/app/frontend/components/ProjectSearch.vue) |
| Save without navigating | Write with `#[MapRequestPayload]` returning a DTO | [`useMutation`](../fixtures/app/frontend/pages/Projects/Index.vue) |

Set `format: 'json'` on query and mutation routes. For writes, use POST, PUT, PATCH or DELETE. This form uses the `project` prop from [Page data](#page-data).

```ts
import { useForm } from '#liaison'
import { rename } from '#liaison/Controller/Projects/ProjectsController'

const form = useForm(rename, { name: project.name })
const save = () => form.submit({ id: project.id })
```

Initialize every editable field. Bind `v-model="form.name"` and show `form.errors.name` or `form.errors._form`. Redirected validation errors require a session and a same-origin Liaison GET page.

Queries and mutations expose `isLoading`, `errors` and `failure` as refs. Use `failure.value?.status` for HTTP errors. A network failure has status `null`.

### CSRF and authentication

Liaison uses Symfony’s `SameOriginCsrfTokenManager` independently of Twig forms. Symfony checks `Sec-Fetch-Site: same-origin`. If that header is absent, it checks `Origin` or `Referer`.

`useForm` and `useMutation` send the `liaison-csrf` meta value as `X-CSRF-Token`. Do the same for custom writes. For a 403, check that header, the browser’s origin headers and your trusted proxy settings.

For **session-backed tokens**, enable Symfony sessions and CSRF protection. Set `liaison: { csrf_id: liaison_form }` in `config/packages/liaison.yaml` to use your app’s token manager. Keep `liaison_form` out of `stateless_token_ids`.

For expired sessions, see how the [demo login entry point](../fixtures/app/src/Security/LoginEntryPoint.php) handles page visits and JSON requests.

## Custom folders and namespaces

If `frontend/` is taken, copy it as `web/` or another unused directory outside the public web root. Set the project-relative path in `config/packages/liaison.yaml`.

```yaml
liaison:
  frontend_dir: web
```

Run frontend commands from `web/`. Pages and generated files follow automatically. Update any explicit paths in CI and translation settings.

For a nested folder such as `ui/web/`, set `frontend_dir: ui/web` and adjust the paths back to the Symfony root.

- In [package.json](../frontend/package.json), set `generate` to `php ../../bin/console liaison:generate`.
- In [vite.config.mts](../frontend/vite.config.mts), set `outputPath: "../../public/liaison"` and use `liaison({ projectDir: "../.." })`.

| Other change | Update |
| --- | --- |
| Move `liaison/` | Change the Composer mapping. Run `composer dump-autoload`. Keep `src/` and `templates/` together. |
| Replace `App\` with `Company\Portal\` | Map `#liaison/*` to `["./generated/Company/Portal/*.ts"]` in [tsconfig.json](../frontend/tsconfig.json). |
| Move generated files | Set `generated_dir` to a dedicated directory. Update TypeScript aliases, ignore rules and the translation dump path. Outside `frontend/`, also [share the TypeScript config](#pages-in-a-separate-module). |
| Move public assets | Change Vite’s `outputPath` and `publicPath`, the ignore rule and `liaison.entrypoints_file` to match the new `entrypoints.json`. |

### Pages in a separate module

To load `Catalog/Show` from `modules/Catalog/UI/Pages/Show.vue`, add these settings under `liaison`. The `*` entry keeps the original pages available.

```yaml
page_dirs:
  '*': frontend/pages
  Catalog: modules/Catalog/UI/Pages
dto_dirs: [modules/Catalog/UI/View]
```

1. Add `../modules/**/*.vue` to `include` in `frontend/tsconfig.json`. Let `modules/tsconfig.json` extend `../frontend/tsconfig.json`.
2. If only `frontend/` has dependencies, map `vue` to `["./node_modules/vue"]` and `@inertiajs/vue3` to `["./node_modules/@inertiajs/vue3"]` in `compilerOptions.paths` in the frontend config.
3. To watch PHP edits, use `liaison({ watch: ['src', 'modules', 'config', 'translations'] })` in Vite and restart it.

The same rules apply to generated files outside `frontend/`. For `modules/generated/`, include `../modules/generated/**/*.ts` and update the `#liaison` and `#liaison/*` paths to use that directory.

## Package managers

The [scripts](../frontend/package.json) work with pnpm, npm, Yarn and Bun. Keep Node.js installed. For example, with npm run `npm install` and `npm run build` in `frontend/`.

- **Independent frontend** — If a parent `pnpm-workspace.yaml` exists, run `pnpm install --ignore-workspace`. Use the same flag for `pnpm add` and CI installs. For Yarn, create an empty `frontend/yarn.lock` before the first install.
- **Shared workspace** — Include `frontend` in the workspace packages, install from the workspace root and commit its lockfile.

## Existing workflows

- **AssetMapper or Encore** — Keep the Twig build. Liaison uses its own [template](../liaison/templates/app.html.twig) and manifest. Deploy both sets of assets.
- **Existing TypeScript project** — If the root `tsconfig.json` includes all TypeScript files, exclude `frontend/` from that build. Run `pnpm run typecheck` inside `frontend/`.
- **Custom Twig layout** — Set `liaison.template`. Preserve the CSRF meta tag, asset tags, page data and app element from the default template.
- **Shared Vite build** — Adapt the demo’s [Vite config](../fixtures/app/vite.config.ts) and [aliases](../fixtures/app/tsconfig.json). Keep the `liaison` entry and omit `verifyGraph`.
- **PHP in Docker** — Adapt `generate` in `frontend/package.json`. Use `docker compose exec -T php php bin/console liaison:generate` if the `php` service runs from the project root and shares the frontend files.
- **Without Flex** — Register the bundle in your kernel and enable Twig, serializer and validator services.

### Check the build

| Symptom | First check |
| --- | --- |
| Unknown `liaison` command | Verify the Composer mapping and bundle registration. Run `composer dump-autoload` and `php bin/console cache:clear`. |
| Generation fails | Run `php bin/console liaison:generate` from the Symfony root. Check the PHP path used by `generate`. |
| Missing manifest or stopped Vite server | Run `pnpm run build`. Check that PHP can read `public/liaison/entrypoints.json`. |
| Blank page | Open the Symfony URL and check failed asset requests. Verify `publicPath` and the [Vite server settings](https://vite.dev/config/server-options). |

## Translations

Translations are optional and disabled by default. The demo enables them, but the starter does not include Symfony UX Translator.

To enable translations, install Symfony UX Translator 3, which requires PHP 8.4+. Run both commands from the Symfony root.

```sh
composer require symfony/translation 'symfony/ux-translator:^3.9'
pnpm --dir frontend add '@symfony/ux-translator@^3.9' 'intl-messageformat@^10.5.11'
```

1. Set `translations: true` under `liaison` in `config/packages/liaison.yaml`. Without Flex, [register the translator bundle](../fixtures/app/config/bundles.php).
2. In `config/packages/ux_translator.yaml`, use the [demo’s `ux_translator` settings](../fixtures/app/config/packages/liaison.yaml) to export only public `ui.*` messages to `%kernel.project_dir%/frontend/generated/translations`.
3. In `frontend/package.json`, set `generate` to `php ../bin/console ux:translator:warm-cache && php ../bin/console liaison:generate`.
4. Add `ui.greeting: "Hello, %name%!"` to `translations/messages.en.yaml`.

In Vue setup, import `useTranslator` from `#liaison` and call `const { trans } = useTranslator()`. Render `{{ trans('ui.greeting', { '%name%': 'Ada' }) }}` in the template. Run `pnpm run build` and check for **Hello, Ada!** on the English page.

Use an ordinary link to switch languages. When the locale changes during an Inertia visit, Liaison reloads the document to refresh translations and localized links.

## Server rendering

Server rendering is optional and disabled by default. Without it, Vue renders pages in the browser and no Node.js server is needed at runtime.

1. Run `composer require symfony/http-client` and set `ssr: true` under `liaison` in `config/packages/liaison.yaml`.
2. From `frontend/`, run `pnpm run build`, `pnpm run build:ssr` and `pnpm run ssr`.
3. Open `/liaison-demo` directly and look for `data-server-rendered` in the page source. Stop the renderer and reload to verify browser fallback.

To skip SSR for one page, return `$liaison->render('About', ssr: false)`.

## Deployment

After `composer install`, run these commands from the Symfony root with `APP_ENV=prod` and your [workspace settings](#package-managers).

```sh
pnpm --dir frontend install --frozen-lockfile
pnpm --dir frontend run build
pnpm --dir frontend run typecheck
```

**Separate build stages** — Run `php bin/console liaison:generate` in the PHP stage after any translation warmup. Pass `frontend/generated/` to the Node stage. Replace `pnpm --dir frontend run build` with `pnpm --dir frontend exec vite build` to skip PHP.

Deploy `public/liaison/` including the manifest. For SSR, also deploy `frontend/dist/`, package files and runtime dependencies. Run `node dist/ssr.js` from `frontend/`. Keep the renderer private. Its default address is `127.0.0.1:13714`.

## Maintenance

- **Update your copy** — [Compare revisions](https://github.com/basteau/symfony-liaison/compare) under `liaison/` and `frontend/`. Merge the changes you need and [rebuild](getting-started.md#3-generate-types-and-build-assets).
- **Test this repository** — Follow the [example setup](#run-the-example) and run `pnpm run check` from the repository root. For browser and fresh-app checks, install Chromium with `pnpm --dir fixtures/app exec playwright install chromium`, free ports 8137 and 13714, then run `pnpm run release:check`.

## Run the example

The repository includes a demo application with authentication, forms and JSON requests. It is separate from the starter you copy into your own app. Use the clone from [Getting started](getting-started.md#2-copy-the-starter-into-your-app), or clone the repository into an unused directory first.

Run these commands from the **Liaison repository root**, not your Symfony app. Use `devenv shell` or install these tools:

- PHP 8.5 with Intl, PDO SQLite and ZIP, plus Composer 2
- Node.js 24 (24.15 or later) or 26+, plus pnpm 12

```sh
pnpm install --frozen-lockfile
pnpm run setup
pnpm run build
pnpm run serve
```

Open [http://127.0.0.1:8000/login](http://127.0.0.1:8000/login). Sign in as `alice` to edit or `viewer` for read-only access. Both demo accounts use the password `demo`. For hot reload, run `pnpm run dev` from the repository root in another terminal. Stop any other server using port 8000 before starting the demo.
