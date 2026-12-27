# Pages

Send data from a controller to a page, link pages together and give them a shared layout. Start with [Render a page](#render-a-page). Each later section stands on its own.

The examples use vue. Links next to them open the same code in react and svelte.

## Render a page

Describe what the page may see in a class. Its public properties become the page's types:

```php
<?php
// src/Dto/ProjectView.php

namespace App\Dto;

final readonly class ProjectView
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
```

Load the data in a service. This one keeps the projects in a file, so that you can run the examples. Use your own service or repository instead if you have one:

```php
<?php
// src/Projects.php

namespace App;

use App\Dto\ProjectView;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class Projects
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/projects.json')]
        private string $file,
    ) {}

    /** @return list<ProjectView> */
    public function list(): array
    {
        $projects = [];
        foreach ($this->names() as $id => $name) {
            $projects[] = new ProjectView((string) $id, $name);
        }

        return $projects;
    }

    public function view(string $id): ProjectView
    {
        return new ProjectView($id, $this->names()[$id] ?? throw new NotFoundHttpException('Project not found.'));
    }

    public function rename(string $id, string $name): void
    {
        file_put_contents($this->file, json_encode(array_replace($this->names(), [$id => $name])));
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return is_file($this->file)
            ? json_decode((string) file_get_contents($this->file), true)
            : ['42' => 'Orchard', '43' => 'Grove'];
    }
}
```

Pass the data to `render()` with the name of the page:

```php
<?php
// src/Controller/ProjectsController.php

namespace App\Controller;

use App\Projects;
use Basteau\Liaison\Liaison;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_liaison' => true])]
final class ProjectsController extends AbstractController
{
    #[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
    public function show(string $id, Projects $projects, Liaison $liaison): Response
    {
        return $liaison->render('Projects/Show', [
            'project' => $projects->view($id),
        ]);
    }
}
```

The page's types come from the return type of `view()`.

`Projects/Show` is the name of this page file:

```vue
<!-- frontend/pages/Projects/Show.vue -->
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import type { Props } from '#liaison/pages/Projects/Show'

defineProps<Props>()
</script>

<template>
  <Head :title="project.name" />
  <h1>{{ project.name }}</h1>
</template>
```

`Props` is generated from the `render()` call, so don't write it yourself. The example app has this page in [react](../fixtures/app/react/pages/Projects/Show.tsx) and [svelte](../fixtures/app/svelte/pages/Projects/Show.svelte), with a form.

**Everything in the props reaches the browser**, even if the page doesn't show it. Send a class with only the fields that this visitor may read, [not a doctrine entity](reference.md#php-types-in-typescript).

The `#[Route]` on the class sets [`_liaison: true`](reference.md#routes) for all its actions. Inertia can then visit them without a full page load. Liaison also checks CSRF on their writes and creates an endpoint for each, the function that a page links to. An action can set `_liaison` to `false` for itself.

## Link between pages

Add an action for the list:

```php
// src/Controller/ProjectsController.php
#[Route('/projects', name: 'project_index', methods: ['GET'])]
public function index(Projects $projects, Liaison $liaison): Response
{
    return $liaison->render('Projects/Index', [
        'projects' => $projects->list(),
    ]);
}
```

The PHPDoc `@return list<ProjectView>` of `list()` gives the items their type. In the page, import the controller and call the action you want to link to:

```vue
<!-- frontend/pages/Projects/Index.vue -->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import * as Projects from '#liaison/App/Controller/ProjectsController'
import type { Props } from '#liaison/pages/Projects/Index'

defineProps<Props>()
</script>

<template>
  <ul>
    <li v-for="project in projects" :key="project.id">
      <Link :href="Projects.show({ id: project.id })">{{ project.name }}</Link>
    </li>
  </ul>
</template>
```

See the same links in [react](../fixtures/app/react/pages/Projects/Index.tsx) and [svelte](../fixtures/app/svelte/pages/Projects/Index.svelte).

| From | To | Use |
| --- | --- | --- |
| Liaison page | Liaison page | `<Link :href="Projects.show({ id })">` |
| Liaison page | Twig page | `<a :href="homeUrl">`. Twig routes have no endpoint, so pass the URL as a prop, such as `'homeUrl' => $this->generateUrl('home')`. |
| Twig page | Liaison page | `<a href="{{ path('project_index') }}">` |

If your twig pages use turbo, add `data-turbo="false"` to their links to liaison pages. Otherwise the liaison page can stay blank on a second visit.

[Endpoints](reference.md#endpoints) lists the options for query parameters, fragments and absolute URLs.

## Add a layout

A layout surrounds every page and stays mounted while the visitor moves between pages:

```vue
<!-- frontend/layouts/AppLayout.vue -->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import * as Projects from '#liaison/App/Controller/ProjectsController'
</script>

<template>
  <nav><Link :href="Projects.index()">Projects</Link></nav>
  <main><slot /></main>
</template>
```

Set it for every page:

```ts
// frontend/app.ts
import { createInertiaApp } from '@inertiajs/vue3'
import { resolve } from '#liaison'
import AppLayout from './layouts/AppLayout.vue'

export default createInertiaApp({
  resolve,
  layout: () => AppLayout,
  title: title => (title ? `${title} | Projects` : 'Projects'),
  withApp(app, { ssr }) {
    app.config.throwUnhandledErrorInProduction = ssr
  },
})
```

Keep `resolve`, the default export and the `throwUnhandledErrorInProduction` line from the installed file. [Server rendering](server-rendering.md) needs the last two. The other options are [inertia's](https://inertiajs.com/docs/v3/installation/client-side-setup). Register vue plugins with `app.use()` in `withApp`.

In react and svelte the layout receives the page as `children` instead of a slot, and `app` needs no `withApp`. See the [react](../fixtures/app/react/AppLayout.tsx) and [svelte](../fixtures/app/svelte/AppLayout.svelte) layouts. Svelte ignores the `title` option.

## Share props with every page

Use shared props for data that the layout needs on every page, such as the signed-in user. Implement `SharedProps` in a service. Symfony registers it by itself. This example needs `composer require symfony/security-bundle`:

```php
<?php
// src/AppSharedProps.php

namespace App;

use Basteau\Liaison\SharedProps;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

final readonly class AppSharedProps implements SharedProps
{
    public function __construct(private Security $security) {}

    public function share(Request $request): array
    {
        return [
            'viewer' => fn(): ?string => $this->security->getUser()?->getUserIdentifier(),
        ];
    }
}
```

Read it in any component:

```vue
<!-- frontend/components/Viewer.vue -->
<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'

const page = usePage()
</script>

<template>
  <span v-if="page.props.viewer">{{ page.props.viewer }}</span>
</template>
```

A shared prop and a page prop can't have the same name. Return a closure for a value that costs a query, so that a reload of other props skips it.

## Show a message after a redirect

In [the action that redirects](forms.md#submit-a-form), add a flash message with the type `liaison`:

```php
$this->addFlash('liaison', ['saved' => true]);

return $this->redirectToRoute('project_show', ['id' => $id]);
```

Show it in any component, where `page` is [`usePage()`](#share-props-with-every-page):

```vue
<p v-if="page.flash.saved" role="status">Project saved.</p>
```

In svelte, write `page.flash?.saved`. A string instead of an array arrives as `page.flash.message`.

Liaison pages don't receive flash messages of other types. Those wait in the session for the next twig page that reads them.

## Load props later

Wrap a slow or rarely needed prop in a method of `Liaison`:

| You want to | In `render()` | In the page |
| --- | --- | --- |
| Skip the work when a reload asks for other props | `fn() => ...` | Nothing |
| Show the page first, then load the prop | `$liaison->defer(fn() => ...)` | `<Deferred data="activity">` |
| Load the prop only when the page asks for it | `$liaison->optional(fn() => ...)` | `reload({ only: ['activity'] })` |
| Add reloaded items to the current list | `$liaison->merge(fn() => ..., matchOn: 'id')` | `reload({ only: ['activity'], data: { page: 2 } })` |
| Load the next page of a list on scroll | `$liaison->scroll(fn() => ..., page: $page, hasMore: $hasMore)` | `<InfiniteScroll data="projects">` |

For numbered pages, map `page` with `#[MapQueryParameter]` in the action and link with `Projects.index({ query: { page: 2 } })`.

Import `Deferred` and `reload` from `#liaison/inertia`, and `InfiniteScroll` from inertia's package for your framework. Use the methods only at the top level of the props array. [Page methods](reference.md#page-methods) has every parameter.

For example, defer the activity of a project. The type of the prop comes from what the closure returns:

```php
// src/Projects.php
/** @return list<string> */
public function activity(string $id): array
{
    return ["Created project $id"];
}
```

```php
// src/Controller/ProjectsController.php
#[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
public function show(string $id, Projects $projects, Liaison $liaison): Response
{
    return $liaison->render('Projects/Show', [
        'project' => $projects->view($id),
        'activity' => $liaison->defer(fn(): array => $projects->activity($id)),
    ]);
}
```

In the page, `activity` is now optional:

```vue
<!-- frontend/pages/Projects/Show.vue -->
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { Deferred, reload } from '#liaison/inertia'
import type { Props } from '#liaison/pages/Projects/Show'

defineProps<Props>()
</script>

<template>
  <Head :title="project.name" />
  <h1>{{ project.name }}</h1>
  <Deferred data="activity">
    <template #fallback><p>Loading activity</p></template>
    <template #rescue>
      <p role="alert">The activity didn't load.</p>
      <button type="button" @click="reload({ only: ['activity'] })">Try again</button>
    </template>
    <ul>
      <li v-for="item in activity" :key="item">{{ item }}</li>
    </ul>
  </Deferred>
</template>
```

If the closure throws, symfony logs the exception and `#rescue` appears. Without `#rescue`, the page keeps showing the fallback. React takes `fallback` and `rescue` as [props](../fixtures/app/react/pages/Projects/Show.tsx), and svelte as [snippets](../fixtures/app/svelte/pages/Projects/Show.svelte).

## Change the HTML document

Liaison pages have their own HTML document and don't extend your twig layout. To add a favicon, a stylesheet or a default title, extend liaison's template:

```twig
{# templates/liaison.html.twig #}
{% extends '@Liaison/app.html.twig' %}

{% block title %}Projects{% endblock %}

{% block stylesheets %}
    <link rel="icon" href="{{ asset('favicon.svg') }}">
    {{ parent() }}
{% endblock %}
```

`asset()` needs `composer require symfony/asset`. Then use the template:

```yaml
# config/packages/liaison.yaml
liaison:
  template: liaison.html.twig
```

The blocks are `title`, `stylesheets` and `javascripts`. Keep `{{ parent() }}` in the last two, because they load your assets. A page's own title replaces the `title` block.

## Next steps

- [Forms](forms.md), when a visitor needs to change data.
- [Existing projects](existing-projects.md), when you move twig pages to liaison.
- [Check permissions in one place](security.md#check-permissions-in-one-place), before you show data that not everyone may see.
