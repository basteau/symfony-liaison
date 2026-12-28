# Existing projects

Use this page to add liaison to an app that already has twig pages, or a build with vite or webpack encore. You can move one page at a time.

Start with [getting started](getting-started.md). The default setup puts its own vite build in `frontend/` and `public/liaison/`, and leaves your current build alone.

Read these sections before you run `liaison:install`:

- [Choose your directories](#choose-your-directories), if one of those paths is taken or your code lives in modules.
- [Use one vite build](#use-one-vite-build), if you want a single vite server for everything.
- [Without symfony flex](#without-symfony-flex) or [in a pnpm workspace](#in-a-pnpm-workspace), if one of these describes your app.

## Share styles with twig

A liaison page starts without the styles, scripts and navigation of your twig layout.

- For styles that vite can bundle, import them in `frontend/app.ts` (`app.tsx` for react):

  ```ts
  import '../assets/app.css'
  ```

- For a stylesheet in `public/`, a favicon or other tags in the head, [extend liaison's template](pages.md#change-the-html-document).
- For navigation, build a [frontend layout](pages.md#add-a-layout). Send the URLs of twig pages to it as [shared props](pages.md#share-props-with-every-page).

If your twig layout has no viewport meta tag, the same styles look different on phones. Liaison's template sets the tag.

## Move a twig page

1. **Split the action by method.** A liaison route has one HTTP method. An action that shows a form and handles its POST becomes two actions, which may share a path. If the action uses a symfony form type, copy its constraints to a DTO. A form type also trims text and turns empty text into `null`. A DTO doesn't, so do that in the action if you need it.

2. **Set `_liaison: true`** on both routes, as in [render a page](pages.md#render-a-page).

3. **Remove the `_token` check**, both `isCsrfTokenValid()` and `#[IsCsrfTokenValid]`. Liaison doesn't send `_token`, so the check would refuse every save. Liaison has [its own CSRF check](security.md#choose-a-csrf-strategy). Keep `_token` on routes without `_liaison`.

4. **Find other twig forms that post to this route.** They get a `403` now, because a plain form can't send liaison's CSRF header. Move those forms too, or give them a route of their own.

5. **Change the flash type to `liaison`.** A page doesn't receive `addFlash('success', ...)`. See [show a message after a redirect](pages.md#show-a-message-after-a-redirect).

6. **Pass the URLs of twig pages as props** and link to them with `<a>`. See [link between pages](pages.md#link-between-pages). Redirecting to a twig route works without changes.

7. **Translate the markup.** These things differ from twig:

   - The installed `Field` component renders an `<input>`. For a textarea or a select, write your own markup with [`fields`](forms.md#name-controls-with-fields), as in the example below.
   - `Field` puts the error in a `<p>` below the input, which takes up space even when it's empty. It also checks a changed value when the visitor leaves the field. Change `Field` if your page must look and work as before.
   - `fields` adds attributes such as `required`, so the browser checks the form first. Put `formnovalidate` on the button to show only symfony's messages, and [remove `maxlength`](forms.md#name-controls-with-fields) if the old input had none. `Form` doesn't accept `novalidate`.
   - After invalid input, the props contain the saved data again. The controls keep what the visitor typed, but a heading that repeated the rejected value now shows the saved one. To show the typed value there, [keep the draft in javascript](forms.md#keep-the-draft-in-javascript) and render `form.errors.name ? form.name : project.name`.
   - Vue and react remove a line break between two elements, so a label and its button can lose the gap between them. First check that the old page has a gap: twig itself removes a line break directly after a `{% … %}` tag. To keep the gap in vue, write both elements on one line with a space. In react, put `{" "}` between them. Svelte keeps the gap.

### A complete moved form

This contact form had one twig action. Now one action shows it and another one handles it:

```php
<?php
// src/Controller/ContactController.php

namespace App\Controller;

use App\Dto\ContactMessage;
use Basteau\Liaison\Liaison;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/contact', defaults: ['_liaison' => true])]
final class ContactController extends AbstractController
{
    #[Route(name: 'contact', methods: ['GET'])]
    public function show(Liaison $liaison): Response
    {
        return $liaison->render('Contact');
    }

    #[Route(name: 'contact_send', methods: ['POST'])]
    public function send(#[MapRequestPayload] ContactMessage $input): RedirectResponse
    {
        // Send or store $input here.
        $this->addFlash('liaison', ['sent' => true]);

        return $this->redirectToRoute('contact');
    }
}
```

The DTO has the constraints of the old form type:

```php
<?php
// src/Dto/ContactMessage.php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContactMessage
{
    public function __construct(
        #[Assert\NotBlank(message: 'Enter your email address.')]
        #[Assert\Email(message: 'Enter a valid email address.')]
        public string $email,
        #[Assert\NotBlank(message: 'Enter a message.', normalizer: 'trim')]
        public string $message,
    ) {}
}
```

The page keeps the markup and class names of the twig template. After a save it empties the form and shows the flash message:

```vue
<!-- frontend/pages/Contact.vue -->
<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3'
import * as Contact from '#liaison/App/Controller/ContactController'
import { Form } from '#liaison/inertia'

const page = usePage()
const { fields } = Contact.send
</script>

<template>
  <Head title="Contact" />
  <h1>Contact</h1>
  <p v-if="page.flash.sent" role="status">Thanks for your message.</p>
  <Form v-slot="{ errors }" :action="Contact.send()" reset-on-success disable-while-processing>
    <p>
      <label for="email">Email</label>
      <input id="email" v-bind="fields.email" aria-describedby="email-error" />
      <strong v-if="errors.email" id="email-error" role="alert">{{ errors.email }}</strong>
    </p>
    <p>
      <label for="message">Message</label>
      <textarea id="message" v-bind="fields.message" rows="5" aria-describedby="message-error" />
      <strong v-if="errors.message" id="message-error" role="alert">{{ errors.message }}</strong>
    </p>
    <button formnovalidate>Send</button>
  </Form>
</template>
```

## Choose your directories

Write `config/packages/liaison.yaml` before you run `liaison:install`. This example puts the frontend in `ui/web` and keeps pages next to the PHP code of each module:

```yaml
liaison:
  frontend_dir: ui/web
  page_dirs: [ui/web/pages, 'modules/*/UI/Pages']
  analysis_dirs: [src, modules]
```

| Option | What to list |
| --- | --- |
| `frontend_dir` | The directory for the frontend package. Use it in place of `frontend` in every command, such as `pnpm --dir ui/web run dev`. |
| `page_dirs` | Every directory with pages. A `*` matches one directory name, which becomes part of the page name. For example, `modules/Catalog/UI/Pages/Show.vue` is `Catalog/Show`. |
| `analysis_dirs` | Every directory with PHP that calls `render()` or `addFlash('liaison', ...)`. No `*` here. Liaison finds `SharedProps` classes in any directory. |

If you change these paths later, run `liaison:install` again. It keeps your edited files and prints the differences to merge.

**With vue, pages outside `frontend_dir` need a `tsconfig.json` near them.** Without it the build fails with `Failed to resolve import source "#liaison/pages/..."`. For the example, create `modules/tsconfig.json`:

```json
{ "extends": "../ui/web/tsconfig.json" }
```

If you keep twig templates or serializer metadata outside `config/` and `templates/`, add the directory to `watch` in `vite.config.mts`.

To move the assets out of `public/liaison/`, change `publicPath` and `outputPath` in `vite.config.mts`, and [`entrypoints_file`](reference.md#configuration) to match. Never share an output directory with another build.

## Use one vite build

Choose this only if twig and liaison must share one vite server and its chunks. This recipe doesn't cover [server rendering](server-rendering.md).

Don't run `liaison:install` for this setup. These steps add vue to a vite config in the project root. The files to copy are in `vendor/basteau/symfony-liaison/frontend/vue/`, with `react/` and `svelte/` next to it.

1. Copy `app.ts` (`app.tsx` for react) and `components/` into `frontend/`.

2. Merge the `dependencies` and `devDependencies` of the copied starter's `package.json` into your root `package.json`. Then add these entries. The vite plugin runs the script named `typecheck` when a file changes, so it must also generate the types:

   ```json
   {
     "type": "module",
     "imports": {
       "#liaison": "./frontend/generated/liaison.ts",
       "#liaison/*": "./frontend/generated/*.js"
     },
     "scripts": {
       "generate": "php bin/console liaison:generate",
       "dev": "node --run generate && vite",
       "build": "node --run generate && vue-tsc --noEmit && vite build",
       "typecheck": "node --run generate && vue-tsc --noEmit"
     }
   }
   ```

   For react, use `tsc --noEmit`. For svelte, use `svelte-check --tsconfig ./tsconfig.json`.

3. Merge the starter's `tsconfig.json` into yours, without `paths`. Set `include` to your own files plus `frontend/**/*.ts` and `frontend/**/*.vue` (`.tsx` or `.svelte`).

4. Add the plugins and the `liaison` entry to your vite config. Keep your own entries and paths, and use each plugin once:

   ```js
   import symfony from '@symfony/reprise/vite'
   import vue from '@vitejs/plugin-vue'
   import { liaison } from './vendor/basteau/symfony-liaison/frontend/runtime/vite.ts'

   export default {
     base: '/shared/',
     build: { assetsDir: '.', emptyOutDir: false },
     plugins: [
       symfony({ outputPath: 'public/shared', publicPath: '/shared/' }),
       vue(),
       liaison({ projectDir: '.', generatedDir: 'frontend/generated' }),
     ],
     input: { host: './host.ts', liaison: './frontend/app.ts' },
   }
   ```

   `host` stands for your existing entry. The other entry must have the name `liaison`.

5. Point liaison to the asset manifest of this build in `config/packages/liaison.yaml`:

   ```yaml
   liaison:
     entrypoints_file: '%kernel.project_dir%/public/shared/entrypoints.json'
   ```

6. Add `/frontend/generated/` and `/public/shared/` to `.gitignore`.

7. Run `pnpm install` and `pnpm run build`, then `php bin/console liaison:doctor`. Expect `Client manifest contains the liaison entry.`

In the other pages, run the root scripts instead of `pnpm --dir frontend`, and deploy `public/shared/` instead of `public/liaison/`.

## Remove unused flex files

Liaison needs `symfony/ux-router`, and `symfony/ux-translator` for [translations](translations.md), but not the files that flex adds for them. If your app doesn't use them either:

1. Delete `assets/router.js`, `assets/translator.js`, `config/packages/ux_router.yaml` and `config/packages/ux_translator.yaml`, if they exist.
2. Remove `UXRouterBundle` and `UxTranslatorBundle` from `config/bundles.php`.

If your project root has a `package.json`, flex also adds packages to it. Keep them, because `composer update` adds them again. In CI, run `composer install` before you install them, because they point into `vendor/`.

## Without symfony flex

Add these bundles to `config/bundles.php`:

```php
Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
Basteau\Liaison\LiaisonBundle::class => ['all' => true],
```

## In a pnpm workspace

To share the root lockfile, add `frontend` to `pnpm-workspace.yaml` before you start vite for the first time. Otherwise the frontend gets its own lockfile.

## Next steps

- [Security](security.md), before you move a page behind a login.
- [Deployment](deployment.md), when the first moved page goes live.
