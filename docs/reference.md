# Reference

## Configuration

All options are under `liaison` in `config/packages/liaison.yaml`.

| Option | Default | Purpose |
| --- | --- | --- |
| `frontend_dir` | `frontend` | App root relative to the Symfony project |
| `page_dirs` | `[<frontend_dir>/pages]` | Page roots (`.vue`, `.tsx`, `.jsx` or `.svelte`); wildcard folders supply page prefixes |
| `analysis_dirs` | `[src]` | Existing project-relative PHP directories for page inference |
| `dto_dirs` | `[]` | Additional DTO roots for TypeScript generation |
| `translations` | disabled | [Public `domains` and `keys_patterns`](guide.md#translations) |
| `template` | `@Liaison/app.html.twig` | HTML shell |
| `entrypoints_file` | `%kernel.project_dir%/public/liaison/entrypoints.json` | Absolute Reprise manifest path |
| `devtools` | `true` in debug mode, except in `test` | Record requests for the [Inertia devtools](guide.md#inspect-requests). Never records outside debug mode. |
| `csrf_id` | unset | Check session tokens with this token ID instead of the browser's `Sec-Fetch-Site` or `Origin` header. [Compare the strategies](security.md#choose-a-csrf-strategy). |
| `encrypt_history` | `false` | Encrypt inertia history in secure browser contexts. [Clear it on confirmed identity changes](security.md#invalidate-history-before-leaving). |
| `error_page` | unset | Page component receiving `status` outside debug mode |
| `ssr` | `false` | Set `true` for a local renderer or supply the settings below. [Deployment guide](deployment.md#server-rendering) |
| `ssr.enabled` | `true` when configured | Render initial GET requests by default. Set `false` for opt-in pages. |
| `ssr.url` | `http://127.0.0.1:13714` | Private renderer origin, without `/render` |
| `ssr.timeout` | `1.0` | Total time budget in seconds, including queueing (minimum `0.01`) |

`liaison:install vue|react|svelte` creates missing frontend files. `liaison:generate` owns `<frontend_dir>/generated/`. `#liaison` resolves to `generated/liaison.ts`; `#liaison/*` resolves to the module with that name in `generated/`, with the **full** PHP namespace. The Vite plugin's `projectDir` points to Symfony, `watch` lists project-relative roots, `generatedDir` is relative to Vite and `command` defaults to Node running the `generate` script.

## Routes and endpoints

Enroll routes with `defaults: { _liaison: true }`. Generation fails when an action renders a page on a route without this default. Set it to `false` if every visit to that page should reload the document. `options: { expose: false }` skips export. For a service ID, supply `options: { liaison_controller: 'App\Controller\ProjectsController::show' }`. Declare one HTTP verb. Writes are POST, PUT, PATCH or DELETE.

| Method | Route format | Declared return | Use |
| --- | --- | --- | --- |
| GET | page | `Response` | Inertia `<Link>` |
| Write | page | `RedirectResponse` | `Form` or `useForm` |
| GET | `json` | DTO, list or scalar | `request()` or `useHttp` |
| Write | `json` | DTO, list, scalar or `void` | `useHttp` for objects or Inertia's `http.getClient()` |

- **Query:** GET accepts one `#[MapQueryString]` DTO (`key: 'filter'` nests it under `query.filter`) or separate `#[MapQueryParameter]` scalars and backed enums. Writes support `#[MapQueryParameter]` alongside the body, not `#[MapQueryString]`. Pass mapped query fields in the endpoint's `query` option. Endpoints without a query mapping take no `query` option.
- **Body:** Omit the mapping for a bodyless command. Otherwise declare one required, non-nullable `#[MapRequestPayload]` DTO. Make individual properties optional, not the payload argument. JSON writes also accept `#[MapRequestPayload(type: Item::class)] array $items` for a root list. Pass the list itself, even when empty.
- **Uploads:** Use `#[MapUploadedFile] UploadedFile $cover` for one file, `?UploadedFile` for an optional file, and `array $pages` or `UploadedFile ...$pages` for multiple files. Use POST with a redirect or JSON result, alone or with an object DTO, never a root list. `#[MapUploadedFile(name: 'photo')]` uses `photo` for both the field and its errors. Keep query, DTO and file names distinct. See [multipart encoding](guide.md#upload-files).

Generation fails for mixed query mappings, custom filters or resolvers, incompatible formats, multiple verbs and opaque JSON responses such as `JsonResponse`. Fix the reported declaration or use `options: { expose: false }` for a route that needs no generated import. For a GET returning `BinaryFileResponse`, let the browser download it with `<a :href="Reports.download({ id }).url">Download</a>`.

```ts
import type { ParamsOf, QueryOf, RequestOf, ResponseOf } from '#liaison'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'

const { url, method } = Projects.rename({ id: '42' })
const shareUrl = Projects.show.absolute({ id: '42' }, { fragment: 'activity' })
type Params = ParamsOf<typeof Projects.show>
type Filters = QueryOf<typeof Projects.search>
type Body = RequestOf<typeof Projects.rename>
type Saved = ResponseOf<typeof Projects.updatePreferences>
```

- Call an endpoint anywhere after the page starts: in a component, a store or a plain function. A call while a module loads throws, because the request's base URL and locale aren't known yet. In a test, call `start({ locale })` from `#liaison` first.
- Import the controller module by its full PHP namespace. Named exports correspond to methods; `__invoke` is the default export. For multiple routes on one method, select a single endpoint by route name, e.g. `Projects.show['project_show']({ id })`.
- Pass route parameters first, then options (`query`, `fragment`, and `locale` on localized routes). Without route variables, options are the only argument. A localized route uses the current request's locale unless you pass another. Use the `query` option rather than Inertia's broad `Link.data`.
- `Projects.rename.fields` names the controls of a write action. See [name controls with fields](guide.md#name-controls-with-fields).
- `RequestOf` describes GET query fields or the write body; `QueryOf` gives the query independently of the verb.
- For direct controller renders, `ResponseOf` gives the mounted page props, or a union if that method renders different components. A method that delegates rendering to another service has no inferred page response. Import the page's `Props` directly in the component.

## PHP page API

Inject `Basteau\Liaison\Liaison`. Use prop helpers at the top level of the props array.

| Method | Behavior |
| --- | --- |
| `render($component, $props = [], $ssr = null)` | HTML document or Inertia response; optional SSR override |
| `location($url)` | Full document navigation |
| `defer($provider, $group = 'default')` | Fetch after mounting; one request per group |
| `optional($provider)` | Only evaluate on an explicit partial reload |
| `merge($provider, $matchOn = null)` | Append a reloaded list or replace matching items; accepts deferred or optional providers |
| `scroll($provider, $page, $hasMore, $matchOn = null, $pageName = 'page')` | List and pagination metadata for `<InfiniteScroll>`; pages start at 1 |

## Frontend modules

| Import | Contents |
| --- | --- |
| `#liaison` | `resolve` for Inertia's `createInertiaApp()`, `start` for tests and the endpoint types |
| `#liaison/<PHP namespace>` | Endpoints per controller, types per DTO, and type and values per backed enum |
| `#liaison/pages/<name>` | `Props` of each page Symfony renders |
| `#liaison/inertia` | Inertia's `Form`, `useForm`, `useHttp`, `Deferred` and `usePoll`, plus `reload` and `request`, typed by your endpoints and props |
| `#liaison/translations` | `trans(id, parameters)` and `trans.inDomain(domain)`, when [translations](guide.md#translations) are configured |
| `#liaison/server` | `serve(app, render)`, only for the [SSR entry](deployment.md#server-rendering) |

`Form`, `useForm` and `useHttp` take an endpoint's target and infer the draft, errors and result from it. `Deferred`, `reload` and `usePoll` accept only the names of page and shared props, or a path inside one. Liaison picks the adapter from the extension of your page files.

Everything else comes from Inertia. Import `Link`, `Head` and `router` from the adapter for your framework. A poll that waits for each response and stops in a hidden tab needs both options:

```ts
usePoll(30_000, { only: ['projects'] }, { background: 'pause', mode: 'rest' })
```

For mapped DTO and upload violations, liaison recognizes the attribute's `validationFailedStatusCode` and returns JSON 422 with all messages per path or redirects an eligible inertia write with 303 and one-shot field errors. An invalid page query without a form, an ordinary HTTP exception or a controller error retains symfony's behavior.

- **Missing properties:** A property without a default that isn't nullable must be in the request. If it's missing or `null`, its error is Symfony's type message, such as "This value should be of type string." Symfony then skips the constraints on the whole DTO, so other invalid fields show no message yet. To return your own message, give the property a default such as `''` and add `#[Assert\NotBlank]`. The default makes the field optional in TypeScript.
- **Error bags:** With `errorBag: 'rename'`, the page's `props.errors` nests the messages under that name: `props.errors.rename.name`. The `errors` of `Form` and `useForm` and the argument of `onError` stay flat: `errors.name`.

## Limitations

- Use static page names and statically known named props. `errors` and `liaison` are reserved. Inference combines render sites for a page: differing values form unions; absent, conditional and deferred fields are optional. A required nullable field can be `null` but isn't absent. `Props` describes a mounted page, not a partial response.
- Give collections precise PHPDoc types, such as `list<ProjectView>` or `array<string, int>`. Backed enums become value unions, with an object of the same name that holds their cases; dates travel as strings. DTOs follow serializer metadata such as `#[SerializedName]` and `#[Ignore]`. Use a dedicated DTO instead of `#[SerializedPath]` or a mapping context that selects serialization groups or omits fields. Validation groups are independent. Test the actual JSON when using custom normalizers or global serializer options: the generator cannot infer arbitrary transformations.
- TypeScript doesn't validate server JSON, compile Symfony constraints into schemas or guarantee DOM values. Even `v-model.number` can yield an empty string. Forms require JavaScript. Use [Formisch](guide.md#reactive-drafts) for a separate editable shape.
