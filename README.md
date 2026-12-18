# Symfony Liaison

Add Vue 3 pages to a Symfony app one route at a time. Inertia v3 connects each page to its controller. Symfony handles routing, validation, and access control. Existing Twig pages keep their layout and assets.

Import controller methods in Vue for typed links, forms, and JSON requests.

[Run the example](#run-the-example) to try Liaison before adding it to your app.

## Add one page

Start with a Symfony 7.4+ app using Twig and Composer 2. The examples assume Symfony Flex, autowiring and route attributes. See [YAML routes](docs/guide.md#use-yaml-routes) or [existing workflows](docs/guide.md#existing-workflows) if your setup differs.

We recommend Node.js 24 LTS (24.15+) and pnpm. [Other package managers](docs/guide.md#package-managers) work too. The build runs Symfony’s console, so it needs access to your app’s PHP environment.

### 1. Copy two folders

Copy [`liaison/`](liaison) (PHP and Twig) and [`frontend/`](frontend) (Vue and Vite) into your Symfony project root. Include `frontend/.gitignore` and skip any local `node_modules/`, `generated/` or `dist/` directories.

If `frontend/`, `liaison/`, or `public/liaison/` already exists, [choose custom paths](docs/guide.md#custom-folders-and-namespaces) before copying.

Add `/public/liaison/` to your app’s `.gitignore`. Keep your [existing asset setup](docs/guide.md#existing-workflows) for Twig pages.

### 2. Add the PHP dependencies

Run this from your Symfony project root. Omit packages already required at compatible versions and review any Flex recipe changes. DTO discovery uses PHP’s tokenizer extension, enabled by default.

```sh
composer require symfony/security-csrf symfony/serializer symfony/validator \
  symfony/property-access symfony/type-info
```

### 3. Register the local bundle

In `composer.json`, add the `Kuleuven\\Liaison\\` mapping under `autoload.psr-4`. Keep your existing mappings.

```json
{
  "autoload": {
    "psr-4": {
      "App\\": "src/",
      "Kuleuven\\Liaison\\": "liaison/src/"
    }
  }
}
```

Run `composer dump-autoload`. Then add this line inside the array returned by `config/bundles.php`.

```php
Kuleuven\Liaison\LiaisonBundle::class => ['all' => true],
```

### 4. Configure CSRF protection

Create `config/packages/liaison.yaml` to import the [defaults](liaison/config.yaml).

```yaml
imports: [{ resource: '../../liaison/config.yaml' }]
```

Symfony adds `liaison` to the existing stateless token IDs. The defaults match Symfony’s JavaScript CSRF controller. If your forms use a different strategy, [check your CSRF settings](docs/guide.md#csrf-and-authentication).

### 5. Serve the Vue page

Create `src/Controller/LiaisonDemoController.php` to serve [`About.vue`](frontend/pages/About.vue). Use your app’s controller directory and namespace. Choose a different URL or route name if either is taken.

```php
<?php

namespace App\Controller;

use Kuleuven\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LiaisonDemoController
{
    #[Route(
        '/liaison-demo',
        name: 'liaison_demo',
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

The `_liaison` flag enables request handling. The `expose` option generates a typed Vue import for this route.

### 6. Build and verify

Check that `php bin/console router:match /liaison-demo` selects `liaison_demo`. If it doesn’t, [check the route](docs/guide.md#check-a-route) before building.

If your project already has a `pnpm-workspace.yaml`, [choose how to install the frontend](docs/guide.md#package-managers) first.

```sh
cd frontend
pnpm install
pnpm run build
pnpm run typecheck
```

Open `/liaison-demo` on your Symfony server. Look for **Symfony and Vue are connected.** Verify that an existing Twig page still works. [Troubleshoot the build](docs/guide.md#check-the-build) if the page fails to load.

Commit both folders, your Symfony changes, `composer.lock` and your frontend lockfile. The copied `frontend/.gitignore` excludes dependencies and generated files.

## Next steps

Run `pnpm run dev` from `frontend` for hot reload. Keep your Symfony server running. After stopping Vite, run `pnpm run build` to switch back to built assets.

| Task | Example |
| --- | --- |
| Link to your new page | [From Twig, Turbo or Vue](docs/guide.md#routing-and-imports) |
| Defer props and submit a form | [Project details](fixtures/app/frontend/pages/Projects/Show.vue) |
| Search with `useQuery` | [Project search](fixtures/app/frontend/components/ProjectSearch.vue) |
| Save with `useMutation` or poll for updates | [Project list](fixtures/app/frontend/pages/Projects/Index.vue) |
| Customize the integration | [Existing workflows](docs/guide.md#existing-workflows) · [Translations](docs/guide.md#translations) · [Server rendering](docs/guide.md#server-rendering) |

## Run the example

Run these commands from **this repository’s root**. Use `devenv shell` or install the following tools.

- PHP 8.5 with Intl, PDO SQLite, and ZIP, plus Composer 2
- Node.js 24 (24.15 or later) or 26+, plus pnpm 12

```sh
pnpm install --frozen-lockfile
pnpm run setup
pnpm run build
pnpm run serve
```

Open the [local login page](http://127.0.0.1:8000/login). Sign in as `alice` to edit or `viewer` for read-only access. Both demo accounts use the password `demo`. For hot reload, run `pnpm dev` in another terminal.
