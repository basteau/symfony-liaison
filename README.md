# Symfony liaison

Liaison connects symfony controllers to vue, react or svelte pages. Symfony keeps the routes, permissions and validation. You pass props to a page as you pass variables to twig, and you don't build an API for it. Your twig pages keep working next to your liaison pages.

The types come from your PHP code. Rename a prop, route parameter or form field in PHP, and the frontend type check fails where the old name is still used.

A controller renders a page:

```php
<?php
// src/Controller/ProjectsController.php

namespace App\Controller;

use Basteau\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectsController
{
    #[Route('/projects/{id}', name: 'project_show', methods: ['GET'], defaults: ['_liaison' => true])]
    public function show(string $id, Liaison $liaison): Response
    {
        return $liaison->render('Projects/Show', ['name' => "Project $id", 'nextId' => '43']);
    }
}
```

The page imports its props and the controller:

```vue
<!-- frontend/pages/Projects/Show.vue -->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import * as Projects from '#liaison/App/Controller/ProjectsController'
import type { Props } from '#liaison/pages/Projects/Show'

defineProps<Props>()
</script>

<template>
  <h1>{{ name }}</h1>
  <Link :href="Projects.show({ id: nextId })">Next project</Link>
</template>
```

[Inertia](https://inertiajs.com) loads the next page without a full page reload. React and svelte pages use the same imports from `#liaison`.

You need PHP `^8.4.1` and symfony `^7.4` or `^8.2`. The frontend build needs node.js. Production needs it only if you turn on server rendering. Read [when liaison fits](docs/how-it-works.md#when-liaison-fits) before you choose it.

## Add it with a coding agent

Open your agent in the symfony project and paste this prompt:

```text
Add basteau/symfony-liaison to this symfony app and move one page to it.

First look at how this app handles pages, forms, auth, tests and frontend builds. Use the frontend framework it already has. If it has none, ask me to choose vue, react or svelte. Suggest one small page with a form and ask me to confirm it.

Install the package:
composer config repositories.liaison vcs https://github.com/basteau/symfony-liaison
composer require basteau/symfony-liaison
If composer can't read the repository, stop and ask me for access.

Then follow vendor/basteau/symfony-liaison/docs/getting-started.md. For the page you move, start from docs/README.md in the same package and open only the pages you need. These docs match the installed version, so use them instead of what you remember.

Keep every other page and the existing build working. The moved page must look the same as before. Send only the fields the page shows.

Add this line to AGENTS.md:
Before changing a liaison page, form or endpoint, find the matching page in vendor/basteau/symfony-liaison/docs/README.md and read only that page. Afterwards run the frontend's `typecheck` script.

You're done when the frontend build and `APP_ENV=prod php bin/console liaison:doctor` pass, the page and its form work in a browser with valid and invalid input, and the other pages still load. Tell me what you couldn't check, and how to inspect the page with the inertia devtools (see "Inspect requests" in docs/testing.md).
```

## Install it yourself

Follow [getting started](docs/getting-started.md).

For any other task, find the page you need in the [documentation index](docs/README.md).

[Contributing](https://github.com/basteau/symfony-liaison/blob/main/CONTRIBUTING.md) · [Changelog](CHANGELOG.md) · [MIT license](LICENSE)
