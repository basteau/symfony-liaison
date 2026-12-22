# Guide

This guide covers daily work in a Liaison app. It assumes you finished [Getting started](getting-started.md). The examples come from the [demo app](../fixtures/app/).

[Routes and links](#routes-and-links) · [Page data](#page-data) · [Forms](#forms) · [JSON requests](#json-requests) · [Errors](#errors) · [Layout and plugins](#layout-and-plugins) · [Testing](#testing)

## Routes and links

Add `defaults: ['_liaison' => true]` to a route, or set it once on a [route import](../fixtures/app/config/routes.yaml). It turns on CSRF checks for writes and generates a TypeScript import. Access control stays in Symfony.

Link between Vue pages with Inertia's `Link` and the generated import:

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'

const { path } = useRouter()
</script>

<template>
  <Link :href="path(Projects.show, { id: '42' })">Orchard</Link>
</template>
```

The import path is the controller's namespace with `App\` replaced by `#liaison/`. An invokable controller has a default export. If several routes share one method, pick one by name with `show['route_name']`.

Pass the query after the route parameters: `path(Projects.show, { id: '42' }, { query: { page: 2 } })`.

In Twig, use a normal `<a href="{{ path('project_index') }}">`. When a visit from Vue ends at a Twig page or another site, Liaison loads it as a full page. With UX Turbo, add `data-turbo="false"` to links that go to Vue pages.

## Page data

```php
return $liaison->render('Projects/Show', [
    'project' => $projects->visibleProject($id),
    'cover' => fn(): ?string => $projects->cover($id),
    'activity' => $liaison->defer(fn(): ActivityList => $projects->activity($id)),
]);
```

`Projects/Show` loads `frontend/pages/Projects/Show.vue`. Each key becomes a prop.

> **Pass DTOs, never entities.** The browser receives every public property and getter of the objects you pass.

| Value | When it runs |
| --- | --- |
| A plain value | On every request |
| A closure | When the page needs that prop |
| `defer()` | Right after the first render |
| `optional()` | Only when you call `router.reload({ only: ['members'] })` |
| `merge()` | Like a closure, but reloads add items to the list |
| `scroll()` | Like `merge()`, for Inertia's [`<InfiniteScroll>`](https://inertiajs.com/docs/v3/data-props/infinite-scroll) |

The last four only work at the top level of `render()`. Mark deferred and optional props with `?` in `defineProps`, and wrap deferred content in `<Deferred>`:

```vue
<Deferred data="activity">
  <template #fallback>Loading…</template>
  <template #rescue>Activity is unavailable.</template>
  <p v-for="item in activity?.items" :key="item">{{ item }}</p>
</Deferred>
```

If a deferred provider throws, Liaison logs the exception and shows the `rescue` slot.

**Types.** List your page DTO folders to generate types for them, then import them from `#liaison/Dto/…`. DTOs that a controller receives or returns as JSON are found automatically.

```yaml
# config/packages/liaison.yaml
liaison:
  dto_dirs: [src/Dto/Frontend]
```

**Shared props.** Implement [`SharedProps`](../liaison/src/SharedProps.php) on a service to add props to every page, such as the current user.

**Flash messages.** Call `$this->addFlash('liaison', ['saved' => true])` before a redirect and read `usePage().flash.saved` in Vue.

**Polling.** `usePoll<Props>(30_000, { only: ['projects'] })` refreshes props and pauses in background tabs.

## Forms

Return a `RedirectResponse` from an action with one mapped DTO:

```php
#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(string $id, #[MapRequestPayload] RenameProject $input): RedirectResponse
```

```ts
const form = useForm(Projects.rename, { name: project.name })
const save = () => form.submit({ id: project.id })
```

Bind `v-model="form.name"`, show `form.errors.name`, and disable the button with `form.processing`. Errors about the whole object are in `form.errors._form`. If the request fails for another reason, `form.failure.status` holds the HTTP status, or `null` without a connection.

Validation errors return to the page through the session, so the form's own page must be a Liaison route.

**Uploads.** Add an argument with `#[MapUploadedFile]` and set the field of the same name to a `File`. Use POST. Image and MIME type constraints need `symfony/mime`. Symfony checks one argument at a time, so a file error can appear after the user fixes the other fields. The demo has a [controller](../fixtures/app/src/Controller/Projects/ProjectsController.php) and a [form](../fixtures/app/frontend/pages/Projects/Show.vue).

## JSON requests

Use these when the user stays on the page. Set `format: 'json'` on the route and return a DTO, a list or nothing.

```php
#[Route('/data/projects', name: 'project_search', methods: ['GET'], format: 'json')]
public function search(#[MapQueryString] SearchProjects $query = new SearchProjects()): SearchResults
```

`useQuery` runs when the component mounts and again when its input changes. It keeps the old result until the new one arrives.

```ts
const { data, errors, failure, isLoading, refetch } = useQuery(Projects.search, {
  query: () => ({ q: term.value }),
  enabled: () => term.value !== '',
  debounce: 250,
})
```

`useMutation` sends a write when you call `mutate`:

```ts
const { mutate, errors, failure, isLoading } = useMutation(Projects.updatePreferences)

const { ok, data } = await mutate({ compact: true })
```

`ok` is `false` when validation or the request failed, and when another call is still running. The reason is in `errors` or `failure`. An action that returns `void` gives `data: null`.

## Errors

In production, show a Vue page for failed page loads such as 403, 404 and 500:

```yaml
liaison:
  error_page: Error
```

`frontend/pages/Error.vue` receives a `status` prop. In debug mode you keep Symfony's exception page. Failed writes, JSON requests and background reloads keep Symfony's response, so handle those with `failure`.

**A write returns 403.** Liaison checks that writes come from your own site. Everything sent through Inertia or the helpers is covered. With plain `fetch`, send the content of the `liaison-csrf` meta tag as `X-CSRF-Token`. Behind a proxy, check Symfony's [trusted proxies](https://symfony.com/doc/current/deployment/proxies.html).

**The session expired.** Page visits and forms go to your login page. JSON requests should get a `401` instead, as in the demo's [login entry point](../fixtures/app/src/Security/LoginEntryPoint.php).

## Layout and plugins

Configure the app in `frontend/liaison.ts`. A layout set here stays mounted between pages.

```ts
export default defineLiaison({
  layout: AppLayout,
  title: (title) => `${title} · My app`,
  setup: (app) => app.use(createPinia()),
})
```

With server rendering, `setup` runs once for every rendered page.

## Testing

Add the `PageAssertions` trait to a `WebTestCase`:

```php
use Kuleuven\Liaison\Test\PageAssertions;

$client->request('GET', '/projects/42');
self::assertPage($client->getResponse(), 'Projects/Show', ['project.name' => 'Orchard']);
```

`self::page($response)` returns the whole page as an array. To test a write, send the CSRF header with a same-origin marker, as in the demo's [test case](../fixtures/app/tests/FixtureTestCase.php).
