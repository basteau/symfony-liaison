# Pages, forms and requests

These examples use methods of `App\Controller\Projects\ProjectsController`, extending Symfony's `AbstractController`. The application supplies a `Projects` service that checks access and persists changes. Mark each participating route with `_liaison: true`, or set it once on a dedicated route import:

```yaml
# config/routes.yaml
projects:
  resource: ../src/Controller/Projects/
  type: attribute
  defaults: { _liaison: true }
```

Don't import that directory twice. Keep unrelated controllers outside this import.

## Render a page

```php
#[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
public function show(string $id, Projects $projects, Liaison $liaison): Response
{
    return $liaison->render('Projects/Show', [
        'project' => $projects->visibleProject($id),
        'activity' => $liaison->defer(fn(): ActivityList => $projects->activity($id)),
    ]);
}
```

Give `visibleProject()` a concrete return type, for example a `ProjectView` DTO with public `string $id` and `string $name`. Send only fields the viewer may read. PHPStan inspects `render()` without calling the controller. Import the resulting `Props` instead of maintaining a second interface in Vue.

Ordinary closures are evaluated only when selected but still produce required props on a full load. `defer()` loads after mounting, so `activity` is optional. Inertia's `<Deferred data="activity">` supports `#fallback` and `#rescue` slots. Use `optional()` for data requested explicitly with `router.reload({ only: ['activity'] })` instead.

An autoconfigured service implementing `Basteau\Liaison\SharedProps` can return named props from `share(Request $request): array`. Read them through Inertia's `usePage().props`. Keep shared keys distinct from page keys. For a one-time message after a redirect, use `$this->addFlash('liaison', ['saved' => true])`.

## Submit a redirect form

Use Symfony constraints on the request DTO:

```php
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenameProject
{
    public function __construct(
        #[Assert\NotBlank(message: 'Enter a name.')]
        public string $name,
    ) {}
}
```

Map the body with `Symfony\Component\HttpKernel\Attribute\MapRequestPayload`. Declare the redirect return type, not just `Response`:

```php
#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(string $id, #[MapRequestPayload] RenameProject $input, Projects $projects): RedirectResponse
{
    $projects->rename($id, $input->name);

    return $this->redirectToRoute('project_show', ['id' => $id]);
}
```

In `frontend/pages/Projects/Show.vue`:

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useForm } from '#liaison'
import { useProjects } from '#liaison/App/Controller/Projects/ProjectsController'
import type { Props } from '#liaison/pages/Projects/Show'

const props = defineProps<Props>()
const Projects = useProjects()
const form = useForm(Projects.rename({ id: props.project.id }), {
  name: props.project.name,
})
</script>

<template>
  <Link :href="Projects.show({ id: props.project.id })">Project</Link>
  <form v-bind="form.bind" :aria-busy="form.processing">
    <label for="name">Project name</label>
    <input id="name" v-model="form.name" :aria-invalid="!!form.errors.name"
      aria-describedby="name-error" />
    <p id="name-error" role="alert">{{ form.errors.name }}</p>
    <p role="alert">{{ form.errors._form }}</p>
    <p v-if="form.failure" role="alert">Could not confirm the save.</p>
    <button :disabled="form.processing">Save</button>
  </form>
</template>
```

`form.bind` supplies the action, HTML method and submit handler. JavaScript prevents native submission and sends the **model**, not named DOM controls. Seed every editable field, including optional ones. POST is simplest. HTML uses `post` even for PUT, PATCH and DELETE; JavaScript sends the declared verb without method spoofing.

A target captures its URL now. If the ID can change without remounting, pass `() => Projects.rename({ id: props.project.id })` instead. Changing destinations cancels the pending submission, not the draft. Remount or reset deliberately when switching records.

Mapped validation errors redirect back to the participating GET page through the session. Each form gets its own error bag. Errors use serialized paths such as `members.0.email`, with the first message per path and `_form` for global errors. A failed request is different from invalid input. Cancellation doesn't undo a write; don't automatically retry it.

### Upload files

Use POST and add a separate argument such as `#[MapUploadedFile] ?UploadedFile $cover` to the action. Initialize `cover: null` and assign the file input's `files?.[0] ?? null` on change. Use `File[]` for multiple files. Inertia handles multipart encoding; don't set the boundary yourself. Show `form.progress` and `form.errors.cover`. Validate size and content server-side. Separate arguments work across both supported Symfony branches.

## Use Formisch instead of Liaison field state

For client validation or a different editable shape, install `pnpm --dir frontend add @formisch/vue valibot`. Keep `props` and `Projects` from the page above, but replace `useForm` with this setup excerpt:

```ts
import { handleSubmit, setErrors, useForm as useDraft } from '@formisch/vue'
import * as v from 'valibot'
import { useSubmission } from '#liaison'

const schema = v.pipe(
  v.object({ displayName: v.pipe(v.string(), v.trim(), v.nonEmpty()) }),
  v.transform(({ displayName }) => ({ name: displayName })),
)
const draft = useDraft({ schema, initialInput: { displayName: props.project.name } })
const submission = useSubmission(Projects.rename({ id: props.project.id }))
const save = handleSubmit(draft, async payload => {
  const result = await submission.send(payload)
  if (result.kind !== 'invalid') return
  const root: string[] = []
  for (const [path, message] of Object.entries(result.errors)) {
    if (!message) continue
    if (path === 'name') {
      setErrors(draft, { path: ['displayName'], errors: [message] })
    } else {
      root.push(message)
    }
  }
  if (root.length) setErrors(draft, { errors: [root[0]!, ...root.slice(1)] })
})
```

Use `save` as the form's submit handler. Render Formisch's field and root errors plus `submission.failure`. Disable submission while `draft.isSubmitting || submission.processing`. Only Formisch owns fields and validation; Liaison receives the parsed `{ name }`. Map renamed and indexed paths explicitly and keep hidden errors at the root. A later client validation may replace server errors.

## JSON without navigation

Keep initial data in page props. For independent data, set `format: 'json'` on an enrolled route. For example, let `search` accept `#[MapQueryString] SearchProjects $query` and return `SearchResults`. Let `updatePreferences` accept `#[MapRequestPayload] UpdatePreferences $input` and return `Preferences`. Symfony maps and validates the input. Liaison infers both sides of the request.

```ts
import { request, isValidationError } from '#liaison'
import { useProjects } from '#liaison/App/Controller/Projects/ProjectsController'
import { ref } from 'vue'

const Projects = useProjects()
const message = ref<string>()
async function find(q: string, signal?: AbortSignal) {
  message.value = undefined
  const target = Projects.search({ query: { q } })
  try {
    const results = await request(target, { signal })
    return results.items
  } catch (error) {
    if (!isValidationError(error, target)) throw error
    message.value = error.errors.q ?? error.errors._form
    return []
  }
}
const save = () => request(Projects.updatePreferences(), { compact: true })
```

`request()` runs in the browser and shares Inertia's HTTP client and same-origin CSRF handling. It has no cache. Call it without a second argument for a bodyless command. Independent writes can run concurrently. A 204 resolves to `null`. Return 401 rather than a login page for unauthenticated requests.

For an editor, use `const form = useForm(Projects.updatePreferences(), { compact: false })`. Bind `<form v-bind="form.bind">` and `v-model="form.compact"` as for redirects. If you need the response, handle `@submit.prevent` instead of `form.bind` and await `form.submit()`. On `result.kind === 'success'`, `result.data.compact` is the saved value. Formisch can send its parsed output through `useSubmission` the same way. Forms block duplicate submissions; neither form helper invalidates a cache.

## Share cached reads across components

Install **one** plugin in your frontend directory. Register it in `defineLiaison({ setup(app) { /* install here */ } })` in `liaison.ts`. Create a fresh cache per app, including each SSR render.

| Library | Install | Setup |
| --- | --- | --- |
| [TanStack Query](https://tanstack.com/query/latest/docs/framework/vue/overview) | `pnpm add @tanstack/vue-query` | Import `VueQueryPlugin` from `@tanstack/vue-query`, then `app.use(VueQueryPlugin)` |
| [Pinia Colada](https://pinia-colada.esm.dev/quick-start.html) | `pnpm add pinia @pinia/colada` | Import `createPinia` from `pinia` and `PiniaColada` from `@pinia/colada`, then `app.use(createPinia()).use(PiniaColada)` |

In your component, use the matching imports. Both libraries infer the same data and variables:

```ts
import { useQuery, useMutation } from '@tanstack/vue-query'
import { query, mutation } from '#liaison/tanstack'
// For Colada import the same names from '@pinia/colada' and '#liaison/colada'.
import { ref } from 'vue'
import { useProjects } from '#liaison/App/Controller/Projects/ProjectsController'

const Projects = useProjects()
const term = ref('')
const search = useQuery(() => ({
  ...query(Projects.search({ query: { q: term.value } }), {
    enabled: term.value.length >= 2,
  }),
  staleTime: 30_000,
}))
const preferences = useMutation(mutation(Projects.updatePreferences()))
const save = () => preferences.mutateAsync({ compact: true })
```

The getter builds one target for the key and callback. Debounce the input before building it. Pass `enabled` to `query()` so the SSR guard stays in effect. The library owns freshness, refetching, retries and optimistic updates. For a mutation whose row ID changes, pass the ID and body together to a native mutation callback and call `request()` inside it.

After a successful write, invalidate the reads it affects. Import `queryPrefix` from the same Liaison adapter as `query`. Pass the action itself, without calling it, to match every search term and locale.

| Library | Capture in setup | Run on success |
| --- | --- | --- |
| TanStack | `const client = useQueryClient()` | `client.invalidateQueries({ queryKey: queryPrefix(Projects.search) })` |
| Colada | `const cache = useQueryCache()` | `cache.invalidateQueries({ key: queryPrefix(Projects.search) })` |

Clear or replace the cache when the user, impersonation or tenant changes. Never put credentials in URLs or keys. See [authentication and account changes](authentication.md) for session expiry, logout and history.

## Test a page

For a component test, generate the contracts once. In a vitest browser project with the vue plugin, pass a typed fixture to a presentational component. For example, `ProjectTitle.vue` accepts the `project` prop and renders its name in a heading:

```ts
import { expect, test } from 'vitest'
import { page } from 'vitest/browser'
import { createApp } from 'vue'
import type { Props } from '#liaison/pages/Projects/Show'
import ProjectTitle from './ProjectTitle.vue'

test('shows the project name before activity loads', async ({ onTestFinished }) => {
  const props = { project: { id: '42', name: 'Orchard' } } satisfies Props
  const root = document.body.appendChild(document.createElement('div'))
  const app = createApp(ProjectTitle, { project: props.project })
  app.mount(root)
  onTestFinished(() => {
    app.unmount()
    root.remove()
  })
  await expect.element(page.getByRole('heading', { name: 'Orchard' })).toBeVisible()
})
```

Run the typecheck as well as vitest. Include every required prop from your own controller. Deferred props can be absent. No running backend is needed here. Use msw only for independent HTTP calls. For a whole page with inertia navigation, session state or form redirects, run playwright against a disposable symfony app.

Build the client first. In a Symfony `WebTestCase` with a signed-in viewer and seeded project:

```php
use \Basteau\Liaison\Test\PageAssertions;

public function testProject(): void
{
    $client = self::createClient();
    // Authenticate the fixture user here if required.
    $client->request('GET', '/projects/42');
    self::assertPage($client->getResponse(), 'Projects/Show', ['project.name' => 'Orchard']);
    self::assertArrayNotHasKey('activity', self::page($client->getResponse())['props']);
}
```

Run `pnpm --dir frontend run typecheck` alongside your PHP tests. In a browser test with disposable data, submit an invalid name, correct it, reload to verify persistence and try again as a read-only user. Cover upload errors, a failed deferred request and recovery. Test the server's authorization even when the UI hides a button.
