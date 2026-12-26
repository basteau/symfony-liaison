# Getting started

These steps assume a Symfony `^7.4` or `^8.2` app with attribute routes, PHP `^8.4.1`, Composer 2, Node.js `^24.15.0` or `>=26`, and a patched pnpm 12 (`12.10.0` or newer). Run commands from the Symfony project root.

## Install the bundle

Give Composer read access to the private repository. Create a [fine-grained GitHub token](https://github.com/settings/personal-access-tokens/new) with read-only access to the repository's contents, and store it outside the project:

```sh
composer config --global github-oauth.github.com <token>
```

In CI, pass the token in a masked `COMPOSER_AUTH` secret: `{"github-oauth": {"github.com": "<token>"}}`. Then install the package:

```sh
composer config repositories.liaison vcs https://github.com/basteau/symfony-liaison
composer require basteau/symfony-liaison
composer require --dev 'phpstan/phpstan:^2.4.1'
```

Commit `composer.lock` to pin the exact revision. Deploy with `composer install`, not `composer update`. Review changes to the locked revision before rolling them out.

If Flex didn't register Liaison, add this entry to the array in `config/bundles.php`:

```php
Basteau\Liaison\LiaisonBundle::class => ['all' => true],
```

Check that TwigBundle and Symfony's serializer, property info and validation are enabled. Enable sessions for redirect forms. You don't need to register a UX bundle or run a UX export command.

Flex also runs the recipes of two dependencies, `symfony/ux-router` and `symfony/ux-translator`. Liaison doesn't use the files they add. If your app doesn't use them either, delete `assets/router.js`, `assets/translator.js`, `config/packages/ux_router.yaml` and `config/packages/ux_translator.yaml`, and remove both bundles from `config/bundles.php`. If your app doesn't use Symfony translations, also delete the `config/packages/translation.yaml` and `translations/` that Flex added.

If your project root has a `package.json`, Flex also adds `@symfony/ux-router`, `@symfony/ux-translator` and `intl-messageformat` to it. Composer updates restore these entries if you remove them. Keep them, run your package manager in the root and commit the updated lockfile. In CI, run `composer install` before the root install, because two of the entries point into `vendor/`.

## Create the frontend

The defaults use `frontend/` for source and `public/liaison/` for assets. [Choose other roots](existing-projects.md#project-layout) before installing if those paths are taken. To keep one existing root vite build, [integrate the plugin manually](existing-projects.md#existing-vite-projects) instead of running the installer. A new page doesn't use your Twig layout, so [import the styles it needs](existing-projects.md#shared-styles).

Choose `vue`, `react` or `svelte`. The installer asks when you leave it out.

```sh
php bin/console liaison:install vue
pnpm --dir frontend install
```

The installer creates missing files, including entrypoints, build configuration and an example `About` page. It preserves existing files and prints proposed differences. Review and merge them, especially `package.json` and the Vite config. It doesn't add routes or change Symfony configuration. In a pnpm workspace, include the frontend in the workspace before installing dependencies.

## Connect a route to a page

Create `src/Controller/LiaisonDemoController.php`:

```php
<?php

namespace App\Controller;

use Basteau\Liaison\Liaison;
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

Replace the example page for your framework. In `frontend/pages/About.vue`:

```vue
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import type { Props } from '#liaison/pages/About'

defineProps<Props>()
</script>

<template>
  <Head title="About" />
  <h1>Hello, {{ name }}!</h1>
</template>
```

In `frontend/pages/About.tsx`:

```tsx
import { Head } from '@inertiajs/react'
import type { Props } from '#liaison/pages/About'

export default function About({ name }: Props) {
  return (
    <>
      <Head title="About" />
      <h1>Hello, {name}!</h1>
    </>
  )
}
```

In `frontend/pages/About.svelte`:

```svelte
<script lang="ts">
  import type { Props } from '#liaison/pages/About'

  const { name }: Props = $props()
</script>

<svelte:head><title>About</title></svelte:head>
<h1>Hello, {name}!</h1>
```

```sh
pnpm --dir frontend run build
php -S 127.0.0.1:8000 -t public
```

Open [the Symfony URL](http://127.0.0.1:8000/liaison-demo). Expect **Hello, Ada!** The build runs `php bin/console liaison:generate`, then the type checker for your framework (`vue-tsc`, `tsc` or `svelte-check`), then Vite. The type check also compares each page component with what Symfony renders. If a page expects a prop that `render()` never sends, the error appears in `generated/pages.check.ts` on the line of that page.

## Daily workflow

Keep Symfony running. In another terminal run `pnpm --dir frontend run dev` and refresh the Symfony URL. Vite starts after generation and watches for contract changes. To choose a port, add `--port 5180` without an extra `--` before it. To see each request's props and route in the browser, use the [Inertia devtools](guide.md#inspect-requests). Run `pnpm --dir frontend run typecheck` to regenerate and check without bundling. Rebuild when switching back to static assets.

Use your editor's "go to definition" to move from the frontend to PHP. An endpoint opens its action, `project.name` opens the DTO property, and `Props` opens the `render()` call.

If a contract fails, `php bin/console liaison:generate` exits nonzero and keeps the last successful output. Fix the reported source and rerun the command. A running vite server retries on save. Use the same build script in CI so old files cannot mask a broken export. After deployment, run `APP_ENV=prod php bin/console liaison:doctor` to check the client manifest and any globally enabled renderer.

Commit the app source, configuration and lockfiles. Ignore `/public/liaison/` and the frontend's `generated/`, `dist/` and `node_modules/`. Never edit generated files.

Once you have a page of your own, delete the example `About` page and the demo controller.

Next: [add a form](guide.md), [deploy](deployment.md#build-and-deploy) or [troubleshoot](troubleshooting.md).
