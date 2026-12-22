# Getting started

Build a page at `/liaison-demo` that says **Hello, Ada!** Symfony supplies the name and Vue renders it.

You need Composer 2, PHP 8.2+, Node.js 24.15+ or 26+, [pnpm](https://pnpm.io/installation) and Git. You can also use [another package manager](integration.md#package-managers).

## Set up Liaison

### 1. Open a Symfony app

Use an existing Symfony 7.4+ app, or create one:

```sh
composer create-project 'symfony/skeleton:7.4.*' my-app
cd my-app
```

Run all remaining commands from the project root, where `composer.json` lives.

### 2. Copy the starter

This clones Liaison next to your app and copies its two folders. It stops if one of the paths is taken. In that case, [choose another folder](integration.md#use-another-folder).

```sh
if [ -e liaison ] || [ -e frontend ] || [ -e public/liaison ]; then
  echo 'Nothing copied. One of the folders already exists.'
else
  git clone --depth 1 git@github.com:basteau/symfony-liaison.git ../liaison-starter &&
    cp -R ../liaison-starter/liaison ../liaison-starter/frontend . &&
    cp ../liaison-starter/LICENSE ../liaison-starter/CHANGELOG.md liaison/
fi
```

The clone needs access to the repository. You can delete `../liaison-starter` afterwards.

### 3. Install the PHP packages

```sh
composer require symfony/twig-bundle symfony/security-csrf symfony/serializer-pack \
  symfony/validator symfony/type-info
```

### 4. Register the bundle

In **`composer.json`**, add this line to `autoload.psr-4`:

```json
"Kuleuven\\Liaison\\": "liaison/src/"
```

In **`config/bundles.php`**, add this line to the array:

```php
Kuleuven\Liaison\LiaisonBundle::class => ['all' => true],
```

Then check that Symfony lists `liaison:generate`:

```sh
composer dump-autoload
php bin/console list liaison
```

### 5. Install the frontend

Add `/public/liaison/` to **`.gitignore`**, then install Vue and the build tools:

```sh
pnpm --dir frontend install
```

If a parent folder has a `pnpm-workspace.yaml`, [read this first](integration.md#package-managers).

## Create a page

### 1. Write the Vue page

Replace **`frontend/pages/About.vue`**:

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

### 2. Add the route

Create **`src/Controller/LiaisonDemoController.php`**. The `_liaison` default marks the route as part of your Vue app.

```php
<?php

namespace App\Controller;

use Kuleuven\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LiaisonDemoController
{
    #[Route('/liaison-demo', name: 'liaison_demo', methods: ['GET'], defaults: ['_liaison' => true])]
    public function __invoke(Liaison $liaison): Response
    {
        return $liaison->render('About', ['name' => 'Ada']);
    }
}
```

### 3. Build and open it

The build first runs `liaison:generate`, which writes TypeScript for your routes to `frontend/generated/`.

```sh
pnpm --dir frontend run build
php -S 127.0.0.1:8000 -t public
```

Open [http://127.0.0.1:8000/liaison-demo](http://127.0.0.1:8000/liaison-demo). You should see **Hello, Ada!** If not, [check the setup](integration.md#fix-a-broken-setup).

Commit `liaison/`, `frontend/`, the controller, your configuration and the lock files.

## Work with hot reload

Keep Symfony running and start Vite in a second terminal:

```sh
pnpm --dir frontend run dev
```

Refresh the **Symfony** URL once, then edit `About.vue`. Vite also regenerates the types when you change PHP, and shows generation errors in the browser. After you stop Vite, run the build again.

## Next steps

- [Guide](guide.md): links, page data, forms, JSON requests, errors and tests
- [Integration](integration.md): folders, Docker, translations, server rendering and deployment
- [Reference](reference.md): every option, method and supported type
- [Demo app](../CONTRIBUTING.md#run-the-demo): sign-in, search, uploads and deferred data
