# Getting started

In this tutorial you install liaison, open your first typed page, and see vite catch a renamed prop.

You need:

- a symfony `^7.4` or `^8.2` app with PHP `^8.4.1` and composer 2
- node.js `^24.15.0` or `>=26`
- pnpm `12.10.0` or newer

Does your app already have twig pages, a `frontend/` directory, or a vite or webpack encore build? Read the start of [existing projects](existing-projects.md) first.

## Install

Run every command from the symfony project root. Replace `vue` with `react` or `svelte` if you prefer:

```sh
composer config repositories.liaison git https://github.com/basteau/symfony-liaison.git
composer require basteau/symfony-liaison
composer require --dev phpstan/phpstan
php bin/console liaison:install vue
```

The first command tells composer where to find liaison, because it isn't on packagist yet. Liaison uses phpstan to read the types from your PHP code. The last command creates the vite setup in `frontend/`.

## Create a page

Add a controller. The `_liaison` default marks its routes as routes that liaison handles:

```php
<?php
// src/Controller/HelloController.php

namespace App\Controller;

use Basteau\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_liaison' => true])]
final class HelloController
{
    #[Route('/hello/{name}', name: 'hello', methods: ['GET'])]
    public function show(string $name, Liaison $liaison): Response
    {
        return $liaison->render('Hello', ['name' => $name]);
    }
}
```

Add the page that it renders. In vue:

```vue
<!-- frontend/pages/Hello.vue -->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import * as Hello from '#liaison/App/Controller/HelloController'
import type { Props } from '#liaison/pages/Hello'

defineProps<Props>()
</script>

<template>
  <h1>Hello, {{ name }}!</h1>
  <Link :href="Hello.show({ name: 'Grace' })">Say hello to Grace</Link>
</template>
```

In react:

```tsx
// frontend/pages/Hello.tsx
import { Link } from '@inertiajs/react'
import * as Hello from '#liaison/App/Controller/HelloController'
import type { Props } from '#liaison/pages/Hello'

export default function Page({ name }: Props) {
  return (
    <>
      <h1>Hello, {name}!</h1>
      <Link href={Hello.show({ name: 'Grace' })}>Say hello to Grace</Link>
    </>
  )
}
```

In svelte:

```svelte
<!-- frontend/pages/Hello.svelte -->
<script lang="ts">
  import { Link } from '@inertiajs/svelte'
  import * as Hello from '#liaison/App/Controller/HelloController'
  import type { Props } from '#liaison/pages/Hello'

  const { name }: Props = $props()
</script>

<h1>Hello, {name}!</h1>
<Link href={Hello.show({ name: 'Grace' })}>Say hello to Grace</Link>
```

Liaison generates everything under `#liaison`. `Props` is the type of the array you pass to `render()`, and `Hello.show()` is the route of the controller method.

## Open it

Start vite. The first run also installs the frontend's packages:

```sh
pnpm --dir frontend run dev
```

Start symfony in a second terminal, unless your app already runs:

```sh
php -S 127.0.0.1:8000 -t public
```

Open <http://127.0.0.1:8000/hello/Ada>, not the address that vite prints. You see **Hello, Ada!** Follow the link to greet Grace.

## Rename the prop

Change `'name' =>` to `'firstName' =>` in the controller and save. The browser shows the file and line that still use the old name:

```text
The type check failed.
pages/Hello.vue(11,17): error TS2339: Property 'name' does not exist on type …
```

Use `firstName` in the page and save. The error disappears. Routes, form fields and validation errors are checked in the same way.

## Daily workflow

Keep symfony and `pnpm --dir frontend run dev` running while you work:

- **You save a page.** The browser shows the change without a reload.
- **You save PHP code.** Vite generates the types again and checks your pages. Refresh the browser to see new data.
- **You want to find the PHP source.** Use "go to definition" in your editor. `Props` opens the `render()` call.
- **You stop vite.** Run `pnpm --dir frontend run build`. Until then, pages only ask you to do that or to start vite. The build also checks the types, so run it in CI.

To use another port, add `--port 5180` to the vite command.

Commit `frontend/` with its lockfile. Git ignores the generated types and the build output.

## Next steps

- [Pages](pages.md), when you build your first real page.
- [Forms](forms.md), when a page has to save something.
- [Documentation index](README.md), when you look for anything else.
