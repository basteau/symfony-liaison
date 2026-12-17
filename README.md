# Symfony Liaison

Add Vue 3 pages to a Symfony app one route at a time. Inertia v3 connects each page to its controller. Symfony handles routing, validation, and access control. Existing Twig pages keep their layout and assets.

Copy the source into your app and import controller methods in Vue for typed links, forms, and JSON requests. Composer and npm install the third-party dependencies.

You can [try the example](#run-the-example) first or [migrate from the packaged version](docs/migration.md).

## Add one page

Start with a Symfony 7.4+ app using Twig, a compatible PHP version, and Composer 2. Symfony 7.4 supports PHP 8.2. For the frontend, we recommend Node.js 24 LTS (24.15 or later) with npm.

Start in **your Symfony project root**. The examples use Symfony’s standard directories.

### 1. Copy the folder

Copy only [`liaison/`](liaison) into your Symfony project, **next to `composer.json`**. On GitHub, choose **Code → Download ZIP** and unzip it first.

If either `liaison/` or `public/liaison/` already exists, [choose different paths](docs/guide.md#custom-folders-and-namespaces) before copying.

Add `/public/liaison/` to your app’s `.gitignore`. The build creates this directory automatically.

### 2. Add the PHP dependencies

Keep existing constraints for compatible dependencies. Review any Symfony Flex recipe changes.

```sh
composer require 'nikic/php-parser:^5.4' symfony/security-csrf symfony/serializer \
  symfony/validator symfony/property-access symfony/http-client-contracts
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

Create `config/packages/liaison.yaml` to import the [defaults](liaison/config.yaml). If you already configure stateless CSRF, [merge the settings](docs/guide.md#csrf-and-authentication) to keep your current token IDs.

```yaml
imports: [{ resource: '../../liaison/config.yaml' }]
```

### 5. Serve the Vue page

Create `src/Controller/LiaisonDemoController.php`. This example serves [`About.vue`](liaison/frontend/pages/About.vue). Choose a different path or route name if either is taken.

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

The `_liaison` flag enables request handling. Add `expose` to generate a typed Vue import for the route.

### 6. Build and verify

Check that `php bin/console router:match /liaison-demo` selects `liaison_demo`. If another route matches, [check the route order](docs/guide.md#check-a-route).

```sh
cd liaison/frontend
npm install
npm run build
npm run typecheck
```

Open `/liaison-demo` on your Symfony server. Look for **Symfony and Vue are connected.** Verify that an existing Twig page still works. Commit your changes, including `composer.lock` and `liaison/frontend/package-lock.json`.

## Next steps

Run `npm run dev` from `liaison/frontend` for hot reload. Keep your Symfony server running. After stopping Vite, run `npm run build` to switch back to built assets.

| Task | Example |
| --- | --- |
| Link to your new page | [Import the controller in Vue](docs/guide.md#routing-and-imports) |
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
