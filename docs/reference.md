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
| Write | `json` | DTO, list, scalar or `void` | `request(target, body)` or `mutation(target)`; form helpers for object inputs |

On GET, use one `#[MapQueryString]` DTO (`key: 'filter'` nests it under `query.filter`) or separate `#[MapQueryParameter]` scalars and backed enums. On writes, use one `#[MapRequestPayload]` DTO. A JSON list uses `#[MapRequestPayload(type: Item::class)] array $items`. Omission differs from `[]`: nullable or defaulted arguments allow omission unless `mapWhenEmpty` forces mapping. Separate `#[MapUploadedFile]` arguments belong on redirect writes. `#[MapUploadedFile(name: 'photo')]` uses `photo` for both the form and its errors.

Generation fails for mixed query mappings, custom filters or resolvers, incompatible formats, multiple verbs and opaque JSON responses such as `JsonResponse`. Fix the reported declaration or use `options: { expose: false }` for a route that needs no generated import. For a GET returning `BinaryFileResponse`, let the browser download it with `<a :href="Reports.download({ id }).url">Download</a>`.

```ts
import { useProjects } from '#liaison/App/Controller/Projects/ProjectsController'
import type { RequestOf, ResponseOf } from '#liaison'

const Projects = useProjects()
const search = Projects.search()
type Filters = RequestOf<typeof search>
const rename = Projects.rename({ id: '42' })
type Body = RequestOf<typeof rename>
const preferences = Projects.updatePreferences()
type Saved = ResponseOf<typeof preferences>
```

- Call `useProjects()` once in setup. Outside Vue, use `bindProjects(getContext)` with a request-local getter returning `{ routing, defaultLocale }`.
- A controller factory imports all its actions. For a layout that needs only one, import `index` from `#liaison/App/Controller/Projects/ProjectsController/index` and call `const list = useAction(index)` in setup. Use `list()` as the link target.
- For direct controller renders, `ResponseOf<typeof target>` gives the mounted page props, or a union if that method renders different components. A method that delegates rendering to another service has no inferred page response. Import the page's `Props` directly in the component.
- Call the action with route parameters, then options (`query`, `fragment`, and `locale` on localized routes). Without route variables, options come first. Put checked queries here, not in Inertia's broad `Link.data`. Unmapped queries are open.
- `Projects.show({ id }).url` reads the target URL. `Projects.show.url({ id })` generates an absolute URL. A target carries the route's method. For multiple routes on one method, select by name before calling, e.g. `Projects.show['project_show']({ id })`.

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
| `useForm(target, initial)` | Reactive fields plus `bind`, `submit(options?)`, errors and state |
| `useSubmission(target)` | `send(payload, options?)`, `cancel()`, readonly `processing` and `failure`; no fields |
| `request(target, input?)` | GET options with `signal`, or the mapped write body. Returns a promise of the declared result. |
| `isValidationError(error, target)` | Narrows `error.errors` to mapped paths for this route |
| `usePoll(interval, reload, options)` | `polling`, `start()` and `stop()` |
| `useTranslator(domain?)` | `trans(key, parameters?)` when translations are configured |

`request()` rejects with `RequestError` for `validation` (mapped 422), `http`, `network`, `protocol` or `cancelled`. `status` is `null` without an HTTP response. A scalar conversion failure or a real 404 stays an HTTP error. Unexpected client errors propagate.

`#liaison/tanstack` and `#liaison/colada` export `query(target, { enabled }?)`, `mutation(target)` and `queryPrefix(action)`. The key contains the route prefix, active locale and resolved URL including base path and query, excluding fragments. For typed cache reads, pass the options through the library's `queryOptions(options).queryKey` or `defineQueryOptions(options).key`. See [cached reads](guide.md#share-cached-reads-across-components).

`useForm` and `useSubmission` accept a redirect or JSON write target, or a getter for the same action. Only redirects accept visit options. Use `send()` for a bodyless JSON command and `request()` for root lists. `submit()` and `send()` return promises; switch on `result.kind`:

| Kind | Meaning |
| --- | --- |
| `success` | Successful visit or JSON response. Only JSON success has `data`. |
| `invalid` | `errors` keyed by wire path or `_form` |
| `failure` | `failure.category` is `http`, `network`, `protocol` or `preparation`; `failure.status` can be `null` |
| `cancelled` | Includes duplicate sends while busy, cancellation, target changes and disposal |

After a successful save, `reset()` restores the submitted draft before any `transform()`. Edits made while saving stay dirty. Call `defaults()` to choose different reset values. `clearErrors()` accepts validation paths such as `_form` or `rows.0.email`, including optional fields absent from the draft. Reset and defaults operate only on seeded fields.

For mapped DTO and upload violations, liaison recognizes the attribute's `validationFailedStatusCode` and returns JSON 422 or redirects an eligible inertia write with 303 and one-shot field errors. An invalid page query without a form, an ordinary HTTP exception or a controller error retains symfony's behavior.

Visit options can include callbacks, not a replacement URL, method, body or error bag. Forms also provide `data()`, `transform(callback)`, `defaults()`, `reset()`, `setError()`, `clearErrors()`, `resetAndClearErrors()`, `cancel()`, `progress`, `hasErrors`, `isDirty`, `wasSuccessful` and `recentlySuccessful`. Avoid field names that collide with form members, including `bind` and `failure`.

## Limitations

- Use static page names and statically known named props. `errors` and `liaison` are reserved. Inference combines render sites for a page: differing values form unions; absent, conditional and deferred fields are optional. A required nullable field can be `null` but isn't absent. `Props` describes a mounted page, not a partial response.
- Give collections precise PHPDoc types, such as `list<ProjectView>` or `array<string, int>`. Backed enums become value unions; dates travel as strings. DTOs follow serializer metadata such as `#[SerializedName]` and `#[Ignore]`. Use a dedicated DTO instead of `#[SerializedPath]` or a mapping context that selects serialization groups or omits fields. Validation groups are independent. Test the actual JSON when using custom normalizers or global serializer options: the generator cannot infer arbitrary transformations.
- TypeScript doesn't validate server JSON, compile Symfony constraints into schemas or guarantee DOM values. Even `v-model.number` can yield an empty string. Forms require JavaScript. Use [Formisch](guide.md#use-formisch-instead-of-liaison-field-state) for a separate editable shape.
