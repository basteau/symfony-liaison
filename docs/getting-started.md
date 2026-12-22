# Getting started

Build a page at `/liaison-demo` that says **Hello, Ada!** Symfony supplies the name and Vue renders the greeting.

[Part 1: Set up Liaison](#part-1-set-up-liaison) · [Part 2: Create your first page](#part-2-create-your-first-page) · [Next steps](#next-steps)

## Before you start

- Composer 2 and [PHP for your Symfony version](https://symfony.com/doc/7.4/setup.html) (PHP 8.2+ for Symfony 7.4).
- Node.js 24 LTS (24.15+) or 26+, plus [pnpm](https://pnpm.io/installation). [Other package managers](guide.md#package-managers) work too.
- Git with access to this repository and a shell such as Bash or Zsh.

## Part 1: Set up Liaison

### 1. Choose your starting point

**Existing app:** open your Symfony 7.4+ project and [skip to step 2](#2-copy-the-starter-into-your-app). The examples assume Flex and autowiring. You can [keep your current asset build or work without Flex](guide.md#existing-workflows).

**New app:** from the directory where you keep your projects, create a minimal Symfony 7.4 LTS app. You won’t need a database or the full website pack.

```sh
composer create-project 'symfony/skeleton:7.4.*' my-app
cd my-app
```

### 2. Copy the starter into your app

**Run all remaining commands from your Symfony project root**, where `composer.json` and `bin/console` live. This block clones Liaison beside your app and copies only the PHP bundle (`liaison/`) and Vue starter (`frontend/`).

```sh
if [ -e liaison ] || [ -e frontend ] || [ -e public/liaison ]; then
  echo 'Nothing copied. Choose custom paths before continuing.'
else
  git clone --depth 1 git@github.com:basteau/symfony-liaison.git ../liaison-starter &&
    cp -R ../liaison-starter/liaison ../liaison-starter/frontend .
fi
```

Check for `liaison/src/LiaisonBundle.php` and `frontend/package.json`. Your app no longer needs the sibling clone. If a path is taken, [choose custom paths](guide.md#custom-folders-and-namespaces). For HTTPS, substitute `https://github.com/basteau/symfony-liaison.git` for the SSH URL.

### 3. Install the PHP dependencies

Twig renders the initial document. The other components handle CSRF checks, serialization, validation and type discovery. In an existing app, omit packages you already require at compatible versions and review Flex’s changes.

```sh
composer require symfony/twig-bundle symfony/security-csrf symfony/serializer \
  symfony/validator symfony/property-access symfony/type-info
```

### 4. Register the local PHP bundle

In **`composer.json`**, add this entry inside `autoload.psr-4` so Composer can find the copied classes. Keep the existing mappings and separate entries with commas.

```json
"Kuleuven\\Liaison\\": "liaison/src/"
```

In **`config/bundles.php`**, add this entry inside the existing returned array. Keep the other bundle entries.

```php
Kuleuven\Liaison\LiaisonBundle::class => ['all' => true],
```

Rebuild the autoloader and check that Symfony lists `liaison:generate`:

```sh
composer dump-autoload
php bin/console list liaison
```

If the command is missing, [check the registration and clear Symfony’s cache](guide.md#check-the-build). The defaults need no `liaison.yaml` or changes to your Twig forms’ CSRF settings.

### 5. Prepare the frontend

Add Vite’s build output to **`.gitignore`** at the project root. The copied `frontend/.gitignore` already covers dependencies and generated files.

```gitignore
/public/liaison/
```

If a parent `pnpm-workspace.yaml` exists, [choose an independent frontend or shared workspace](guide.md#package-managers) before installing.

Install Vue, Inertia and the build tools from `frontend/package.json`:

```sh
pnpm --dir frontend install
```

## Part 2: Create your first page

### 1. Write the Vue page

Replace the placeholder in **`frontend/pages/About.vue`**. The `name` prop comes from the controller you’ll write next.

```vue
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'

defineProps<{ name: string }>()
</script>

<template>
  <Head title="About" />
  <h1>Hello, {{ name }}!</h1>
  <p>Symfony and Vue are connected.</p>
</template>
```

### 2. Create the Symfony route

Create **`src/Controller/LiaisonDemoController.php`**. Adapt the [namespace](guide.md#custom-folders-and-namespaces) or route if needed. If you use [YAML routes](guide.md#use-yaml-routes), move the route definition to YAML before testing.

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
        return $liaison->render('About', ['name' => 'Ada']);
    }
}
```

`render('About', ...)` passes `name` to `About.vue`. `_liaison` enables request handling for this route. The optional `expose` flag lets you [link to it from Vue](guide.md#routing-and-imports) using a generated import.

Check that Symfony selects `liaison_demo`:

```sh
php bin/console router:match /liaison-demo
```

If another route matches or none does, [check routing](guide.md#check-a-route).

### 3. Generate types and build assets

The build runs Symfony’s `liaison:generate` command before Vite starts. If PHP runs in Docker, [adjust the command](guide.md#existing-workflows) first.

```sh
pnpm --dir frontend run build
pnpm --dir frontend run typecheck
```

Look for `frontend/generated/App/Controller/LiaisonDemoController.ts` and `public/liaison/entrypoints.json`. The first describes your route; the second tells Symfony which assets to load. The build regenerates both.

### 4. Open the page through Symfony

Use your existing local server or start PHP’s development server:

```sh
php -S 127.0.0.1:8000 -t public
```

Open [http://127.0.0.1:8000/liaison-demo](http://127.0.0.1:8000/liaison-demo) or the same path on your server. You should see **Hello, Ada!** Change `Ada` in the controller and refresh. The greeting should change without a frontend rebuild.

If the page is blank, [check the build](guide.md#check-the-build). In an existing app, check a Twig page too.

Commit both source folders, the controller, configuration, ignore rules and lockfiles. Leave out dependencies and build output.

## Next steps

For **hot reload**, keep Symfony running and start Vite in a second terminal at the project root:

```sh
pnpm --dir frontend run dev
```

Refresh the **Symfony URL** once, then edit `About.vue` to see changes live. After stopping Vite, run `pnpm --dir frontend run build` to switch back to built assets.

| Next task | Continue with |
| --- | --- |
| Link between Twig and Vue, or between Vue pages | [Routing and imports](guide.md#routing-and-imports) |
| Pass DTOs, share props or add a persistent layout | [Page data](guide.md#page-data) |
| Submit a form or make a typed JSON request | [Forms and JSON requests](guide.md#forms-and-json-requests) |
| Change folders or integrate an existing build | [Custom folders](guide.md#custom-folders-and-namespaces) · [Existing workflows](guide.md#existing-workflows) |
| Add translations or server-rendered HTML | [Translations](guide.md#translations) · [Server rendering](guide.md#server-rendering) |
| Prepare a production build | [Deployment](guide.md#deployment) |

For a larger working example with authentication, validation and deferred props, [run the demo application](guide.md#run-the-example).
