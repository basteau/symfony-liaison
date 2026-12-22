# Liaison improvement plan

**Keep Liaison, and fix how it behaves at its edges before adding features.** Its typed link between Symfony controllers and Vue is something I found in no other Symfony bundle. The weak spots are redirects out of Vue, PHP types it cannot translate, and runtime behaviour that changes silently with a controller's return type.

This plan covers `liaison/`, `frontend/`, the demo in `fixtures/app/`, tests, CI and docs, as they stood on 21 December 2026 with your uncommitted docs edits. The [decisions](#decisions) below settle its open questions.

## Where it stands

The baseline is healthy. `pnpm run check`, the browser journey and the fresh-app copy check (Symfony 7.4) all pass.

| Area | Verdict |
| --- | --- |
| PHP runtime (913 lines in `Runtime/`) | Sound CSRF, partial reloads and session handling. Redirects and return-type rules need work. |
| PHP generator (1,070 lines in `Generation/`) | Strong route typing. Narrow DTO support and more file-safety code than it needs. |
| Vue runtime (925 lines) | Good types. CSRF only works through two helpers, and search results flicker. |
| Tests (2,442 lines) | Good behavioural coverage. The Vite plugin, hot reload and list inputs have none. |
| Docs (about 2,900 words) | No broken links or anchors. Several features and options are undocumented. |
| Demo UI | Clean, accessible and responsive. It lacks sign-out and an error page. |

## How it compares

| Project | What it offers | What it means for Liaison |
| --- | --- | --- |
| [nytodev/inertia-bundle](https://github.com/nytodev/inertia-bundle) | Inertia v3 for Symfony 6.4 to 8. v3.3.0 came out on 11 December 2026, with about 11,900 installs. It has optional, always, once and merge props, history encryption, error interception and test assertions. | The real competitor, and the only Symfony adapter on [Inertia's v3 list](https://inertiajs.com/docs/v3/installation/community-adapters). It covers more of the protocol. Its README describes no generated routes or types. |
| [skipthedragon/inertia-bundle](https://packagist.org/packages/skipthedragon/inertia-bundle) | Continues the abandoned [rompetomp bundle](https://packagist.org/packages/rompetomp/inertia-bundle). Last release March 2025, up to Symfony 7. | Not a base to build on. |
| [creativspeed/inertia-bundle](https://packagist.org/packages/creativspeed/inertia-bundle) | Inertia v3 with `back()`, `location()` and a test trait. 167 installs. | A useful source of helper ideas. |
| [Laravel Wayfinder](https://github.com/laravel/wayfinder) | Typed controller imports. Its beta adds form, model and shared-prop types. | The benchmark for typing. Liaison already types request bodies and JSON results. |
| [Symfony UX Router](https://symfony.com/bundles/ux-router) | Typed `path()` and `url()` by route name. Experimental. | Liaison already builds on its JavaScript package. |
| [Symfony Reprise](https://symfony.com/bundles/reprise) | Symfony's Vite integration, stable since August 2026. | Liaison uses the npm half. The PHP half requires PHP 8.4, so it cannot replace `AssetVersion` while Liaison supports 8.2. |
| [Symfony UX Vue](https://symfony.com/bundles/ux-vue) | Vue components inside Twig pages. | A better fit for single widgets. The README should say so. |

**Liaison's distinct value** is typed controller imports, form and JSON helpers bound to an endpoint, opt-in per route, and coexistence with Twig. Each change below should strengthen one of those.

## Bugs to fix

I reproduced every bug in this table with a scratch script, a real browser or a build. File references point to the cause.

| # | Severity | What happens | Fix |
| --- | --- | --- | --- |
| B1 | High | **A form that redirects to a Twig page reports failure after a successful save.** In the demo, the user sees "Changes could not be confirmed". Mixed apps are Liaison's main use case. ([RedirectSubscriber](liaison/src/Runtime/RedirectSubscriber.php)) | When an Inertia GET reaches a route without `_liaison`, answer `409` with `X-Inertia-Location` before the controller runs. This also fixes expired sessions and Inertia links to Twig pages. |
| B2 | High | **A redirect to another origin stays a plain `302`**, which an Inertia request may not be able to follow. `location()` handles this but returns `Response`, so the route loses its `useForm` typing. | Convert cross-origin redirects to `409` automatically. |
| B3 | High | **Declaring `Response` instead of `RedirectResponse` silently changes behaviour.** Validation errors become a raw `422`, and a redirect after DELETE stays `302`, so the browser repeats the DELETE. ([RouteKind](liaison/src/Runtime/RouteKind.php)) | Decide at runtime from the request and the actual response. Use return types only to generate TypeScript. |
| B4 | High | **One server-rendered page that never finishes blocks every later render** until Node restarts. ([render.ts](frontend/runtime/render.ts#L16-L32)) | Time out each render and release the queue. Log the page name. |
| B5 | High | **`list<Item>` inputs reach the controller as plain arrays**, although the generated type promises `Item[]`. Symfony needs two PHPDoc packages that the setup steps omit. | Install `symfony/serializer-pack` in the setup steps. Fail generation with a clear message when list input support is missing. |
| B6 | Medium | **DTO getters reach the browser but not the types.** A `getSecretNote()` method is sent as `secretNote`. Passing an entity can expose data unnoticed. ([DtoFields](liaison/src/Generation/DtoFields.php#L46)) | Generate fields from the same metadata the serializer uses. Warn in the docs against passing entities. |
| B7 | Medium | **Search results vanish on every keystroke** and on refetch, and `isLoading` stays false during the debounce. Changing two inputs together sends two requests. ([requests.ts](frontend/runtime/requests.ts#L69-L83)) | Keep the previous data until the new result arrives, count the debounce as loading, and batch input changes. |
| B8 | Medium | **`defer()` inside a nested array sends `{"provider":[],"group":"default"}`** to the page. ([PageProps](liaison/src/Runtime/PageProps.php#L56)) | Throw an error that names the prop and says to move it to the top level. |
| B9 | Medium | **Starter builds never remove old assets.** Three rebuilds left four copies of `About` and of the entry file. ([vite.config.mts](frontend/vite.config.mts#L10)) | Empty the dedicated output folder on each build. |
| B10 | Medium | **Generation refuses to run if its manifest is missing**, for example when a CI cache skips dotfiles. | Treat the generated folder as Liaison's own. See S4. |
| B11 | Low | **With a strict `Referrer-Policy`, an invalid form sends the user to `/`** or shows a raw `422`. ([PageUrl](liaison/src/Runtime/PageUrl.php#L24)) | Send the current page in a request header, validate it the same way, and fall back to `Referer`. |
| B12 | Low | **A mistyped `dto_dirs` path is ignored.** ([ContractGenerator](liaison/src/Generation/ContractGenerator.php#L35)) | Fail with the configured path. |
| B13 | Low | **The initial HTML has no `<title>`** unless SSR is on. ([app.html.twig](liaison/templates/app.html.twig)) | Add a `title` block with a sensible default. |

I also suspected that validation errors used the wrong key for renamed fields, and that the setup steps omitted `property-info`. Both turned out to be fine.

## What to simplify or remove

| # | Change | Why it is safe |
| --- | --- | --- |
| S1 | **Use one route flag.** `_liaison: true` should also generate the import, with `options: { expose: false }` to opt out. | Unused endpoints never reach the browser bundle, and the demo build already checks that. Existing `expose: true` flags keep working. |
| S2 | **Add the CSRF header in one place** with Inertia's public `http.onRequest`. | Today `<Link method="post">`, `<Form>`, `router.post` and `useHttp` get a `403` on Liaison routes unless you add the header yourself. This fixes them all and removes the code from both helpers. |
| S3 | **Remove return-type checks from the runtime** as part of B3. `RouteKind` moves to the generator. | Fewer rules to know, and one source of truth for each side. |
| S4 | **Shrink the generated-file safety code** (`GeneratedFiles`, `OutputManifest`, `OutputPath`: 159 lines). Write changed files, then delete stale `.ts` files outside `translations/`. | The folder is ignored by Git and dedicated to generated code. Keep the check that it contains no source folder. |
| S5 | **Remove `generated_dir`.** | Moving the folder takes four coordinated edits elsewhere. `frontend_dir` already covers the common need. |
| S6 | **Remove the `version` option.** | Only the demo's test configuration uses it. The build manifest already supplies a version. |
| S7 | **Remove `live()`.** | It has one line of docs, no demo and no Symfony transport. Bring it back with Mercure when an app needs it. |
| S8 | **Keep one route normalizer.** Drop the branch that depends on whether UX Router's PHP bundle is installed. | An existing test proves both produce the same output for a representative route. Keep that test. |
| S9 | Fold `DocumentOptions` into `DocumentRenderer`. | It only carries three constructor values. |
| S10 | Rename `MigrationProbe`, drop five unused demo translations and silence debug logs in the demo tests. | Leftovers. No behaviour changes. |

**Keep** `usePoll`, because its wrapper prevents polls from leaking during server rendering. Keep the separate CSRF manager and the locale-aware version. Each solves a real problem that tests or recent commits document. `page_dirs` stays too, with a simpler syntax (F9).

## What to add

### Types that match real DTOs

Today any of these stops the whole build: dates, unions, maps, nested or nullable lists, `string[]`, array shapes and `mixed`. Replace the regular expression in [`Source::listItem`](liaison/src/Generation/Source.php#L61) with Symfony TypeInfo's own PHPDoc parser.

| PHP | TypeScript |
| --- | --- |
| `DateTimeInterface`, `Uuid`, `Ulid` | `string` |
| `int\|string` | `number \| string` |
| `array<string, int>` | `Record<string, number>` |
| `list<?Item>`, `Item[]`, `list<list<int>>` | `(Item \| null)[]`, `Item[]`, `number[][]` |
| `array{x: int}` | `{ x: number }` |
| `mixed` | `unknown` |
| Enum route parameter | Union of its values |
| Nullable input without a default | Optional field |

Report all unsupported types in one run, with the file and property for each.

### Features, in order of value

| # | Addition | Reason |
| --- | --- | --- |
| F1 | **App options:** `title`, `progress` and `setup(app)` in `defineLiaison()`. | You cannot install Pinia or any Vue plugin today without editing the runtime. |
| F2 | **Mutations without a result:** support `void`, answered with `204`. Return `{ ok, data }` from `mutate()`. | `void` currently causes a `500`, and `undefined` can mean invalid, failed or skipped. |
| F3 | **File uploads** through `#[MapUploadedFile]` in `useForm`. | The generated form type ignores the file. |
| F4 | **More form methods:** `transform`, `defaults`, `setError` and `resetAndClearErrors`. | Inertia has them, but Liaison hides them. |
| F5 | **`optional()` and `merge()` props**, including Inertia's infinite scroll. | The most useful protocol gaps next to nytodev. |
| F6 | **An error page:** an opt-in Vue page for 403, 404, 500 and 503 in production. | Users otherwise see an error dialog during navigation. |
| F7 | **A failing deferred prop** should not fail the request. Log it and use Inertia's `rescue` slot. | One slow or broken panel currently returns a `500`. |
| F8 | **A PHPUnit trait** to assert the page name and props. | Every app must otherwise parse the page JSON itself. |
| F9 | **Glob patterns in `page_dirs` and `dto_dirs`**, as a plain list. In `modules/*/UI/Pages`, the folder matched by `*` becomes the page prefix, so `Catalog/Show` loads `modules/Catalog/UI/Pages/Show.vue`. | A new module needs no configuration. Vite resolves the pattern at build time. |

**Leave for later:** once props, history encryption, live validation and hot-reloading SSR. **Leave out:** React or Svelte support, a client-side cache and code scaffolding. They would dilute a small, focused tool.

## Docs

The writing is clear, and the fresh-app check runs the tutorial's PHP and Vue code. The gaps are in coverage and structure: the guide mixes daily tasks, one-time integration and maintenance in 1,900 words.

| Page | Contents | Target |
| --- | --- | --- |
| `README.md` | What it is, when to choose it or an alternative, requirements, status and license | 200 words |
| `docs/getting-started.md` | Setup and first page, with links instead of side paths | 550 words |
| `docs/guide.md` | Routes, page data, forms, JSON requests, errors and testing | 900 words |
| `docs/integration.md` | Folders, existing builds, Docker, translations, SSR and deployment | 700 words |
| `docs/reference.md` | Every option, PHP method, Vue helper and supported type, in tables | Tables |
| `CONTRIBUTING.md` | The demo, checks and maintenance | 200 words |

Add what is missing today:

- `location()`, plus `debounce`, `enabled`, `refetch` and the result of `mutate`.
- `ssr_url`, `ssr_timeout`, `LIAISON_SSR_HOST` and `LIAISON_SSR_PORT`.
- What happens when a return type does not match, and that `defer()` only works at the top level.
- A warning to pass DTOs, never entities.

I did not test the npm, Yarn, Bun, Docker, nested-folder or shared-workspace instructions. Add npm and a custom folder to the copy check, and describe the others as untested.

## Demo and tests

- **Demo:** add sign-out, an error page, a file upload and a form that redirects to Twig. On narrow screens, put the Navigation toggle before the links it controls.
- **CI:** run the PHP unit tests on PHP 8.2 with Symfony 7.4. Only the copy check covers that promise today.
- **Vite plugin:** test that a PHP edit regenerates types and that a PHP error appears in Vite's browser overlay. Today it only reaches the terminal.
- **Regression tests:** add one per bug above, through HTTP, the browser or the public Vue helpers.

## Order of work

Each phase ends with all checks green and can be released on its own.

1. **Reliability:** B1 to B5 and B8 to B13, together with S2, S3 and S4, which touch the same code.
2. **Simpler surface:** S1, S5 to S10 and F9. These contain the breaking changes.
3. **Types:** the PHP type table and B6.
4. **Vue experience:** B7 and F1 to F4.
5. **Pages and testing:** F5 to F8.
6. **Docs and demo:** restructure the pages and extend the demo. Phases 1 to 5 update the docs they affect as they go.

Three existing tests assert behaviour that will change: the Twig page answering an Inertia request, queries clearing their data immediately, and generation refusing unknown files. I will change those deliberately and say so in the commits.

## Decisions

Agreed on 22 December 2026.

1. **Distribution:** apps keep copying the folders. Add a version number and a changelog so they can see which fixes they miss.
2. **Protocol code:** Liaison keeps its own. From its source, nytodev consumes form errors on prefetches and background refreshes, checks one fixed asset version before Symfony sets the locale, and ignores `#[SerializedName]` in error keys. It does not fix B1 or B2 either. Use its behavior and tests as a reference for F5 and F6.
3. **Breaking changes:** no app uses Liaison yet, so phase 2 removes `live()`, `generated_dir` and `version` without deprecating them.
4. **Module pages:** `page_dirs` stays and becomes a list of folders and globs (F9). It replaces the prefix map.
5. **License:** MIT, with a license file and matching package metadata.
6. **Delivery:** small commits per phase on local `main`. Nothing is pushed without asking.
