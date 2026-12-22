# Reference

[Options](#options) · [Routes](#routes) · [PHP](#php) · [Vue](#vue) · [Types](#types) · [Vite plugin](#vite-plugin)

## Options

Set these under `liaison` in `config/packages/liaison.yaml`. All are optional.

| Option | Default | Meaning |
| --- | --- | --- |
| `frontend_dir` | `frontend` | The folder with the Vue app |
| `page_dirs` | `[<frontend_dir>/pages]` | Folders with Vue pages. `*` matches one folder and becomes the [page prefix](integration.md#load-pages-from-modules). |
| `dto_dirs` | `[]` | Folders with DTOs that need TypeScript types. `*` matches one folder. |
| `error_page` | none | Vue page for failed page loads, outside debug mode |
| `translations` | `false` | Adds [`useTranslator`](integration.md#translations) |
| `template` | `@Liaison/app.html.twig` | HTML document around the Vue app |
| `entrypoints_file` | `public/liaison/entrypoints.json` | Vite's asset manifest, as an absolute path. Use `%kernel.project_dir%`. |
| `csrf_id` | none | Token ID for [session tokens](integration.md#csrf-tokens-in-the-session) |
| `ssr` | `false` | [Server rendering](integration.md#server-rendering) |
| `ssr_url` | `http://127.0.0.1:13714` | Address of the renderer |
| `ssr_timeout` | `1.0` | Seconds before the browser renders the page instead |

## Routes

| Setting | Meaning |
| --- | --- |
| `defaults: { _liaison: true }` | Adds the route to the Vue app |
| `options: { expose: false }` | Skips the generated import |
| `options: { liaison_controller: 'Class::method' }` | Names the controller when the route uses a service ID |

The HTTP method and return type decide which helper accepts an import. Declare one method and at most one mapped DTO per route.

| Method | Format | Return type | Helper |
| --- | --- | --- | --- |
| GET | | `Response` | `<Link>` with `path()` |
| POST, PUT, PATCH, DELETE | | `RedirectResponse` | `useForm` |
| GET | `json` | DTO, list or scalar | `useQuery` |
| POST, PUT, PATCH, DELETE | `json` | DTO, list, scalar or `void` | `useMutation` |

Any other combination only works with `path()` and `url()`. `liaison:generate` then prints the reason.

## PHP

Inject `Kuleuven\Liaison\Liaison`.

| Method | Result |
| --- | --- |
| `render($component, $props = [], $ssr = null)` | A Vue page. `ssr: false` skips server rendering. |
| `location($url)` | A full page load. A normal redirect already does this for Twig pages and other sites. |
| `defer($provider, $group = 'default')` | A prop that loads after the first render. Each group is one request. |
| `optional($provider)` | A prop that only loads when a reload names it |
| `merge($provider, $matchOn = null)` | A list that grows on reload. Also accepts `defer()` or `optional()`. `matchOn` names the field that identifies an item. |
| `scroll($provider, $page, $hasMore, $matchOn = null, $pageName = 'page')` | One page of a list for `<InfiniteScroll>` |

The prop names `errors` and `liaison` are reserved.

`Kuleuven\Liaison\Test\PageAssertions` adds `assertPage($response, $component, $props = [])` and `page($response)` to a PHPUnit test case.

## Vue

Import these from `#liaison`.

| Function | Result |
| --- | --- |
| `defineLiaison({ layout, title, progress, setup })` | The app in `frontend/liaison.ts`. `progress` takes Inertia's options, or `false` to hide the bar. |
| `useRouter()` | `path()`, `url()` (absolute) and `action()` (`{ method, url }`) |
| `useForm(endpoint, initial)` | See below |
| `useQuery(endpoint, { params, query, enabled, debounce })` | `data`, `errors`, `failure`, `isLoading`, `refetch()` |
| `useMutation(endpoint, { params, query })` | `data`, `errors`, `failure`, `isLoading`, `mutate(body)` |
| `usePoll(interval, reload, options)` | `polling`, `start()`, `stop()` |
| `useTranslator()` | `trans()`, when `translations` is on |

Call the `use…` functions in `<script setup>`.

- `path()`, `url()`, `action()` and `form.submit()` take the route parameters first, if the route has any, and then options.
- The URL options are `query`, `fragment` and, for localized routes, `locale`.
- `action()` also works as the `href` of a link that writes: `<Link :href="action(Projects.signOut)" as="button">`.
- `params`, `query` and `enabled` can be values, refs or functions.
- `refetch()` and `mutate()` return `{ ok, data }`. `data` is `null` when the PHP action returns `void`.
- If one PHP method has several routes, choose one by name: `Projects.show['project_show']`.

A form has its fields and:

| Member | Meaning |
| --- | --- |
| `submit(params?, options?)` | Sends the form. Accepts Inertia's visit options, such as `onSuccess`. |
| `errors`, `hasErrors` | The first message per field, with `_form` for the whole object |
| `failure` | `{ status }` when the request failed for another reason |
| `processing`, `progress` | The state of the request and of an upload |
| `wasSuccessful`, `recentlySuccessful`, `isDirty` | State for messages and buttons |
| `transform(callback)` | Changes the body before it is sent |
| `reset(...fields)`, `defaults(...)` | Restores or replaces the starting values |
| `setError(errors)`, `clearErrors(...fields)`, `resetAndClearErrors(...fields)` | Manages errors |
| `data()`, `cancel()` | The current values, or stops the request |

Initialize every field you want to edit. A field cannot share a name with these members.

## Types

| PHP | TypeScript |
| --- | --- |
| `string`, `bool`, `null` | `string`, `boolean`, `null` |
| `int`, `float` | `number` |
| `mixed` | `unknown` |
| `DateTimeInterface`, `DateInterval`, `DateTimeZone`, `Uuid`, `Ulid` | `string` |
| Backed enum | Union of its values |
| `int\|string`, `?Item` | `number \| string`, `Item \| null` |
| `list<Item>`, `Item[]` | `Item[]` |
| `array<string, Item>` | `Record<string, Item>` |
| `array{x: int, y?: int}` | `{ x: number; y?: number }` |
| `#[MapUploadedFile]` argument | `File \| null`, or `File[]` for several files |

Fields follow Symfony's serializer, including getters, `#[SerializedName]` and `#[Ignore]`. An input field is optional if PHP has a default or accepts `null` in the constructor.

Serialization groups and custom normalizers do not change the generated types. When a type has no TypeScript equivalent, `liaison:generate` fails and lists every such property.

Liaison deletes every other `.ts` file in `<frontend_dir>/generated/`, except in `translations/`.

## Vite plugin

`liaison()` in `vite.config.mts` regenerates types while Vite runs.

| Option | Default |
| --- | --- |
| `projectDir` | `..`, the Symfony root as seen from the Vue app |
| `watch` | `['src', 'config', 'translations']`, relative to `projectDir` |
| `command` | The `generate` script in `package.json` |
