# Symfony Liaison implementation plan

**13 December 2026 · Proposed first paired release 0.1.0 · PHP 8.5+ · Symfony 7.4 and 8.x · Inertia v3 · Vue 3 SFCs**

**Local implementation.** The checkout contains both packages and a mixed application in `fixtures/app`. The [README](README.md) covers setup, the optional renderer and Docker networking. Checked items have code in the local repository. The full browser journey and PHP version matrix remain pending. Distribution is out of scope for the local version.

**First milestone.** Open a project list, follow a link to a lazy-loaded detail page without resetting the shared layout, submit an invalid name and correct it. The saved name should survive a refresh. Existing Twig and JSON routes must continue to behave as before. Reach this milestone before investing in code generation or a production SSR service.

[RESEARCH.md](RESEARCH.md) contains the evidence, alternatives and numbered acceptance cases. This plan chooses a path through them. The local implementation uses a scoped HttpFoundation adapter. The external adapter comparison remains open. Where the research explores several APIs, use section 2 as the contract for the fixture.

## 1. Scope and ownership

| Owner | Responsibility in the first release |
| --- | --- |
| Root Composer package, provisionally `kuleuven/liaison-bundle` | Symfony bundle, scoped controller integration, Inertia protocol binding, Twig shell, typed contract generation and optional SSR dispatch. Packagist reads the root Git tag. |
| npm package, provisionally `@kuleuven/liaison-vue` | Small ESM TypeScript runtime and declarations. Provide the per-app Vue context and bind typed endpoints to Inertia’s form and HTTP helpers. Pack and publish using pnpm. |
| Consuming app | Routes, DTOs, security and validation policy, translations, Vue pages and layouts, Vite entries, generated TypeScript and deployment configuration. |
| Existing libraries | Symfony resolves requests and serializes data. UX Router builds URLs. UX Translator builds catalogs. Reprise supplies Vite assets. Inertia owns navigation, history, form state, HTTP request state, layout persistence and hydration. |

**Keep it small.** Test the behavior Liaison owns once, at the lowest level that gives confidence. Trust the installed tools to do their jobs. Add extra checks only for a concrete integration risk or a regression.

**Decisions for 0.1.0**

- Generate typed helpers from named Symfony routes and mapped DTOs. For page props, read the explicit render call at build time. Keep OpenAPI, Nelmio and Hey API out of the default dependency graph. Reconsider them if another client needs a portable API specification or a real existing schema becomes authoritative.
- Use one v3 server implementation. Keep the official Vue client unchanged. Add a binding only where it connects a Symfony contract to a client API.
- Choose client-side rendering (CSR) by default, a single app-wide switch for server-side rendering (SSR) of initial documents and full document navigation for locale changes, downloads, external hosts and Twig-only screens. Production CSR requires no Node server.
- Liaison automatically applies Symfony’s stateless CSRF protection to writes in the opted-in browser routes. Redirect validation and flash can still use a session. Never turn on a global firewall, method override, route exposure rule or CSRF policy as an installation side effect.
- Limit product surface to page navigation, redirecting actions and JSON data. No client router, generic RPC dispatcher, automatic entity export, FormType compiler, independent cache, additional rendering modes or selectable generators. Use ordinary Symfony or Inertia APIs for behavior they already provide.

## 2. Target developer experience

### Set up one group of routes

Use an existing [Symfony route import](https://symfony.com/doc/7.4/reference/configuration/routing.html) for the controllers that serve the Vue app. In the fixture, every route in this directory is intended for the browser. Import it only once.

```yaml
# config/routes.yaml
projects:
    resource: ../src/Controller/Projects/
    type: attribute
    defaults: { _liaison: true }
    options: { expose: true }
```

`_liaison` scopes the bundle’s request handling, including CSRF on writes. `expose` makes these URLs available to UX Router. Group options override individual options, so use this shortcut only for a dedicated group. The generator currently requires the explicit `expose` option. UX Router name patterns alone do not generate Liaison bindings. Keep the Twig login and unrelated API outside the group.

| What the user wants | Symfony controller | Vue component |
| --- | --- | --- |
| Open a page or share a filtered URL | GET and `$liaison->render(...)` | Inertia `Link` with a Symfony `path(...)` |
| Save and navigate | Mapped input and `redirectToRoute(...)` | Generated form binding with Inertia `useForm` |
| Update part of the screen without navigating | JSON route with a declared result DTO | Generated request binding with Inertia `useHttp` |

### Render a page

Inject `Liaison` as a normal Symfony service. Its one page API is `render(string $component, array $props = [], ?bool $ssr = null): Response`. A page without data needs only `return $liaison->render('About');`. The string maps directly to `frontend/pages/About.vue`.

These methods live on a Symfony controller extending `AbstractController`. The fixture has a list route named `project_index`. The service returns a `ProjectView` with public `id` and `name` fields for the detail page and a `SearchResults` with a list of those views in `items` for search.

```php
#[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
public function show(string $id, Projects $projects, Liaison $liaison): Response
{
    return $liaison->render('Projects/Show', [
        'project' => $projects->visibleProject($id),
    ]);
}

#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(
    string $id,
    #[MapRequestPayload] RenameProject $input,
    Projects $projects,
): RedirectResponse {
    $projects->renameIfAllowed($id, $input->name);
    return $this->redirectToRoute('project_show', ['id' => $id]);
}

#[Route('/data/projects', name: 'project_search', methods: ['GET'], format: 'json')]
public function search(
    Projects $projects,
    #[MapQueryString(validationFailedStatusCode: 422)] SearchProjects $query = new SearchProjects(),
): SearchResults {
    return $projects->searchVisible($query);
}
```

The page follows [Symfony controller rendering](https://symfony.com/doc/7.4/controller.html), [Inertia responses](https://laravel.com/inertia/docs/responses) and the [Symfony adapter](https://github.com/nytodev/inertia-bundle/blob/3.x/docs/rendering.md). It returns a real HttpFoundation response. The controller chooses the component and public props. It normally inherits the app’s SSR default.

A write declaring `RedirectResponse` is a form action. That signature lets Liaison handle validation failures before the method runs. Symfony maps and validates `RenameProject`. Application code decides who can rename a project and where to go next.

For search, `format: 'json'` and the declared `SearchResults` type give Liaison enough information to serialize and type the result. The query explicitly asks for 422 because [Symfony defaults to 404 for invalid query DTOs](https://symfony.com/doc/7.4/controller.html#mapping-the-whole-query-string). Ordinary `JsonResponse` controllers keep their existing behavior.

### One import for pages and components

Use `"#liaison": "./frontend/generated/liaison.ts"` in the app’s `package.json` imports. This follows the explicit [Nuxt import convention](https://nuxt.com/docs/4.x/guide/concepts/auto-imports#explicit-imports) with [standard package imports](https://nodejs.org/api/packages.html#subpath-imports) understood by [TypeScript](https://www.typescriptlang.org/docs/handbook/modules/reference.html#packagejson-imports). The package supplies the shared Vue components and functions. Generation adds each app’s named exports. This keeps IDE completion and ordinary module resolution without a custom resolver, globals or duplicate type declarations.

Set the default layout once with `defineLiaison({ layout: AppLayout })`. The client imports `mount` from the npm package and the renderer imports `serve` from its server subpath. The generated context uses [Vite’s glob base](https://vite.dev/guide/features.html#base-path) to resolve pages relative to `frontend/`. Create fresh UX functions for each app to prevent [cross-request state pollution](https://vuejs.org/guide/scaling-up/ssr.html#cross-request-state-pollution).

### Edit a project in Vue

For the example above, the generator emits `export type ProjectsShowProps = { project: ProjectView }` alongside the generated `ProjectView`. Vue uses an ordinary [imported props type](https://vuejs.org/api/sfc-script-setup.html#type-only-props-emit-declarations). Omitting the entire PHP props argument requires no page-specific `defineProps`. A key provided on every render stays required.

```vue
<script setup lang="ts">
import { Head, Link, useLiaison, useProjectRenameForm, type ProjectsShowProps } from '#liaison'

const props = defineProps<ProjectsShowProps>()
const { path, trans } = useLiaison()
const { form, submit } = useProjectRenameForm({ name: props.project.name })
</script>

<template>
  <Head :title="project.name" />
  <h1 aria-live="polite">{{ project.name }}</h1>
  <Link :href="path('project_index')">{{ trans('ui.projects') }}</Link>
  <form :aria-busy="form.processing" @submit.prevent="submit({ id: project.id })">
    <p v-if="form.errors._form" role="alert">{{ form.errors._form }}</p>
    <label for="name">{{ trans('ui.project.name') }}</label>
    <input
      id="name"
      v-model="form.name"
      :readonly="form.processing"
      :aria-invalid="!!form.errors.name"
      aria-describedby="name-error"
      @input="form.clearErrors('name')"
    />
    <p id="name-error" role="alert">{{ form.errors.name }}</p>
    <button :disabled="form.processing">
      {{ form.processing ? trans('ui.saving') : trans('ui.save') }}
    </button>
  </form>
</template>
```

`form` is the real [Inertia form](https://laravel.com/inertia/docs/forms). Initialize the editable fields once. Pass the current route parameters when submitting. The generated `submit` handles the URL, method and CSRF. The redirect refreshes `project.name`, so the heading confirms the save. For extra feedback, use a native `onSuccess` callback or show a short “Saved” message while `form.recentlySuccessful && !form.isDirty`. No timer is needed.

Each form owns its draft, pending state and errors. Two forms can both have a `name` input without configuring [error bags](https://laravel.com/inertia/docs/validation#error-bags). Clear just the edited field. Use `form.reset()` for an explicit discard and `form.cancel()` to stop waiting for a visit. Cancelling a request cannot undo a write the server already received.

The [default layout](https://laravel.com/inertia/docs/layouts#default-layouts) handles connection failures and unexpected non-Inertia responses via [Inertia events](https://laravel.com/inertia/docs/events). Keep the draft and tell the user when a save could not be confirmed. A form can supply its own [visit callbacks](https://laravel.com/inertia/docs/manual-visits) for local recovery.

### Search without navigating

Use a page link when the filter belongs in the URL. For an independent search, call `execute()` when the user submits the query. “Try again” calls the same function with the current input. Use `clearResult()` on edits to clear the previous result, field errors and failure without clearing the input. Cancellation stays explicit.

```vue
<script setup lang="ts">
import { useLiaison, useProjectSearch } from '#liaison'

const { trans } = useLiaison()
const { http, data, failure, execute } = useProjectSearch({ q: '' })
</script>

<template>
  <form role="search" :aria-busy="http.processing" @submit.prevent="execute()">
    <label for="q">{{ trans('ui.projects') }}</label>
    <input
      id="q"
      v-model="http.q"
      type="search"
      :aria-invalid="!!http.errors.q"
      aria-describedby="query-error"
    />
    <p id="query-error" role="alert">{{ http.errors.q }}</p>
    <p v-if="http.errors._form" role="alert">{{ http.errors._form }}</p>
    <button :disabled="http.processing">
      {{ failure ? trans('ui.try_again') : trans('ui.search') }}
    </button>
  </form>

  <p v-if="http.processing" role="status">{{ trans('ui.searching') }}</p>
  <p v-else-if="failure" role="alert">{{ trans('ui.search_failed') }}</p>
  <p v-else-if="data?.items.length === 0" role="status">{{ trans('ui.no_matches') }}</p>
  <ul v-else-if="data">
    <li v-for="project in data.items" :key="project.id">{{ project.name }}</li>
  </ul>
</template>
```

`http` is Inertia’s [`useHttp`](https://laravel.com/inertia/docs/http-requests) instance. It already tracks the input, processing, field errors and cancellation. The binding adds two Vue refs that templates unwrap automatically.

| Value | Meaning |
| --- | --- |
| `data` | The successful response, typed as `SearchResults` here. Starts as `undefined`. Only a successful empty list means “no matches”. |
| `failure` | A request failure with `status` set to the HTTP code or `null` for a connection failure. Otherwise `undefined`. Validation belongs to `http.errors`. |

JSON writes also use `execute()`. Bind the checkbox to `http.compact` and call `save()` when the user confirms the change.

```ts
import { useUpdatePreferences, type Preferences } from '#liaison'

const props = defineProps<Preferences>()
const { http, failure, execute } = useUpdatePreferences({ compact: props.compact })

async function save() {
  const saved = await execute()
  if (saved) http.compact = saved.compact
}
```

Disable the checkbox while `http.processing` is true. Keep the draft editable after a failed save. Show `http.errors.compact` beside the checkbox and a separate message for `failure`. A lost connection can leave the outcome unknown. Never retry a write automatically.

## 3. Execution order

| Steps | Deliverable | Depends on | Review checkpoint |
| --- | --- | --- | --- |
| 01–02 | Package boundaries, checks and unchanged Symfony fixture | Empty project plus research | The fixture boots from a clean checkout. |
| 03–05 | Protocol decision, two working pages, rename protected by stateless CSRF | 01–02 | First milestone demonstrated in a browser. |
| 06–07 | Generated Vue types, routes, translations, forms and JSON | 04–05 | The app uses inferred props, forms and requests. |
| 08–09 | Partial and deferred props, app-wide SSR with page overrides and lazy loading | 04, 06 | Correct cold load, navigation, fallback and worker isolation. |
| 10–11 | Independent consumer, docs, paired release | All implementation checks | Both exact artifacts work without workspace links. |

Complete the first browser journey before starting the generator. Once step 06 provides the app context, the JSON and SSR work can proceed independently.

### Step 01 — Set up the packages and tools

- [x] Create root `composer.json` with `type: symfony-bundle`, PSR-4 autoloading, PHP `^8.5`, Symfony `^7.4 || ^8.0` and no version field. Add `src/LiaisonBundle.php` extending `AbstractBundle`. Declare dependencies as their integrations land.
- [x] Create a private ESM workspace root with `packages/vue` and `fixtures/app` in `pnpm-workspace.yaml`. Publish plain ESM helpers and TypeScript declarations from `packages/vue/dist`. Keep Vue and Inertia as peers. Application pages and layouts stay in Vue SFCs.
- [ ] Pin PHP, Composer, Mago, Node LTS and pnpm in devenv. Start with PHP 8.5, Node 24 and pnpm 12.5.1. Match the root `packageManager` field. Commit the environment and dependency locks.
- [x] Configure the [quality commands](#4-quality-and-development-commands). Add tests alongside the first behavior each package implements.

**Done when** a developer can enter the environment, install dependencies, load the bundle class through Composer and build the Vue package.

### Step 02 — Build one mixed Symfony fixture

- [x] Use a small Symfony 7.4 app in `fixtures/app`. Reference the root bundle through Composer's local path repository and the Vue package through `workspace:*`.
- [x] Start with a Twig login, a Twig page with ordinary flash and an unrelated JSON validation endpoint. Keep a PHPUnit case for the Twig response and the native API error. These two examples catch accidental global listeners.
- [x] Add two projects with string IDs and a small SQLite store so changes survive redirects. Configure Reprise, Vite and the official Vue plugin for one entry. Use `devenv up` for Symfony and Vite.

**Done when** Twig login and the existing API work with the bundle enabled. This app becomes the example and the integration suite.

### Step 03 — Choose the Inertia v3 server implementation

- [x] Implement the required [v3 protocol](https://laravel.com/inertia/docs/the-protocol) behavior using HttpFoundation. Scope the events to the opted-in controller group. Keep one encoder and one owner for redirects.
- [ ] Exercise the fixture against the installed Vue v3 client. The alternative [nytodev/inertia-bundle](https://packagist.org/packages/nytodev/inertia-bundle) could not be installed for comparison. Its documented validation fallback can send the browser to the current POST-only URL. Keep the fixture’s GET return check if revisiting the adapter.

**Done when** one supported path produces a page and leaves normal Symfony responses alone. The PHP controller API stays independent of that choice.

### Step 04 — Navigate between two Vue pages

- [x] Implement `Liaison::render()` as a small service using HttpFoundation. Pass the explicit component and props through its page pipeline. Keep SSR selection local to the render. Symfony returns the response directly. Reserve `kernel.view` for JSON DTO results in step 07.
- [x] Build a single page object with component, normalized props, URL and asset version. Preserve an empty errors object. Render the v3 JSON script, app root and Reprise tags for documents. Return page JSON and `X-Inertia: true` for visits. Merge `X-Inertia` into Vary and keep personalized responses private.
- [x] Generate lazy page imports in the shared context. Resolve the component name directly to its file. Set the layout in `frontend/liaison.ts` and use `Link` and `Head`. Let [Reprise](https://symfony.com/bundles/reprise) own entry tags and hot reload. Start with server URLs and explicit types until step 06.
- [x] Handle stale assets on GET with the v3 location response. Never replay a mutation. Let Symfony's firewall handle expired sessions and document how to send a visit to a Twig-only login using a full document navigation.

**Done when** a browser opens a deep link, navigates without a reload, keeps sidebar state and restores the expected URL on Back. A stale asset version recovers through a document load.

### Step 05 — Submit a protected rename

- [x] Use the rename method in section 2 with Symfony validation and authorization. Start with Inertia’s `useForm` and the server URL. Step 06 generates the binding. Keep the ordinary Symfony redirect for POST. The adapter handles [303 redirects](https://laravel.com/inertia/docs/redirects) after PUT, PATCH and DELETE when the next request must be a GET.
- [x] In [`kernel.controller`](https://symfony.com/doc/7.4/components/http_kernel.html), before argument mapping, validate unsafe requests in the opted-in group through Symfony’s `CsrfTokenManagerInterface`, even without an Inertia header. Return 403 if validation fails. Reuse the host’s stateless `submit` ID where configured, otherwise configure a stateless ID once at installation.
- [x] Render the Symfony token once in the Twig shell. Use one internal function for same-origin write headers in both bindings. Preserve the host’s [double-submit policy](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens), including after Twig login. Let Symfony evaluate [Sec-Fetch-Site](https://github.com/symfony/symfony/pull/62077) and fallback evidence. Keep tokens out of props and DTOs.
- [x] In one scoped `kernel.exception` listener, handle validation failures from mapped inputs, including a wrapped `ValidationFailedException`. On an Inertia action with a session and a safe same-origin GET destination, save messages for the return page in the session and issue a [303 redirect](https://laravel.com/inertia/docs/validation). Consume `props.errors` once. Without that return path, preserve Symfony’s original failure. Leave unrelated flash and other exceptions alone.

**One field mapping for both transports.** Keep the first translated violation per public input path. Honor serialized names. The redirected page carries strings and the JSON 422 response carries message arrays. Both display one message per field by default.

| Symfony violation | Vue access on the submitting instance |
| --- | --- |
| `name` | `form.errors.name` |
| `members[0].email` | `form.errors['members.0.email']` |
| Class constraint with no property path | `form.errors._form` or `http.errors._form` above the inputs |
| Invalid search term | `http.errors.q` |

Prefer [`atPath()`](https://symfony.com/doc/7.4/validation/custom_constraint.html) when a class constraint belongs to a field. Reserve `_form` for a genuinely unassigned message. Type it as an optional error key only. Keep it out of the input DTO. A 403, server failure or lost connection must never appear as an invalid field.

**Done when** an invalid rename preserves the draft and points to the input. Editing it clears only that error. Correcting it updates the heading and survives refresh. Rejected CSRF and denied access leave the record unchanged. This completes the first milestone.

### Step 06 — Generate the Vue contracts

Create one Symfony Console command, `liaison:generate`. Keep it independent of the dev server and never execute a controller to discover its contract.

**Page typing.** [PHP reflection](https://www.php.net/manual/en/reflectionfunctionabstract.getreturntype.php) sees `Response`. The generator uses [PHP-Parser](https://github.com/nikic/PHP-Parser) to read direct `render()` calls without running the controller. It resolves literal component names, associative props, typed parameters, DTO constructors and service method returns. Give opaque expressions a declared return type at their source. When multiple calls render one component, merge compatible shapes and mark a key optional if a branch omits it.

1. **Read Symfony metadata.** Inspect the final route collection for the selected group. Reuse the same action and JSON classification as the request listeners. Read variables, defaults, mapped inputs and return types. Generate URL-dependent bindings only for exposed routes.
2. **Describe the wire types.** Traverse only reachable DTOs with reflection, PHPDoc for typed lists and Serializer attributes. Start with readonly objects, primitives, lists, nullable values and backed enums. Keep identifiers and decimal amounts as strings in the fixture. A key that can be omitted differs from a required key that accepts `null`.
3. **Reuse UX.** Create the router and translator in the generated context, once per Vue app. Keep [UX Router](https://symfony.com/bundles/ux-router) in charge of route parameters, locale and base path. Narrow `path` at the type level to page GETs and their mapped `_query` filters. Endpoint bindings use the same router internally. Use [UX Translator 3.9+](https://symfony.com/bundles/ux-translator) for message keys, placeholders and locale loading. The fixture selects `domains: [messages]` and `keys_patterns: ['ui.*']`. Preserve existing app catalogs.
4. **Bind the form.** Generate `useProjectRenameForm` from `project_rename` and `RenameProject`. Call `useForm<RenameProjectInput>(initial)`. Its companion `submit(params, options?)` builds the URL with `path` and calls `form.submit({ method, url }, options)` with the write headers. Pass through native visit options, including `preserveScroll` and `onSuccess`. Preserve [typed dotted error keys](https://laravel.com/inertia/docs/typescript) and the original form instance.
5. **Write the files.** Emit sorted exports in `frontend/generated/`. Replace changed files with Symfony Filesystem and ignore this directory in Git. For an unsupported shape or export collision, identify the source location and suggest a fix. Avoid implicit `any`.

| Application file | Contents |
| --- | --- |
| `contracts.ts` | Page props and reusable DTO types, including `ProjectsShowProps` and `RenameProjectInput`. Input types use an `Input` suffix. Output types keep the PHP class name. |
| `liaison.ts` | The public `#liaison` exports and typed `useLiaison()` function. |
| `context.ts` | Shared page imports, default layout configuration and request-scoped UX setup. |
| `api.ts` | Named form and JSON bindings. Show the method, path, route and controller in editor hover information. |

**Done when** the temporary types and URLs are gone. Compile the fixture with strict `vue-tsc` and Vite. Verify a PHP rename points to the affected Vue usage, the form accepts its mapped input, and a localized URL and parameterized translation come from Symfony sources.

### Step 07 — Add one typed JSON read and write

- [x] Use the search route and a PATCH route named `update_preferences` with `MapRequestPayload` and a `Preferences` result DTO. For opted-in JSON routes that return their declared DTO, use [`kernel.view`](https://symfony.com/doc/7.4/components/http_kernel.html#the-kernel-view-event) and Symfony Serializer. Let native responses pass through untouched.
- [ ] Reuse step 05’s field mapping for JSON validation. Return 422 with `{ "errors": { "q": ["Enter a longer search term."] } }`. Check that the Vue client exposes the string at `http.errors.q`. Keep the existing API’s error format unchanged.
- [x] Generate thin named functions around one shared binding for [`useHttp<Input, Result>`](https://laravel.com/inertia/docs/typescript). Resolve the URL with UX Router. Let `http.get` encode the query once. Call `http.patch` with the same write headers as the form. Accept native request options and compose callbacks once. Omit the params argument on routes without path variables.
- [x] Return `{ http, data, failure, execute }`. Each call reads the current inputs. Clear `data`, `failure` and previous validation errors when a new request starts. Populate `data` only on success. Use `onHttpException` and `onNetworkError` for `failure`. Leave 422 errors on the instance. Cancellation stays quiet. Keep a single source for loading, field errors and upload progress.
- [ ] Use `Promise<Result | undefined>` as the return type of `execute()`. Resolve with the DTO on success and `undefined` for handled validation, request failure or cancellation. Verify the installed client’s callback and rejection behavior. Handle expected rejections once inside the binding so a template can call `execute()` directly. Let programming errors surface.
- [ ] For live suggestions, cancel the pending read with `http.cancel()`, let it settle, then run only the newest pending term. Keep this in the search example. Exercise replacement with [Inertia v3.10 or later](https://github.com/inertiajs/inertia/releases/tag/v3.10.0), which includes the [cancellation fix](https://github.com/inertiajs/inertia/pull/3346). Keep writes explicit.

**Done when** the first search starts idle, a slow search shows progress and retrying a failed search uses the current term. Only a successful empty response shows “no matches”. Replacing a search cannot overwrite newer results or errors. A failed preference change preserves the last saved value.

### Step 08 — Keep the initial page small

- [x] Defer only the detail page’s activity list with the adapter’s own deferred prop. Infer the value from the callback return type and mark `activity` optional. Use Inertia’s [`<Deferred data="activity">`](https://laravel.com/inertia/docs/deferred-props) with a fallback slot. The title and rename form should be usable immediately.
- [x] Select requested props before invoking callbacks or normalizing the DTO. Apply partial filters only on a matching component. Preserve errors. Count calls to the expensive provider in the fixture.
- [ ] Inspect a production load of the list and detail pages in the browser. Confirm page-specific code, CSS and locale files load where needed. Record the initial bytes and time to the first successful interaction as a baseline. Add preload logic only if a measured waterfall warrants it.

**Done when** an excluded provider runs zero times, a requested group loads once and the list has no dependency on detail-only assets or a second full locale.

### Step 09 — Configure SSR once

- [x] Default to `liaison.ssr: false`. Enable it once for all pages. Let `render()` inherit the setting unless `ssr: false` or `ssr: true` is explicit. Only the main document GET can dispatch to Node. The example uses an override on About.
- [x] Keep `frontend/ssr.ts` and `frontend/app.ts` in the same Vue tree. An existing Docker deployment can set `LIAISON_SSR_URL` for Symfony and `LIAISON_SSR_HOST` and `LIAISON_SSR_PORT` for Node. Keep the renderer private. For a browser-only widget, mount it with Vue’s `onMounted`.

- [x] Build a separate Vite SSR entry outside the public directory. Use [Inertia's Vue server API](https://laravel.com/inertia/docs/server-side-rendering), `createSSRApp` and `renderToString`.
- [x] Share the default layout, page resolver and UX setup across entries. Start the page import and locale load together. Finish asynchronous setup before the browser’s `withApp` hook. Let Inertia select hydration from the markup. Use its [explicit server setup](https://github.com/inertiajs/inertia/blob/3.x/packages/vue3/src/createInertiaApp.ts) to create a fresh Vue app, router and translator for each request.
- [ ] Send the authorized page object to the internal renderer with a bounded timeout. Log failures and return the normal client-rendered shell. Exercise two users with different locales in overlapping renders to catch state leaks.
- [ ] Compare first useful content and interaction time on the same page with and without SSR. Keep PHP, client assets and the renderer on the same deployment version.

**Done when** the direct detail document contains useful HTML, hydrates without a second data fetch and remains usable with Node offline. An Inertia visit to that page makes no SSR call.

### Step 10 — Install the packages outside the workspace

- [x] Write a short “first page” guide from the fixture. Install the packages, select routes, connect the Twig shell and Vite entry, then render `About.vue`. Follow with the protected rename. Keep JSON, deferred props and SSR in separate recipes. Document the tested v3 features and deployment order.
- [ ] Set the agreed names, license and repositories. Limit the PHP archive with `.gitattributes` and the npm package with `files`, ESM exports and type declarations.
- [ ] Build the PHP ZIP from tracked release files with `git archive`. Build the frontend and run `pnpm --dir packages/vue pack --pack-destination "$ARTIFACTS"` with an external artifact directory.
- [ ] In a clean consumer install the extracted ZIP via a Composer path repository with symlinking disabled and an explicit candidate version. Install the exact npm tarball via `file:`. Generate, typecheck, build and run the first milestone. Verify production CSR with no Node server or dev dependencies.

**Done when** the documented app works with the packed files and no source checkout. Run this exercise for release candidates. Keep normal development on local package links.

### Step 11 — Publish the pair

Publishing is future work. Keep the repository local until public distribution is authorized.

1. Prepare one release commit with the npm version, changelog and compatibility notes. Run step 10 before pushing a tag. Composer derives its version from Git.
2. Register the root repository with [Packagist](https://packagist.org/about) and configure its update hook once. Push one immutable `vX.Y.Z` tag for the approved commit.
3. Publish the exact tested tarball using [pnpm publish](https://pnpm.io/cli/publish). Use [npm trusted publishing](https://docs.npmjs.com/trusted-publishers/) when configured for the chosen repository. Use `next` for prereleases and `latest` for stable releases.
4. Verify the pair can be installed from the registries. If one registry fails, retry only the missing publication from the same commit and artifact. Use a new patch for changes to published code.

```sh
# Approved stable release only, using the tarball from step 10
pnpm publish "$TARBALL" --access public --tag latest
```

**Done when** a clean app can install both matching versions from Packagist and npm.

## 4. Quality and development commands

**In a consuming app**, `pnpm dev` runs generation once before Vite starts. Use one small Vite dev hook to rerun that script when route imports, controllers, DTOs, serializer configuration or translations change. Ignore generated output. Keep Vue edits on the normal HMR path. `pnpm build` runs the same generation before compiling. The PHP command stays callable without a dev server.

**In the package repository**, have the workspace scripts call the fixture’s own scripts. Run the same checks locally and in CI.

| Command | Responsibility |
| --- | --- |
| `devenv shell` | Load pinned [PHP](https://devenv.sh/languages/php/) and [JavaScript tooling](https://devenv.sh/languages/javascript/). Install dependencies with Composer in the root and fixture and `pnpm install --frozen-lockfile` at the root. |
| `devenv up` | Start the Symfony fixture and its `pnpm dev` script. |
| `pnpm run generate` | Install fixture dependencies when the Composer autoloader is absent. In the app run `php bin/console ux:router:warm-cache`, `php bin/console ux:translator:warm-cache` and `php bin/console liaison:generate` in order. |
| `pnpm run check:php` | `mago fmt --check`, `mago lint`, `mago analyze` and `vendor/bin/phpunit`. |
| `pnpm run check:vue` | `pnpm exec ultracite check`, strict `vue-tsc --noEmit` for the fixture and `pnpm exec vitest run`. |
| `pnpm run check` | Compose the PHP checks, TS package build, app generation and Vue checks. |
| `pnpm run build` | Build the frontend package, generate app contracts and compile production assets. Add `build:ssr` for the optional renderer. |
| `pnpm run test:browser` | Exercise navigation, login, form submission and hydration against the built app. |
| `pnpm run fix` | Local formatting and fixes with `mago fmt` and `pnpm exec ultracite fix`. |

**Tooling configuration.** At the workspace root use Ultracite’s [Oxlint and Oxfmt provider](https://www.ultracite.ai/providers/oxlint) with Vue, Vitest and the [anti-slop preset](https://www.ultracite.ai/docs/presets). Keep generated code in typechecking and out of formatting.

```ts
// oxlint.config.ts
import { defineConfig } from 'oxlint'
import antiSlop from 'ultracite/oxlint/anti-slop'
import core from 'ultracite/oxlint/core'
import vitest from 'ultracite/oxlint/vitest'
import vue from 'ultracite/oxlint/vue'

export default defineConfig({
  env: core.env,
  extends: [core, vue, vitest, antiSlop],
  ignorePatterns: [
    ...(core.ignorePatterns ?? []),
    '**/vendor/**', '**/var/**', '**/dist/**',
    '**/frontend/generated/**', '**/public/build/**',
  ],
})
```

```ts
// oxfmt.config.ts
import { defineConfig } from 'oxfmt'
import ultracite from 'ultracite/oxfmt'

export default defineConfig({
  ...ultracite,
  ignorePatterns: [
    ...(ultracite.ignorePatterns ?? []),
    '**/vendor/**', '**/var/**', '**/dist/**',
    '**/frontend/generated/**', '**/public/build/**',
  ],
})
```

## 5. Keep feedback fast

| Where | What belongs there |
| --- | --- |
| Every change | Run `pnpm run check`. Use [Mago](https://mago.carthage.software/latest/en/recipes/github-actions/) and [PHPUnit](https://phpunit.de/supported-versions.html) for the PHP bundle, including [Symfony HTTP tests](https://symfony.com/doc/7.4/testing.html). Use Vitest for Vue bindings. Use strict Vue templates and TS for application contracts. |
| Browser integration | Keep one primary journey through Twig login, list, detail, failed and successful rename, then Back. Add focused coverage for SSR hydration and fallback when step 09 lands. Let Vitest launch a standalone Playwright browser to follow real document redirects and history. |
| Release candidates | Run the fixture on PHP 8.5 with Symfony 7.4 and supported 8.x. Inspect the real production load and run the independent install in step 10. |
| Later regressions | Add the smallest test reproducing the user-visible bug. Avoid repeating the same assertion across PHP, TypeScript and browser suites. |

The [research scenarios](RESEARCH.md#14-verification) are a reference for diagnosing edge cases. Keep CI focused on the workflows above.

Use small, emoji-prefixed commits such as `🔬 test(host): preserve existing Twig responses`, `✨ feat(vue): resolve lazy pages` and `🐛 fix(forms): preserve field errors across redirects`.

**Next verification.** Install dependencies, run `pnpm run setup` and `pnpm run release:check`, and record the real browser performance baseline. No publishing is needed.
