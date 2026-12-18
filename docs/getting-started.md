# Getting started

This walkthrough adds Liaison to a Symfony application, then creates a Vue page served by a Symfony controller. You can start with an existing app or a minimal new project.

[Part 1: Set up Liaison](#part-1-set-up-liaison) · [Part 2: Create your first page](#part-2-create-your-first-page) · [Next steps](#next-steps)

## Before you start

Have these tools available:

- PHP 8.2+ and Composer 2 for Symfony 7.4. Newer Symfony versions may require newer PHP.
- Node.js 24 LTS (24.15+) or 26+, plus [pnpm](https://pnpm.io/installation). [Other package managers](guide.md#package-managers) work too.
- Git with access to this repository.

The examples use Symfony Flex, autowiring and route attributes. If your app uses [YAML routes](guide.md#use-yaml-routes), [Docker or another build setup](guide.md#existing-workflows), follow the linked adjustments at the relevant step.

Commands below run from your **Symfony project root**, the directory containing `composer.json` and `bin/console`, unless a different location is stated. The shell commands work on macOS, Linux and Windows with WSL.

## Part 1: Set up Liaison

### 1. Choose your starting point

**Existing Symfony app:** use Symfony 7.4 or later and open a terminal in its project root. Keep your existing configuration and assets. If Twig is not installed, run:

```sh
composer require symfony/twig-bundle
```

**New Symfony app:** run the following from the directory where you keep your projects. This creates a minimal Symfony 7.4 LTS application with Twig. You do not need a database, authentication, AssetMapper or Encore to follow this walkthrough.

```sh
composer create-project 'symfony/skeleton:7.4.*' my-app
cd my-app
composer require symfony/twig-bundle
```

Both starting points now follow the same steps. If you are new to Symfony, its [setup guide](https://symfony.com/doc/7.4/setup.html) explains the environment requirements in more detail.

### 2. Copy the starter into your app

Liaison consists of two source folders: `liaison/` contains the PHP bundle and Twig template; `frontend/` contains Vue, its runtime and the Vite build. You will own these files in your app.

From your **Symfony project root**, clone the starter into a sibling directory. This command uses GitHub SSH access. If you use HTTPS instead, replace the clone URL with the HTTPS URL from the repository’s **Code** menu.

```sh
git clone --depth 1 git@github.com:basteau/symfony-liaison.git ../symfony-liaison-starter
```

Then copy just the two folders into your app. The checks prevent copying if any of Liaison’s default locations already exists.

```sh
test ! -e liaison && test ! -e frontend && test ! -e public/liaison &&
  cp -R ../symfony-liaison-starter/liaison ../symfony-liaison-starter/frontend . &&
  echo 'Copied liaison/ and frontend/ into your app.'
```

The command prints a confirmation after copying. If it exits silently, a location is already taken: [choose custom paths](guide.md#custom-folders-and-namespaces) before continuing. If the sibling clone directory already exists, use another unused name in both commands. You can remove that clone once you have copied the folders; your app does not depend on it.

You should now have `liaison/src/LiaisonBundle.php` and `frontend/package.json` in your Symfony project. The copy includes `frontend/.gitignore`. Do not copy the starter repository’s root package files, `fixtures/` or `vendor/` into your app.

The rest of this walkthrough uses the default folders and the `App\` namespace. You can [customize folders and namespaces](guide.md#custom-folders-and-namespaces) if needed. Your existing Twig asset setup stays in place.

### 3. Install the PHP dependencies

From the **Symfony project root**, install the Symfony components that Liaison uses for CSRF protection, serialization, validation and type discovery. Omit packages already required at compatible versions and review any Flex recipe changes. DTO discovery also needs PHP’s tokenizer extension, enabled by default.

```sh
composer require symfony/security-csrf symfony/serializer symfony/validator \
  symfony/property-access symfony/type-info
```

### 4. Register the local PHP bundle

In **`composer.json`**, add the `Kuleuven\\Liaison\\` mapping inside `autoload.psr-4`. The following shows the relevant section only; keep your other mappings and settings.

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

From the **Symfony project root**, rebuild Composer’s autoloader so PHP can find the copied classes:

```sh
composer dump-autoload
```

In **`config/bundles.php`**, add this entry inside the existing returned array. Keep the other bundle entries.

```php
Kuleuven\Liaison\LiaisonBundle::class => ['all' => true],
```

Check the registration from the **Symfony project root**:

```sh
php bin/console list liaison
```

You should see `liaison:generate`. No `config/packages/liaison.yaml` is needed for the defaults. Liaison uses its own stateless CSRF protection; leave your existing Twig forms’ CSRF settings unchanged.

### 5. Prepare the frontend

Add this line to your app’s **root `.gitignore`**. Vite will write compiled public assets here; the copied `frontend/.gitignore` already excludes frontend dependencies, generated TypeScript and SSR output.

```gitignore
/public/liaison/
```

If a parent `pnpm-workspace.yaml` exists, [choose an independent frontend or shared workspace](guide.md#package-managers) before installing.

From the **Symfony project root**, install the frontend dependencies:

```sh
pnpm --dir frontend install
```

This installs Vue, Inertia and the build tools listed in `frontend/package.json`, and creates a frontend lockfile.

Both the build and development server run Symfony’s console to generate TypeScript. They need access to your app’s PHP environment. If PHP runs in Docker, [adjust the generation command](guide.md#existing-workflows) before building.

Liaison is now registered and its dependencies are installed. Next, give it a route and a page.

## Part 2: Create your first page

### 1. Write the Vue page

Replace **`frontend/pages/About.vue`** with the following. The starter includes a placeholder at this path. This version declares a `name` prop, which the Symfony controller will supply.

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

Create **`src/Controller/LiaisonDemoController.php`**. Choose another controller name, URL or route name if one is already taken, and use your app’s controller namespace if it differs from `App\Controller`.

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

`render('About', ...)` selects `frontend/pages/About.vue` and passes `name` as a prop. `_liaison: true` enables Liaison’s request handling for this route. `expose: true` generates a typed controller import for later use in Vue links and forms.

From the **Symfony project root**, check that Symfony selects your new route:

```sh
php bin/console router:match /liaison-demo
```

The result should name `liaison_demo`. If it selects a different route or finds none, [check routing](guide.md#check-a-route) before continuing.

### 3. Generate types and build assets

From the **Symfony project root**, run:

```sh
pnpm --dir frontend run build
pnpm --dir frontend run typecheck
```

The build first runs `liaison:generate`, which writes TypeScript modules to `frontend/generated/`. Vite then builds the Vue app into `public/liaison/`, including the manifest that Symfony uses to load its assets. Do not edit generated files.

### 4. Open the page through Symfony

If your app already has a local Symfony server, keep using it. Otherwise, start PHP’s development server from the **Symfony project root**:

```sh
php -S 127.0.0.1:8000 -t public
```

Open `/liaison-demo` on your Symfony server, for example [http://127.0.0.1:8000/liaison-demo](http://127.0.0.1:8000/liaison-demo) with the command above. You should see **Hello, Ada!** and **Symfony and Vue are connected.**

Change `Ada` in the controller and reload to see the prop change. In an existing application, also open an existing Twig page to confirm that it still works. If the Vue page fails to load, [check the build](guide.md#check-the-build).

### 5. Enable hot reload while developing

Keep the Symfony server running. In a second terminal, from the **Symfony project root**, run:

```sh
pnpm --dir frontend run dev
```

Continue opening the page through **Symfony**, not the Vite URL. Vite serves development assets and updates the page when you edit Vue files; Liaison regenerates TypeScript when watched PHP or configuration files change.

After stopping Vite, run `pnpm --dir frontend run build` before using built assets again.

Commit the copied `liaison/` and `frontend/` source, your controller and Symfony configuration changes, ignore rules, `composer.lock` and your frontend lockfile. Do not commit dependencies, generated files or compiled assets.

## Next steps

Your Symfony controller now serves a Vue page with data. Add only the features your app needs; translations and server rendering are disabled by default.

| Next task | Continue with |
| --- | --- |
| Link between Twig and Vue, or between Vue pages | [Routing and imports](guide.md#routing-and-imports) |
| Pass DTOs, share props or add a persistent layout | [Page data](guide.md#page-data) |
| Submit a form or make a typed JSON request | [Forms and JSON requests](guide.md#forms-and-json-requests) |
| Change folders or integrate an existing build | [Custom folders](guide.md#custom-folders-and-namespaces) · [Existing workflows](guide.md#existing-workflows) |
| Add translations or server-rendered HTML | [Translations](guide.md#translations) · [Server rendering](guide.md#server-rendering) |
| Prepare a production build | [Deployment](guide.md#deployment) |

For a larger working example with authentication, validation and deferred props, [run the demo application](guide.md#run-the-example).
