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

Map the DTO with `MapRequestPayload` and an optional cover with `MapUploadedFile` (both from `Symfony\Component\HttpKernel\Attribute`). Import `Symfony\Component\HttpFoundation\File\UploadedFile`. Declare the redirect return type, not just `Response`:

```php
#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(
    string $id,
    #[MapRequestPayload] RenameProject $input,
    #[MapUploadedFile(constraints: [new Assert\Image(maxSize: '2M')])] ?UploadedFile $cover,
    Projects $projects,
): RedirectResponse {
    $projects->rename($id, $input->name, $cover);

    return $this->redirectToRoute('project_show', ['id' => $id]);
}
```

In `frontend/pages/Projects/Show.vue`, key the editor by record. `route()` resolves a static endpoint to a target with the current URL and method. `useForm` takes that snapshot, not a getter. Switching projects must create a new target and draft together:

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'
import type { Props } from '#liaison/pages/Projects/Show'
import ProjectEditor from '../../components/ProjectEditor.vue'

defineProps<Props>()
const { route } = useRouter()
</script>

<template>
  <Link :href="route(Projects.show, { id: project.id })">Project</Link>
  <ProjectEditor :key="project.id" :project="project" />
</template>
```

In `frontend/components/ProjectEditor.vue`:

```vue
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useForm, useRouter } from '#liaison'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'
import type { Props } from '#liaison/pages/Projects/Show'

const props = defineProps<{ project: Props['project'] }>()
const { route } = useRouter()
const target = route(Projects.rename, { id: props.project.id })
const form = useForm(target, { name: props.project.name })
const ready = ref(false)
onMounted(() => { ready.value = true })
</script>

<template>
  <form :action="target.url" :method="target.method" enctype="multipart/form-data"
    :aria-busy="form.processing" @submit.prevent="form.submit()" @reset.prevent="form.reset()">
    <fieldset :disabled="!ready">
      <label for="name">Project name</label>
      <input id="name" v-model="form.fields.name" :aria-invalid="!!form.errors.name"
        aria-describedby="name-error" />
      <p id="name-error" role="alert">{{ form.errors.name }}</p>
      <label for="cover">Cover image</label>
      <input id="cover" v-bind="form.file('cover')" accept="image/*" aria-describedby="cover-error" />
      <p id="cover-error" role="alert">{{ form.errors.cover }}</p>
      <progress v-if="form.progress !== null" :value="form.progress" max="100" />
      <p role="alert">{{ form.errors._form }}</p>
      <p v-if="form.failure" role="alert">Could not confirm the save.</p>
      <button type="submit" :disabled="form.processing">Save</button>
      <button type="reset" :disabled="form.processing">Reset</button>
    </fieldset>
  </form>
</template>
```

The fieldset stays disabled until vue attaches the submit handler. JavaScript sends a snapshot of `form.fields`, not named DOM controls. For writes without JavaScript, use a symfony form rendered by twig.

On success, `form.reset()` will restore the submitted values. Changes made during the save stay dirty. To make the current non-file fields the reset values, call `form.defaults()`.

Await `form.submit()` in a submit handler if you need to [act on the result](reference.md#vue-helpers). Check [HTTP failures](authentication.md#choose-the-response-by-request-type) separately from validation errors.

Mapped validation errors redirect back to the participating GET page through the session. Each form gets its own error bag. Errors use serialized paths such as `members.0.email`, with the first message per path and `_form` for global errors. A failed request is different from invalid input. Cancellation doesn't undo a write; don't automatically retry it.

### Upload files

Use POST for both redirects and JSON results. Omit file fields from the initial values. `form.file('cover')` supplies the native input's type, name, multiple flag and selection handling. `form.fields.cover` starts at `null`; multiple uploads start at `[]`. Reset clears the selection, and defaults never store files. Success clears only selections that still match the submitted files. Validate size and content on the server.

Liaison automatically builds multipart data from the same flat object for forms, submissions and JSON requests. With a DTO and uploads, `_payload` contains a JSON string of the non-file fields, even when no file is selected. Files-only actions send no `_payload`. Don't construct `FormData` or set a boundary yourself.

For a JSON editor, declare a POST route with `format: 'json'`, return `ProjectView` and keep the same DTO and upload arguments. Add `#[MapQueryParameter] bool $notify` to put a required flag in the URL. The form still binds `cover` the same way:

```ts
const target = route(Projects.update, { id: props.project.id }, { query: { notify: true } })
const form = useForm(target, { name: props.project.name })
const save = async () => {
  const result = await form.submit()
  if (result.kind === 'success') console.log(result.data.name)
}
```

## Use Formisch instead of Liaison field state

For client validation or a different editable shape, install `pnpm --dir frontend add @formisch/vue valibot`. Keep `props`, `Projects` and `route` from the editor above. For a name-only editor, replace the Liaison form and its controls with a Formisch draft:

```ts
import { handleSubmit, setErrors, useForm as useDraft } from '@formisch/vue'
import * as v from 'valibot'
import { useSubmission } from '#liaison'

const schema = v.pipe(
  v.object({ displayName: v.pipe(v.string(), v.trim(), v.nonEmpty()) }),
  v.transform(({ displayName }) => ({ name: displayName })),
)
const draft = useDraft({ schema, initialInput: { displayName: props.project.name } })
const submission = useSubmission(() => route(Projects.rename, { id: props.project.id }))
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
import { request, isValidationError, useRouter } from '#liaison'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'
import { ref } from 'vue'

const { route } = useRouter()
const message = ref<string>()
async function find(q: string, signal?: AbortSignal) {
  message.value = undefined
  const target = route(Projects.search, { query: { q } })
  try {
    const results = await request(target, { signal })
    return results.items
  } catch (error) {
    if (!isValidationError(error, target)) throw error
    message.value = error.errors.q ?? error.errors._form
    return []
  }
}
const save = () => request(route(Projects.updatePreferences), { compact: true })
```

`request()` runs in the browser and shares Inertia's HTTP client and same-origin CSRF handling. It has no cache. Call it without a second argument for a bodyless command. Independent writes can run concurrently. A 204 resolves to `null`. Return 401 rather than a login page for unauthenticated requests.

For an editor, use `const form = useForm(route(Projects.updatePreferences), { compact: false })` and `v-model="form.fields.compact"`. Await `form.submit()` in the submit handler. On `result.kind === 'success'`, `result.data.compact` is the saved value. Forms block duplicate submissions; neither form helper invalidates a cache.

For a command without editable fields, use `useSubmission(route(Projects.signOut))` and call `send()` from the logout handler. For a mapped body, call `send(body)` instead, including `send(items)` for a JSON list. A getter can track changing parameters of the same endpoint; changing the destination cancels an active send. Only redirect submissions accept visit options, for example `submission.send(payload, { preserveScroll: false })` in the rename editor.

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
import { useRouter } from '#liaison'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'

const { route } = useRouter()
const term = ref('')
const search = useQuery(() => ({
  ...query(route(Projects.search, { query: { q: term.value } }), {
    enabled: term.value.length >= 2,
  }),
  staleTime: 30_000,
}))
const preferences = useMutation(mutation(route(Projects.updatePreferences)))
const save = () => preferences.mutateAsync({ compact: true })
```

The getter builds one target for the key and callback. Debounce the input before building it. Pass `enabled` to `query()` so the SSR guard stays in effect. The library owns freshness, refetching, retries and optimistic updates. For a mutation whose row ID changes, pass the ID and body together to a native mutation callback and call `request()` inside it.

After a successful write, invalidate the reads it affects. Import `queryPrefix` from the same Liaison adapter as `query`. Pass the endpoint, not a resolved target, to match every search term and locale.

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
