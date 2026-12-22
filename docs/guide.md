# Guide

This guide covers daily work in a Liaison app, after you finished [Getting started](getting-started.md). The examples build on one small project list. The [demo app](../CONTRIBUTING.md#run-the-demo) has a working version of all of them.

[Link to a page](#link-to-a-page) · [Send data to a page](#send-data-to-a-page) · [Submit a form](#submit-a-form) · [Load or save without leaving the page](#load-or-save-without-leaving-the-page) · [Handle errors](#handle-errors) · [Layout and plugins](#layout-and-plugins) · [Test a page](#test-a-page)

## Link to a page

Add `defaults: ['_liaison' => true]` to each route that belongs to your Vue app:

```php
#[Route('/projects/{id}', name: 'project_show', methods: ['GET'], defaults: ['_liaison' => true])]
public function show(string $id, Projects $projects, Liaison $liaison): Response
```

You can also set it once for a [whole folder of controllers](../fixtures/app/config/routes.yaml). The examples below assume that and leave it out.

Each route gets a TypeScript import. Its path is the controller's class name, with `App\` replaced by `#liaison/`:

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'

const { path } = useRouter()
</script>

<template>
  <Link :href="path(Projects.show, { id: '42' })">Orchard</Link>
  <Link :href="path(Projects.index, { query: { page: 2 } })">Page 2</Link>
</template>
```

Route parameters come first, then options such as `query`. A controller with only `__invoke()` has a default export: `import demo from '#liaison/Controller/LiaisonDemoController'`.

In Twig, link with a normal `<a href="{{ path('project_index') }}">`. If your app uses UX Turbo, add `data-turbo="false"` to links that go to Vue pages.

## Send data to a page

```php
return $liaison->render('Projects/Show', [
    'project' => $projects->visibleProject($id),
    'activity' => $liaison->defer(fn(): ActivityList => $projects->activity($id)),
]);
```

This opens `frontend/pages/Projects/Show.vue`. Each key becomes a prop. `defer()` loads slow data after the page is on screen.

```vue
<script setup lang="ts">
import { Deferred } from '@inertiajs/vue3'
import type { ActivityList } from '#liaison/Dto/Frontend/ActivityList'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'

defineProps<{ project: ProjectView; activity?: ActivityList }>()
</script>

<template>
  <h1>{{ project.name }}</h1>
  <Deferred data="activity">
    <template #fallback>Loading…</template>
    <template #rescue>Activity is unavailable.</template>
    <p v-for="item in activity?.items" :key="item">{{ item }}</p>
  </Deferred>
</template>
```

Mark deferred props with `?`, because they are missing at first. If loading fails, Liaison logs the exception and shows the `rescue` slot.

### Get types for your data

`ProjectView` is a DTO, a small PHP class that only holds the data for the page:

```php
namespace App\Dto\Frontend;

final readonly class ProjectView
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
```

Tell Liaison where these classes are:

```yaml
# config/packages/liaison.yaml
liaison:
  dto_dirs: [src/Dto/Frontend]
```

> **Never pass Doctrine entities.** The browser receives every public property and getter of the objects you pass, including ones the page does not show.

### Load data only when needed

| Pass | When it loads |
| --- | --- |
| A value | On every request |
| `fn() => …` | When the page needs that prop |
| `$liaison->defer(fn() => …)` | Right after the page appears |
| `$liaison->optional(fn() => …)` | When you call `router.reload({ only: ['members'] })` |
| `$liaison->merge(fn() => …)` | Like `fn()`, but a reload adds items to the list |
| `$liaison->scroll(fn() => …, $page, $hasMore)` | One page at a time, for Inertia's [`<InfiniteScroll>`](https://inertiajs.com/docs/v3/data-props/infinite-scroll) |

Use the `$liaison` methods directly in the array you pass to `render()`, not inside another array.

To keep a prop up to date, call `usePoll<Props>(30_000, { only: ['projects'] })` from `#liaison`. It pauses in background tabs.

### Share data with every page

A service that implements `SharedProps` adds props to all Vue pages:

```php
use Kuleuven\Liaison\SharedProps;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

final readonly class ViewerProps implements SharedProps
{
    public function __construct(private Security $security) {}

    public function share(Request $request): array
    {
        return ['viewer' => $this->security->getUser()?->getUserIdentifier()];
    }
}
```

Read it with `usePage().props.viewer`.

For a message after a redirect, call `$this->addFlash('liaison', ['saved' => true])` in the controller and read `usePage().flash.saved` in Vue.

## Submit a form

Describe the input in a DTO with Symfony's validation rules:

```php
final readonly class RenameProject
{
    public function __construct(
        #[Assert\NotBlank(message: 'Enter a project name.')]
        public string $name,
    ) {}
}
```

Accept it with `#[MapRequestPayload]` and end with a redirect:

```php
#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(string $id, #[MapRequestPayload] RenameProject $input, Projects $projects): RedirectResponse
{
    $projects->rename($id, $input->name);

    return $this->redirectToRoute('project_show', ['id' => $id]);
}
```

In Vue, give `useForm` the import and a starting value for each field:

```vue
<script setup lang="ts">
import { useForm } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'
import type { ProjectView } from '#liaison/Dto/Frontend/ProjectView'

const { project } = defineProps<{ project: ProjectView }>()

const form = useForm(Projects.rename, { name: project.name })
const save = () => form.submit({ id: project.id })
</script>

<template>
  <form @submit.prevent="save">
    <label for="name">Name</label>
    <input id="name" v-model="form.name" />
    <p v-if="form.errors.name" role="alert">{{ form.errors.name }}</p>
    <p v-if="form.failure" role="alert">Saving failed. Please try again.</p>
    <button :disabled="form.processing">Save</button>
  </form>
</template>
```

`form.errors` holds validation messages. Errors about the whole object are in `form.errors._form`. `form.failure` is set when something else went wrong, such as a 403 or a lost connection.

Validation messages travel through the session, so the page with the form must be a Liaison route too.

### Upload a file

Add an argument with `#[MapUploadedFile]`. The form gets a field with the same name, which takes a `File` from an `<input type="file">`.

```php
#[MapUploadedFile(new Assert\Image(maxSize: '2M'))] ?UploadedFile $cover,
```

Use POST, and install `symfony/mime` for rules such as `Assert\Image`. Symfony checks one argument at a time, so a file error can appear after the user fixes the other fields. The demo has the full [form](../fixtures/app/frontend/pages/Projects/Show.vue) and [controller](../fixtures/app/src/Controller/Projects/ProjectsController.php).

## Load or save without leaving the page

Add `format: 'json'` to the route and return a DTO, a list or nothing instead of a page.

### Load with `useQuery`

```php
#[Route('/data/projects', name: 'project_search', methods: ['GET'], format: 'json')]
public function search(Projects $projects, #[MapQueryString] SearchProjects $query = new SearchProjects()): SearchResults
{
    return $projects->searchVisible($query);
}
```

```vue
<script setup lang="ts">
import { ref } from 'vue'
import { useQuery } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'

const term = ref('')

const { data, errors, failure, isLoading } = useQuery(Projects.search, {
  query: () => ({ q: term.value }),
  enabled: () => term.value !== '',
  debounce: 250,
})
</script>

<template>
  <input v-model="term" type="search" aria-label="Search projects" />
  <p v-if="errors.q" role="alert">{{ errors.q }}</p>
  <p v-else-if="failure" role="alert">Search failed.</p>
  <p v-else-if="isLoading && !data">Searching…</p>
  <ul v-else>
    <li v-for="project in data?.items" :key="project.id">{{ project.name }}</li>
  </ul>
</template>
```

The request runs when the component appears and again when `query` changes. `debounce` waits until the user stops typing. The old result stays visible until the new one arrives.

### Save with `useMutation`

This works like a form, but you call `mutate` with the data:

```ts
import { useMutation } from '#liaison'
import * as Projects from '#liaison/Controller/Projects/ProjectsController'

const { mutate, errors, failure, isLoading } = useMutation(Projects.updatePreferences)

const save = async () => {
  const { ok, data } = await mutate({ compact: true })

  if (ok) {
    console.log(data.compact)
  }
}
```

When `ok` is `false`, look in `errors` or `failure`. `mutate` also returns `ok: false` while an earlier call is still running, so disable the button with `isLoading`.

## Handle errors

**Show your own error page.** Set `error_page: Error` under `liaison` and create `frontend/pages/Error.vue` with a `status` prop. Users see it when a page fails to load in production, for example with a 404 or 500. During development you keep Symfony's exception page.

**A save returns 403.** Either your access rules refused it, or the CSRF check did. Liaison sends the CSRF token with everything that goes through Inertia or its helpers. If you use `fetch` yourself, send the content of the `liaison-csrf` meta tag as the `X-CSRF-Token` header. Behind a proxy, configure Symfony's [trusted proxies](https://symfony.com/doc/current/deployment/proxies.html).

**The session expired.** Pages and forms go to your login page by themselves. For JSON routes, return a `401` instead of a redirect, as in the demo's [login entry point](../fixtures/app/src/Security/LoginEntryPoint.php).

## Layout and plugins

Set these in `frontend/liaison.ts`. The layout stays in place while pages change inside its `<slot />`.

```ts
import { createPinia } from 'pinia'
import { defineLiaison } from '#liaison'
import AppLayout from './layouts/AppLayout.vue'

export default defineLiaison({
  layout: AppLayout,
  title: (title) => `${title} · My app`,
  setup(app) {
    app.use(createPinia())
  },
})
```

## Test a page

`PageAssertions` checks which page a controller rendered, and with which props:

```php
use Kuleuven\Liaison\Test\PageAssertions;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProjectPageTest extends WebTestCase
{
    use PageAssertions;

    public function testShowsTheProject(): void
    {
        $client = self::createClient();
        $client->request('GET', '/projects/42');

        self::assertPage($client->getResponse(), 'Projects/Show', ['project.name' => 'Orchard']);
    }
}
```

To test a save, open the page first and send its CSRF token along:

```php
$token = $client->request('GET', '/projects/42')->filter('meta[name="liaison-csrf"]')->attr('content');

$client->jsonRequest('POST', '/projects/42/rename', ['name' => 'Grove'], [
    'HTTP_X_CSRF_TOKEN' => $token,
]);
self::assertResponseRedirects('/projects/42');
```
