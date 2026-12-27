# Getting started

In this tutorial you install liaison and open a page built with vue, react or svelte. Then you see the type check catch a renamed prop.

You need:

- a symfony `^7.4` or `^8.2` app with PHP `^8.4.1` and composer 2
- node.js `^24.15.0` or `>=26`
- pnpm `12.10.0` or newer

Run every command from the symfony project root. If your app already has twig pages, a `frontend/` directory, or a vite or webpack encore build, read the start of [existing projects](existing-projects.md) first.

## Install the bundle

1. The repository is private, so composer needs a token. Create a [fine-grained github token](https://github.com/settings/personal-access-tokens/new) with read-only access to the contents of `basteau/symfony-liaison`. Store it outside the project:

   ```sh
   composer config --global github-oauth.github.com <token>
   ```

2. Install the bundle, and phpstan, which reads the types from your PHP code:

   ```sh
   composer config repositories.liaison vcs https://github.com/basteau/symfony-liaison
   composer require basteau/symfony-liaison
   composer require --dev 'phpstan/phpstan:^2.4.1'
   ```

3. Check that `config/bundles.php` contains `LiaisonBundle`. Symfony flex adds it. Without flex, [register the bundles yourself](#without-symfony-flex).

Flex also adds [a few files that liaison doesn't use](#remove-unused-flex-files). You can remove them later.

## Create the frontend

1. Create the frontend. Replace `vue` with `react` or `svelte` if you prefer:

   ```sh
   php bin/console liaison:install vue
   ```

   The command lists the files it creates in `frontend/`. One of them is an example page, `pages/About.vue`, `About.tsx` or `About.svelte`.

2. Install the frontend's dependencies. If your project is a pnpm workspace, [decide about the lockfile](#in-a-pnpm-workspace) first:

   ```sh
   pnpm --dir frontend install
   ```

3. Add the build output to your `.gitignore`:

   ```gitignore
   /public/liaison/
   ```

## Connect a route to a page

1. Create `src/Controller/LiaisonDemoController.php`. `render('About')` opens the example page, and the `_liaison` default marks the route as one that liaison handles:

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
           return $liaison->render('About');
       }
   }
   ```

2. Build the frontend:

   ```sh
   pnpm --dir frontend run build
   ```

   The build generates types from your PHP code, checks the frontend against them and writes the assets to `public/liaison/`.

3. In a second terminal, start a web server. If your app already runs, skip this step and use its address below:

   ```sh
   php -S 127.0.0.1:8000 -t public
   ```

4. Open <http://127.0.0.1:8000/liaison-demo>. You see **Symfony and Vue are connected.**, or the same sentence with your framework's name.

## Send a prop and rename it

1. In the controller, send a prop to the page:

   ```php
   return $liaison->render('About', ['name' => 'Ada']);
   ```

2. Replace the example page with one that shows the prop. `Props` is the type that liaison generates from the `render()` call.

   Vue, in `frontend/pages/About.vue`:

   ```vue
   <script setup lang="ts">
   import type { Props } from '#liaison/pages/About'

   defineProps<Props>()
   </script>

   <template>
     <h1>Hello, {{ name }}!</h1>
   </template>
   ```

   React, in `frontend/pages/About.tsx`:

   ```tsx
   import type { Props } from '#liaison/pages/About'

   export default function About({ name }: Props) {
     return <h1>Hello, {name}!</h1>
   }
   ```

   Svelte, in `frontend/pages/About.svelte`:

   ```svelte
   <script lang="ts">
     import type { Props } from '#liaison/pages/About'

     const { name }: Props = $props()
   </script>

   <h1>Hello, {name}!</h1>
   ```

3. Run `pnpm --dir frontend run build` again and refresh the browser. You see **Hello, Ada!**

4. In the controller, rename the prop but leave the page as it is:

   ```php
   return $liaison->render('About', ['firstName' => 'Ada']);
   ```

5. Generate the types again and check the frontend:

   ```sh
   pnpm --dir frontend run typecheck
   ```

   The command fails. It names your page and the old prop: `Property 'name' does not exist on type`.

6. Change `name` to `firstName` in the page and run the command again. It passes.

## Daily workflow

While you work, run the vite server instead of a build. Keep symfony running, and start vite in another terminal:

```sh
pnpm --dir frontend run dev
```

Refresh the symfony URL, not the URL that vite prints. From then on:

- **You save a page.** The browser shows the change without a reload.
- **You save PHP code.** Vite generates the types again. Refresh the browser to see new data. If generation fails, the browser and the terminal show the reason.
- **You want to check types.** Run `pnpm --dir frontend run typecheck`. Vite doesn't check them.
- **You want to find the PHP source.** Use "go to definition" in your editor. `Props` opens the `render()` call.
- **You stop vite.** Run `pnpm --dir frontend run build`. Until then, pages stay empty.

To use another port, add `--port 5180` to the command. Vite ignores the port if you put an extra `--` before it.

Commit `frontend/` with its lockfile. Don't edit files in `generated/`.

Delete `LiaisonDemoController.php` and the `About` page when you have a page of your own.

## If your setup differs

### Remove unused flex files

Liaison needs `symfony/ux-router` and `symfony/ux-translator`, but not the files that flex adds for them. If your app doesn't use them either:

1. Delete `assets/router.js`, `assets/translator.js`, `config/packages/ux_router.yaml` and `config/packages/ux_translator.yaml`.
2. Remove `UXRouterBundle` and `UxTranslatorBundle` from `config/bundles.php`.
3. If git shows `config/packages/translation.yaml` and `translations/` as new, and you don't need translations, delete them too.

If your project root has a `package.json`, flex also adds packages to it. Keep them, because `composer update` adds them again. In CI, run `composer install` before you install them, because two of them point into `vendor/`.

### Without symfony flex

Add these bundles to `config/bundles.php`:

```php
Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
Basteau\Liaison\LiaisonBundle::class => ['all' => true],
```

### Install in CI

Put the github token in a masked secret named `COMPOSER_AUTH`:

```json
{"github-oauth": {"github.com": "<token>"}}
```

### In a pnpm workspace

To share the root lockfile, add `frontend` to `pnpm-workspace.yaml` before you install its dependencies. Otherwise it gets its own lockfile.

## Next steps

- [Pages](pages.md), when you build your first real page.
- [Forms](forms.md), when a page has to save something.
- [Documentation index](README.md), when you look for anything else.
