# Symfony Liaison

A local Symfony bundle and Vue 3 package for Inertia v3. Symfony owns routes, authorization, input validation and DTOs. Vue pages live in `frontend/pages/`. The build writes the TypeScript contracts, UX Router data and translations to `frontend/generated/`.

Both local packages use the temporary vendor `kuleuven`. [Composer](https://getcomposer.org/doc/04-schema.md#name) uses `kuleuven/liaison-bundle` at the repository root. [npm](https://docs.npmjs.com/cli/v11/using-npm/scope/) prefixes scopes with `@`, giving [`@kuleuven/liaison-vue`](packages/vue). Both are unpublished.

## Run the example

Use PHP 8.5 with PDO SQLite and ZIP, Composer 2, Node 24.15+ LTS and pnpm 12. The included `devenv shell` provides the development tools. From the repository root run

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

### One import for Vue components

Add this [package import](https://nodejs.org/api/packages.html#subpath-imports) to the consuming app’s `package.json`. Use TypeScript’s `moduleResolution: "Bundler"` as in the [fixture](fixtures/app/tsconfig.json).

```json
{
  "imports": {
    "#liaison": "./frontend/generated/liaison.ts"
  }
}
```

Every page, layout and component uses `#liaison`. It combines the npm package’s `Head`, `Link`, `Deferred`, `router` and `usePage` with the app’s types, forms, requests and typed `useLiaison()`. Keep Vue primitives like `ref` and `watch` in `vue`. Hover over a generated helper or a `path()` call to see its HTTP method, route and PHP controller.

```vue
<script setup lang="ts">
import { Head, Link, useLiaison, useProjectRenameForm, type ProjectsShowProps } from "#liaison"

const { project } = defineProps<ProjectsShowProps>()
const { path, trans } = useLiaison()
const { form, submit } = useProjectRenameForm({ name: project.name })
</script>

<template>
  <Head :title="project.name" />
  <Link :href="path('project_index')">{{ trans('ui.projects') }}</Link>
  <form @submit.prevent="submit({ id: project.id })">
    <label for="name">{{ trans('ui.project.name') }}</label>
    <input id="name" v-model="form.name" @input="form.clearErrors('name')" />
    <p v-if="form.errors.name" role="alert">{{ form.errors.name }}</p>
    <button :disabled="form.processing">{{ trans('ui.save') }}</button>
  </form>
</template>
```

In `frontend/liaison.ts`, export `defineLiaison({ layout: AppLayout })` or `defineLiaison()` for pages without a default layout. The [browser entry](fixtures/app/frontend/app.ts) calls `mount(liaison)`. The optional [server entry](fixtures/app/frontend/ssr.ts) calls `serve(liaison)` from `@kuleuven/liaison-vue/server`. Both use the same lazy page imports and create a fresh UX router and translator for each app.

When migrating, regenerate once, replace direct Inertia and relative generated imports in components with `#liaison`, and retire the old hand-written `frontend/context.ts`. Keep Inertia installed as a peer dependency.

### Render a page

```php
#[Route('/about', name: 'about', methods: ['GET'])]
public function about(Liaison $liaison): Response
{
    return $liaison->render('About');
}
```

This resolves [frontend/pages/About.vue](fixtures/app/frontend/pages/About.vue). Use normal anchors for full document visits such as Twig pages, downloads and locale changes.

For data, pass an associative array of public props. The [project controller](fixtures/app/src/Controller/Projects/ProjectsController.php) shows typed DTOs and deferred activity. A literal `render('Projects/Show', ['project' => $projects->visibleProject($id)])` generates `ProjectsShowProps`. Import that type in `defineProps<ProjectsShowProps>()`. Use `$liaison->defer(fn(): ActivityList => …)` and Inertia’s `Deferred` for expensive optional props.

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
- The generator uses PHP-Parser and reflection. Use a named controller, one explicit method per route and `expose: true`. The first version supports literal render names, named prop arrays, typed service calls, simple public DTOs, backed enums and PHPDoc `list<T>`. Dynamic component names, arbitrary local expressions and custom normalization shapes need explicit typed values. Generated files stay out of Git.
- The protocol implementation covers the flows above. This is a local development version. The full browser journey and Symfony version matrix remain pending.
