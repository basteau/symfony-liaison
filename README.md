# Symfony Liaison

Add Vue 3 pages to a Symfony app one route at a time. Symfony handles routing, validation and access control. Inertia v3 connects each page to its controller. Import PHP controller methods in Vue for typed links, forms and JSON requests.

You own the [source](liaison). There’s no Liaison package to publish or install. The included Vite build leaves your Twig layout, AssetMapper and existing frontend scripts alone.

[Custom layouts](docs/guide.md#custom-folders-and-namespaces) · [Developer guide](docs/guide.md) · [Migrating](docs/migration.md) · [Run the example](#run-the-example)

## Add one page

Start in your **Symfony app root** with Symfony 7.4+ and Twig, a compatible PHP version (8.2+ on 7.4), Composer 2 and Node 24.15+ LTS or 26+ with npm. These examples use the standard Symfony directory layout and a checkout of this repository next door.

### 1. Copy the source

Review the list first. Reserve `liaison/` and `public/liaison/` for this integration. If either is taken, [choose different paths](docs/guide.md#custom-folders-and-namespaces).

```sh
git -C ../symfony-liaison ls-tree -r --name-only HEAD liaison
test ! -e liaison && test ! -e public/liaison &&
  git -C ../symfony-liaison archive HEAD liaison | tar -xk
```

Add `/public/liaison/` to your app’s `.gitignore`. The copied [frontend ignore file](liaison/frontend/.gitignore) covers local dependencies and generated code.

### 2. Add the PHP dependencies

Keep existing constraints for packages you already use. Review any Symfony Flex recipe changes.

```sh
composer require 'nikic/php-parser:^5.4' symfony/security-csrf symfony/serializer symfony/validator symfony/property-access symfony/http-client-contracts
```

### 3. Register the local bundle

Add this mapping alongside your existing `autoload.psr-4` entries in `composer.json`, then run `composer dump-autoload`.

```json
{ "Kuleuven\\Liaison\\": "liaison/src/" }
```

Add this line inside the array in `config/bundles.php`.

```php
Kuleuven\Liaison\LiaisonBundle::class => ['all' => true],
```

### 4. Enable CSRF protection

Create `config/packages/liaison.yaml` to import the [defaults](liaison/config.yaml). If you already configure stateless CSRF, keep your current IDs and [merge the settings](docs/guide.md#csrf-and-authentication).

```yaml
imports: [{ resource: '../../liaison/config.yaml' }]
```

### 5. Choose a route

Create `src/Controller/LiaisonDemoController.php` or adapt an existing action. Choose an unused path and name. Only routes with both flags get TypeScript bindings.

```php
<?php

namespace App\Controller;

use Kuleuven\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LiaisonDemoController
{
    #[Route('/liaison-demo', name: 'liaison_demo', methods: ['GET'],
        defaults: ['_liaison' => true], options: ['expose' => true])]
    public function __invoke(Liaison $liaison): Response
    {
        return $liaison->render('About');
    }
}
```

### 6. Build and verify

```sh
php bin/console router:match /liaison-demo
cd liaison/frontend
npm install
npm run build
npm run typecheck
```

Open `/liaison-demo` on your Symfony server. You should see **Symfony and Vue are connected.** Check an existing Twig page too. Commit the copied source and both lockfiles.

Run `npm run dev` in `liaison/frontend` for hot reload. Edit [About.vue](liaison/frontend/pages/About.vue) and run `npm run generate` after PHP changes when Vite is stopped. Run `npm run build` again to switch back to built assets.

## Next steps

| Task | Example |
| --- | --- |
| Link to a route with `useRouter` | [Typed imports](docs/guide.md#routing-and-imports) |
| Defer props and submit a form | [Project details](fixtures/app/frontend/pages/Projects/Show.vue) |
| Search with `useQuery` | [Project search](fixtures/app/frontend/components/ProjectSearch.vue) |
| Save with `useMutation` or poll for updates | [Project list](fixtures/app/frontend/pages/Projects/Index.vue) |
| Add optional features | [Translations](docs/guide.md#translations) · [SSR](docs/guide.md#server-rendering) |

## Run the example

From **this repository** use `devenv shell` or PHP 8.5 with Intl, PDO SQLite and ZIP, Composer 2, Node 24.15+ LTS or 26+ and pnpm 12.

```sh
pnpm install --frozen-lockfile
pnpm run setup
pnpm run build
pnpm run serve
```

Open [the local login](http://127.0.0.1:8000/login). Sign in as `alice` to edit or `viewer` for read-only access. Both demo accounts use `demo`. For hot reload run `pnpm dev` in another terminal.
