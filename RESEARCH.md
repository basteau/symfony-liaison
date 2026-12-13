# Symfony Liaison research

**Decision brief · 13 December 2026 · PHP 8.5+ · Symfony 7.4+ · Vue 3 SFCs · Inertia v3**

This document is the input to an implementation plan. It covers the developer experience, technical choices, upstream implementations, integration boundaries, failure cases and evidence needed to make release decisions. The project began with an empty workspace. The Liaison APIs, paths, budgets, configuration and package names below are proposals. No bundle or client has been implemented. Links point to primary documentation, source or release records. Moving branches describe a snapshot. Freeze the revisions used for conformance before coding against them.

## 1. Recommendation in brief

Build a Symfony bundle and a small Vue package around a **single declaration of each interaction in Symfony**. An ordinary controller returns a typed view model, a redirect or a JSON resource. A developer can follow a link from the Vue template to the generated function, Symfony route, controller and PHP DTO. They should never have to synchronize a PHP route, a second client router, a TS interface and a manually written request.

| Decision | Preferred approach | Evidence that would change it |
| --- | --- | --- |
| Navigation | Official `@inertiajs/vue3` v3 and its core. Use real URLs, native Inertia links, visits, history and layouts. | A missing feature gets an upstream proposal before any wrapper. |
| PHP protocol | Try composing `nytodev/inertia-bundle` 3.x first. Keep its APIs behind a private adapter. | A failing mixed-app, per-page SSR, reset or protocol test that cannot be fixed through public hooks or an upstream patch justifies owning a scoped adapter. |
| Assets | Reprise + Vite + Vue plugin, one app entry, lazy page imports. | Measure a specific waterfall before adding a preloader. |
| URLs and i18n | Symfony UX Router and UX Translator 3.9 line with generated types. One per-app context. | SSR parity tests may require a targeted upstream fix. |
| Contracts | Prototype direct Wayfinder-style generation from Symfony TypeInfo and constrained DTOs first. Compare Symfony JsonSchema or Nelmio plus Hey API. | A real Flex 7.4 install and normalized-payload fixtures decide viability. Compare Nelmio on exactly those fixtures. Ship one path. |
| OpenAPI | Strong alternative for shared API contracts. Use a private build artifact. Only real JSON endpoints become operations. Page, shared and form DTOs may be component schemas. A tiny separate manifest connects them to Inertia. | Prefer it if a shared SDK is required or the same fixtures prove less maintenance than direct emission. |
| Rendering | Client render by default. Per-page server rendering for initial documents. Same SFC, props and layout in both modes. | Measure HTML delivery, hydration, failure behavior and interaction latency per representative page. |
| Release | Two packages, one repository, one version, one release command. | Split only after independent consumers demonstrate a need. |

**For browser writes**, use Symfony’s stateless CSRF manager with its native Sec-Fetch-Site support, as described in [section 11](#11-forms-and-data). Keep any stronger policy already in place.

**The key distinction** is what success means. A visit changes the browser's page. A form action follows a redirect to authoritative page state. A JSON query or mutation yields data without changing history. These three outcomes determine the API. HTTP method alone cannot distinguish them.

### Reading guide

- [2. Goals and limits](#2-goals-and-limits) and [3. The application API](#3-the-application-api) define the experience to protect.
- [4. Upstream implementations](#4-upstream-implementations) and [5. Framework comparisons](#5-framework-comparisons) explain where the design comes from.
- [6. Symfony integration](#6-symfony-integration) and [7. Inertia v3 contract](#7-inertia-v3-contract) specify server behavior.
- [8. OpenAPI and client generation](#8-openapi-and-client-generation) and [9. The type contract](#9-the-type-contract) cover generation, tradeoffs and correctness.
- [10. Routing and translation](#10-routing-and-translation), [11. Forms and data](#11-forms-and-data) and [12. Rendering and performance](#12-rendering-and-performance) describe runtime behavior.
- [13. Development and release](#13-development-and-release), [14. Verification](#14-verification) and [15. Decision experiments](#15-decision-experiments) supply planning inputs. [16. Open questions](#16-open-questions) comes last.

## 2. Goals and limits

**Target.** Existing and new Symfony web applications on PHP 8.5+, starting at Symfony 7.4 LTS. Vue pages and layouts use `.vue` single-file components with TypeScript. The published frontend can contain ordinary TypeScript helpers. The promise covers incremental adoption beside Twig, JSON APIs and other bundles. An API-only skeleton will need web dependencies such as Twig and, for redirect-based errors, a session. Do not silently enable them across the application.

**A successful first hour.** Install dependencies, run one setup recipe, return a view DTO from an existing controller, open a real URL, edit an SFC with HMR, follow a typed link, make a translation typo and see it underlined, submit an invalid form and see a field error. Changing a PHP field must produce a useful diagnostic in the consuming SFC. The first page must work without Node in production unless SSR is enabled.

**Design discipline.** Apply [Ousterhout's ideas on software complexity](https://web.stanford.edu/~ouster/cgi-bin/book.php) by hiding protocol edge cases, generation and renderer selection behind small interfaces. Apply the [Unix tradition](https://www.unixphilosophy.com/) at build boundaries. A PHP command emits inspectable data, one generator consumes it, normal tools check it. KISS means measuring complexity at the application call site and in long-term maintenance. A ten-line wrapper is expensive if it forks the semantics of a hundred upstream options.

| Owner | Owns | Liaison adds |
| --- | --- | --- |
| Symfony | Matching, controller resolution, authorization, CSRF, sessions, validation, serialization, translation sources, responses | Explicit participation, contract extraction and narrow response mapping |
| Symfony UX | Route URL generation and translation catalogs, declarations and runtime | Request context, safe defaults and integration checks |
| Inertia | Visit lifecycle, prop semantics, history, form state, scroll, layout persistence and head management | PHP binding, typed destinations and error conversion |
| Vue / Vite / Reprise | Rendering, hydration, module graph, CSS, HMR, manifest and Twig tags | Page resolution and optional renderer coordination |
| Schema tooling | Object shape conversion and SDK generation | Select reachable public types, identify transport, ensure wire parity and emit helpful errors |
| App | Domain rules, data selection, actions, caching policy, visual components | Documented DTO and route conventions |

**Exclude from the first release** a client routing language, React/Svelte adapters, a form builder, entity-to-CRUD scaffolding, validation-rule replication, a generic RPC server, a global query cache, WebSockets, islands, streaming SSR, static generation, multiple asset pipelines and a plugin marketplace. Expose upstream features directly where they already work. Keep incompatible experiments in fixtures. Revisit only when at least two real use cases cannot be served by composition, a public API can be explained in one example, and the change has failure tests, a measured cost and an owner.

## 3. The application API

These are design sketches. Imports and domain services have been shortened. The attributes `Page`, `Action` and `Data`, the generated `useLiaison` binding and its method names are proposed. Other named Symfony and Inertia APIs are linked in later sections.

### A page, an action and a query

```php
final readonly class ProjectView
{
    public function __construct(public string $id, public string $name) {}
}

final readonly class ProjectShow
{
    public function __construct(public ProjectView $project) {}
}

final readonly class RenameProject
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 120)]
        public string $name,
    ) {}
}

final readonly class SearchProjects
{
    public function __construct(public string $q = '') {}
}

final readonly class SearchResults
{
    /** @param list<ProjectView> $items */
    public function __construct(public array $items) {}
}

final class ProjectsController extends AbstractController
{
    #[Route('/projects/{id}', name: 'ui_project_show', methods: ['GET'])]
    #[Page('Projects/Show', ssr: true)]
    public function show(string $id, Projects $projects): ProjectShow
    {
        $this->denyAccessUnlessGranted('view', $projects->get($id));
        return new ProjectShow($projects->view($id));
    }

    #[Route('/projects/{id}/rename', name: 'ui_project_rename', methods: ['POST'])]
    #[Action(back: 'ui_project_show')]
    #[IsCsrfTokenValid('liaison', tokenKey: 'X-CSRF-Token',
        tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function rename(
        string $id,
        #[MapRequestPayload] RenameProject $input,
        Projects $projects,
    ): RedirectResponse {
        $this->denyAccessUnlessGranted('edit', $projects->get($id));
        $projects->rename($id, $input->name);
        return $this->redirectToRoute('ui_project_show', ['id' => $id], 303);
    }

    #[Route('/data/projects', name: 'data_search_projects', methods: ['GET'], format: 'json')]
    #[Data]
    public function search(
        Projects $projects,
        #[MapQueryString(validationFailedStatusCode: 422)] SearchProjects $query = new SearchProjects(),
    ): SearchResults {
        return $projects->searchVisibleTo($this->getUser(), $query);
    }
}
```

Why put `Page` on the action? The attribute picks the SFC and SSR policy. The concrete return type supplies the prop shape and PHP checks the value. No repeated class string, runtime array inference, base controller or return-expression parser. The PHP service can return an HTTP response early through the usual Symfony mechanisms, for example exceptions and access checks. Keep the primary signature concrete. If real controllers need `ProjectShow|RedirectResponse`, admit exactly one DTO arm plus supported Response arms after testing. Ordinary Symfony controllers stay unchanged.

`Action` identifies a redirecting mutation even when validation fails **before** the method runs. Its back route is the deterministic fallback when there is no usable previous page. `Data` identifies an ordinary JSON contract. For a JSON mutation use the same `Data` marker with a non-GET route, payload DTO, CSRF and a typed JSON result. For a JSON-only project using an existing API description, evaluate consuming that description at build time instead of requiring a second annotation on each operation.

### Within assets/pages/Projects/Show.vue

```vue
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import AppLayout from '../../layouts/AppLayout.vue'
import { useLiaison } from '../../generated/liaison'
import type { ProjectShow } from '../../generated/contracts'

defineOptions({ layout: AppLayout })
const props = defineProps<ProjectShow>()
const { routes, trans } = useLiaison()
const rename = routes.projectRename.useForm(
  () => ({ id: props.project.id }),
  { name: props.project.name },
)
</script>

<template>
  <Head :title="project.name" />
  <Link :href="routes.projectShow({ id: project.id })">{{ project.name }}</Link>
  <form @submit.prevent="rename.submit()">
    <label for="name">{{ trans('project.name', {}, 'ui') }}</label>
    <input id="name" v-model="rename.form.name" aria-describedby="name-error" />
    <p id="name-error" role="alert">{{ rename.form.errors.name }}</p>
    <button :disabled="rename.form.processing">{{ trans('save', {}, 'ui') }}</button>
  </form>
</template>
```

The example intentionally uses a real Inertia form inside a thin binding. A separate `submit()` avoids mutating or shadowing Inertia's methods and binds the input type to the destination. Use the accessor to resolve current route parameters at submission time. Key an edit form by resource identity or reset it when an Inertia visit preserves state across IDs. Prevent submitting a stale draft to a new project. Use a button for destructive operations. Keep accessible native controls.

For an on-demand search, import the generated JSON function directly in the component that needs it. Both experiments should produce the same public name and result shape. Verify those against the chosen implementation.

```ts
import { searchProjects } from '../../generated/api'

const result = await searchProjects({ query: { q: term }, signal })
if (result.data) {
  suggestions.value = result.data.items
}
```

This small excerpt omits cancellation, empty, network and validation handling described in section 11. A page that already received the results in its props should do zero initial HTTP calls. Let named imports keep the JSON SDK out of unrelated routes. Avoid a top-level namespace import of every operation.

**API budget.** Aim for three controller markers, one optional deferred-value helper, one generated app binding, and one build command. Expose the standard Inertia components and Vue macros unchanged. No `LiaisonLink`, general-purpose `request()`, frontend schema DSL or second declaration of translated strings. The binding is generated per application so it can retain the exact UX Router and Translator types. Test whether a typed dictionary of routes adds material bytes before optimizing it.


## 4. Upstream implementations

Use the [Inertia adapter guide](https://laravel.com/inertia/docs/building-an-adapter), [v3 protocol](https://laravel.com/inertia/docs/the-protocol) and [adapter directory](https://laravel.com/inertia/docs/community-adapters) together. The guide distinguishes core behavior from additional features. The directory is useful for discovery. A v3 listing alone does not establish parity with any particular minor version.

| Implementation examined | Useful engineering choice | Application to Liaison |
| --- | --- | --- |
| [Laravel PHP adapter](https://github.com/inertiajs/inertia-laravel) | [Response](https://github.com/inertiajs/inertia-laravel/blob/3.x/src/Response.php), [PropsResolver](https://github.com/inertiajs/inertia-laravel/blob/3.x/src/PropsResolver.php), [Middleware](https://github.com/inertiajs/inertia-laravel/blob/3.x/src/Middleware.php) and [SSR gateway](https://github.com/inertiajs/inertia-laravel/blob/3.x/src/Ssr/HttpGateway.php) separate concerns. Partial selection runs before expensive values. | Use the [tests](https://github.com/inertiajs/inertia-laravel/tree/3.x/tests) as behavioral references, especially nested selection, controls and redirect chains. Map middleware jobs to Symfony events. Avoid Illuminate dependencies. |
| [Nytodev Symfony](https://github.com/nytodev/inertia-bundle) | Existing HttpFoundation integration, Twig, [prop primitives](https://github.com/nytodev/inertia-bundle/blob/3.x/docs/props.md), [history and redirects](https://github.com/nytodev/inertia-bundle/blob/3.x/docs/features.md), [flash and validation](https://github.com/nytodev/inertia-bundle/blob/3.x/docs/flash-errors.md), [HTTP SSR](https://github.com/nytodev/inertia-bundle/blob/3.x/docs/ssr.md). | Primary reuse candidate. Its validation interception covers mapped query failures too. A failed GET must never bounce back into the same invalid query. Its SSR instructions assume a different Vite integration. Verify compatibility rather than adding a second plugin. |
| [Inertia Rails](https://inertia-rails.dev/guide/upgrade-guide) | [Controller-level SSR settings](https://inertia-rails.dev/guide/configuration), [timeout, reporting and fallback](https://inertia-rails.dev/guide/server-side-rendering), [redirect errors](https://inertia-rails.dev/guide/validation). | Model SSR as a request decision. Make failures visible even when the browser can recover. Do not start with a rendered HTML cache. |
| [Inertia Django](https://github.com/inertiajs/inertia-django) | A decorator can turn view results into pages. CSRF cookie/header conventions need explicit integration with the framework. | A marker plus native return type fits Symfony. Test visits and non-visit HTTP clients independently. |
| [AdonisJS Inertia](https://docs.adonisjs.com/guides/frontend/inertia) and [Tuyau](https://docs.adonisjs.com/guides/frontend/api-client) | Transformer-derived shapes, a generated route registry, typed calls and an SSR page allowlist. | Closest model for the combined DX. Prefer named routes, explicit projections, one discoverable API and per-page opt-in. Avoid TypeScript server assumptions. |
| [MaskuLabs PSR adapter](https://github.com/maskulabs/inertia-psr) | Splits core, history and SSR middleware. | Useful isolation model, but bridging PSR-7/15 twice would add work inside HttpKernel. No default dependency. |
| [Official Vue implementation](https://github.com/inertiajs/inertia/blob/3.x/packages/vue3/src/createInertiaApp.ts) | Resolves the initial component, decrypts history, chooses normal mount or hydration and builds the SSR response. | Use the existing bootstrap path and its server-rendered signal. Avoid a client-side rendering-mode flag that could disagree with the actual response. |

### Reuse gate for the Symfony adapter

[Packagist](https://packagist.org/packages/nytodev/inertia-bundle) showed 3.3.0 and compatible Symfony constraints in this research snapshot. Look specifically at the installed tag's services and listeners. Its docs expose `intercept_validation_errors`, `ssr_enabled`, `ssr_timeout`, shared-prop options and a bundle-existence check. They do not establish that a public, stable, per-page SSR hook exists. Use the following checks to establish whether those hooks exist.

1. Install in a mixed application. Capture event order with `debug:event-dispatcher` and service definitions with `debug:container`. Show that an unrelated Twig page, API validation failure, redirect and subrequest are unchanged even if the request has an Inertia header.
2. Disable overlapping validation interception if Liaison owns it. Exercise mapped payload validation, malformed input, query failures and flash consumption during prefetch. Ensure exactly one layer emits each control header.
3. Prove a request-scoped SSR decision via a supported gateway or renderer hook. Check that the normal Twig shell can use Reprise, the SSR response is included once and a client-only page makes zero renderer calls. Set an explicit timeout.
4. Send A and B through the same long-running kernel with different users/locales. Prove no shared props, old errors, SSR decisions or version state survive. Test both successful and exceptional requests.
5. Check every row in section 7 against the selected client. Prefer a small upstream contribution over shadowing listeners, copying internals or adding global state. If reuse fails, implement only the required scoped protocol surface with the same tests. Never ship two competing adapters or a selectable driver system.

Record exact Composer and pnpm locks, resolved commit IDs and feature support. Track [client releases](https://github.com/inertiajs/inertia/releases) separately from [Laravel adapter releases](https://github.com/inertiajs/inertia-laravel/releases). Their minor numbers need not match.

## 5. Framework comparisons

Compare the responsibility each framework takes on. Borrow the smallest behavior that solves a concrete problem in a Symfony web app.

| Source | Useful concept | Adopt | Leave with the source framework |
| --- | --- | --- | --- |
| [SvelteKit load](https://svelte.dev/docs/kit/load), [page options](https://svelte.dev/docs/kit/page-options), [actions](https://svelte.dev/docs/kit/form-actions), [remote functions](https://svelte.dev/docs/kit/remote-functions) | Local generated types, page-level rendering choices, independent reads, distinct query/form/command semantics. | Put the generated props type next to the SFC import. Run independent imports together. Give errors a natural path back to a form. | File-system routing, remote function compiler, single-flight mutation protocol and an invalidation graph. Inertia redirects usually involve a second GET. |
| [Laravel Wayfinder](https://github.com/laravel/wayfinder), [next-generation design](https://laravel.com/blog/laravel-wayfinder-end-to-end-type-safety-for-php-and-typescript) | A route function returns a destination consumed directly by Inertia. Analysis, discovery and emission can evolve separately. | One generated function per public route with exact arguments. See section 8 for a complete alternative to OpenAPI. | Model and environment scanning, multiple shorthand argument shapes, automatic client mirroring of validation logic. |
| [Nuxt rendering](https://nuxt.com/docs/4.x/guide/concepts/rendering), [useAsyncData](https://nuxt.com/docs/4.x/api/composables/use-async-data), [NuxtLink](https://nuxt.com/docs/4.x/api/components/nuxt-link) | Hybrid routes, reusing SSR payloads, cancellation and configurable prefetch triggers. | Initial props supply the first render. Cancel stale searches. Prefetch selected safe destinations on intent. | Nitro, route-rule DSL, default background fetching and multiple persistent caches. |
| [Phoenix LiveView navigation](https://hexdocs.pm/phoenix_live_view/live-navigation.html), [form bindings](https://hexdocs.pm/phoenix_live_view/form-bindings.html) | Distinguishes patching current parameters, navigating and leaving a session. Forms can recover state. | Put filters in URLs. Use partial reloads on the same component, full visits for new pages and document loads across hard boundaries. Scope drafts by entity. | A process per view, socket lifecycle and server-side DOM diffs. [Inertia Phoenix](https://github.com/inertiajs/inertia-phoenix) is a separate adapter. |
| [Laravel Livewire navigation](https://livewire.laravel.com/docs/4.x/navigate) | Persistent regions and navigation-aware script lifetimes. | Keep media/sidebar state in a stable layout. Clean up handlers on unmount. | A competing link interceptor and DOM morphing. Livewire and Phoenix LiveView are different projects. |
| [Rails Turbo Drive](https://turbo.hotwired.dev/handbook/drive), [building applications](https://turbo.hotwired.dev/handbook/building) | Restoration visits, permanent elements, form redirects, explicit document boundaries. | Test back/forward, focus, scroll and asset changes. Leave external, download and Twig URLs as anchors. | A second history owner or HTML snapshot cache. Disable Turbo handling within the Inertia root when both exist. |
| [React Router rendering](https://reactrouter.com/start/framework/rendering) and [fetchers](https://reactrouter.com/how-to/fetchers) | Navigation and local mutations have different effects. | Keep URL-affecting actions distinct from background data. | Route modules and static path enumeration. |
| [TanStack Start server functions](https://tanstack.com/start/latest/docs/framework/react/guide/server-functions) and [tRPC validators](https://trpc.io/docs/server/validators) | Explicit server boundary, typed inputs and outputs, runtime checks. | Validate on the server and test the serialized result. Hide mechanical details at the call site. | RPC dispatcher, a shared server/client language and runtime schemas for every response. |

A design test for every borrowed idea is whether the existing Inertia client, an ordinary Symfony service or a documented convention already supplies it. If yes, add an example and a regression test.

## 6. Symfony integration

### Compatibility and dependencies

Version observations are starting points for a fixture matrix. Composer installability does not prove runtime compatibility. Keep production dependencies explicit even when the full Symfony skeleton normally includes them.

| Component | Evidence and proposal |
| --- | --- |
| PHP and Symfony | [PHP 8.5](https://www.php.net/releases/8.5/en.php), [7.4 LTS](https://symfony.com/releases/7.4), [maintained lines](https://symfony.com/releases). Start with PHP `^8.5` and component ranges `^7.4 \|\| ^8.0`. Exercise 7.4 and supported 8.x separately. Avoid promising future major versions. Test the lowest patch set actually resolvable. |
| Symfony UX | [Router](https://packagist.org/packages/symfony/ux-router) and [Translator](https://packagist.org/packages/symfony/ux-translator) showed 3.9.0. Their relevant dependencies allow Symfony 7.4 and 8.x. Confirm matching JS packages and peers in a clean fixture. Translator's locale loader requires UX 3.9. |
| Reprise | [1.x package](https://packagist.org/packages/symfony/reprise), [integration docs](https://symfony.com/bundles/reprise). Pair Composer and npm releases as documented. Use the supported Vite version's input configuration. Reprise documents a difference for Vite 8.1 and earlier. |
| Bundle runtime | FrameworkBundle, HttpKernel, HttpFoundation, Routing, DI, Config, Twig integration, Serializer, Validator, CSRF support and the chosen adapter. Make HttpClient a conditional SSR dependency with an actionable diagnostic. Confirm installed extensions for translation formats. |
| Build | Console, TypeInfo, PropertyInfo, Filesystem and any chosen schema tooling. A PHPDoc parser may be needed for collections and enriched signatures. Keep generators out of request handling. Never require dev-only services in a production kernel. |
| Vue | Official Vue 3 SFC plugin, Vue 3.3+ macro support as a feature floor, strict TypeScript and compatible Inertia 3.x peers. Set actual minima from locked peer tests. Use a single Vue and Inertia core instance, match Vue and server renderer versions. |
| Node | [Inertia SSR](https://laravel.com/inertia/docs/server-side-rendering) and [Hey API](https://heyapi.dev/docs/openapi/typescript/get-started) document Node 22+ at this snapshot. Pin a supported LTS satisfying the strictest Vite, pnpm and generator constraints. Production PHP-only hosting remains possible for client-rendered apps after building elsewhere. |

### Where the code runs

Follow [bundle best practices](https://symfony.com/doc/7.4/bundles/best_practices.html). Extend `AbstractBundle`, load private autowired services, use normal Symfony configuration, a namespaced Twig template override and Console commands. Keep classes final unless extension is deliberate. No required base controller, kernel subclass, route loader, custom front controller or container lookups from Vue-facing PHP objects.

| Time | Input and output | Constraints |
| --- | --- | --- |
| Container build | Define services, validate configuration, register event listeners and optional dependencies. | No database calls or instantiating controllers. Avoid loading the finished router from a compiler pass. |
| Explicit generation | Read the final [RouteCollection](https://symfony.com/doc/7.4/routing.html), resolve public controller metadata, collect DTOs, verify SFCs and write deterministic outputs. | Work with attribute, YAML or PHP routes targeting the same methods. Account for imports, prefixes, aliases, locale variants, host requirements and service IDs. Unsupported exposed callables get a diagnostic. |
| `kernel.controller` | On the main request classify the resolved controller and attach a small immutable description to request attributes. | The marker must exist before argument mapping can fail. A header or route-name prefix alone cannot opt a route into response conversion. |
| Controller arguments | Native [MapQueryString and MapRequestPayload](https://symfony.com/doc/7.4/controller.html), Validator and authorization. | Retain normal value resolvers. Check actual event order for CSRF, mapping and security. |
| `kernel.view` | Convert marked page DTOs through the chosen renderer. Serialize marked data DTOs into an ordinary JSON response. | [HttpKernel](https://symfony.com/doc/7.4/components/http_kernel.html) invokes this for non-Response results. Pass ordinary Response objects through. No broad listener for arbitrary arrays. |
| `kernel.exception` | Convert recognized input violations for marked actions, or emit the documented JSON problem for marked data routes. | Never translate unrelated HTTP failures into form errors. Keep debug tooling and response status. |
| `kernel.response` | The single protocol owner finalizes Vary, redirects, version controls and flash lifetime. | Preserve other Vary members, cookies, status and existing cache headers. Do not double-process redirects. |
| Long-running workers | Prefer request-local data, immutable cached definitions and per-render Vue instances. | Use Symfony service reset facilities where mutation is unavoidable. Explicitly test reuse after an exception. |

Newer [Symfony 8.1 Serialize](https://symfony.com/blog/new-in-symfony-8-1-serialize-attribute) is useful precedent for DTO responses. A 7.4-compatible core cannot assume it. Do not combine two view listeners on one endpoint. If the framework can serve an existing JSON endpoint directly, an importer can consume its contract without intercepting it.

Use [PHP reflection](https://www.php.net/manual/en/class.reflectionproperty.php), `ReflectionMethod::getAttributes()`, `getReturnType()`, constructor metadata, `ReflectionEnum` and [TypeInfo](https://symfony.com/doc/7.4/components/type_info.html) for explicit contracts. PHP 8.5's syntax is incidental. Readonly DTOs, typed properties, attributes, backed enums and exhaustive `match` make unsupported cases visible. Avoid executing hooks or getters to discover types. Inspect controller identifiers through a small alias map collected at build time if ordinary class resolution is insufficient. Report the exact route and callable when discovery fails.


## 7. Inertia v3 contract

Read the [protocol](https://laravel.com/inertia/docs/the-protocol), [upgrade guide](https://laravel.com/inertia/docs/upgrade-guide) and [reference middleware](https://github.com/inertiajs/inertia-laravel/blob/3.x/src/Middleware.php) when freezing fixtures. Use one page object for both document and JSON paths.

```json
{
  "component": "Projects/Show",
  "props": {
    "errors": {},
    "project": { "id": "42", "name": "Orchard" },
    "locale": "en"
  },
  "url": "/projects/42?tab=overview",
  "version": "build-7183"
}
```

This stripped example omits app-specific shared data. Keep `url` coherent with the browser's path, deployment base and query. A URL fragment does not arrive in an HTTP request.

| Situation | Expected behavior | Failure to catch |
| --- | --- | --- |
| Direct GET | Twig document, entry tags, one JSON script `<script type="application/json" data-page="app">…</script>` and matching root `<div id="app"></div>` or official server-rendered output. Append `X-Inertia` to Vary. | Old v2 root attribute, duplicate JSON on SSR, broken script escaping. |
| Inertia GET | Detect `X-Inertia: true`, return page JSON, JSON content type, `X-Inertia: true`, `Vary: X-Inertia` merged with existing values. Respect status. | Relying on Accept or XMLHttpRequest alone. A visit can advertise HTML. |
| Current component partial | Read `X-Inertia-Partial-Component`, `X-Inertia-Partial-Data` and `X-Inertia-Partial-Except`. Return selected props plus always values such as errors. | A redirected visit to a different component must get a full page. |
| Mutation success | Prefer explicit 303 to a named GET. Convert 302 after PUT, PATCH, DELETE and, for versions supporting it, QUERY to 303. | Repeating a mutation on follow-up. No automatic replay after a transport failure. |
| Empty success | Laravel's reference treats an empty successful 200 in a visit as a return redirect. Choose a safe routable GET. | Accidental redirect of JSON 204, downloads or failed GETs. |
| Validation | Store normalized errors in the session, redirect, return them in `props.errors`. Empty errors and empty bags encode as objects. | A bare 422 returned to an Inertia form, errors in ordinary flash, array-shaped empty objects. |
| GET asset mismatch | For a versioned Inertia GET compare the client value, treating absence consistently with the pinned reference. Return 409 with full `X-Inertia-Location` and current `X-Inertia-Version`. Preserve pending flash/errors. | No `X-Inertia` response header on 409 controls. Never short-circuit a write for stale assets. |
| External/document location | Inertia 409 and `X-Inertia-Location` for a full browser visit. Normal requests get a regular redirect. | Accidentally requesting an HTML-only login screen as a page object. |
| Redirect to a fragment | Current reference uses 409 and `X-Inertia-Redirect` containing the target plus fragment for an internal Inertia redirect, except prefetch. `preserveFragment` has different semantics. | Treating this as an external location or emitting both controls. Verify support in the installed minor. |
| Prefetch | Identify `Purpose: prefetch`. Allow only safe reads. Test session/flash preservation, no user-visible side effects and cache invalidation. | A hover consumes the success message or poisons later navigation. |
| Production failures | A scoped error page for a participating visit should retain its actual 403/404/5xx status. An unmarked route keeps normal Symfony handling. | Leaking traces or attempting to render a failing error component recursively. |

**Caching.** A Vary token distinguishes HTML from page JSON. It cannot safely key all user, partial, locale and validation variants. Default personalized pages and partial JSON to private/no-store. Any public document cache needs separate proof of correct keys and absence of session data. Use a single deterministic release identifier shared by PHP, client assets and SSR. Keep previous hashed chunks available during rollout. Inspect [versioning behavior](https://laravel.com/inertia/docs/asset-versioning) for background visits.

### Prop selection algorithm

If the adapter supplies these semantics, test them through its API. Otherwise reproduce them from the pinned [resolver](https://github.com/inertiajs/inertia-laravel/blob/3.x/src/PropsResolver.php), [partial reload](https://laravel.com/inertia/docs/partial-reloads) and [deferred prop](https://laravel.com/inertia/docs/deferred-props) references.

1. Merge shared and page **descriptors** without evaluating callbacks. Reserve shared keys and reject collisions at generation and development time.
2. Apply filters only on a matching component. For a full visit omit optional values and advertise deferred keys by group. For partial visits parse comma-separated paths into nonempty segments. Select an exact requested branch, descendants of a selected path and ancestors required to reach a selected child. Exclude an exact excluded path and its descendants. Preserve always values. `user` and `username` are different path segments.
3. For small lists use segment-aware comparisons. If a profile justifies it, compile only and except into separate prefix trees and walk each static descriptor once. Never accept a client path as permission to traverse a domain object. A selected callback can return an atomic value. Test nested lazy results against the reference.
4. Evaluate selected values once per request, normalize only those results, then emit the appropriate metadata. A pre-normalized entire DTO can trigger every database call before filtering. Keep expensive work behind an explicit provider. Test with counters.
5. On reload, reset keys from `X-Inertia-Reset` must not keep merge instructions. A deferred group means one additional request, with Symfony boot, session and authorization costs. Group related below-fold values. Avoid independent groups by default.

| Profile | Fields and semantics |
| --- | --- |
| Required for Liaison | Standard page fields, errors/bags, redirect and location controls, asset versioning, partial filtering, flash, shared context, SSR selection and safe first load. |
| High value, verify before promising | `deferredProps`, `rescuedProps`, `sharedProps` for instant visits, history controls `encryptHistory` and `clearHistory`, fragment handling. Top-level `flash` belongs to the current visit and should not reappear via history. |
| Preserve when supported by upstream | `onceProps` and `X-Inertia-Except-Once-Props`, `mergeProps`, `prependProps`, `deepMergeProps`, `matchPropsOn`, `scrollProps`, infinite-scroll intent, `preserveBigIntegers`, `preserveFragment`, `liveProps` and socket IDs. Avoid inventing a Liaison method for each. |
| Separate projects | Real-time transport, Precognition endpoints and DevTools instrumentation. Do not claim them merely because the client has a related API. |

Publish a per-feature matrix for the targeted v3 client and tested adapter pair. A protocol claim must name which optional behavior was verified. Keep sensitive values out of props and remembered data even if history encryption is enabled.

## 8. OpenAPI and client generation

### The decision to make

**Prototype direct Wayfinder-style generation for all three interactions first.** It offers one URL engine, one discovery pass, a small type emitter and no compulsory API infrastructure for a single Vue client. The strongest competing experiment is **a private OpenAPI build artifact plus Hey API**. Favor that route if external consumers, existing schemas, complex DTOs or measured maintenance savings justify it. Neither experiment changes the proposed PHP controller signatures. Pick one normal path before shipping. Do not build an abstraction layer capable of switching between four SDKs.

Think of this as two decisions. The developer-facing API can be Wayfinder-like with either implementation. Internally, the team can emit TypeScript directly or use a portable intermediate schema. A method/URL pair alone gives no proof of the request body or response type.

| Interaction | Authoritative source | Direct generation | OpenAPI-backed generation |
| --- | --- | --- | --- |
| GET project page | Route + concrete page result + `Page` | Typed destination and `ProjectShow` from PHP | Keep the destination in UX Router. Generate the props type from a component schema. No SDK call. |
| POST rename | Route + input mapping + `Action` | Form factory binds `RenameProject` to the action and Inertia | Same factory imports a generated input type. A redirect is a browser effect. Never promise a JSON project response. |
| GET suggestions | Route + mapped query + `SearchResults` | Typed function delegates URL construction to UX Router and calls a single data transport. | Actual OpenAPI operation. Generate the request, response and error types and the SDK method. |
| PATCH JSON preference | Route + input + output and error contract | Same data helper, explicit method and payload. | Actual operation with body, content types and documented statuses. |
| Translation | Symfony translation files | UX Translator | UX Translator. Exporting language catalogs through OpenAPI would duplicate an existing tool. |

OpenAPI can describe HTML, headers, redirects and multiple response media types. A generator cannot deduce a browser visit, partial merge, component swap, error bag, history action or SSR decision from them. An HTTP client following a 303 can end up parsing an HTML document as JSON. This is the reason to keep the boundary explicit.

### A. Direct generation inspired by Wayfinder

Laravel's [main Wayfinder project](https://github.com/laravel/wayfinder) generates route/controller helpers, URL and method values, optional native form variants and supports tree-shaking through specific imports. The [next-generation overview](https://laravel.com/blog/laravel-wayfinder-end-to-end-type-safety-for-php-and-typescript) describes Surveyor for analysis and Ranger for extracting structured metadata before emission. Treat that wider beta as design research. Its Laravel-specific discovery assumptions require a Symfony implementation. Adopt the pipeline. Avoid inferring arbitrary PHP expressions, reading application environment values or walking Doctrine entities.

**Inputs.** Symfony's resolved named routes, explicit interaction markers, mapped controller parameters, DTO return types, Serializer metadata, the public route catalog and actual Vue page files. Extract each once. Generate public names from normalized route names. With `ui_project_rename` produce `projectRename`, with `data_search_projects` produce `searchProjects`. Do not export parallel controller and route aliases. Refactoring a controller class must not affect JS imports.

**An illustrative internal record** for one route, suitable for diagnostics or a fixture. The generator can consume it in memory. An intermediate file is useful only at a real process boundary.

```json
{
  "route": "ui_project_rename",
  "kind": "action",
  "method": "post",
  "pathKeys": ["id"],
  "input": "RenameProject",
  "outcome": "redirect",
  "back": "ui_project_show"
}
```

**Direct frontend output.** A generated module binds the real typed UX `path` and official form helper in the current app. Emit narrow types for query/body/return and literal methods. These are proposed signatures.

```ts
type Id = { id: string }
type RenameProject = { name: string }
type SearchProjects = { q?: string }
type ProjectView = { id: string; name: string }
type SearchResults = { items: ProjectView[] }

function projectShow({ id }: Id) {
  return { method: 'get', url: path('ui_project_show', { id }) } as const
}

function useRename(params: () => Id, initial: RenameProject) {
  const form = useForm<RenameProject>(initial)
  function submit() {
    const target = { method: 'post', url: path('ui_project_rename', params()) } as const
    form.submit(target, { headers: csrfHeaders() })
  }
  return { form, submit }
}

function searchProjects({ query, signal }: { query: SearchProjects; signal?: AbortSignal }) {
  return readJson<SearchResults>(path('data_search_projects', { _query: query }), signal)
}
```

Here `path`, `csrfHeaders` and `readJson` are supplied by the app binding. The proposed `readJson<T>` returns a promise of a discriminated result with data on success or an error on failure. Its generic describes a trusted server result. It cannot prove the response at runtime. Pick one result convention, e.g. a typed success/error union for both experiments. Preserve status, headers and network cancellation. If using the official [useHttp](https://laravel.com/inertia/docs/http-requests) composable instead, instantiate it in setup with the generated data and response generics, never on every keystroke. It offers cancellation, progress and 422 handling. Verify URL handling and its expected error object before choosing it over a small Fetch function. Do not add a cache or a general HTTP client.

The [Inertia Link](https://laravel.com/inertia/docs/links) and [form helper](https://laravel.com/inertia/docs/forms) already accept Wayfinder-compatible objects. Narrow the form entry by generating the endpoint-specific factory. Passing a typed destination into a separately created untyped form does not correlate fields with the route. Avoid `useForm<T>(target, data)` overloads that accidentally opt into validation features. Keep the official form instance intact.

**Costs.** Liaison owns representation of PHP types, TS escaping and names, serializer parity, handling of nontrivial inputs, status unions and SDK call sites. Make the supported type subset explicit. If the generator needs arbitrary schema composition, multiple languages, validation keyword mapping or a new type system, the direct option has lost its simplicity advantage. Consider [Spatie TypeScript Transformer](https://spatie.be/docs/typescript-transformer/v3/installation) as an emitter benchmark. Check Symfony metadata parity and dependencies before selecting it. It cannot supply Inertia semantics by itself.


### B. OpenAPI as a build artifact

The portable approach has two layers. Generate an [OpenAPI document](https://spec.openapis.org/oas/v3.1.1.html) for actual JSON operations plus reusable schemas. Keep a **small private mapping** of route name, interaction kind, HTTP method, component, SSR, and references to input/output schemas. Only the PHP command needs the full mapping. Emit minimal frontend bindings and erase type-only imports. A public API export, if later needed, has its own allowlist. It must not include unused page models.

```yaml
openapi: 3.1.0
info: { title: Projects UI, version: 1.0.0 }
paths:
  /data/projects:
    get:
      operationId: searchProjects
      parameters:
        - name: q
          in: query
          required: false
          schema: { type: string, default: '' }
      responses:
        '200':
          description: Visible projects
          content:
            application/json:
              schema: { $ref: '#/components/schemas/SearchResults' }
        '422':
          description: Invalid query
          content:
            application/json:
              schema: { $ref: '#/components/schemas/ValidationProblem' }
components:
  schemas:
    ProjectView:
      type: object
      required: [id, name]
      properties:
        id: { type: string }
        name: { type: string }
    SearchResults:
      type: object
      required: [items]
      properties:
        items: { type: array, items: { $ref: '#/components/schemas/ProjectView' } }
    ValidationProblem:
      type: object
      required: [errors]
      properties:
        errors: { type: object, additionalProperties: { type: string } }
    ProjectShow:
      type: object
      required: [project]
      properties:
        project: { $ref: '#/components/schemas/ProjectView' }
    RenameProject:
      type: object
      required: [name]
      properties:
        name: { type: string, minLength: 1, maxLength: 120 }
```

This is an illustrative generated artifact with a minimal error profile. PHP remains the source. Add the actual application statuses and content types. `ProjectShow` and `RenameProject` have no public operation pointing to them. Test preservation of such unreferenced schemas. Do not invent a fake endpoint to force code generation. Avoid nesting private metadata in standard fields. If a single build file is important, a namespaced `x-liaison` extension is possible, but generic clients will ignore it and pruning may remove referenced types.

#### Producers

**Symfony first.** [JsonSchema](https://symfony.com/doc/current/components/json_schema.html) was introduced in Symfony 8.2. The [standalone 8.2.0 package](https://packagist.org/packages/symfony/json-schema) lists PropertyInfo `^7.4|^8.0` and TypeInfo `^7.4.6|^8.0.6`. This makes a mixed-component experiment credible, subject to an installation test. A 7.4 Flex app may restrict component versions, especially with `extra.symfony.require`. Try the untouched application constraint before selecting it. Do not demand that consumers relax their Symfony pin. Test both a full web skeleton and a minimal app. Do not assume 8.2's FrameworkBundle wiring exists in 7.4.

```php
use Symfony\Component\JsonSchema\{Configuration, Dialect, Direction, SchemaDocument, SchemaGenerator};
use Symfony\Component\TypeInfo\Type;

$generator = SchemaGenerator::create();
$document = new SchemaDocument();
$output = new Configuration(dialect: Dialect::openApi31(), direction: Direction::Output);
$input = new Configuration(dialect: Dialect::openApi31(), direction: Direction::Input);
$show = $generator->generate(Type::object(ProjectShow::class), $output, $document);
$rename = $generator->generate(Type::object(RenameProject::class), $input, $document);
$definitions = $document->getDefinitions();
```

Use the application's configured metadata, converters, groups and validation context in the real service. This standalone sketch exercises the producer API. Use each schema's `getRoot()` and the shared definitions. Do not embed a document with its own `components` inside a property or flatten recursive references. Definitions can vary by direction and group. Map public names deterministically, detect collisions and update reference targets together. The component knows JSON Schema 2020-12 and OpenAPI 3.0/3.1 dialects. It does **not** by itself supply the complete path, HTTP status, auth and operation catalog. Liaison would still own those for its limited route kinds.

**NelmioApiDocBundle.** [5.14.0 metadata](https://packagist.org/packages/nelmio/api-doc-bundle) declares Symfony 7.4 and 8.x compatibility. It is a third-party bundle hosted in Symfony's docs. Its [Symfony attribute support](https://symfony.com/bundles/NelmioApiDocBundle/current/symfony_attributes.html) can infer inputs from `MapQueryString`, `MapQueryParameter`, `MapRequestPayload` and other mapping attributes. Its [model integration](https://symfony.com/bundles/NelmioApiDocBundle) can describe response DTOs and groups. Neither a generic `JsonResponse` signature nor a redirect tells it the correct JSON model. Confirm response inference with fixtures. Use explicit OA response metadata for existing APIs or one build-time describer using the declared DTO. Do not require a separate PHP class name, OpenAPI annotation and Liaison output annotation for the same fact.

A minimal isolated build fixture using [areas](https://symfony.com/bundles/NelmioApiDocBundle/current/areas.html), [configuration](https://symfony.com/bundles/NelmioApiDocBundle/current/configuration_reference.html) and the [dump command](https://symfony.com/bundles/NelmioApiDocBundle/current/commands.html) could use the following.

```yaml
nelmio_api_doc:
  type_info: true
  operation_id_generation: no_prepend
  areas:
    default:
      name_patterns: ['^data_']
      path_patterns: ['^/data(?:/|$)']
```

```sh
php bin/console nelmio:apidoc:dump --format=json > var/liaison/openapi.tmp.json
```

- Make the temporary directory first. Validate the output and operation allowlist before replacing a good file. Use a separate area in existing apps. Inspect the installed command's help for area selection. Do not override an existing API's default configuration or expose documentation routes in production.
- Nelmio's documented default `always_prepend` changes operation names. `no_prepend` preserves explicit IDs. It does not derive `searchProjects` automatically from our naming convention. Set or normalize the operation ID once and make duplicates fatal. A prefix filter alone is insufficient. Verify exact equality with the approved endpoint set.
- Set `type_info` deliberately. Enable `use_validation_groups` only if model groups select corresponding validation groups. Inspect invalidation and requiredness on real input/output examples. Test `#[SerializedName]`, enums, nested DTOs and name conversion. See [model aliases](https://symfony.com/bundles/NelmioApiDocBundle/current/alternative_names.html) and [property/type describers](https://symfony.com/bundles/NelmioApiDocBundle/current/customization/type_describer.html).
- Prove registration of component-only page and form models with the installed tag's public model registry or describer. Aliases alone may not cause an otherwise unreferenced model to be emitted. If this requires private service calls or duplicate DTO traversal, limit Nelmio to real APIs. Do not run Symfony JsonSchema and Nelmio over the same types and merge by short name.
- Inspect the actual exported dialect. Use its matching generator support. Changing only the `openapi` version string cannot translate nullable types, `$ref` siblings, examples and other schema differences.

**API Platform.** For an application already using it, [export the real schema](https://api-platform.com/docs/core/openapi/) with `php bin/console api:openapi:export --output=var/liaison/openapi.json`. Its tag filters and [input/output DTOs](https://api-platform.com/docs/core/dto/) can define the relevant subset. Inspect actual formats such as JSON-LD and collection envelopes. The current docs describe 3.2.0 output and a legacy 3.0 switch. Check consumer support first. Adopting the entire resource framework purely to type an Inertia app would change controller conventions and package scope.

#### Consumers

| Candidate | Strength | Practical risk | Decision |
| --- | --- | --- | --- |
| [Hey API](https://heyapi.dev/docs/openapi/typescript/get-started) | Typed named operations, generated Fetch client, extensible plugins, error types and optional validators. | More generated runtime, generator version churn and operation naming. | Preferred SDK experiment for real JSON endpoints. |
| [openapi-typescript](https://openapi-ts.dev/introduction) + [openapi-fetch](https://openapi-ts.dev/openapi-fetch/) | Declaration output and a small typed client. [Root types](https://openapi-ts.dev/cli) may fit SFCs more naturally than indexed access. | Path literals at call sites or one extra layer of named bindings. | Best control for byte cost and declaration quality. |
| [Orval](https://github.com/orval-labs/orval) | Generated clients and query integrations for applications already using that style. | A cache, hooks and invalidation can duplicate Inertia state. | Evaluate only for an existing API-first client. |
| Direct | Fully aligned with Symfony URL context, narrow signatures and no generated JSON runtime for page-only sites. | All type mapping and transport edge cases become Liaison's responsibility. | Starting choice for this package, subject to fixture results. |

**Hey API configuration experiment.** Pin the exact dev dependency as [its installation guide](https://heyapi.dev/docs/openapi/typescript/get-started) recommends. Drive it from a local immutable file. No running server, remote service, code generation during page loads or unpinned `npx` downloads.

```ts
// openapi-ts.config.ts
import { defineConfig } from '@hey-api/openapi-ts'

export default defineConfig({
  input: 'var/liaison/openapi.json',
  output: 'assets/generated/api',
  parser: { filters: { orphans: true } },
  plugins: [
    '@hey-api/typescript',
    '@hey-api/client-fetch',
    { name: '@hey-api/sdk', operations: { strategy: 'flat' } },
  ],
})
```

Run `pnpm exec openapi-ts` after PHP generation. Check [configuration](https://heyapi.dev/docs/openapi/typescript/configuration), [orphan filtering](https://heyapi.dev/docs/openapi/typescript/configuration/parser), [flat SDKs](https://heyapi.dev/docs/openapi/typescript/plugins/sdk) and [output layout](https://heyapi.dev/docs/openapi/typescript/output) on the pin. The orphan option preserves unused definitions when applying filters. Restrict the input first. Without that boundary it can ship internal types. Check that the generated module exports the exact aliases consumed by SFCs. If required, emit a small type-only re-export file, never hand-edit generated files.

Configure the [Fetch client](https://heyapi.dev/docs/openapi/typescript/clients/fetch) once per browser app, or per request if ever used in SSR. Use same-origin URLs and the application's deployment base, pass an AbortSignal and align JSON error handling. Generated operations own their URL when this experiment is selected. Do not pass an already interpolated UX route into a second template interpolator. Prefer unlocalized, same-origin paths for JSON. If the application requires localized hosts, prove parity with Symfony or keep those routes out of the SDK.

[Zod generation](https://heyapi.dev/docs/openapi/typescript/plugins/zod) and [TanStack Query plugins](https://heyapi.dev/docs/openapi/typescript/plugins/tanstack-query) are separable. Generating schemas alone does not run validation. Explicitly enable SDK validators if selected. Start with response validation in tests and development on fragile endpoints. Only add production runtime cost where the trust boundary justifies it. Never silently turn date strings into Date instances or introduce query caching in one generator branch.

**Maintenance comparison.** Count application annotations, handwritten lines required to support the same shapes, number of processes, regenerated diff size, CI time, cold import bytes, quality of type errors and output when a route is removed. Require a second consumer or lower total maintenance to prefer OpenAPI in a page-heavy app. An existing reliable public specification changes that calculation immediately.


## 9. The type contract

**Source of truth is the JSON the application actually sends and accepts.** Reflection supplies a candidate shape. The [Serializer](https://symfony.com/doc/7.4/serializer.html), [PropertyInfo](https://symfony.com/doc/7.4/components/property_info.html), TypeInfo, validation groups and normalization context determine whether that shape is honest. Require simple transport DTOs. Avoid serializing a managed entity with relationships, computed getters or conditional fields.

| PHP or wire case | TypeScript policy | Proof |
| --- | --- | --- |
| String, bool, bounded int, finite float | Corresponding primitives. Check input coercion, especially query and multipart. | Reject invalid numeric forms and non-finite output. |
| Public identifier, decimal money, arbitrary precision integer | Canonical string. Never invent `number` from a digit-only route requirement. | Round-trip a value above 2^53. Inertia's BigInt opt-in is a separate wire format. |
| Nullable property | `T \| null` when the key is present. | Test null separately from omission. |
| Optional input, defaulted constructor parameter | `key?: T` when omission is accepted. Defaults alone do not make a serialized output key optional. | Cover missing, explicit null, blank and false. |
| Backed enum | Union of serialized literal values. | Enumerate cases. Reject ambiguous unbacked enums without an explicit representation. |
| `list<T>` and nested DTO | `T[]` and named object aliases. PHPDoc can supply element types. | Reindex lists. Sparse integer keys serialize differently. |
| String-keyed map | `Record<string, T>` only for actual JSON objects. | Empty maps must encode as `{}`. Numeric-looking keys deserve a fixture. |
| Date, UID, value object | Use the configured wire string or explicit projected DTO. Define timezone, precision, and format. | Compare actual normalized output, including SSR hydration. |
| Serializer aliases, groups, ignored properties | Model input and output separately, keyed by representation context. | Constructor names alone are insufficient. Compare normalized samples and ensure hidden fields are absent. |
| Deferred data | `field?: T` until loaded. Include nullable only when the resolved value can be null. | Test first visit, successful reload, failed group and a component change. |
| Multipart upload | Browser File input only in the upload-specific contract. Output is ordinary metadata. | A real upload through the lowest supported HttpKernel. |
| Mixed, untyped array, dynamic shapes, intersection, custom normalizer or recursive relation | Fail with a precise diagnostic when a safe mapping is unknown. Require an explicit boundary DTO. | No silent `any`, deep object walks or circular export expansion. |

### Representing deferred values without losing the DTO contract

A common failure is to type a slow array as a Closure in PHP and generate a function type in Vue, or to compute the entire object before the partial filter runs. Prototype a single typed descriptor such as the following. This is a proposed helper only if the chosen adapter cannot preserve a generic result type itself.

```php
final readonly class ProjectOverview
{
    /** @param Deferred<list<ActivityView>> $activity */
    public function __construct(
        public ProjectView $project,
        public Deferred $activity,
    ) {}
}
```

The controller constructs the descriptor with a provider such as `Deferred::of(fn () => $feed->forProject($id))`. The generator unwraps the element type and emits `activity?: ActivityView[]`. The renderer passes the unevaluated callback to the adapter's deferred primitive. Only the selected callback normalizes the result through the same serialization policy as ordinary props. The provider runs on a subsequent authorized request, so it must be reconstructible from the URL and requesting user. Never persist closures across requests. A missing value before resolution and a resolved empty list have different meanings. Check the descriptor and resolved output separately. If TypeInfo cannot reliably recover the element type from the chosen PHPDoc convention, stop generation rather than guessing.

### Generation algorithm and failure behavior

1. **Discover.** Boot the consuming kernel in the intended environment after routing is current. Resolve class methods and invokable controllers. Use `Route::compile()` and the final route metadata for variables, defaults and requirements. Do not regex-parse PHP or recreate Symfony matching. The marker determines kind. The public allowlist determines export. Flag a marked navigation route missing from the UX dump.
2. **Validate.** Require a stable route name, one unambiguous method after normalizing GET/HEAD, one mapped query/body per supported role, and one concrete success shape. Group localized variants by the canonical route. Reject incompatible methods across variants, route aliases that collide, TS reserved words after conversion, ambiguous paths and an action back route whose required keys cannot be supplied.
3. **Project.** Traverse only public DTO roots. For each type use the identity tuple of fully qualified class, type arguments, direction, format, groups and normalization policy. Memoize complete nodes and mark in-progress nodes while traversing. Detect a cycle by encountering an in-progress node. Emit the full property path in diagnostics. The graph walk is linear in distinct nodes and edges before sorting. Avoid a whole-project class scan.
4. **Emit.** Produce small named TS types and stable route bindings or the private OpenAPI artifact and SDK. Escape all PHP names, literals and documentation before emitting code. Never concatenate untrusted route values into source. Sort maps by stable identifiers. Preserve semantic order for lists, groups and ordered unions. Exclude timestamps, machine paths and transient versions.
5. **Verify the SFC boundary.** Verify path case, extension, existence and uniqueness on a case-sensitive filesystem. Generate a type-only fixture importing each SFC. Check expected public prop keys, missing required keys, nullability and assignment in both directions after excluding Vue's own attributes, listeners and defaults. Compile a real `defineProps<ProjectShow>()` page with `vue-tsc` **and** Vite. Validate the pairing even if the developer accidentally imports another page's type. Structural equality cannot distinguish two truly identical shapes.
6. **Write atomically.** Use [Filesystem::dumpFile](https://symfony.com/doc/7.4/components/filesystem.html) for individual files, stage multi-file generation and publish a manifest last. Lock concurrent writers, skip unchanged bytes and remove only files owned by the previous successful manifest. Keep the last good output on error. Refuse to delete hand-written files.
7. **Regenerate.** One explicit PHP exporter with deterministic exit codes, a thin pnpm orchestration command and an optional dev watcher. Watch PHP DTOs, attributes, route imports, serializer/translation config, SFC additions/removals and dependency locks. Coalesce bursts. Exclude generated directories. Start with full generation and content comparison. Add reverse dependency indexing only when measured delays justify it. Dev failure should show a file, key, reason and correction in the terminal or Vite overlay.

[Vue's SFC macro](https://vuejs.org/api/sfc-script-setup.html) resolves types through the compiler's AST capabilities. Prefer a named, importable object shape over a deeply conditional generic or `components['schemas'][...]` directly in `defineProps`. A successful TypeScript type check alone does not demonstrate SFC compilation. Use [InertiaConfig module augmentation](https://laravel.com/inertia/docs/typescript) for shared props and flash types where applicable. Include the declarations in tsconfig and make them a module with an import. Do not augment page-specific fields into every page.

**Diagnostics should name the consumer.** For example, identify `ui_project_show → Projects/Show.vue → ProjectShow::$members`, explain that bare `array` has no element type and suggest `@var list<MemberView>`. An endpoint removed from PHP should fail the next TS build at the Vue import. A missing page file should fail generation before deployment.

### What was tested during research

A local handwritten declaration probe ran with TypeScript 5.9.3 using `--strict --noUncheckedIndexedAccess --exactOptionalPropertyTypes --noEmit`. The good calls compiled. Removing expected-error directives produced seven independent failures for missing ID, numeric ID, wrong form field, wrong query field, explicit undefined, unknown output property and an action passed to a GET-only destination. The probe used a narrowed test signature for the link. The official Link supports additional methods. The Inertia/Vue integration still needs a real application fixture.

An extra property carried through a variable was accepted by structural typing. Enforce the application's extra-field policy at the DTO boundary. Use `satisfies` for literals where useful. Do not describe TS as runtime validation.

Two local serialization checks demonstrated why parity fixtures matter.

| Probe | Observed result | Consequence |
| --- | --- | --- |
| PHP 8.5 `parse_str` on `tag=a&tag=b` and `tag[]=a&tag[]=b` | First kept only `b`, second preserved both. | OpenAPI's common repeated-key serialization can differ from PHP. Specify a serializer or restrict array queries. |
| PHP `json_encode([])` and `json_encode((object) [])` | `[]` and `{}` | Assert JSON kinds before decoding into associative arrays. |
| Node JSON parsing of numeric and quoted `9007199254740993` | Numeric value became `9007199254740992`. String stayed exact. | Use strings for IDs across props, params, responses and form submissions. |

## 10. Routing and translation

### One URL generator per navigation

[Symfony UX Router](https://symfony.com/bundles/ux-router) exports selected routes and TS definitions. No route is exposed by default. Use a narrow positive pattern for the fixture or an explicit route `expose` option in an existing app. Keep the existing app's exposure policy. A visible route is discoverable by anyone and still needs server authorization.

```yaml
# Direct-generation fixture. The SDK experiment can omit data_*.
ux_router:
  routes: ['ui_*', 'data_*']

ux_translator:
  domains: ['ui']
```

```ts
import { createRouter } from '@symfony/ux-router'
import { routes, defaultLocale } from '../var/routes/index.js'

const { path } = createRouter({ routes, defaultLocale, context: { baseUrl: basePath } })
const href = path('ui_project_show', {
  id: '42',
  _query: { tab: 'overview' },
  _fragment: 'activity',
})
```

The example assumes an app entry in `assets/`. Confirm the public context option names for locale, scheme, host, port and base path on the selected release. Supply request-local values in SSR. Prefer explicit locale on localized routes. Never install fake browser globals in a Node worker. Compare output to [Symfony's UrlGenerator](https://symfony.com/doc/7.4/routing.html) on the same fixtures, including an application behind a base path, nondefault port, locale changes, optional defaults, Unicode, encoded slashes, empty values, query arrays and fragments. Host-changing links, signed URLs and externally supplied URLs should come from the server or use a document visit.

UX Router can check route names and parameters. It does not infer a body from a controller argument or guarantee every PCRE requirement works in JavaScript. Keep the query under `_query` to avoid collisions. Determine body/query types from explicit DTOs. Avoid multiple overloads for positional parameters, scalar model objects and arrays. Choose a named params object. The exported route table is bundled together, even when individual generated helpers tree-shake. Measure the allowlist size separately from helper code.

### One translation catalog

[Symfony Translation](https://symfony.com/doc/7.4/translation.html) files remain authoritative. [UX Translator](https://symfony.com/bundles/ux-translator) generates keys, domain, locale and interpolation parameter declarations. Restrict its default export of all domains, for example to `ui` and, if needed, a narrowly selected client-facing key set. Preserve ICU strings in the same resources. Use raw translation text through Vue text interpolation.

```ts
import { createTranslator } from '@symfony/ux-translator'
import { loadTranslations } from '../var/translations/loader.js'

async function translatorFor(locale: string) {
  const catalog = await loadTranslations(locale)
  return createTranslator({ ...catalog, locale })
}
```

The [3.9 locale loader](https://symfony.com/bundles/ux-translator#loading-only-the-translations-of-the-current-locale) loads a locale with fallback messages. A translator built with one locale cannot switch to an unloaded catalog by a setter alone. Use one explicit server locale for routing, translator and HTML `lang`. Convert Symfony locale form to the appropriate language tag for HTML. For the first release treat a locale change as a normal document visit. This gives a clean history and layout boundary with no transient wrong language. If later adding an in-place switch, fetch the catalog first and atomically replace both contexts. Test an unsupported regional locale and fallback.

Run `php bin/console ux:router:warm-cache` and `php bin/console ux:translator:warm-cache` before compiling TypeScript. Keep their declaration files in build stages. Do not reparse translation YAML in a second generator. Test key, domain and placeholder errors at compile time, plus plural categories, ICU dates, number formatting and fallback in browser and SSR. Cross-locale completeness requires a catalog check beyond TS. Compare timezones and ICU availability to prevent hydration text differences.


## 11. Forms and data

### Stateless CSRF using Symfony's Fetch Metadata support

**Default for browser writes.** Use Symfony Security CSRF with a dedicated stateless token ID and the existing `SameOriginCsrfTokenManager`. Symfony merged [Sec-Fetch-Site support into 7.4](https://github.com/symfony/symfony/pull/62077). The [security overview](https://symfony.com/blog/hardening-symfony-recent-security-improvements), [7.4 CSRF guide](https://symfony.com/doc/7.4/security/csrf.html), [manager source](https://github.com/symfony/security-csrf/blob/8.1/SameOriginCsrfTokenManager.php) and [configuration reference](https://symfony.com/doc/7.4/reference/configuration/framework.html) should be read together. Confirm behavior against the actual installed patch versions. Some narrative docs emphasize Origin/Referer without describing the newer Fetch Metadata branch.

```yaml
# Example for a host already using these three standard IDs.
# Preserve the host's actual list and append liaison.
framework:
  csrf_protection:
    stateless_token_ids: ['submit', 'authenticate', 'logout', 'liaison']
```

1. Require the Symfony CSRF component and configured manager for marked cookie-authenticated mutations. Keep `#[IsCsrfTokenValid('liaison', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]` on action and JSON write methods as in section 3. Check for the expected protection during generation and linting. Preserve any stronger existing application policy. Never switch logout or login settings automatically.
2. Render the configured Symfony stateless token value in the document once, e.g. `<meta name="liaison-csrf" content="{{ csrf_token('liaison') }}">` in an autoescaped Twig shell. The manager returns its configured marker for a stateless ID in the inspected implementation. It expects a valid token argument even when verifying origin. Do not hardcode a marker or create a session token on every request.
3. The form binding and selected JSON transport read the document value only when making same-origin, unsafe browser requests. Send it as the configured attribute input header. Keep it out of query strings, page props, server renderer payloads and generated models. The marker is public. Symfony verifies origin independently. The browser supplies `Sec-Fetch-Site`. Never manufacture it in application JS. The security decision is Symfony's.
4. With Fetch Metadata present, the inspected manager checks for `same-origin`. Sibling subdomains classified as `same-site` are distinct origins. With the header absent the manager can use Origin/Referer and its configured double-submit policy. With no valid evidence reject. Do not implement an unconditional allow for old browsers. Set trusted proxies and hosts for accurate origin resolution, use HTTPS and preserve Fetch Metadata through the proxy.
5. The controller attribute's header source and the framework's `check_header` double-submit setting have different jobs. A custom header carrying the marker does not itself implement double-submit. Leave the host's double-submit policy intact. The Inertia client's Laravel cookie/header defaults are not a Symfony integration.
6. **Mixed-app gate.** Symfony can remember which checks previously succeeded in an existing session. A Twig login or Symfony form using double-submit followed by a marker-only Vue submission may fail under downgrade protection. Prove this flow in a browser. Where double-submit is in use, integrate Symfony's [stateless CSRF JavaScript behavior](https://symfony.com/doc/7.4/security/csrf.html#stateless-csrf-tokens) consistently for programmatic writes, including JSON, and test the actual configured names. Do not weaken the host checks or silently retry with another scheme. Treat compatibility here as a release criterion.
7. Classify a CSRF rejection as an authorization failure with an actionable recovery path. Never convert it to a field error or retry an unsafe action automatically. Enforce authentication, voters and validation independently. No state-changing GET, HEAD or prefetch. A stateless CSRF decision does not imply a stateless firewall, sessionless flash errors or authenticated identity.

This approach requires no custom Fetch Metadata firewall or JavaScript token generator for the origin-only case. Review [MDN header semantics](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Sec-Fetch-Site), [OWASP's CSRF guidance](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html) and [Symfony proxy configuration](https://symfony.com/doc/7.4/deployment/proxies.html) when building the fixture.

### Form submission and error algorithm

- Prefer `#[MapRequestPayload]` with a dedicated input DTO and Symfony Validator. For a page query use `#[MapQueryString]`. Symfony 7.4 defaults failed payload validation to 422 and query validation to 404. Set the intended status explicitly for JSON queries. Mapping errors occur before the method body. Plan for HTTP exceptions wrapping validation exceptions.
- On a **marked redirecting action**, catch only known input violations. Normalize the field path, retaining the first translated message per field. Convert `items[0].name` to `items.0.name`, keep a documented form-level key for class violations and respect serialized names. Preserve a deterministic order. Never flash secrets, passwords, uploaded files or a whole request body.
- Prefer the explicit back route plus matched parameters. Retain safe filters where the original page matters. A previous URL must be a validated local application target. Without a legal GET target fail clearly instead of redirecting to the mutation URL. Scope flash/errors to the intended page and error bag. Preserve them through intermediate redirects and version reloads. Avoid destructive reads during prefetch. Test concurrent tabs.
- The next GET includes `props.errors` even for partials. Follow [Inertia's bag rules](https://laravel.com/inertia/docs/the-protocol). When the default bag exists, a requested bag name wraps it, otherwise expose it unwrapped. When only named bags exist, keep their names. The [form helper](https://laravel.com/inertia/docs/validation) handles its own errors. Do not introduce global form state.
- A successful action returns a named GET redirect and optional top-level flash. Validation errors are not flash toasts. Respect Inertia's preserve-state behavior. Reset transient inputs on success. Use pending state to disable duplicate submissions and actual server-side idempotency when the business operation requires it.
- Distinguish invalid JSON (400), unsupported media (415), authorization/CSRF (403), not found (404), business conflict (409) and genuine input validation. A business conflict must not be encoded as an Inertia navigation control. Handle invalid GET filters with a typed page error or a canonical valid redirect with loop prevention.
- Keep existing [Symfony Forms](https://symfony.com/doc/7.4/form/direct_submit.html) usable. A controller can call `submit()`, validate and map `FormErrorIterator` paths into the same result. Dynamic event subscribers, transformation, unmapped fields and choices make arbitrary FormType inference unreliable. Type a dedicated input DTO. Avoid form rendering or constraint inference as a new subsystem.
- Use Inertia's [FormData conversion](https://laravel.com/inertia/docs/file-uploads). Prefer a real POST for files. In 7.4 use [MapUploadedFile](https://symfony.com/doc/7.4/controller.html) or the host Form component. [Mapping files directly via MapRequestPayload arrived in 8.1](https://symfony.com/blog/new-in-symfony-8-1-improved-request-payload-mapping). Do not globally enable HTTP method override. Test existing override allowlists and actual multipart parsing before supporting another method.

### Typed data fetching

| User intention | Primary primitive | What happens after success |
| --- | --- | --- |
| Navigate, paginate, filter or sort bookmarkable content | Inertia GET via typed route, optionally `only`, replace and preserve scroll for transient filter edits | URL and authoritative page props change. Back and refresh still work. |
| Update business state and show the result page | Endpoint-bound Inertia form | Symfony redirects to the GET. Server recomputes relevant data. |
| Read suggestions or auxiliary content without a visit | One generated typed JSON query | Local component state changes. No Inertia headers, visit, history or automatic reload. |
| Toggle an independent preference in place | Typed JSON mutation, same CSRF policy | Use its returned value. Explicitly reload affected page keys if needed. Avoid two sources of truth. |

Model the JSON outcome as success data or a documented error with a status. Preserve empty 204, invalid content type and transport failure separately. Symfony's default error representation may differ from the `{ errors: ... }` assumed by a client. Bind a documented error serializer only to the selected endpoints and verify actual response bytes, including login expiry. Never cast an HTML login response to the success type.

For search, debounce user input, cancel the previous request, increment a monotonically increasing request ID and publish a response only if its ID is still current. Cancel on unmount. Treat cancellation separately from failure. Avoid debouncing navigation that the user explicitly requested. Do not reuse requests across users or SSR renders. Prefer no persistent cache initially. Later, if necessary, deduplicate identical in-flight safe reads within a component using a stable key of method, normalized URL, locale and authorization context. Clean up after settlement. Writes never join that map.

## 12. Rendering and performance

### The rendering decision

| Request | Server output | Browser behavior |
| --- | --- | --- |
| Document, ordinary page | Twig shell, assets, serialized page | Vue mounts in empty root. |
| Document, SSR-enabled page, healthy renderer | Same page plus server-rendered head and body | Vue hydrates using the initial props. No duplicate data load. |
| Document, opted-in page, SSR unavailable | Standard client-render shell, logged failure and metric | Normal mount. Never hydrate an empty fallback as if SSR succeeded. |
| Inertia visit to either page | Page JSON only, except protocol control responses | Resolve the requested SFC and update the app, retaining compatible layouts. |
| Back/forward | Client restoration when possible, real document on a fresh load | Preserve expected scroll, state and focus. Recheck sensitive state across logout. |
| Twig page, download, external host or locale switch | Ordinary browser navigation | Use a real anchor, outside Inertia's visit lifecycle. |

The condition is `main document GET && page.ssr && renderer available`. A global deployment setting can disable the renderer, never force every page into SSR. SSR is a first-document property. A later client visit to the same component does not contact Node. A client-rendered page is not a no-JS MPA. SSR supplies initial readable HTML, but interactive forms still require hydration unless separately designed with HTML actions. Keep a Twig route for use cases requiring full progressive enhancement.

### Vue assembly, layouts and chunks

Use [Reprise](https://symfony.com/bundles/reprise) to own the client entry, HMR and Twig's `reprise_entry_link_tags('app')` and `reprise_entry_script_tags('app')`. Add the official Vue plugin. Keep the SFC glob in the application, since [Vite glob imports](https://vite.dev/guide/features.html#glob-import) are evaluated relative to the importing module and require literal patterns. Export a small resolver from the package accepting this map.

```ts
const pages = import.meta.glob('./pages/**/*.vue')

async function resolve(name: string) {
  const key = './pages/' + name + '.vue'
  const load = pages[key]
  if (!load) throw new Error('Missing Liaison page ' + name)
  return load()
}
```

- Validate component IDs at build time and only index the known map. [Lazy page imports](https://laravel.com/inertia/docs/code-splitting) allow route-specific JS and CSS. Avoid eager barrels, eager glob imports and app-wide imports of chart libraries, editors or the entire SDK. Shared layouts are statically imported by the pages using them. Let Vite extract common chunks.
- Use [persistent layouts](https://laravel.com/inertia/docs/layouts) via `defineOptions({ layout: AppLayout })` or an ordered layout array for nesting. Use stable imported component identities and one default layout policy. Keep page-level resources in pages and persistent elements in layouts. Avoid keying the layout by URL. Verify attaching a different layout actually unmounts the old one.
- Use [Head](https://laravel.com/inertia/docs/title-and-meta), [scroll handling](https://laravel.com/inertia/docs/scroll-management) and [remembered state](https://laravel.com/inertia/docs/remembering-state) from Inertia. Test modifier-click, open-in-new-tab, fragments, keyboard navigation, focus after page changes, history restoration and scroll regions. Preserve filter input focus on partial reloads. Update title and announce major page changes accessibly.
- Resolve the page chunk and the locale catalog in parallel before mounting. Install the request-specific typed router and translator via Vue provide/inject. Verify the Inertia `withApp` and `setup` paths on the chosen version. The inspected [Vue bootstrap](https://github.com/inertiajs/inertia/blob/3.x/packages/vue3/src/createInertiaApp.ts) invokes `withApp` synchronously. Finish async initialization before it runs. A custom setup must correctly select mount or hydration and install Inertia's plugin.

### SSR integration experiment

Use the [Inertia SSR guide](https://laravel.com/inertia/docs/server-side-rendering), [Vue SSR guidance](https://vuejs.org/guide/scaling-up/ssr.html) and [Vite SSR integration](https://vite.dev/guide/ssr.html). Favor the official renderer with `createInertiaApp`, `@inertiajs/vue3/server`, Vue `createSSRApp` and `renderToString`. Use the actual pinned import signatures. Test the official `@inertiajs/vite` integration against Reprise. Its Laravel-oriented examples do not establish Symfony dev-server discovery. If unsuitable, keep one explicit SSR entry and separate server build outside the public directory. Ship one documented configuration.

1. Symfony authorizes and assembles the same page object used for a visit. Resolve the public base URL and locale once. Send only required serialized data to a trusted internal renderer using the adapter gateway or [Symfony HttpClient](https://symfony.com/doc/7.4/http_client.html). Use a configured local destination, a bounded connect/total duration and no external redirects.
2. Node creates a fresh Vue app, router, translator and any reactive state per request. Share immutable imported code only. Ensure server and browser agree about timezone, language, route context, feature flags, random IDs and HTML structure. Browser-only dependencies load on mount. Test concurrent requests with interleaved async components, not just sequential requests.
3. Reuse the official head/body output. The [Vue adapter source](https://github.com/inertiajs/inertia/blob/3.x/packages/vue3/src/createInertiaApp.ts) recognizes the server-rendered marker. Do not insert another root or JSON script. For a custom shell, encode JSON with throwing errors and HTML-safe escaping including `JSON_HEX_TAG`. A literal closing script sequence must not escape the JSON block. Respect CSP nonces and never mark user strings as trusted HTML.
4. Timeout, invalid response, missing build or render exception should produce one diagnostic and CSR fallback in production. Fail SSR tests loudly in CI. Watch renderer health and version match. A deploy must switch browser assets, contract version, PHP and renderer together. No retries on the first-paint path. No public renderer endpoint or per-user HTML cache by default.

### Performance strategy

Start with the vanilla Inertia/Vue fixture as a control. Optimize the critical path evidenced by the waterfall. Use [Core Web Vitals](https://web.dev/articles/vitals) and custom timing marks. The old TTI number alone hides long main-thread tasks and late hydration.

| Question | Measurement or guard |
| --- | --- |
| Is first load usable? | Record TTFB, LCP, root mounted/hydrated, first successful scripted interaction and long tasks. Aim for field p75 LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1. Lab runs are proxies. |
| Is client navigation fast? | Record click to data, chunk-ready, DOM commit and next paint for cold and warm routes. Compare a lightweight page and a heavy editor on a throttled mobile profile. |
| Does SSR help? | Compare matched CSR/SSR payloads, TTFB, first useful text, interactive time, CPU and p95 renderer latency. Enable only where benefit exceeds cost. |
| Is code split honestly? | Assert no editor or unrelated page CSS on the list route, no other full locale, one Vue runtime and no JSON SDK on a page-only route. Report compressed bytes by chunk, plus parse/execute cost. |
| Is data split honestly? | Count queries for full, partial and deferred requests. A skipped provider has zero calls. A hydrated page must not fetch its initial data again. Measure payload and session lock time. |

**Optimization order.** First trim props, eliminate N+1 queries and defer below-fold data. Then remove eager dependencies and load current locale plus page concurrently. Next evaluate current-page CSS and JS hints. Reprise's [entry files and manifest](https://symfony.com/bundles/reprise) are distinct from [Vite's chunk graph](https://vite.dev/guide/backend-integration.html). Do not assume the flat asset map supplies dynamic chunk dependencies. Prove whether a separate Vite client manifest or [SSR manifest](https://vite.dev/guide/ssr.html#generating-preload-directives) can coexist before creating another plugin.

For a measured initial CSS flash or JS waterfall, map the current SFC to its client chunk. Traverse static imports with a visited set, collecting CSS in deterministic dependency order and only needed modulepreloads. Exclude unrelated dynamic imports. Deduplicate Reprise tags. Preserve base URLs, nonce, integrity and cross-origin attributes. If the manifest is unavailable, fall back to normal loading. On later visits prefer [Inertia prefetch](https://laravel.com/inertia/docs/prefetching) on a few high-intent safe links. Respect data-saving preferences. Test how much of the component graph the pinned client actually preloads. Avoid blanket prefetching.

For a missing hashed chunk during rollout, retain old assets and use version mismatch recovery. If adding a client reload fallback, allow at most one hard GET per build and URL, never replay a write and surface a recoverable error after repeated failure.


## 13. Development and release

### Small repository, two products

Use the repository root as the Composer package so Packagist can follow ordinary Git tags. Put a single publishable ESM package in `packages/vue/`. Use a private root pnpm workspace for scripts. Avoid subtree splits, a separate Vite plugin package, an independent CLI binary and a monorepo task engine until there is a measured need.

| Proposed location | Responsibility |
| --- | --- |
| `composer.json`, `src/`, `config/`, `templates/` | Bundle, scoped kernel integration, typed discovery, normalizer policy, Console exporter, Twig shell |
| `packages/vue/src/` | ESM runtime, page resolver, bindings to official Vue/Inertia APIs, request-local context and public declarations |
| `fixtures/app/` | Real mixed Symfony application with two pages, a shared layout, one editor, a JSON endpoint, a legacy Twig form and multiple locales |
| `tests/`, `packages/vue/tests/` | PHPUnit, protocol fixtures, Vitest, SFC and type fixtures, browser tests |
| `scripts/`, root `package.json`, `devenv.nix` | Portable PHP orchestration, pnpm scripts, version checks, package smoke tests and reproducible environment |

Use placeholder names such as `<vendor>/liaison-bundle` and `@<scope>/liaison-vue` until ownership and availability are checked. Follow [Symfony naming and installation conventions](https://symfony.com/doc/7.4/bundles/best_practices.html). A minimal manual installation should work before adding a Flex recipe. A recipe can later register the bundle, configuration, client entry and shell. Never overwrite an existing Vite config, CSRF policy, router exposure list or application entry. Produce an actionable diff for existing apps.

**Packaging.** Mark Vue and Inertia as peer dependencies to avoid duplicate runtimes. Externalize peers and publish JS, declarations, relevant SFC assets if any, license and README. Keep build helpers, Node modules and server-only code out of the default browser entry. Use a package export map. Claim side-effect freedom only for modules that satisfy it. Check real tarball contents. Keep demo code, test secrets, generated app contracts and build caches out of distribution archives.

### One development workflow

[devenv PHP](https://devenv.sh/languages/php/), [JavaScript](https://devenv.sh/languages/javascript/) and [processes](https://devenv.sh/processes/) should pin PHP 8.5, Composer, required PHP extensions, Node, pnpm and Mago. Include the relevant Intl data, XML/DOM and test extensions. Pin environment inputs, workspace package manager and tool versions. Use a fixture lock for reproducible behavior plus fresh dependency resolution in compatibility jobs. The published library should not impose the fixture lock on host apps.

| Proposed command | What it owns |
| --- | --- |
| `devenv shell` | Enter the pinned environment. The same scripts must work in CI without a different workflow. |
| `pnpm run setup` | Install/check Composer fixture dependencies and generate initial contracts after the workspace's frozen pnpm install. |
| `pnpm run generate` | Call the PHP exporter after the two UX warmers and run the chosen TS stage, if any. Report changed files and diagnostics. |
| `devenv up` | Start Symfony fixture, Vite and one codegen watcher. Start the optional renderer only for SSR development. |
| `pnpm run check` | Generation consistency, Mago, PHPUnit, Oxlint, Oxfmt check, strict vue-tsc, Vitest and build checks. No formatting writes. |
| `pnpm run test:browser` | Production-like browser fixture against real Symfony and built client, with and without SSR. |
| `pnpm run release:check` | Validate versions, changelog, package contents, installed-artifact tests and the release candidate. No publish side effects. |

Example generation order in the consuming app, with the last command proposed and the first two provided by Symfony UX.

```sh
php bin/console ux:router:warm-cache
php bin/console ux:translator:warm-cache
php bin/console liaison:generate
```

[Use pnpm scripts](https://pnpm.io/cli/run) for orchestration and small PHP programs for file operations and cross-platform process handling. Keep individual checks callable. Use argument arrays with Symfony Process, structured stdout for machine-readable data, diagnostics on stderr and nonzero exit on failure. Build from the same route configuration as deployment. Avoid a circular dependency between PHP cache warming and Vite manifests. Generate in the build stage with development dependencies available, compile/typecheck, then install only runtime dependencies for production. The application must boot without a generator or writable source tree.

Prefer ignored, fully reproducible app outputs and committed small golden fixtures in the package repo. For ignored files a clean Git diff proves nothing. Generate twice to fresh locations and compare sorted names and hashes. For intentionally checked-in fixtures, regenerate and fail on dirty or untracked differences. Verify stale output removal.

### Backpressure that catches real defects

- [Mago](https://github.com/carthage-software/mago) handles PHP formatting, lint and analysis. Pin a release parsing PHP 8.5 and test the actual CLI flags, e.g. `mago fmt --check`, `mago lint`, `mago analyze`. Fail new violations. Keep suppressions local and explained.
- [PHPUnit](https://phpunit.de/supported-versions.html) 13 is a candidate for PHP 8.5. Use unit tests for pure transformation, KernelTestCase for wiring and [WebTestCase](https://symfony.com/doc/7.4/testing.html) for actual headers, cookies, status, redirects and request mapping. Use the compatible Symfony PHPUnit Bridge for deprecations if it resolves cleanly.
- [Oxlint](https://oxc.rs/docs/guide/usage/linter) and [Oxfmt](https://oxc.rs/docs/guide/usage/formatter) cover JS, TS and supported SFC parts. Use `pnpm exec oxlint` and `pnpm exec oxfmt --check`. Check the pinned version's [template-aware rule coverage](https://oxc.rs/docs/guide/usage/linter/rules/typescript/consistent-type-imports). Exclude generated vendor output from style checks while still typechecking its consumers.
- [Vue TypeScript tooling](https://vuejs.org/guide/typescript/overview.html) with `vue-tsc --noEmit`, strict templates, exact optional properties and unchecked-index diagnostics. Negative tests must fail for the intended reason. A stale `@ts-expect-error` is a test failure. Avoid blanket declaration skipping in the consumer fixture.
- [Vitest](https://vitest.dev/guide/browser/) for bindings, async behavior, cancellation, rendering and SSR isolation. Use its browser mode with Playwright for real DOM and module loading. Use a small true end-to-end harness for full navigation, history, headers, file upload and renderer failure. Browser tests must exercise the official v3 client against real PHP. Mocked visits cannot prove interoperability.

### Commits and release

Use `emoji type(scope): imperative summary`. [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/) starts with the type, so the requested leading emoji is a project convention. Strip one recognized emoji and following space before feeding a standard parser or configure an appropriate parser. Preserve `!` and breaking-change footers. Keep each change testable by itself.

```text
🔬 test(protocol): cover partial reloads after redirects
✨ feat(vue): bind project forms to generated actions
🐛 fix(ssr): isolate translator state between renders
📚 docs(research): compare direct and OpenAPI contracts
📦 chore(release): prepare 0.1.0
```

Release both packages together, following [Reprise's paired release precedent](https://symfony.com/bundles/reprise). A small PHP release script can validate the version and prepare the npm manifest, changelog and compatibility record. Let Composer [infer the version from the VCS tag](https://getcomposer.org/doc/articles/versions.md). Keep a schema format version for generated build artifacts. Surface a clear regenerate/upgrade error for incompatible versions. Avoid exact lockstep patch checks at runtime unless a change actually requires it.

1. Locally run all checks, build the packages, [pack the npm artifact](https://pnpm.io/cli/pack) and create a Composer archive. Install extracted artifacts into a clean consumer without workspace symlinks. Verify no reference back into the source checkout. Confirm app contracts compile on the supported matrix.
2. When publishing is authorized, review a release commit and create one immutable `vX.Y.Z` tag. Use one protected pipeline for both registries. A [Packagist hook](https://packagist.org/about) can index the root Composer package. Use [npm trusted publishing](https://docs.npmjs.com/trusted-publishers/) with a supported CLI/runner and provenance where available. pnpm can keep orchestrating scripts even if npm CLI performs publication.
3. Confirm both exact versions resolve in a fresh installation and publish concise upgrade notes. Registry updates are not atomic. If one fails, verify the existing artifact digest and rerun only the missing publication from the identical tag. Never retag a published version. Correct a bad release with a new patch.

The project is local only. Remote hosting, registry enrollment, credentials, CI publication, version reservation and tagging are future operations.

## 14. Verification

Use these cases as release criteria. Their execution is still pending. Exercise the same fixture in a minimal 7.4 application, a normal 7.4 web app and supported 8.x apps. Include a constrained minimum-dependency lane, current lock, latest compatible releases, dev/prod builds and a PHP process serving multiple requests. Run a small smoke suite on each change and the complete matrix for releases.

| ID | Scenario | Required observation |
| --- | --- | --- |
| P1 | Direct load, subsequent visit and same URL through a cache | Exactly one script/root, correct content types, Vary preserved, no accidental HTML/JSON reuse. |
| P2 | Matched partial, nested only+except, mismatched component, always and deferred groups | Correct values and metadata. Counters prove skipped work. Errors remain a JSON object. |
| P3 | POST/PUT/PATCH/DELETE, stale version on follow-up GET, external and fragment redirects | Exactly one mutation. Correct redirect/control headers and location. Flash survives redirects and reload exactly once. |
| P4 | Slow prefetch concurrent with form submit, two tabs and two named bags | Correct page sees errors. No message lost to speculative work. Other forms and Twig messages are unaffected. |
| P5 | App with Twig page, unrelated API, admin controller, download, debug toolbar, subrequest | No change to native status, body, headers or validation semantics on unmarked routes. |
| C1 | Fresh browser, Symfony stateless ID, same-origin writes via form and JSON client | Both use the framework validation path. No CSRF token stored per form in session. Sign-in remains independent. |
| C2 | Fetch Metadata absent, same-origin fallback, no origin evidence, sibling or external origin, deployment proxy | Symfony accepts legitimate requests and rejects invalid ones before mutation. Verify documented fallback and trusted proxy behavior. |
| C3 | Existing Twig double-submit login then Vue write, logout, login as another user | Host policy continues to work without a downgrade. No cross-user remembered state. |
| T1 | Rename PHP property, enum case, route parameter or translation placeholder | Strict Vue build identifies every affected call site. Valid examples still build. |
| T2 | Unknown type, duplicate export, missing SFC, wrong page type, conflicting localized signatures | Deterministic failure with route, source and correction. Previous good output survives. |
| T3 | Round-trip mapped request, group-specific output, UID, nullable/optional, array query, money/date, sparse list | Actual serialized fixtures agree with generated types and schema where applicable. No unintended getter fields. |
| T4 | Generate twice, remove route, change dependency, simultaneous watcher events | Byte-identical no-op, stale artifacts removed safely, one final fresh build. |
| D1 | Valid, invalid, malformed and empty JSON, uploaded file, expired login, 204, network failure | Correct status, content type and error path. No unexpected Inertia visit for JSON. |
| D2 | Search responses arrive out of order or after unmount | No stale state update. No double fetch during hydration. |
| U1 | Page A to B with shared layout, page C with different layout, back, forward, reload, keyboard and modifier clicks | Expected mount counts, title, focus, URL, scroll, new-tab and form preservation. |
| U2 | Locale fallback, localized path, non-root deployment, ICU plural, SSR and client URL parity | Consistent translations and paths. No extra complete language catalog downloaded. |
| S1 | SSR opt-in, opt-out, direct SSR then navigation, renderer offline or wrong build | Only initial opted-in document calls Node. Hydration has no warnings. CSR fallback is usable. |
| S2 | Alternating users and concurrent renders with different locales, passwords absent, script-breaking characters in content | No state bleed. Data survives encoding. No duplicate page script or head entries. |
| B1 | Inspect production waterfall and built files | Page-only visit excludes JSON SDK, unrelated page JS/CSS and unused locale bundles. Record performance deltas. |
| R1 | Packed install with no linked dependencies and no dev tools in production | Clean install, typecheck, build, warmup and page visit succeed. No Node runtime requirement for CSR. |

Keep a small corpus of HTTP request/response pairs with status, normalized headers, JSON shape and provider counters. Test against the selected reference's behavior, not incidental JSON key ordering or generated file whitespace. Include the five smoke flows in the [adapter guide](https://laravel.com/inertia/docs/building-an-adapter). Capture a browser trace on failure. Where the app differs intentionally, record the reason and expected behavior.

## 15. Decision experiments

Run these before committing to an implementation plan. Each comparison has a stop condition. Discard the alternatives that lose.

| Priority | Experiment | Evidence to collect | Decision rule |
| --- | --- | --- | --- |
| 1 | Mixed Symfony fixture plus current v3 Vue client and Nytodev | Event order, raw requests, redirect chain, isolated errors, SSR dispatch counts, state reset. | Reuse if public seams pass P1–P5 and S1–S2. Otherwise document the exact blocker and cost of a scoped adapter. |
| 2 | Native stateless CSRF on Symfony 7.4 and 8.x | Real browser requests through a proxy, existing Twig sign-in, JSON and form mutations, no-change rejection proof. | Keep native manager. Resolve any mixed-session incompatibility before publishing the installation recipe. |
| 3 | Same controllers under direct TS, Symfony JsonSchema + Hey API, and Nelmio + Hey API | Unmodified Flex installs, snapshots, SFC compilation, one invalid call per input dimension, public operation list, handwritten glue and build times. | Disqualify any silent widening, phantom operation, wrong wire shape or required host version override. Prefer the least machinery meeting the actual audience. |
| 4 | Reprise + both UX packages in browser and Node | JS/PHP parity corpus, locale chunk, CSR and SSR build outputs, HMR from a cold checkout, hydration warnings and worker concurrency. | Keep the simplest supported boot path. Do not promise SSR on a combination that needs global window shims. |
| 5 | Application DX trial | Add a page, a field, a form and a JSON query. Rename each. Record steps, build latency, IDE feedback and errors that escape to runtime. | Remove redundant declarations and APIs before adding more generator features. |
| 6 | Matched rendering and deployment experiment | Cold/warm CSR vs SSR traces, response and chunk sizes, no-op regeneration, missing chunk and failed renderer, packed install. | Derive performance budgets from baseline. Add targeted preload logic only for a demonstrated bottleneck. |

**Suggested fixture.** A searchable projects list, an SSR-enabled detail page with a persistent sidebar and rename form, a CSR-only editor with an intentionally heavy dependency, two language catalogs with fallback, a native Twig login and an unrelated JSON controller. Seed a large string ID, a nullable enum, a group-hidden property, a validation error, two users and one slow deferred provider. This single fixture can exercise almost every claim without building a sample product.

### Reproducible declaration probe

The following probe reproduces the type relationships tested in section 9. It isolates the type checks from transport and uses a simplified success return. Save it in a temporary TypeScript file and use the flags listed there. Removing the seven expected-error comments should produce seven errors. Replace the declarations with generated imports and test the actual SFC templates in the implementation fixture.

```ts
type ProjectView = { id: string; name: string }
type RenameProject = { name: string }
type Destination<M extends string> = { url: string; method: M }
type Id = { id: string }
type SearchProjects = { q?: string }
type SearchResults = { items: ProjectView[] }
type BoundForm<T> = { form: T; submit(): void }
declare const routes: {
  projectShow(params: Id): Destination<'get'>
  projectRename: {
    useForm(params: () => Id, initial: RenameProject): BoundForm<RenameProject>
  }
}
declare function searchProjects(input: { query: SearchProjects; signal?: AbortSignal }): Promise<SearchResults>
declare function link(target: Destination<'get'>): void
link(routes.projectShow({ id: '42' }))
const rename = routes.projectRename.useForm(() => ({ id: '42' }), { name: 'New' })
rename.submit()
async function search() {
  const x = await searchProjects({ query: { q: 'a' } })
  x.items[0]?.name.toLowerCase()
  // @ts-expect-error unknown response field
  x.items[0]?.title
}
// @ts-expect-error missing id
routes.projectShow({})
// @ts-expect-error incorrect numeric id
routes.projectShow({ id: 5 })
// @ts-expect-error wrong body
routes.projectRename.useForm(() => ({ id: '42' }), { title: 'X' })
// @ts-expect-error query key typo
searchProjects({ query: { term: 'a' } })
// @ts-expect-error omitted and undefined differ
searchProjects({ query: { q: undefined } })
// @ts-expect-error action is not a destination
link(routes.projectRename)
const withExtra = { name: 'name', extra: 1 }
routes.projectRename.useForm(() => ({ id: '42' }), withExtra)
```

**Research limits.** Primary sources and selected implementation code were examined. The local probes covered PHP query/JSON encoding, Node numeric parsing and handwritten TS declarations. No Composer/npm dependency installation, generated SDK, Symfony kernel, Vue compilation, renderer, performance benchmark or production deployment was verified. The exact PHP adapter hooks, cross-version schema compatibility and final public signatures require the experiments above. The selected tools and package versions may change. Record installed tags and rerun the contract corpus when updating.

## 16. Open questions

Listed in decision order. Defaults are provided so planning can proceed without treating every question as a blocker.

1. **Who consumes the contract?** If the only consumer is the Vue app, start with direct Wayfinder-style generation. If a separate mobile app, partner SDK or existing OpenAPI specification is in scope, give the OpenAPI experiment priority.
2. **Will the existing v3 Symfony adapter satisfy route isolation and request-level SSR through stable hooks?** Prefer reuse. Identify the first failing acceptance test before considering a replacement.
3. **Which v3 minor and optional features define the initial compatibility claim?** Freeze a tested pair and publish a matrix. Prioritize visits, errors, partials, flash, deferred groups, redirects and SSR.
4. **How should the installer handle an existing double-submit CSRF policy?** Default to Symfony's stateless manager with Fetch Metadata and its native fallback. Confirm the mixed-session fixture, preserve the stronger host policy and keep the result invisible to application form code.
5. **How strict should DTO support be?** Start with concrete readonly transport objects, explicit lists, backed enums and defined normalization rules. Collect real unsupported cases before allowing user-defined generators.
6. **Should a shared page model support differing SSR choices or prop shapes?** Prefer one component, one public shape and one SSR policy. Require equivalent contracts across routes pointing to it.
7. **Do applications require fully functional forms without JavaScript?** The proposed navigation and SSR behavior assumes an interactive Vue client. True progressive enhancement needs a separate explicit acceptance criterion.
8. **Does changing locale need to preserve layout state?** A document visit is the simple default. An in-place switch requires atomic routing/translation context replacement and history tests.
9. **Is first-class Symfony FormType inference required?** Prefer a DTO boundary and an interoperability example. Dynamic form geometry makes universal, compile-time inference unreliable.
10. **What are the measured byte and latency ceilings, and which deployment environments can run Node?** Set them after the matched fixture trial. Keep SSR optional and bound its failure cost.
11. **Which Composer vendor, npm scope, license, CI provider and initial release policy should be used?** Resolve before publication. Keep the two packages paired under one version and the repository local until then.
