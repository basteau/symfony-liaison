# Pages, forms, layouts and translations

These examples use methods of `App\Controller\Projects\ProjectsController`, extending Symfony's `AbstractController`. The application supplies a `Projects` service that checks access and persists changes. Mark each participating route with `_liaison: true`, or set it once on a dedicated route import:

```yaml
# config/routes.yaml
projects:
  resource: ../src/Controller/Projects/
  type: attribute
  defaults: { _liaison: true }
```

Don't import that directory twice. Keep unrelated controllers outside this import.

The frontend examples use Vue. Endpoints, props, translations and types are the same in React and Svelte; import `Head`, `Link` and other components without a contract from `@inertiajs/react` or `@inertiajs/svelte` instead. Their `Form` props are camelCase, such as `resetOnSuccess` and `errorBag`. The fixture has the same pages in [React](../fixtures/app/react/pages/Projects/) and [Svelte](../fixtures/app/svelte/pages/Projects/).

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

Give `visibleProject()` a concrete return type, for example a `ProjectView` DTO with public `string $id` and `string $name`. Send only fields the viewer may read. PHPStan inspects `render()` without calling the controller. Import the resulting `Props` instead of maintaining a second interface in the frontend.

Ordinary closures are evaluated only when selected but still produce required props on a full load. `defer()` loads after mounting, so `activity` is optional. Inertia's `<Deferred data="activity">` supports `#fallback` and `#rescue` slots. Use `optional()` for data requested explicitly with `reload({ only: ['activity'] })` from `#liaison/inertia` instead.

An autoconfigured service implementing `Basteau\Liaison\SharedProps` can return named props from `share(Request $request): array`. Read them through Inertia's `usePage().props`. Keep shared keys distinct from page keys. For a one-time message after a redirect, use `$this->addFlash('liaison', ['saved' => true])` and read `usePage().flash.saved`. Its type comes from all these calls in your PHP, so a misspelled key fails the type check. A plain string arrives as `flash.message`.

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

Map the DTO with `MapRequestPayload` and an optional cover with `MapUploadedFile` (both from `Symfony\Component\HttpKernel\Attribute`). Import `Symfony\Component\HttpFoundation\File\UploadedFile`. The `File` and `Image` constraints need `composer require symfony/mime`. Declare the redirect return type, not just `Response`:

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

In `frontend/pages/Projects/Show.vue`, key the editor by record, so that switching projects creates a new target and draft together. Calling an endpoint returns the URL and method for the current request:

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'
import type { Props } from '#liaison/pages/Projects/Show'
import ProjectEditor from '../../components/ProjectEditor.vue'

defineProps<Props>()
</script>

<template>
  <Link :href="Projects.show({ id: project.id })">Project</Link>
  <ProjectEditor :key="project.id" :project="project" />
</template>
```

In `frontend/components/ProjectEditor.vue`:

```vue
<script setup lang="ts">
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'
import { Form } from '#liaison/inertia'
import type { Props } from '#liaison/pages/Projects/Show'

import Field from './Field.vue'

const { project } = defineProps<{ project: Props['project'] }>()
const { fields } = Projects.rename
</script>

<template>
  <Form :action="Projects.rename({ id: project.id })"
        :reset-on-success="['cover']" disable-while-processing
        v-slot="{ errors, processing }">
    <p v-if="errors._form" role="alert">{{ errors._form }}</p>
    <Field :of="fields.name" label="Name" :initial="project.name" />
    <Field :of="fields.cover" label="Cover" />
    <button :disabled="processing">Save</button>
  </Form>
</template>
```

The target supplies the method and URL, and the types of `errors` and the reset names. `#liaison/inertia` exports inertia's own functions with stricter types, so [inertia's documentation](https://inertiajs.com/docs/v3/the-basics/forms) applies.

`Field` is a component in your own code, written by `liaison:install`. It renders a label, an input and its error; change it to fit your design. If you use [server rendering](deployment.md#server-rendering), keep the button disabled until the page hydrates. See the [working editor](../fixtures/app/frontend/components/ProjectEditor.vue) for HTTP failures.

### Name controls with fields

Every write action has `fields`: the serialized name of each control, and the HTML attributes that follow from its PHP type and constraints. Spread them on any control. Renaming the PHP property then fails the type check instead of breaking the form.

```vue
<textarea v-bind="Projects.rename.fields.name" />
```

| PHP | Attributes |
| --- | --- |
| `NotBlank`, or an `int`, `float`, enum or date that isn't nullable | `required` |
| `Length` | `minlength`, `maxlength` |
| `Email`, `Url` | `type` |
| `int`, `float` | `type="number"`, with `min` and `max` from `Range`, `Positive` and comparisons |
| `bool` | `type="checkbox"`, with `required` from `IsTrue` |
| `File`, `Image` | `type="file"`, `accept`, `multiple` |

The browser checks these before it sends the form and shows its own messages. Add `novalidate` to `Form` to show only Symfony's messages. Symfony always validates the request again. Constraints in a validation group count when `#[MapRequestPayload]` names that group, and those of a nested object count when its property has `#[Assert\Valid]`.

A list or map of objects is a function that takes the index or key. A list of plain values has a name with brackets, for a group of checkboxes or a multiple select:

```ts
fields.members(0).email.name // members.0.email
fields.tags.name // tags[]
```

A control's name without brackets is also the key of its error.

### Validate before submit

`Field` asks Symfony to check a field when the visitor changes it and then leaves it, with the same mapping, constraints and translated messages as a submit. **Your action doesn't run**, so nothing is saved. In your own controls call `validate` with the field's name. `Form` and `useForm` both have it:

```vue
<Form :action="Projects.rename({ id: project.id })" v-slot="{ errors, validate, validating }">
  <input v-bind="Projects.rename.fields.name" @change="validate('name')" />
  <p role="alert">{{ errors.name }}</p>
</Form>
```

In React use `onBlur`. This is [inertia's live validation](https://inertiajs.com/docs/v3/the-basics/forms#precognition), so `valid`, `invalid`, `touch` and `validation-timeout` work as documented there. The server needs no setup. To turn it off, remove the handler from your `Field`.

For a form in steps, check the fields of one step with `validate({ only: ['name', 'email'], onSuccess: next })`. Fields that the visitor hasn't reached yet don't get in the way.

- Put access checks in an attribute such as `#[IsGranted]`. It applies to these requests too; a check inside the action only runs on submit.
- Inertia leaves files out unless you add `validate-files` to `Form`. It then uploads the file for every check.
- A field that depends on others, such as an end date after a start date, is only checked when Symfony can map every field. The submit always checks everything.

### Show errors

Symfony translates constraint messages. A failed session-backed inertia write redirects back with 303. Inertia reads the first message per field from `props.errors` and calls `onError`.

Use `errors['members.0.email']` for nested violations and `_form` for a violation without a path. For a cross-field constraint, use `atPath('name')` when one field can fix it. Use `error-bag="rename"` on `Form` or `errorBag: 'rename'` in visit options to explicitly scope errors. No manual session handling is needed.

After a failed submit, `Form` keeps what the user typed. To show the saved value again, as a Twig form that renders the stored value does, add `reset-on-error` and `set-defaults-on-success`. Without the second, a reset after a successful save brings back the value from before that save. A field that is disabled when the form mounts resets to empty, so disable only the button until hydration.

With several forms on one page, such as one per row, each `Form` keeps its own `errors` until you submit that form again. To show only the errors of the last submit, give each form its own bag and read the message from the page props:

```vue
<Form v-for="project in projects" :key="project.id"
      :action="Projects.rename({ id: project.id })" :error-bag="`rename-${project.id}`">
  <input v-bind="Projects.rename.fields.name" :value.attr="project.name" aria-label="Name" />
  <p role="alert">{{ $page.props.errors[`rename-${project.id}`]?.name }}</p>
  <button>Save</button>
</Form>
```

`:value.attr` sets the initial value without overwriting an edit when the form renders again. In React and Svelte use `defaultValue`, and read the same `props.errors` from `usePage()`.

### Upload files

Use a POST action. Inertia reads named controls, sends JSON when no file is selected, and builds multipart data when a file is present. Don't set the boundary or attach a change handler.

For multiple files use `#[MapUploadedFile] array $pages`, for a required file `UploadedFile` and for an optional file `?UploadedFile`. `fields` gives the input the matching name and attributes. A mixed DTO and file action must accept both `json` and `form` if you restrict `acceptFormat`.

Native controls only send strings. A redirect action converts them to the types of its DTO, with or without a file: `"3"` becomes an integer, `"on"` becomes `true`, and an empty string becomes `null` for a nullable property that isn't a string. A `format: 'json'` action, and any payload that contains a number or boolean, keeps JSON's strict types.

An unchecked checkbox sends nothing, so give its property a default: `public bool $archived = false`. An empty number field fails for a non-nullable `int`, so `fields` marks it as required; make the property nullable to allow it. Multipart can't distinguish null from an empty string, or an empty list from a missing one. If an upload form needs that difference, model it explicitly in the application.

### Reactive drafts

Use `useForm` when javascript owns the draft. Pass the target first, then every editable key, including optional fields. In a reactive draft an existing picker or dropzone must assign the selected `File` to `form.cover`.

```ts
import { useForm } from '#liaison/inertia'

const form = useForm(Projects.rename({ id: project.id }), { name: project.name, cover: null })
const save = () => form.submit({ preserveScroll: true })
```

Bind `v-model="form.name"` and read `form.errors.name`. Disable edits while saving. The draft belongs to that endpoint, so `submit()` takes only options. If the route parameters can change while the form is mounted, pass a function: `useForm(() => Projects.rename({ id: project.id }), draft)`.

An error can arrive for a field that your form doesn't have, for example after someone adds a property to the DTO. During development the browser console names that field. To show such errors to visitors, render them in a summary with `Object.entries(form.errors)`. For an external draft, [the Formisch example](../fixtures/app/tests/browser/formisch.ts) maps parsed data and errors using `router.visit()`.

## JSON without navigation

For a `format: 'json'` action returning a typed DTO, name the `useHttp` instance after the resource. This example uses the [fixture's preferences action](../fixtures/app/src/Controller/Projects/ProjectsController.php).

```ts
import * as Projects from '#liaison/App/Controller/Projects/ProjectsController'
import { useHttp } from '#liaison/inertia'

const preferences = useHttp(Projects.updatePreferences(), { compact: false })

function save() {
  return preferences.submit({
    onSuccess(data) { preferences.compact = data.compact },
  })
}
```

Pass an empty draft, `{}`, for an action without a body. Read `preferences.processing` and `preferences.errors.compact`. A mapped validation failure returns 422 with message arrays. Inertia shows the first message by default. `preferences.withAllErrors()` retains the arrays at runtime.

Use `onSuccess` to confirm a save: a validation failure can resolve the promise without a result. Handle rejected requests separately, as in the [preferences editor](../fixtures/app/frontend/pages/Projects/Index.vue). Don't retry writes automatically.

## Share cached reads across components

Let your query library own state and cancellation. `request()` reads a JSON endpoint and returns its typed result. Call the endpoint once per options evaluation, include its URL without the fragment in the key, and pass the library's signal along. The [search example](../fixtures/app/frontend/components/ProjectSearch.vue) handles debouncing and 422 feedback.

```ts
import { useQuery } from '@tanstack/vue-query'
import { request } from '#liaison/inertia'

const search = useQuery(() => {
  const target = Projects.search({ query: { q: term.value } })
  return {
    queryKey: ['projects', 'search', target.url],
    enabled: !import.meta.env.SSR && !!term.value,
    retry: false,
    queryFn: ({ signal }) => request(target, { signal }),
  }
})
```

A failed response rejects with inertia's `HttpResponseError`. Use a per-app cache and clear it on [account changes](security.md#state-your-app-owns). To write a root JSON list, use inertia's `http.getClient()` with the list as `data` and `Content-Type: application/json` rather than a reactive object draft.

## Layout and document

`frontend/app.ts` calls Inertia's own `createInertiaApp()`, so every [Inertia option](https://inertiajs.com/docs/v3/installation/client-side-setup) works as documented. Liaison supplies only `resolve`. For Vue:

```ts
import { createInertiaApp } from '@inertiajs/vue3'
import { resolve } from '#liaison'
import AppLayout from './layouts/AppLayout.vue'

export default createInertiaApp({
  resolve,
  layout: () => AppLayout,
  title: title => `${title} · Projects`,
  withApp(app, { ssr }) {
    app.config.throwUnhandledErrorInProduction = ssr
    // app.use(plugin) also runs here, once per server-rendered page.
  },
})
```

Keep `throwUnhandledErrorInProduction` when you use Vue with server rendering. Without it Vue only logs a failed render in production, and the visitor gets broken HTML instead of a page rendered by the browser. React and Svelte need no such setting: `createInertiaApp({ resolve })` is a complete entry. Keep the default export, because the [SSR entry](deployment.md#server-rendering) uses the same app.

A Vue layout renders the page in a `<slot />`. In React and Svelte the page arrives as `children`:

```tsx
// frontend/layouts/AppLayout.tsx
import type { ReactNode } from 'react'

export const AppLayout = ({ children }: { children: ReactNode }) => <main>{children}</main>
```

```svelte
<!-- frontend/layouts/AppLayout.svelte -->
<script lang="ts">
  import type { Snippet } from 'svelte'

  const { children }: { children: Snippet } = $props()
</script>

<main>{@render children()}</main>
```

Pass either one as `layout: () => AppLayout`, as in the [React](../fixtures/app/react/app.tsx) and [Svelte](../fixtures/app/svelte/app.ts) fixtures.

To customize the HTML document, set `liaison.template` to a Twig template extending `@Liaison/app.html.twig`. Preserve the CSRF meta tag, page data and asset tags. With React, keep the `assets.refresh` block too: the Vite development server needs it for hot reload. Use normal anchors for Twig navigation. Twig routes have no endpoint, so pass their URL as a prop: `'homeUrl' => $this->generateUrl('home')`. Disable Turbo interception on links entering the Inertia app.

## Translations

Enable Symfony translation and allowlist **public** messages. For example:

```yaml
# config/packages/liaison.yaml
framework:
  default_locale: en
  enabled_locales: [en, fr]
  translator:
    fallbacks: [en]

liaison:
  translations:
    domains: [messages]
    keys_patterns: ['ui.*']
```

`liaison:generate` uses `framework.enabled_locales` or the default locale when none are configured. Include the default locale. Add `ui.greeting: 'Welcome, %name%!'` to `translations/messages.en.yaml`, supply the French equivalent, then regenerate. No separate UX bundle setup is required.

```ts
import { trans } from '#liaison/translations'

trans('ui.greeting', { '%name%': 'Ada' })
```

The default domain is `messages`. To use another exported domain, bind it once, for example `const validators = trans.inDomain('validators')`. Use the public name, never the `+intl-icu` suffix.

Compose a key from a value whose type is a union, such as a backed enum. Every message must exist and need no parameters:

```ts
import { ProjectStatus } from '#liaison/App/Dto/ProjectStatus'

trans(`ui.status.${project.status}`)

project.status === ProjectStatus.Active // 'active', from the PHP case
const options = Object.values(ProjectStatus)
```

Classic placeholders keep their `%` signs. ICU parameters follow the message, for example `{ count: 2 }` for a plural. A key without a message in one of the locales falls back to another language, and generation prints a warning with those keys. Keep names and types consistent across locales and don't mix classic and ICU definitions for the same key. Narrow ambiguous keys before calling `trans`.

The translator loads for the current request; changing locale reloads the document.

## Inspect requests

Install the Inertia devtools extension for [Chrome](https://chromewebstore.google.com/detail/inertiajs-devtools/cbaffpghpcbmgbnlpamegieokkpdlnih) or [Firefox](https://addons.mozilla.org/en-US/firefox/addon/inertia-js-devtools/) and run `pnpm --dir frontend run dev`. Open the browser's developer tools on a Liaison page and choose the Inertia tab. There is nothing to configure.

The timeline shows page visits, deferred props, polls, redirects and JSON endpoints. Select a request to see its props, bodies and route. Links open the controller, the shared props provider or the page component in your editor. They use the paths PHP sees, so they don't work when PHP runs in a container with different paths.

Liaison records requests in debug mode only, except in the `test` environment. It keeps the last 100 in Symfony's cache directory. Anyone who can reach a debug server can read them, as with Symfony's profiler. Fields and headers that look like passwords, tokens, API keys or cookies are stored as `[REDACTED]`; URLs are stored unchanged. Set `liaison.devtools: false` to turn recording off.

## Test a page

Use `satisfies Props` to type-check component fixtures. Deferred props can be absent. In a component test there is no Symfony request, so set the context that endpoints and translations read:

```ts
import { start } from '#liaison'

await start({ locale: 'en' })
```

To check the actual page response, install `symfony/test-pack` as a development dependency. Then build the client and use `PageAssertions` in a symfony `WebTestCase`:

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

To test a form, load its page and submit to the action. `submit()` sends what the browser sends, including the CSRF token and any `UploadedFile`, then follows the redirect. It returns the response of the page that the visitor sees next:

```php
public function testRename(): void
{
    $client = self::createClient();
    $client->request('GET', '/projects/42');

    $response = self::submit($client, 'POST', '/projects/42/rename', ['name' => '']);
    self::assertPage($response, 'Projects/Show', ['errors' => ['name' => 'Enter a name.']]);

    $response = self::submit($client, 'POST', '/projects/42/rename', ['name' => 'Maple']);
    self::assertPage($response, 'Projects/Show', ['errors' => [], 'project.name' => 'Maple']);
}
```

If the action refuses the request, `submit()` returns that response, such as a `403`.

Run `pnpm --dir frontend run typecheck` alongside your PHP tests. In a browser test with disposable data, submit an invalid name, correct it, reload to verify persistence and try again as a read-only user. Cover upload errors, a failed deferred request and recovery. Test the server's authorization even when the UI hides a button.
