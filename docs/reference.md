# Reference

## Configuration

All options are under `liaison` in `config/packages/liaison.yaml`.

| Option | Default | Purpose |
| --- | --- | --- |
| `frontend_dir` | `frontend` | App root relative to the Symfony project |
| `page_dirs` | `[<frontend_dir>/pages]` | Vue page roots; wildcard folders supply page prefixes |
| `analysis_dirs` | `[src]` | Existing project-relative PHP directories for page inference |
| `dto_dirs` | `[]` | Additional DTO roots for TypeScript generation |
| `translations` | disabled | [Public `domains` and `keys_patterns`](integration.md#translations) |
| `template` | `@Liaison/app.html.twig` | HTML shell |
| `entrypoints_file` | `%kernel.project_dir%/public/liaison/entrypoints.json` | Absolute Reprise manifest path |
| `csrf_id` | unset | Override the default same-origin strategy with Symfony's token manager and this token ID |
| `encrypt_history` | `false` | Encrypt inertia history in secure browser contexts. [Clear it on confirmed identity changes](authentication.md#invalidate-history-before-leaving). |
| `error_page` | unset | Vue error component receiving `status` outside debug mode |
| `ssr` | `false` | Set `true` for a local renderer or supply the settings below. [Deployment guide](integration.md#server-rendering) |
| `ssr.enabled` | `true` when configured | Render initial GET requests by default. Set `false` for opt-in pages. |
| `ssr.url` | `http://127.0.0.1:13714` | Private renderer origin, without `/render` |
| `ssr.timeout` | `1.0` | Total time budget in seconds, including queueing (minimum `0.01`) |

`liaison:install` creates missing frontend files. `liaison:generate` owns `<frontend_dir>/generated/`. `#liaison` resolves to `generated/liaison.ts`; `#liaison/*` resolves to `generated/*.ts` with the **full** PHP namespace. The Vite plugin's `projectDir` points to Symfony, `watch` lists project-relative roots, `generatedDir` is relative to Vite and `command` defaults to Node running the `generate` script.

## Routes and targets

Enroll routes with `defaults: { _liaison: true }`. `options: { expose: false }` skips export. For a service ID, supply `options: { liaison_controller: 'App\Controller\ProjectsController::show' }`. Declare one HTTP verb. Writes are POST, PUT, PATCH or DELETE.

| Method | Route format | Declared return | Use |
| --- | --- | --- | --- |
| GET | page | `Response` | Inertia `<Link :href="target">` |
| Write | page | `RedirectResponse` | `useForm` or `useSubmission` |
| GET | `json` | DTO, list or scalar | `request(target, { signal }?)` or `query(target)` |
| Write | `json` | DTO, list, scalar or `void` | `request`, `mutation` or `useSubmission`; `useForm` for object bodies |

- **Query:** GET accepts one `#[MapQueryString]` DTO (`key: 'filter'` nests it under `query.filter`) or separate `#[MapQueryParameter]` scalars and backed enums. Writes support `#[MapQueryParameter]` alongside the body, not `#[MapQueryString]`. Pass mapped query fields in the router's `query` option. Endpoints without a query mapping take no `query` option.
- **Body:** Omit the mapping for a bodyless command. Otherwise declare one required, non-nullable `#[MapRequestPayload]` DTO. Make individual properties optional, not the payload argument. JSON writes also accept `#[MapRequestPayload(type: Item::class)] array $items` for a root list. Pass the list itself, even when empty.
- **Uploads:** Use `#[MapUploadedFile] UploadedFile $cover` for one file, `?UploadedFile` for an optional file, and `array $pages` or `UploadedFile ...$pages` for multiple files. Use POST with a redirect or JSON result, alone or with an object DTO, never a root list. `#[MapUploadedFile(name: 'photo')]` uses `photo` for both the field and its errors. Keep query, DTO and file names distinct. See [multipart encoding](guide.md#upload-files).

Generation fails for mixed query mappings, custom filters or resolvers, incompatible formats, multiple verbs and opaque JSON responses such as `JsonResponse`. Fix the reported declaration or use `options: { expose: false }` for a route that needs no generated import. For a GET returning `BinaryFileResponse`, let the browser download it with `<a :href="route(Reports.download, { id }).url">Download</a>`.

```ts
import { useRouter } from '#liaison'
import type { ParamsOf, QueryOf, RequestOf, ResponseOf } from '#liaison'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'

const { route, absolute } = useRouter()
const rename = route(Projects.rename, { id: '42' })
const shareUrl = absolute(Projects.show, { id: '42' }, { fragment: 'activity' })
type Params = ParamsOf<typeof Projects.show>
type Filters = QueryOf<typeof Projects.search>
type Body = RequestOf<typeof rename>
type Saved = ResponseOf<typeof Projects.updatePreferences>
```

- Call `useRouter()` in setup. Outside Vue, import `createRouter` from `#liaison` and use `const { route, absolute } = createRouter(() => ({ routing, defaultLocale }))` with request-local context. `route` returns a snapshot with `endpoint`, `method`, `url` and `locale`. `absolute` takes the same arguments and returns a URL string.
- Import the controller module by its full PHP namespace. Named exports correspond to methods; `__invoke` is the default export. For multiple routes on one method, select a single endpoint by route name, e.g. `route(Projects.show['project_show'], { id })`.
- Pass route parameters after the endpoint, then options (`query`, `fragment`, and `locale` on localized routes). Without route variables, options come immediately after the endpoint. The target records the requested locale, falling back to the current request locale and then the default. Use router options rather than Inertia's broad `Link.data`.
- The type helpers accept an endpoint or a resolved target. `RequestOf` describes GET query fields or the write body; `QueryOf` gives the query independently of the verb.
- For direct controller renders, `ResponseOf<typeof target>` gives the mounted page props, or a union if that method renders different components. A method that delegates rendering to another service has no inferred page response. Import the page's `Props` directly in the component.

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

## Vue helpers

Import from `#liaison`. Call composables during setup.

| Helper | Interface |
| --- | --- |
| `defineLiaison(options)` | App configuration: `layout`, `title`, `progress`, `setup` |
| `useForm(target, initial)` | Object body only. Edit `form.fields`, bind uploads with `form.file(key)` and call `form.submit()`. Takes a target snapshot, not a getter. |
| `useSubmission(targetOrGetter)` | No field state. Use `send()` for bodyless writes or `send(body)` for objects and JSON lists. A getter must keep the same endpoint. |
| `request(target)` | JSON GET (optionally pass `{ signal }` as a second argument) or a bodyless JSON write |
| `request(target, body)` | JSON write with a required object or list body. Returns a promise of the declared result. |
| `isValidationError(error, target)` | Narrows `error.errors` to mapped paths for this route |
| `usePoll(interval, reload, options)` | `polling`, `start()` and `stop()` |

Import `useTranslator(domain?)` from `#liaison/translations` when [translations](integration.md#translations) are configured. Import `serve` from `#liaison/server` only in the [SSR entry](integration.md#server-rendering).

`request()` rejects with `RequestError` for `validation` (mapped 422), `http`, `network`, `protocol` or `cancelled`. `status` is `null` without an HTTP response. A scalar conversion failure or a real 404 stays an HTTP error. Unexpected client errors propagate.

`#liaison/tanstack` and `#liaison/colada` export `query(target, { enabled }?)`, `mutation(target)` and `queryPrefix(endpoint)`. The key contains the route prefix, requested locale and resolved URL including base path and query, excluding fragments. For typed cache reads, pass the options through the library's `queryOptions(options).queryKey` or `defineQueryOptions(options).key`. See [cached reads](guide.md#share-cached-reads-across-components).

Both write helpers expose `processing`, `progress` (percentage or `null`), `failure` and `cancel()`. Only redirects accept visit options: `submit(options)`, `send(options)` for a bodyless redirect or `send(body, options)` otherwise. Options are `preserveScroll`, `preserveState`, `replace` and `invalidateCacheTags`. Await `submit()` or `send()` and switch on `result.kind`:

| Kind | Meaning |
| --- | --- |
| `success` | Successful visit or JSON response. Only JSON success has `data`. |
| `invalid` | `errors` keyed by wire path or `_form` |
| `failure` | `failure.category` is `http`, `network`, `protocol` or `preparation`. Only `http` guarantees a numeric `status` and exposes `headers.get(name)`. |
| `cancelled` | Includes duplicate sends while busy, cancellation, target changes and disposal |

`form.reset()` restores the initial draft or the last successful submission and clears file selections. Edits made while saving stay dirty; success clears only unchanged selections. `form.defaults()` records the current fields except files as the new reset values. `form.isDirty` compares the draft to those defaults. Clear validation errors separately with `form.clearErrors()` or pass paths such as `_form` or `rows.0.email`, including optional fields absent from the draft.

For mapped DTO and upload violations, liaison recognizes the attribute's `validationFailedStatusCode` and returns JSON 422 or redirects an eligible inertia write with 303 and one-shot field errors. An invalid page query without a form, an ordinary HTTP exception or a controller error retains symfony's behavior.

## Limitations

- Use static page names and statically known named props. `errors` and `liaison` are reserved. Inference combines render sites for a page: differing values form unions; absent, conditional and deferred fields are optional. A required nullable field can be `null` but isn't absent. `Props` describes a mounted page, not a partial response.
- Give collections precise PHPDoc types, such as `list<ProjectView>` or `array<string, int>`. Backed enums become value unions; dates travel as strings. DTOs follow serializer metadata such as `#[SerializedName]` and `#[Ignore]`. Use a dedicated DTO instead of `#[SerializedPath]` or a mapping context that selects serialization groups or omits fields. Validation groups are independent. Test the actual JSON when using custom normalizers or global serializer options: the generator cannot infer arbitrary transformations.
- TypeScript doesn't validate server JSON, compile Symfony constraints into schemas or guarantee DOM values. Even `v-model.number` can yield an empty string. Forms require JavaScript. Use [Formisch](guide.md#use-formisch-instead-of-liaison-field-state) for a separate editable shape.
