# Symfony Liaison implementation plan

**13 December 2026 · Proposed first paired release 0.1.0 · PHP 8.5+ · Symfony 7.4 and 8.x · Inertia v3 · Vue 3 SFCs**

Build one working Symfony application in small increments. Use it to prove the PHP bundle and Vue package work together, then install both packaged artifacts into a second, clean application. Each step ends with an observable result. All work below is planned.

**First milestone.** Open a project list, follow a link to a lazy-loaded detail page without resetting the shared layout, submit an invalid name and correct it. The saved name should survive a refresh. Existing Twig and JSON routes must continue to behave as before. Reach this milestone before investing in code generation or a production SSR service.

[RESEARCH.md](RESEARCH.md) contains the evidence, alternatives and numbered acceptance cases. This plan chooses a path through them. The first adapter experiment determines whether to reuse the existing Symfony integration. Section 2 supersedes the earlier controller examples in the research.

## 1. Scope and ownership

| Owner | Responsibility in the first release |
| --- | --- |
| Root Composer package, provisionally `<vendor>/liaison-bundle` | Symfony bundle, scoped controller integration, Inertia protocol binding, Twig shell, typed contract generation and optional SSR dispatch. Packagist reads the root Git tag. |
| npm package, provisionally `@<scope>/liaison-vue` | Small ESM TypeScript runtime and declarations. Vue helpers for page resolution, per-app context, endpoint-bound forms and typed JSON requests. A separate server entry only if needed. Pack and publish using pnpm. |
| Consuming app | Routes, DTOs, security and validation policy, translations, Vue pages and layouts, Vite entries, generated TypeScript and deployment configuration. |
| Existing libraries | Symfony resolves requests and serializes data. UX Router builds URLs. UX Translator builds catalogs. Reprise supplies Vite assets. Inertia owns navigation, history, form state, layout persistence and hydration behavior. |

**Keep it small.** Test the behavior Liaison owns once, at the lowest level that gives confidence. Trust the installed tools to do their jobs. Add extra checks only for a concrete integration risk or a regression.

**Decisions for 0.1.0**

- Generate typed helpers from named Symfony routes and mapped DTOs. For page props, read the explicit render call at build time. Keep OpenAPI, Nelmio and Hey API out of the default dependency graph. Reconsider them if another client needs a portable API specification or a real existing schema becomes authoritative.
- Use one v3 server implementation. Evaluate the existing Symfony adapter first. Keep the official Vue client unchanged.
- Choose client-side rendering (CSR) by default, server-side rendering (SSR) for opted-in initial documents and full document navigation for locale changes, downloads, external hosts and Twig-only screens. Production CSR requires no Node server.
- Liaison automatically applies Symfony’s stateless CSRF protection to writes in the opted-in browser routes. Redirect validation and flash can still use a session. Never turn on a global firewall, method override, route exposure rule or CSRF policy as an installation side effect.
- Limit product surface to page navigation, redirecting actions and JSON data. No client router, generic RPC dispatcher, automatic entity export, FormType compiler, independent cache, additional rendering modes or selectable generators. Use ordinary Symfony or Inertia APIs for behavior they already provide.

## 2. Target developer experience

Opt in the browser routes once in their existing Symfony route import with `defaults: { _liaison: true }`. Keep unrelated Twig and API routes outside that group. Within the group, a write returning `RedirectResponse` is a form action. Its input comes from `MapRequestPayload`. The app chooses the success destination. Liaison handles validation redirects and CSRF automatically.

### Render a page

Inject `Liaison` as a normal Symfony service. Its one page API is `render(string $component, array $props = [], bool $ssr = false): Response`. A page without data needs only `return $liaison->render('About');`. The string maps directly to `assets/pages/About.vue`.

The following methods live on a Symfony controller extending `AbstractController`. In this example `Projects::visibleProject()` returns a typed `ProjectView` with public `id` and `name` fields.

```php
#[Route('/projects/{id}', name: 'ui_project_show', methods: ['GET'])]
public function show(string $id, Projects $projects, Liaison $liaison): Response
{
    return $liaison->render('Projects/Show', [
        'project' => $projects->visibleProject($id),
    ], ssr: true);
}

#[Route('/projects/{id}/rename', name: 'ui_project_rename', methods: ['POST'])]
public function rename(
    string $id,
    #[MapRequestPayload] RenameProject $input,
    Projects $projects,
): RedirectResponse {
    $projects->renameIfAllowed($id, $input->name);
    return $this->redirectToRoute('ui_project_show', ['id' => $id]);
}

#[Route('/data/projects', name: 'data_search_projects', methods: ['GET'], format: 'json')]
public function search(
    Projects $projects,
    #[MapQueryString(validationFailedStatusCode: 422)] SearchProjects $query = new SearchProjects(),
): SearchResults {
    return $projects->searchVisible($query);
}
```

This follows [Symfony controller rendering](https://symfony.com/doc/7.4/controller.html), [Inertia responses](https://laravel.com/inertia/docs/responses) and the [Symfony adapter](https://github.com/nytodev/inertia-bundle/blob/3.x/docs/rendering.md). The controller owns the component, public props and SSR choice. It returns a real HttpFoundation response. There is no page attribute, mandatory page DTO or controller base class supplied by Liaison.

Routes declaring `format: 'json'` and returning a DTO generate typed data calls. The fixture’s PATCH preference endpoint uses the same automatic CSRF protection.

### Consume the props in Vue

For the example above, the generator emits `export type ProjectsShowProps = { project: ProjectView }` alongside the generated `ProjectView`. Vue uses an ordinary [imported props type](https://vuejs.org/api/sfc-script-setup.html#type-only-props-emit-declarations). Omitting the entire PHP props argument requires no page-specific `defineProps`. A key provided on every render stays required.

```vue
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import AppLayout from '../../layouts/AppLayout.vue'
import { useLiaison } from '../../generated/liaison'
import type { ProjectsShowProps } from '../../generated/contracts'

defineOptions({ layout: AppLayout })

const props = defineProps<ProjectsShowProps>()
const { routes, trans } = useLiaison()
const rename = routes.projectRename.useForm(
  () => ({ id: props.project.id }),
  { name: props.project.name },
)
</script>

<template>
  <Head :title="project.name" />
  <Link :href="routes.projectIndex()">{{ trans('projects', {}, 'ui') }}</Link>
  <form @submit.prevent="rename.submit()">
    <label for="name">{{ trans('project.name', {}, 'ui') }}</label>
    <input id="name" v-model="rename.form.name" aria-describedby="name-error" />
    <p id="name-error" role="alert">{{ rename.form.errors.name }}</p>
    <button :disabled="rename.form.processing">{{ trans('save', {}, 'ui') }}</button>
  </form>
</template>
```

For auxiliary JSON calls use a named composable from the application's generated `api.ts`. Call `const search = useSearchProjects()` during setup. In an event handler call `await search({ query: { q }, signal })`. Capturing the current router in setup keeps Vue injection out of asynchronous event handlers and prevents sharing request state across SSR users. Components that only need page props never import the JSON client.

## 3. Execution order

| Steps | Deliverable | Depends on | Review checkpoint |
| --- | --- | --- | --- |
| 01–02 | Package boundaries, checks and unchanged Symfony fixture | Empty project plus research | The fixture boots from a clean checkout. |
| 03–05 | Protocol decision, two working pages, rename protected by stateless CSRF | 01–02 | First milestone demonstrated in a browser. |
| 06–07 | Generated Vue types, routes, translations, forms and JSON | 04–05 | The app uses inferred props, forms and requests. |
| 08–09 | Partial and deferred props, per-page SSR and lazy loading | 04, 06 | Correct cold load, navigation, fallback and worker isolation. |
| 10–11 | Independent consumer, docs, paired release | All implementation checks | Both exact artifacts work without workspace links. |

Complete the first browser journey before starting the generator. Once step 06 provides the app context, the JSON and SSR work can proceed independently.

### Step 01 — Set up the packages and tools

- [ ] Create root `composer.json` with `type: symfony-bundle`, PSR-4 autoloading, PHP `^8.5`, Symfony `^7.4 || ^8.0` and no version field. Add `src/LiaisonBundle.php` extending `AbstractBundle`. Declare dependencies as their integrations land.
- [ ] Create a private ESM workspace root with `packages/vue` and `fixtures/app` in `pnpm-workspace.yaml`. Publish plain ESM helpers and TypeScript declarations from `packages/vue/dist`. Keep Vue and Inertia as peers. Application pages and layouts stay in Vue SFCs.
- [ ] Pin PHP, Composer, Mago, Node LTS and pnpm in devenv. Start with PHP 8.5, Node 24 and [pnpm 12.29.0](https://github.com/pnpm/pnpm/releases/tag/v12.29.0). Match the root `packageManager` field. Commit the environment and dependency locks.
- [ ] Configure the [quality commands](#4-quality-and-development-commands). Add tests alongside the first behavior each package implements.

**Done when** a developer can enter the environment, install dependencies, load the bundle class through Composer and build the Vue package.

### Step 02 — Build one mixed Symfony fixture

- [ ] Use a small Symfony 7.4 app in `fixtures/app`. Reference the root bundle through Composer's local path repository and the Vue package through `workspace:*`.
- [ ] Start with a Twig login, a Twig page with ordinary flash and an unrelated JSON validation endpoint. Keep a PHPUnit case for the Twig response and the native API error. These two examples catch accidental global listeners.
- [ ] Add two projects with string IDs and a small SQLite store so changes survive redirects. Configure Reprise, Vite and the official Vue plugin for one entry. Use `devenv up` for Symfony and Vite.

**Done when** Twig login and the existing API work with the bundle enabled. This app becomes the example and the integration suite.

### Step 03 — Choose the Inertia v3 server implementation

- [ ] Try [nytodev/inertia-bundle](https://packagist.org/packages/nytodev/inertia-bundle) 3.3.x alongside the official Vue v3 client. Use a single test page. Exercise a document request, a visit and the existing Twig/API examples. Disable overlapping validation interception.
- [ ] Check whether a supported hook can select SSR per page. If the adapter only offers global SSR, try disabling its renderer and using its public page object in the Twig shell. Keep one encoder and one owner for redirects.
- [ ] Reuse the adapter if the host routes remain untouched and SSR can be selected cleanly. If that requires private patches, identify the blocker and implement only the needed [v3 protocol](https://laravel.com/inertia/docs/the-protocol) behavior using HttpFoundation. Reuse the same tests. Discard the unused approach.

**Done when** one supported path produces a page and leaves normal Symfony responses alone. The PHP controller API stays independent of that choice.

### Step 04 — Navigate between two Vue pages

- [ ] Implement `Liaison::render()` as a small service delegating to the chosen adapter. Pass the explicit component and props through its page pipeline. Keep SSR selection local to the render. Symfony returns the response directly. Reserve `kernel.view` for JSON DTO results in step 07.
- [ ] Build a single page object with component, normalized props, URL and asset version. Preserve an empty errors object. Render the v3 JSON script, app root and Reprise tags for documents. Return page JSON and `X-Inertia: true` for visits. Merge `X-Inertia` into Vary and keep personalized responses private.
- [ ] In the app, resolve `import.meta.glob('./pages/**/*.vue')` lazily. Use `createInertiaApp`, `Link`, `Head` and `defineOptions({ layout: AppLayout })`. Give the list and detail pages a shared sidebar. Use temporary explicit types and server URLs until step 06.
- [ ] Handle stale assets on GET with the v3 location response. Never replay a mutation. Let Symfony's firewall handle expired sessions and document how to send a visit to a Twig-only login using a full document navigation.

**Done when** a browser opens a deep link, navigates without a reload, keeps sidebar state and restores the expected URL on Back. A stale asset version recovers through a document load.

### Step 05 — Submit a protected rename

- [ ] Use the rename method in section 2 with Symfony validation and authorization. Let the Inertia adapter normalize the successful redirect to 303 for the write.
- [ ] In [`kernel.controller`](https://symfony.com/doc/7.4/components/http_kernel.html), before argument mapping, validate unsafe requests in the opted-in group through Symfony’s `CsrfTokenManagerInterface`, even without an Inertia header. Reject invalid proof with 403. Reuse the host’s stateless `submit` ID where configured, otherwise configure a stateless ID once at installation.
- [ ] The Twig shell and shared Vue request helper handle Symfony’s token for same-origin forms and JSON writes. Preserve the host’s [double-submit policy](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens). Symfony handles [Sec-Fetch-Site](https://github.com/symfony/symfony/pull/62077) and its fallback checks.
- [ ] For an Inertia action's mapped validation errors, use the adapter’s safe return to the submitting page with `props.errors`. Preserve the original validation failure if there is no safe local return target. Leave JSON validation and unrelated Twig flash alone.

**Done when** a user can log in, submit an invalid name, see a field error, correct the name and refresh the updated page. Rejected CSRF and denied access leave the record unchanged. This completes the first milestone.

### Step 06 — Generate the actual Vue contracts

Create one Symfony Console command, `liaison:generate`. Keep it independent of the dev server and never execute a controller to discover its contract.

**First prove page typing on the example in section 2.** [PHP reflection](https://www.php.net/manual/en/reflectionfunctionabstract.getreturntype.php) sees `Response`. It cannot see the keys inside `render()`. Prototype a build-only [PHPStan collector](https://phpstan.org/developing-extensions/collectors) for direct calls to the injected Liaison service. Use [Scope::getType()](https://phpstan.org/developing-extensions/scope) to read the literal component and the inferred array shape. This is a feasibility experiment inside generation. Keep Mago as the project checker and avoid a second lint workflow.

Support literal page names, named prop keys and statically known values first. Reuse Symfony’s serializer metadata for the DTO fields. A sample response cannot prove all possible keys. For an opaque array, ask for a typed value or a PHPDoc array shape at its source. Keep errors local to the render call. Avoid custom PHP inference, runtime sampling or guessing a component from the route name.

1. **Discover.** Read the final Symfony route collection. Inspect opted-in routes, compiled variables, defaults, mapped inputs and declared return types. Derive action and JSON helpers using section 2. Page URLs come from GET routes. Page props come from the component passed to `render()`, even when multiple routes render that component.
2. **Project.** Use [Symfony TypeInfo](https://symfony.com/doc/7.4/components/type_info.html), reflection, PHPDoc for typed lists and Symfony Serializer metadata. Traverse only reachable DTOs. Support simple readonly objects, primitives, lists, nullable values and backed enums. Keep identifiers and decimal amounts as strings. Separate optional input from nullable output.
3. **Diagnose.** For an ambiguous array, conflicting export or unsupported wire shape, name the route, class, field and likely fix. Avoid implicit `any`. Prefer explicit transport DTOs over guessing what a custom normalizer emits.
4. **Emit.** Use fixed output paths in `assets/generated/`. Sort exports, construct output before writing and use Symfony Filesystem to replace changed files. Regeneration naturally removes obsolete exports. Exclude these files from version control.
5. **Connect.** Use [UX Router](https://symfony.com/bundles/ux-router) for URL construction and [UX Translator 3.9+](https://symfony.com/bundles/ux-translator) for typed messages and per-locale loading. Expose only selected routes and the `ui` domain. Preserve inferred types, explicit locale and base path. Create a fresh context per app.

| Application file | Contents |
| --- | --- |
| `contracts.ts` | Named page props and reusable DTO types consumed by Vue and the generated functions. |
| `liaison.ts` | Typed `useLiaison()` binding. Page functions return literal method and URL values. Action factories bind params and input to the real form. Convert `ui_project_rename` to `projectRename` consistently. |
| `api.ts` | Named JSON composables added in step 07. Keep the module independent of the navigation entry so page-only views need no Fetch helper. |

**Done when** the temporary types and URLs are gone. Compile the fixture with strict `vue-tsc` and Vite. Confirm the generated `ProjectsShowProps` matches the serialized project and that renaming a prop in PHP points to the affected Vue usage. Verify the form accepts its mapped input. Render a localized URL and a parameterized translation from Symfony sources.

### Step 07 — Add one typed JSON read and write

- [ ] Use JSON-format routes for search and preferences. Use native query and payload mapping, an explicit 422 for invalid queries, DTO serialization and the same CSRF policy for mutations as in step 05.
- [ ] Generate named composables backed by one small Fetch helper. Resolve URLs with UX Router. Preserve status and typed success or validation results. Treat unexpected HTML, HTTP failures and cancellation distinctly. No Inertia visit headers, history changes or automatic retries.
- [ ] Cancel earlier searches and ignore late completions. A preference write updates local state from its result. Keep bookmarkable filters on an Inertia GET.

**Done when** search suggestions reflect the latest term, the saved preference survives refresh and a rejected write leaves the preference unchanged. Both calls infer their inputs and outputs without manual TS interfaces.

### Step 08 — Keep the initial page small

- [ ] Put an activity list behind the adapter's deferred primitive. Only add a typed descriptor if necessary to preserve the value type. Generate an optional prop until it resolves.
- [ ] Select requested props before invoking callbacks or normalizing the DTO. Apply partial filters only on a matching component. Preserve errors. Count calls to the expensive provider in the fixture.
- [ ] Inspect a production load of the list and detail pages in the browser. Confirm page-specific code, CSS and locale files load where needed. Record the initial bytes and time to the first successful interaction as a baseline. Add preload logic only if a measured waterfall warrants it.

**Done when** an excluded provider runs zero times, a requested group loads once and the list has no dependency on detail-only assets or a second full locale.

### Step 09 — Enable SSR per page

- [ ] Pass `ssr: true` to the detail render call. Dispatch only for an opted-in main document GET with a configured renderer. Client visits and the list page stay on the ordinary path.
- [ ] Build a separate Vite SSR entry outside the public directory. Share page resolution and layouts with the client. Use [Inertia's Vue server API](https://laravel.com/inertia/docs/server-side-rendering), `createSSRApp` and `renderToString`.
- [ ] Load the locale and page concurrently. In the browser finish async initialization before the synchronous `withApp` hook. Let Inertia choose hydration from the markup. On the server use the [explicit setup path](https://github.com/inertiajs/inertia/blob/3.x/packages/vue3/src/createInertiaApp.ts) with fresh per-request context.
- [ ] Send the authorized page object to the internal renderer with a bounded timeout. Log failures and return the normal client-rendered shell. Exercise two users with different locales in overlapping renders to catch state leaks.
- [ ] Compare first useful content and interaction time on the same page with and without SSR. Keep PHP, client assets and the renderer on the same deployment version.

**Done when** the direct detail document contains useful HTML, hydrates without a second data fetch and remains usable with Node offline. An Inertia visit to that page makes no SSR call.

### Step 10 — Install the packages outside the workspace

- [ ] Document manual setup in a mixed Symfony app, including dependencies, UX exposure, Twig and Vite entries, generated files, CSRF, SSR and deployment order. List the tested v3 features. Defer automation until the install instructions are stable.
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

Use plain pnpm scripts. Let PHP handle Symfony discovery and file generation. Run the same scripts locally and in CI. Add a wrapper only when it removes repeated work.

| Command | Responsibility |
| --- | --- |
| `devenv shell` | Load pinned [PHP](https://devenv.sh/languages/php/) and [JavaScript tooling](https://devenv.sh/languages/javascript/). Install dependencies with Composer in the root and fixture and `pnpm install --frozen-lockfile` at the root. |
| `devenv up` | Start Symfony and Vite. Regenerate contracts automatically when routes, DTOs or translation sources change. |
| `pnpm run generate` | In the app run `php bin/console ux:router:warm-cache`, `php bin/console ux:translator:warm-cache` and `php bin/console liaison:generate` in order. |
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
    '**/assets/generated/**', '**/public/build/**',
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
    '**/assets/generated/**', '**/public/build/**',
  ],
})
```

## 5. Keep feedback fast

| Where | What belongs there |
| --- | --- |
| Every change | Run `pnpm run check`. Use [Mago](https://mago.carthage.software/latest/en/recipes/github-actions/) and [PHPUnit](https://phpunit.de/supported-versions.html) for the PHP bundle, including [Symfony HTTP tests](https://symfony.com/doc/7.4/testing.html). Use Vitest for Vue helpers and asynchronous state. Use strict Vue templates and TS for application contracts. |
| Browser integration | Keep one primary journey through Twig login, list, detail, failed and successful rename, then Back. Add focused coverage for SSR hydration and fallback when step 09 lands. Use [Vitest Browser Mode](https://vitest.dev/guide/browser/) with Playwright for browser-dependent behavior. |
| Release candidates | Run the fixture on PHP 8.5 with Symfony 7.4 and supported 8.x. Inspect the real production load and run the independent install in step 10. |
| Later regressions | Add the smallest test reproducing the user-visible bug. Avoid repeating the same assertion across PHP, TypeScript and browser suites. |

The [research scenarios](RESEARCH.md#14-verification) are a reference for diagnosing edge cases. Keep CI focused on the workflows above.

Use small, emoji-prefixed commits such as `🔬 test(host): preserve existing Twig responses`, `✨ feat(vue): resolve lazy pages` and `🐛 fix(forms): preserve field errors across redirects`.

**First change to make.** Set up step 01. Then add the mixed fixture and prove the first browser journey before extending the API.
