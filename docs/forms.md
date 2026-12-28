# Forms

Use a form when a visitor changes data and then sees a page again. [Submit a form](#submit-a-form) is enough for a text field. Skip the rest until you need it.

The examples extend the project page from [Render a page](pages.md#render-a-page) and use vue. The example app has the same form in [react](../fixtures/app/react/pages/Projects/Show.tsx) and [svelte](../fixtures/app/svelte/pages/Projects/Show.svelte). In react and svelte, `Form` props are camelCase, such as `resetOnSuccess`.

## Submit a form

Describe the input in a DTO, a class that only holds data:

```php
<?php
// src/Dto/RenameProject.php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenameProject
{
    public function __construct(
        #[Assert\NotBlank(message: 'Enter a name.', normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
    ) {}
}
```

Add an action. Generation requires the `RedirectResponse` return type:

```php
// src/Controller/ProjectsController.php
use App\Dto\RenameProject;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(string $id, #[MapRequestPayload] RenameProject $input, Projects $projects): RedirectResponse
{
    $projects->rename($id, trim($input->name));

    return $this->redirectToRoute('project_show', ['id' => $id]);
}
```

Trim the value yourself, because `normalizer: 'trim'` only affects the check and the DTO keeps the spaces.

This action lets anyone rename a project. [Check permissions](security.md#check-permissions-in-one-place) before you release it.

To send the visitor to another site after a submit, such as a payment page, return `$this->redirect('https://...')`. The browser then leaves the app.

Add the form to the page:

```vue
<!-- frontend/pages/Projects/Show.vue -->
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import * as Projects from '#liaison/App/Controller/ProjectsController'
import { Form } from '#liaison/inertia'
import type { Props } from '#liaison/pages/Projects/Show'

import Field from '../../components/Field.vue'

defineProps<Props>()
</script>

<template>
  <Head :title="project.name" />
  <h1>{{ project.name }}</h1>
  <Form :key="project.id" :action="Projects.rename({ id: project.id })" disable-while-processing>
    <Field :of="Projects.rename.fields.name" label="Name" :initial="project.name" />
    <button>Save</button>
  </Form>
</template>
```

Enter only a space and save: "Enter a name." appears under the field, and the action doesn't run.

- `Field` is your own component, written by `liaison:install`. It renders the label, input and error. In react and svelte, pass `defaultValue` instead of `initial`.
- Keep the `key`. Without it, a redirect to another project leaves the old text in the form, and the next save writes it to the wrong project.

`Form` is [inertia's component](https://inertiajs.com/docs/v3/the-basics/forms) with stricter types.

## Name controls with fields

`Projects.rename.fields` holds the name of each control and the HTML attributes that follow from PHP. Spread an entry on any control:

```vue
<textarea v-bind="Projects.rename.fields.name">{{ project.name }}</textarea>
```

In an edit form, give each control its saved value, or the next save empties the field. In vue, a textarea takes it as content and a text input as `:value.attr`. In react and svelte, use `defaultValue` for both.

| PHP | Attributes |
| --- | --- |
| `NotBlank`, or a non-nullable number, enum or date | `required` |
| `Length` | `minlength`, `maxlength` |
| `Email`, `Url` | `type` |
| `int`, `float` | `type="number"`, and `min` and `max` from `Range` and comparisons. On a `<select>`, bind only `name` and `required`. |
| `bool` | `type="checkbox"`, and `required` from `IsTrue` |
| Enum, date | No `type`. Use a `<select>`, or a native `<input type="date">` |
| [Uploaded file](#upload-files) | `type="file"`, `accept`, `multiple`, `required` |

The browser checks these first, with its own messages. To show only symfony's messages, use `<button formnovalidate>`.

`maxlength` still applies then: the browser stops the visitor at the limit and cuts off pasted text without a message. To let symfony report a text that is too long, remove the attribute:

```vue
<Field :of="{ ...Projects.rename.fields.name, maxlength: undefined }" label="Name" :initial="project.name" />
```

A date prop [contains a time](reference.md#php-types-in-typescript), so a date input stays blank unless you pass the first ten characters, such as `project.dueDate.slice(0, 10)`.

Nested fields follow the DTO. Put `#[Assert\Valid]` on a property that holds objects, or symfony ignores the constraints inside them.

```ts
fields.members(0).email.name // members.0.email
fields.tags.name // tags[], for a checkbox group or multiple select
```

### Checkboxes and empty values

Symfony converts the strings that HTML controls send to the types of the DTO:

| Control | The DTO receives |
| --- | --- |
| Unticked checkbox | The property's default, so use `false`. With `true`, **the visitor can never turn it off** |
| Checkbox group, none ticked | The default. Use `[]` |
| Empty number or date | `null` if nullable, otherwise an error |
| Empty text field | `''`, also for `?string` |

Tick a checkbox with `:checked` on a native `<input>`. Don't use `initial` on `Field`. After `initial="false"`, a ticked box still sends `false`.

## Validate before submit

When the visitor changes a `Field` and leaves it, symfony checks it without running your action. Put access checks in an attribute such as `#[IsGranted]`, because [a check inside the action is skipped](security.md#live-validation-requests).

In your own controls, call `validate`. In react, use `onBlur`:

```vue
<Form :action="Projects.rename({ id: project.id })" v-slot="{ errors, validate }">
  <input v-bind="Projects.rename.fields.name" :value.attr="project.name" aria-label="Name" @change="validate('name')" />
  <p role="alert">{{ errors.name }}</p>
</Form>
```

| I want to | Use |
| --- | --- |
| Check one step of a long form, changed or not | `validate({ only: ['name', 'email'], onSuccess: next })` |
| Check files too | `validate-files` on `Form`. In `Field`, remove the condition `of.type !== "file"`. Every check uploads the file |

A rule can compare two fields, such as an end date with a start date. While another field has an invalid type, that rule is only checked on submit.

## Show errors

`Field` shows its own error. Elsewhere, read `errors` from the slot of `Form`:

| Error in | Key |
| --- | --- |
| A nested field | `errors['members.0.email']` |
| A list named `tags[]` | `errors.tags` |
| The whole DTO | `errors._form`, or a field if the constraint uses `atPath('name')` |

An error that you don't render is invisible, and the form seems to do nothing. The browser console names a field without a control during development, but not `_form`. Render that one if your DTO has a class constraint:

```vue
<p v-if="errors._form" role="alert">{{ errors._form }}</p>
```

For a 403, a server error or a lost connection, use `@http-exception` and `@network-error`, as in [this editor](../fixtures/app/frontend/components/ProjectEditor.vue).

### One form per row

Each `Form` keeps its errors until you submit it again. To show only those of the last submit, give each form an error bag and read the page props:

```vue
<Form v-for="project in projects" :key="project.id"
      :action="Projects.rename({ id: project.id })" :error-bag="`rename-${project.id}`">
  <input v-bind="Projects.rename.fields.name" :value.attr="project.name" aria-label="Name" />
  <p role="alert">{{ $page.props.errors[`rename-${project.id}`]?.name }}</p>
  <button>Save</button>
</Form>
```

A plain `:value` overwrites the visitor's edit when the form renders again. In react and svelte, use `defaultValue` and `usePage()`.

## Keep or reset the values

| I want to | Use |
| --- | --- |
| Show the saved value after an error | `reset-on-error` and `set-defaults-on-success` |
| Empty a create form after a save | `reset-on-success` |
| Reset some fields after a save | `:reset-on-success="['cover', 'tags[]']"` |

A reset restores the values from when the form appeared. In an edit form, a bare `reset-on-success` therefore shows the old name after saving the new one. A field that was disabled at that moment becomes empty.

## Upload files

Run `composer require symfony/mime` for the `File` and `Image` constraints. Add an argument to the POST action:

```php
// src/Controller/ProjectsController.php
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
public function rename(
    string $id,
    #[MapRequestPayload] RenameProject $input,
    #[MapUploadedFile(new Assert\Image(maxSize: '2M'))] ?UploadedFile $cover,
    Projects $projects,
): RedirectResponse {
    $projects->rename($id, trim($input->name));
    $cover?->move('/path/to/covers', $id);

    return $this->redirectToRoute('project_show', ['id' => $id]);
}
```

Add the field, and `:reset-on-success="['cover']"` on `Form`. Otherwise the next save uploads the file again.

```vue
<Field :of="Projects.rename.fields.cover" label="Cover" />
```

- Use `UploadedFile` for a required file and `array` for several.
- Set PHP's `post_max_size` above your limit. A larger request fails without an error at the field.

## Keep the draft in javascript

Use `useForm` when code changes the values, such as a dropzone or added rows. This draft is for the action with a cover:

```vue
<!-- frontend/components/ProjectDraft.vue -->
<script setup lang="ts">
import * as Projects from '#liaison/App/Controller/ProjectsController'
import { useForm } from '#liaison/inertia'
import type { Props } from '#liaison/pages/Projects/Show'

const { project } = defineProps<{ project: Props['project'] }>()

const form = useForm(Projects.rename({ id: project.id }), { name: project.name, cover: null })
</script>

<template>
  <form @submit.prevent="form.submit({ preserveScroll: true })">
    <input v-bind="Projects.rename.fields.name" v-model="form.name" aria-label="Name" />
    <p role="alert">{{ form.errors.name }}</p>
    <button :disabled="form.processing">Save</button>
  </form>
</template>
```

- List every editable key, also optional ones. Assign a chosen `File` to `form.cover`.
- Render the component with `:key="project.id"`, or pass a function: `useForm(() => Projects.rename({ id: project.id }), draft)`.
- Use `null` for an empty number or date. Once a draft holds a number or boolean, symfony stops converting strings, and `''` or `'3'` is an error for an `int`.
- With a file in the draft, `null` arrives as `''` in a `?string`, and an empty list is left out.

## Next steps

- [Check permissions in one place](security.md#check-permissions-in-one-place), before you release a form.
- [Show a message after a redirect](pages.md#show-a-message-after-a-redirect), to confirm the save.
- [Test a form](testing.md#test-a-form), before you rely on it.
