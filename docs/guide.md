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

An autoconfigured service implementing `Kuleuven\Liaison\SharedProps` can return named props from `share(Request $request): array`. Read them through Inertia's `usePage().props`. Keep shared keys distinct from page keys. For a one-time message after a redirect, use `$this->addFlash('liaison', ['saved' => true])`.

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

Set `format: 'json'` on the route. For example, let `search` accept `#[MapQueryString] SearchProjects $query` and return `SearchResults`. Let `updatePreferences` accept `#[MapRequestPayload] Preferences $input` and return `Preferences`.

```ts
import { ref } from 'vue'
import { useMutation, useQuery } from '#liaison'

const term = ref('')
const search = useQuery(() => Projects.search({ query: { q: term.value } }), {
  enabled: () => term.value !== '', debounce: 250,
})
const preferences = useMutation(Projects.updatePreferences())
const savePreferences = () => preferences.mutate({ compact: true })
```

Queries start on mount and follow URL changes. Both helpers expose `data`, `errors`, `failure` and `isLoading` refs. Await `refetch()` or `mutate(body)` and check `ok` before using `data`. Mapped validation returns 422, not a redirect; a 204 response becomes `null`. Return 401 rather than a login page for unauthenticated JSON requests.

## Test a page

Build the client first. In a Symfony `WebTestCase` with a signed-in viewer and seeded project:

```php
use \Kuleuven\Liaison\Test\PageAssertions;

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
