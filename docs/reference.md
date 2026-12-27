# Reference

Look up a command, option, method or type. A linked name opens the guide that uses it.

The examples use this import:

```ts
import * as Projects from '#liaison/App/Controller/ProjectsController'
```

## Commands

| Command | Arguments and options | What it does |
| --- | --- | --- |
| [`liaison:install <framework>`](getting-started.md#create-the-frontend) | `vue`, `react` or `svelte`. The command asks if you leave it out. | Creates missing frontend files. Keeps existing files and prints a diff for each one that differs. |
| [`liaison:generate`](getting-started.md#daily-workflow) | `-v` shows the stack trace of an error | Writes `<frontend_dir>/generated/`. Writes nothing if it finds an error. |
| [`liaison:doctor`](deployment.md#build-and-deploy) | `--ssr` also checks the renderer when `ssr.enabled` is `false` | Checks that the asset manifest has the `liaison` entry. With server rendering on, also checks that the renderer and the browser scripts come from the same build. |

Each command exits with a nonzero status when it fails. `liaison:generate` needs phpstan, which is a development dependency.

## Configuration

Set these options under `liaison` in `config/packages/liaison.yaml`.

| Option | Default | Purpose |
| --- | --- | --- |
| [`frontend_dir`](existing-projects.md#choose-your-directories) | `frontend` | Frontend directory |
| [`page_dirs`](existing-projects.md#choose-your-directories) | `[<frontend_dir>/pages]` | Directories that contain page components |
| [`analysis_dirs`](existing-projects.md#choose-your-directories) | `[src]` | PHP directories that contain `render()` and `addFlash()` calls |
| `dto_dirs` | `[]` | PHP directories whose classes and backed enums always get a type, also when no endpoint or page uses them |
| [`template`](pages.md#change-the-html-document) | `@Liaison/app.html.twig` | Twig template of the HTML document |
| [`entrypoints_file`](existing-projects.md#use-one-vite-build) | `%kernel.project_dir%/public/liaison/entrypoints.json` | Absolute path of the asset manifest |
| [`translations.domains`](translations.md#export-messages) | none, required in `translations` | Domains to export |
| [`translations.keys_patterns`](translations.md#export-messages) | none, required in `translations` | Keys to export. `*` is a wildcard and a leading `!` excludes keys. |
| [`csrf_id`](security.md#choose-a-csrf-strategy) | unset | Token ID for session tokens. When unset, liaison checks the origin of the request. |
| [`encrypt_history`](security.md#sign-out) | `false` | Encrypts inertia's history state |
| [`error_page`](#error-page) | unset | Page component that receives `status` when a page load fails |
| [`devtools`](testing.md#inspect-requests) | on in debug mode, except in the `test` environment | Records requests for the inertia devtools. Never records outside debug mode. |
| [`ssr`](server-rendering.md#turn-it-on) | `false` | `true` turns on server rendering with the defaults below |
| [`ssr.enabled`](server-rendering.md#turn-it-on) | `true` if you set any other `ssr` option | Renders every page on the server unless `render()` says otherwise |
| [`ssr.url`](server-rendering.md#run-the-renderer) | `http://127.0.0.1:13714` | Private URL of the renderer, without `/render` |
| [`ssr.timeout`](server-rendering.md#when-a-render-fails) | `1.0` | Seconds for one render, including time in the queue. The minimum is `0.01`. |

### Directory rules

- Write paths relative to the symfony project, without `.` or `..`.
- In `page_dirs` and `dto_dirs`, `*` matches one directory name. In `page_dirs`, that name starts the [page name](existing-projects.md#choose-your-directories).
- `analysis_dirs` accepts no wildcard. Each directory must exist.
- No directory can be inside `<frontend_dir>/generated`.
- A page file has the extension `.vue`, `.tsx`, `.jsx` or `.svelte`. Its name has only letters, digits, `_` and `-`. Liaison ignores other files.

### Error page

Outside debug mode, liaison renders the `error_page` component when a GET request to a `_liaison` route or an inertia link fails. The component receives `status: number` and your shared props.

Symfony still handles failed writes, JSON endpoints, partial reloads and unknown URLs that a visitor opens directly.

## Routes

Give a route these settings to use it with liaison.

| Setting | Effect |
| --- | --- |
| `defaults: { _liaison: true }` | Inertia can visit the route, liaison checks CSRF on writes, and generation creates an endpoint |
| `defaults: { _liaison: false }` | Every visit to this page loads a new document. |
| `options: { expose: false }` | Generation creates no endpoint. The route still works and is still public. |
| `options: { liaison_controller: 'App\Controller\ProjectsController::show' }` | Names the action when `_controller` is a service ID |

To cover a directory, set the default on its import in `config/routes.yaml`:

```yaml
projects:
  resource: ../src/Controller/Projects/
  type: attribute
  defaults: { _liaison: true }
```

- Import only directories without actions that twig forms post to. Those posts would get a `403`.
- Put this import below any other import of the same directory, because symfony uses the last definition of a route.
- The import also overrides a `_liaison: false` on an action.

### Method, format and return type

Declare one HTTP method: GET, POST, PUT, PATCH or DELETE.

| Method | Format | Declared return type | Use the endpoint with |
| --- | --- | --- | --- |
| GET | none | `Response` | `Link` |
| GET | none | `BinaryFileResponse` or `StreamedResponse` | A plain `<a :href="Reports.download({ id }).url">` |
| Write | none | `RedirectResponse` | `Form` or `useForm` |
| GET | `json` | DTO, list or scalar | `request` or `useHttp` |
| Write | `json` | DTO, list, scalar or `void` | `useHttp` |

A JSON action can't return a `Response` such as `JsonResponse`, because that hides the type. A `void` action or a `null` result sends an empty 204 response.

### Input

| Attribute | Methods | Rules |
| --- | --- | --- |
| `#[MapQueryParameter]` | All | A string, int, float, bool or backed enum, without a custom filter |
| `#[MapQueryString]` | GET | One DTO. Not together with `#[MapQueryParameter]`. `key: 'filter'` puts the fields under `query.filter`. |
| `#[MapRequestPayload]` | Writes | One DTO. The argument can't be nullable or have a default. Make its properties optional instead. |
| `#[MapRequestPayload(type: Item::class)] array $items` | Writes with format `json` | The body is a list. Not together with uploads. `useHttp` can't send it, so call `http.getClient().request({ ...Projects.import(), data: items })` with `http` from `@inertiajs/core`. |
| `#[MapUploadedFile]` | POST | `UploadedFile`, `?UploadedFile`, `array` or `UploadedFile ...$pages`. `name: 'photo'` renames the field and its errors. See [upload files](forms.md#upload-files). |

- Use different names for route parameters, query fields, DTO fields and files.
- Don't use a custom `resolver`. Generation can't know its input type.
- If you set `acceptFormat`, include `json`, and also `form` when the action accepts files.
- `_form` is reserved for errors without a field.

## Endpoints

Generation writes one module per controller, at `#liaison/` plus the full PHP class name. Each action is a named export. `__invoke` is the default export.

Calling an endpoint returns `{ url, method }`, which inertia's `Link`, `Form` and `router` accept.

| Call | When |
| --- | --- |
| `Projects.index()` | The route has no parameters |
| `Projects.show({ id: '42' })` | The route has parameters |
| `Projects.show({ id: '42' }, { fragment: 'activity' })` | You need options. They come after the route parameters. |
| `Projects.search({ query: { q: 'orchard' } })` | The action maps a query. Without route parameters, options are the only argument. |
| `About.index({ locale: 'fr' })` | The route of another controller, `About`, is localized. The default is the locale of the current request. |
| `Projects.show.absolute({ id: '42' })` | You need the full URL as a string |
| `Projects.show['project_show']({ id: '42' })` | The action has several routes. Select one by its route name. |

`Projects.rename.fields` contains the name and HTML attributes of each control of a write action. See [name controls with fields](forms.md#name-controls-with-fields). A list payload has no `fields`.

Call an endpoint in a component, a store or a function. A call while a module loads throws. In a test, [call `start()` first](testing.md#test-a-component).

### Endpoint types

Import these types from `#liaison`.

| Type | Describes |
| --- | --- |
| `ParamsOf<typeof Projects.show>` | Route parameters |
| `QueryOf<typeof Projects.search>` | Query fields |
| `RequestOf<typeof Projects.rename>` | Query fields of a GET, or the body of a write |
| `ResponseOf<typeof Projects.updatePreferences>` | Result of a JSON action, or the props of the pages that an action renders |
| `Target` | The `{ url, method }` that an endpoint returns |
| `FieldAttributes` | One entry in `fields` |

`ResponseOf` is `unknown` for a page action that lets another service call `render()`. Import the page's `Props` instead.

### PHP types in typescript

| PHP | TypeScript |
| --- | --- |
| `int`, `float` | `number` |
| `void` | `null` |
| Backed enum | A union of its values, and an object with the same name that holds the cases |
| Date | `string` with a time, such as `2026-12-26T00:00:00+00:00` (RFC 3339) |
| Date interval, time zone or symfony UID | `string` |
| `list<ProjectView>` or `ProjectView[]` in PHPDoc | `ProjectView[]` |
| `array<string, int>` in PHPDoc | `Record<string, number>` |
| `array{name: string}` in PHPDoc | `{ name: string }` |
| `UploadedFile` | `File \| null` |
| Several files | `File[]` |
| Other concrete class | An object with the fields that symfony's serializer reads |

Types of a DTO are in the module with its class name. The type of a request DTO ends in `Input`:

```ts
import type { ProjectView } from '#liaison/App/Dto/ProjectView'
import type { RenameProjectInput } from '#liaison/App/Dto/RenameProject'
```

A request field is optional if its property has a default. A nullable constructor argument is optional too. `#[SerializedName]` and `#[Ignore]` apply.

## Page methods

Inject `Basteau\Liaison\Liaison`. Call the last four methods at the top level of the props array.

| Method | Behavior | Type in `Props` |
| --- | --- | --- |
| [`render(string $component, array $props = [], ?bool $ssr = null)`](pages.md#render-a-page) | Returns the HTML document or inertia's JSON response. `$ssr` overrides `ssr.enabled`. | |
| `location(string $url)` | Returns a `Response` that makes the browser load a new document at this URL, for example a twig page or an external site | |
| [`defer(Closure $provider, string $group = 'default')`](pages.md#load-props-later) | Loads after the first render, with one request per group. | Optional |
| [`optional(Closure $provider)`](pages.md#load-props-later) | Loads only when a partial reload names it | Optional |
| [`merge(Closure\|Prop $provider, ?string $matchOn = null)`](pages.md#load-props-later) | On a partial reload, appends to the list in the browser. Items with the same `$matchOn` field are replaced. Accepts the result of `defer()` or `optional()`. | As its provider |
| [`scroll(Closure $provider, int $page, bool $hasMore, ?string $matchOn = null, string $pageName = 'page')`](pages.md#load-props-later) | Sends one page of a list to inertia's `<InfiniteScroll>`. Pages start at 1. | Required |

PHP also has the [`SharedProps`](pages.md#share-props-with-every-page) interface, [flash messages](pages.md#show-a-message-after-a-redirect) and the [`PageAssertions`](testing.md#test-a-page) test trait.

## Frontend modules

| Import | Exports |
| --- | --- |
| [`#liaison`](pages.md#add-a-layout) | `resolve` for `createInertiaApp()`, `start` for tests, and the [endpoint types](#endpoint-types) |
| [`#liaison/<PHP class name>`](pages.md#link-between-pages) | Endpoints of a controller, types of a DTO, or type and cases of a backed enum |
| [`#liaison/pages/<page name>`](pages.md#render-a-page) | `Props` of a page |
| [`#liaison/inertia`](forms.md#submit-a-form) | The typed inertia functions below |
| [`#liaison/translations`](translations.md#translate-in-a-component) | `trans(id, parameters)` and `trans.inDomain(domain)`. Exists only when you configure `translations`. |
| [`#liaison/server`](server-rendering.md#run-the-renderer) | `serve(app, render)`, for `ssr.ts` |

`start({ locale })` also accepts `baseUrl`, `scheme`, `host`, `httpPort` and `httpsPort`.

### Typed inertia functions

These are inertia's own functions with stricter types, except `request`, which liaison adds. Import everything else, such as `Link`, `Head` and `router`, from the inertia package of your framework.

- [`Form`](forms.md#submit-a-form) takes a target as `action`.
- [`useForm(target, draft)`](forms.md#keep-the-draft-in-javascript) and [`useHttp(target, draft)`](json-requests.md#send-a-json-request) also accept a function that returns the target. Their `submit()` takes only options.
- [`request(target, { signal })`](json-requests.md#read-data-with-a-query-library) returns the result of a GET endpoint, or rejects with inertia's `HttpResponseError`. The action must return a value. After `null`, `request` rejects with a `SyntaxError`.
- [`Deferred`, `reload`](pages.md#load-props-later) and [`usePoll`](https://inertiajs.com/docs/v3/data-props/polling) accept names of page and shared props, or a path such as `project.name`.

### Vite plugin

`vendor/basteau/symfony-liaison/frontend/runtime/vite.ts` exports two functions. The installer adds both to your vite config.

`liaison(options)` resolves the `#liaison` imports. In development, it also runs generation when a watched file changes and shows errors in the browser.

| Option | Default | Purpose |
| --- | --- | --- |
| `projectDir` | `..` | Symfony project, relative to the vite root |
| `watch` | `src`, `frontend/pages`, `config`, `templates`, `translations`, `modules`, `composer.json`, `composer.lock`, `phpstan.neon`, `phpstan.neon.dist`, `bin/console` and the liaison package | Files and directories, relative to `projectDir`. Your list replaces the default. |
| `generatedDir` | `generated` | Generated files, relative to the vite root |
| `command` | `[process.execPath, '--run', 'generate']` | Command that runs generation, as a program and its arguments. |

`ssrDefine(entrypoints)` puts the fingerprint of the browser scripts in the renderer. Pass the path of `entrypoints.json`.

## Validation responses

| Request | Response to invalid input |
| --- | --- |
| JSON endpoint, read or write | 422 with `{ "errors": { "name": ["Enter a name."] } }`, with all messages per field |
| Inertia write to a redirect action | 303 to the page with the form, which receives the first message per field in `props.errors`, once |
| [Live validation](forms.md#validate-before-submit) | 422 with all messages for the requested fields, or 204 if they are valid. The action doesn't run. |
| Write to a redirect action without inertia, without a session, or from a page that isn't a local `_liaison` GET route | Symfony's response, 422 by default |
| Page with an invalid `#[MapQueryString]`, or any route with an invalid `#[MapQueryParameter]` | Symfony's response, 404 by default |

Liaison doesn't change exceptions that your own code throws.

### Error keys

The guide [show errors](forms.md#show-errors) lists the keys. With `#[MapQueryString(key: 'filter')]`, a key starts with `filter.`, such as `filter.name`.

### Missing properties

If a required constructor argument is missing or `null`, symfony reports a type error. One example is "This value should be of type string." Symfony then skips all constraints of the DTO, so other invalid fields show no message yet.

To show your own message, give the argument a default such as `''` and add `#[Assert\NotBlank]`. The default makes the field optional in typescript.

## Limitations

- **Page names.** Pass a constant string to `render()`.
- **Props.** PHPStan must know the keys and types. `errors` and `liaison` are reserved.
- **Several `render()` calls for one page.** A prop with different types becomes a union. A prop that is missing in one call is optional.
- **`Props`.** It describes the page after a full load, not the response to a partial reload.
- **Serialization.** `#[SerializedPath]` and contexts that select groups or omit fields fail generation. Use a separate DTO.
- **Custom normalizers.** Generation can't see what a normalizer or a global serializer option changes. Test the actual JSON.
- **Run time.** TypeScript doesn't check the JSON that arrives or what a visitor types.
- **JavaScript.** Forms need it.
