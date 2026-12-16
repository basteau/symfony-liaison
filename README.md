# Symfony Liaison

Build Vue 3 pages in Symfony with Inertia v3. Define routes, DTOs and validation in PHP, then import controller methods in Vue for typed links, forms and JSON requests. Existing Twig pages and APIs can stay in the same app.

[Run the example](#run-the-example) · [Install in your app](#install-in-your-app) · [Choose a helper](#choose-a-helper) · [Developer guide](docs/guide.md)

## Run the example

Use `devenv shell` or install PHP 8.5 with Intl, PDO SQLite and ZIP, Composer 2, Node.js (`^24.15.0 || >=26`) and pnpm 12.

Run these commands from the **repository root**.

```sh
pnpm install --frozen-lockfile
pnpm run build
pnpm run serve
```

Open [the login page](http://127.0.0.1:8000/login). Sign in as `alice` with password `demo` to rename a project, or as `viewer` with the same password to test read-only access. These accounts are for local development only.

For hot reload, keep the PHP server running and start `pnpm dev` in a second terminal.

## Install in your app

Start with Symfony 7.4 or 8.x, PHP 8.5 and Flex. The [Symfony bundle](composer.json) and [Vue package](packages/vue) are unpublished. Clone this repository next to your app, then run these commands **from your Symfony app root**.

```sh
pnpm --dir ../symfony-liaison install --frozen-lockfile
pnpm --dir ../symfony-liaison run build:vue
composer config repositories.liaison path ../symfony-liaison
composer require 'kuleuven/liaison-bundle:*@dev'
```

Configure any [custom folders or namespaces](docs/guide.md#custom-folders-and-namespaces) before installing the [Vue starter](install/frontend).

```sh
php bin/console liaison:install
pnpm install
```

**Check the translation directory before building.** If Flex created `config/packages/ux_translator.yaml`, set its `dump_directory` to match [Liaison’s configuration](install/config/packages/liaison.yaml). The Flex default of `var/translations` leaves Vite unable to find `translations/loader.js`.

```yaml
ux_translator:
  dump_directory: '%kernel.project_dir%/frontend/generated/translations'
```

### Render your first page

The installer creates [About.vue](install/frontend/pages/About.vue). Add `src/Controller/AboutController.php` to serve it.

```php
<?php

namespace App\Controller;

use Kuleuven\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AboutController
{
    #[Route(
        '/about',
        name: 'about',
        methods: ['GET'],
        defaults: ['_liaison' => true],
        options: ['expose' => true],
    )]
    public function __invoke(Liaison $liaison): Response
    {
        return $liaison->render('About');
    }
}
```

Run `pnpm build && pnpm typecheck`, then open `/about` on your Symfony server. You should see **Symfony and Vue are connected.**

`_liaison` enables request handling. `expose` makes the route available in Vue. You can also set both flags on a [route import](fixtures/app/config/routes.yaml).

### Link to the page

In another Vue page, import the controller by its PHP namespace. An invokable controller has a default export. Other methods use named exports.

```vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { useRouter } from '#liaison'
import about from '#liaison/Controller/AboutController'

const { path } = useRouter()
</script>

<template>
  <Link :href="path(about)">About</Link>
</template>
```

Run `pnpm generate` after changing routes, DTOs or translations. `pnpm dev` watches these files automatically. Edit `frontend/liaison.ts` for app settings and leave `frontend/generated/` to the generator.

## Choose a helper

Import the Vue helpers from `#liaison`. See the [example controller](fixtures/app/src/Controller/Projects/ProjectsController.php) for the corresponding PHP routes.

| Task | API | Working example |
| --- | --- | --- |
| Render a page and defer slow props | `$liaison->render()`, `$liaison->defer()` | [Project details](fixtures/app/frontend/pages/Projects/Show.vue) |
| Build a path or absolute URL | `useRouter()` | [Project links](fixtures/app/frontend/pages/Projects/Index.vue) |
| Submit a form and follow a redirect | `useForm()` | [Rename a project](fixtures/app/frontend/pages/Projects/Show.vue) |
| Fetch JSON when input changes | `useQuery()` | [Search as you type](fixtures/app/frontend/components/ProjectSearch.vue) |
| Save JSON without navigating | `useMutation()` | [Save preferences](fixtures/app/frontend/pages/Projects/Index.vue) |
| Refresh selected page props | `usePoll()` | [Refresh the list](fixtures/app/frontend/pages/Projects/Index.vue) |

See the [developer guide](docs/guide.md) for [validation](docs/guide.md#validation-and-failures), [translations](docs/guide.md#translations), [CSRF](docs/guide.md#csrf-and-authentication), [server rendering](docs/guide.md#server-rendering) and [upgrades](docs/guide.md#upgrades).

## Working on Liaison

Use these scripts at the repository root when developing the packages.

| Command | Purpose |
| --- | --- |
| `pnpm run setup` | Install both sets of PHP dependencies and regenerate types |
| `pnpm run check` | Build, lint, typecheck and run PHP and Vue tests |
| `pnpm run test:browser` | Test navigation, validation, hydration and SSR fallback |
| `pnpm run release:check` | Run all checks and install the committed packages in a fresh app |

[Browser prerequisites and package checks](docs/guide.md#testing-the-packages) · [CI matrix](.github/workflows/verify.yml)
