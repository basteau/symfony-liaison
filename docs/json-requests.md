# JSON requests

Call a symfony action from a component and get typed data back. Most pages don't need this. First check whether a form or a page prop does the job:

| You want to | Use |
| --- | --- |
| Save something, then show the result on a page | [A form](forms.md#submit-a-form) |
| Show data when the page opens, or shortly after | [A page prop](pages.md#render-a-page), or a [deferred one](pages.md#load-props-later) |
| Save a small setting without leaving the page | [A JSON request](#send-a-json-request) |
| Load data that depends on what the visitor types, or that several components share | [A query library](#read-data-with-a-query-library) |

## Send a JSON request

This example saves a "compact view" setting. Start with a DTO in `src/Dto/Preferences.php`. The action uses it for both the input and the result:

```php
<?php

namespace App\Dto;

final readonly class Preferences
{
    public function __construct(
        public bool $compact,
    ) {}
}
```

Add the action to `src/Controller/ProjectsController.php`. `#[CurrentUser]` needs `composer require symfony/security-bundle` and a [login](https://symfony.com/doc/current/security.html#form-login):

```php
use App\Dto\Preferences;
use App\Projects;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/data/preferences', name: 'update_preferences', methods: ['PATCH'], format: 'json')]
public function updatePreferences(
    #[MapRequestPayload] Preferences $input,
    #[CurrentUser] UserInterface $user,
    Projects $projects,
): Preferences {
    return $projects->savePreferences($user->getUserIdentifier(), $input->compact);
}
```

`Projects` is your own service. Three parts of the action matter to liaison:

- `_liaison: true` lets liaison handle the route. Set it on the class, as in [render a page](pages.md#render-a-page).
- `format: 'json'` makes it a JSON action. Liaison serializes what you return.
- The return type becomes the typescript type. Declare a DTO, a list, a scalar, or `void` for an empty `204` response. Generation refuses `JsonResponse`.

Send the request in `frontend/components/CompactPreference.vue`:

```vue
<script setup lang="ts">
import { ref } from 'vue'
import * as Projects from '#liaison/App/Controller/ProjectsController'
import { useHttp } from '#liaison/inertia'

const { compact } = defineProps<{ compact: boolean }>()

const preferences = useHttp(Projects.updatePreferences(), { compact })
const message = ref('')

async function save() {
  message.value = ''
  try {
    await preferences.submit({
      onSuccess(saved) {
        preferences.compact = saved.compact
        message.value = 'Saved.'
      },
    })
  } catch {
    message.value = 'Your change may not be saved. Reload the page to check.'
  }
}
</script>

<template>
  <form @submit.prevent="save">
    <label>
      <input v-model="preferences.compact" type="checkbox" />
      Compact view
    </label>
    <button :disabled="preferences.processing">Save</button>
    <p role="alert">{{ preferences.errors.compact }}</p>
    <p role="status">{{ message }}</p>
  </form>
</template>
```

Send the saved value to a page as the prop `compact`, and render `<CompactPreference :compact="compact" />` there.

In react, the values are in `preferences.data`, and you change them with `preferences.setData('compact', true)`.

For an action without input, pass an empty object, as in `useHttp(Projects.refresh(), {})`.

A JSON action doesn't convert strings. Send `3` for an `int`, not `'3'`, and `null` for an empty nullable number.

### Handle each outcome

| Response | What happens |
| --- | --- |
| Success | `onSuccess` receives the result. |
| `422`, invalid input | `errors` holds the first message of each field. The promise resolves with `undefined`. |
| Another error, or no response | The promise rejects. |

Confirm a save in `onSuccess`, not after `await`, because the promise also resolves after a `422`.

Don't repeat a failed write automatically. The server may have saved the change even if the response was lost.

A JSON request doesn't change the page's props. If the page shows the same data, call `reload({ only: ['compact'] })` from `#liaison/inertia` with the name of that prop.

> [!WARNING]
> Don't use `fetch()` for a write. It lacks liaison's CSRF token, so symfony answers `403`.

## Read data with a query library

`request()` reads a JSON action for a query library and returns the typed result. This example uses [tanstack query](https://tanstack.com/query/latest/docs/framework/vue/overview) to search projects when the visitor presses a button. The example app [searches while the visitor types](../fixtures/app/frontend/components/ProjectSearch.vue).

The filters are a DTO in `src/Dto/SearchProjects.php`:

```php
<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchProjects
{
    public function __construct(
        #[Assert\Length(min: 2, minMessage: 'Enter at least 2 characters.')]
        public string $q = '',
    ) {}
}
```

The result is a DTO in `src/Dto/SearchResults.php`. The PHPDoc gives the list its type:

```php
<?php

namespace App\Dto;

final readonly class SearchResults
{
    /** @param list<ProjectView> $items */
    public function __construct(
        public array $items,
    ) {}
}
```

`ProjectView` is the class from [render a page](pages.md#render-a-page). Add this action to `ProjectsController`, and import the two DTOs and `Symfony\Component\HttpKernel\Attribute\MapQueryString`:

```php
#[Route('/data/projects', name: 'project_search', methods: ['GET'], format: 'json')]
public function search(#[MapQueryString] SearchProjects $query, Projects $projects): SearchResults
{
    return $projects->searchVisible($query->q);
}
```

Return only projects that the user may see. The browser receives everything in the response.

Install the library:

```sh
pnpm --dir frontend add @tanstack/vue-query --allow-build=vue-demi
```

In `frontend/app.ts`, import `VueQueryPlugin` from `@tanstack/vue-query` and add `app.use(VueQueryPlugin)` to `withApp`.

Then create `frontend/components/ProjectSearch.vue`, and render `<ProjectSearch />` in a page:

```vue
<script setup lang="ts">
import { HttpResponseError } from '@inertiajs/core'
import { Link } from '@inertiajs/vue3'
import { useQuery } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import * as Projects from '#liaison/App/Controller/ProjectsController'
import { request } from '#liaison/inertia'

const input = ref('')
const term = ref('')

const { data, error, isFetching } = useQuery(() => {
  const target = Projects.search({ query: { q: term.value } })

  return {
    queryKey: ['projects', 'search', target.url],
    queryFn: ({ signal }) => request(target, { signal }),
    enabled: term.value !== '',
    retry: false,
  }
})

const message = computed(() => {
  if (!error.value) return ''
  if (error.value instanceof HttpResponseError && error.value.response.status === 422) {
    const { errors } = JSON.parse(error.value.response.data)
    return errors.q?.[0] ?? 'Check your search.'
  }
  return 'The search failed. Try again.'
})
</script>

<template>
  <form role="search" @submit.prevent="term = input.trim()">
    <label>Search projects <input v-model="input" type="search" /></label>
    <button :disabled="isFetching">Search</button>
  </form>
  <p role="alert">{{ message }}</p>
  <ul v-if="data">
    <li v-for="project in data.items" :key="project.id">
      <Link :href="Projects.show({ id: project.id })">{{ project.name }}</Link>
    </li>
  </ul>
</template>
```

- **Key:** Put `target.url` in `queryKey`, because it contains the filters.
- **Errors:** `request()` rejects with inertia's `HttpResponseError`. After a `422`, the body contains all messages per field.
- **Sign out:** The cache in memory disappears when the login page opens. If you save the cache in the browser, [clear it when the user changes](security.md#clear-state-when-the-user-changes).
- **Server rendering:** If you [render pages on the server](server-rendering.md), add `&& !import.meta.env.SSR` to `enabled`. The request only works in a browser.

## Next steps

- [Test the action](testing.md#test-a-form), before you rely on it.
- [Handle an expired session](security.md#handle-an-expired-session), if your users sign in.
- [Look up the supported PHP signatures](reference.md#routes), when generation refuses yours.
