# Changelog

## 0.14.1 (2026-12-28)

This release makes it easier to merge installer changes and to move a twig form without surprises.

- See only what changed when you run `liaison:install` again. The diff of a file that you edited now marks the changed lines. Before, it marked every line.
- Let symfony report a text that is too long. `formnovalidate` doesn't turn off `maxlength`, and [name controls with fields](docs/forms.md#name-controls-with-fields) now shows how to remove it.
- Keep a moved page the same as its twig version. [Move a twig page](docs/existing-projects.md#move-a-twig-page) now covers rejected input that is shown outside the form, and corrects the advice about gaps between elements.

## 0.14.0 (2026-12-28)

This release sets up server rendering from the installer and explains how to run liaison in frankenphp.

**Liaison isn't on packagist yet.** Before `composer require`, run `composer config repositories.liaison git https://github.com/basteau/symfony-liaison.git`. The [install steps](docs/getting-started.md#install) now include this command. You don't need a token.

- Turn on server rendering in production with `liaison:install vue --ssr`. If you already have a `config/packages/liaison.yaml`, the command prints the lines to add. See [server rendering](docs/server-rendering.md#turn-it-on).
- Run the renderer in docker with `liaison:install vue --ssr=docker`. It writes `Dockerfile.ssr` and prints the block for your compose file. See [run it in docker](docs/server-rendering.md#run-it-in-docker).
- Deploy with symfony-docker, frankenphp and caddy. The guide [run in frankenphp](docs/deployment.md#run-in-frankenphp) builds the frontend before the image or inside it.

## 0.13.3 (2026-12-28)

This release explains mistakes where you make them, so you need the [troubleshooting](docs/troubleshooting.md) page less often.

- See why a page is empty when vite isn't running. During development, the page now says that it can't reach the vite server. Before, it stayed blank.
- Fix four errors from the message alone: props without known keys, a wrong directory in `analysis_dirs`, a vite config without the `liaison` input, and a template without the CSRF tag.

## 0.13.2 (2026-12-28)

- Use `@types/node` 26 in your frontend. Before, the type check failed on an error in liaison's own `vite.ts`.

## 0.13.1 (2026-12-28)

This release fixes the type check that the vite plugin runs during development. If you upgrade from 0.12, follow the [upgrade steps of 0.13.0](#0130-2026-12-27) and use `^0.13.1` as the version.

- Stop endless type checks after an error. With one vite build in the project root, a failed check kept starting itself again.
- See an error disappear when you fix a component while the check still runs. Before, the old error stayed until the next edit.
- Declare `Response|JsonResponse` on a page action again. 0.13.0 refused it.
- Create a missing page where the error says. With a wildcard in `page_dirs`, the error named a path that can't exist.

## 0.13.0 (2026-12-27)

Liaison is now public. Install it with `composer require basteau/symfony-liaison`, without a token or a repository setting. This release also shortens the path to a first page and makes errors say how to fix them.

**Three setups need a change:**

- If your app uses symfony's translator, name its package in the command that upgrades liaison. Liaison no longer installs it, and flex deletes `config/packages/translation.yaml` when composer removes it. With `liaison.translations`, run `composer require basteau/symfony-liaison:^0.13 symfony/ux-translator`. If you only translate in PHP or twig, use `symfony/translation` instead of `symfony/ux-translator`.
- If a `_liaison` GET action returns `JsonResponse`, generation now refuses it, because its type was `unknown`. Return a DTO with `format: 'json'`, or set `options: ['expose' => false]` if no page uses the route.
- If you wrote your own `frontend/package.json` or use one vite build, make sure that its `typecheck` script starts with `liaison:generate`. The vite plugin now runs that script instead of `generate`.

What changes for you:

- See type errors while you work. When you save PHP code, vite checks your pages and shows the file and line in the browser. See [rename the prop](docs/getting-started.md#rename-the-prop).
- Fix props faster. Generation names each prop without a usable type, says what to add, and reports all of them at once.
- Fix a missing page faster. The error names the `render()` call and the file to create.
- Open a first page in fewer steps. `liaison:install` writes no example page to delete later, and git ignores `public/liaison/` without a change to your `.gitignore`. See [getting started](docs/getting-started.md).
- Add directories to `watch` in the vite plugin without repeating the defaults. They now add to the list instead of replacing it.
- Look up every option with `php bin/console config:dump-reference liaison`. Each one now has a description.
- Copy a [complete moved form](docs/existing-projects.md#a-complete-moved-form) with a textarea, errors, a reset and a flash message.
- Copy complete examples from the guides. CI now builds an app from the examples that name their file, and tests it.

## 0.12.2 (2026-12-27)

- Read a JSON action that returns `null` with `request()`. It now returns `null`, as its type already said, instead of throwing a `SyntaxError`. See [typed inertia functions](docs/reference.md#typed-inertia-functions).

## 0.12.1 (2026-12-27)

This release fixes a security gap in the documented login setup and rewrites the documentation. The PHP and frontend code don't change.

**If your app has a login, add this line to the `<head>` of your twig login page:**

```html
<script>sessionStorage.clear()</script>
```

Without it, the next person who signs in on the same tab after a session expires can press Back and see the previous user's page, even with `encrypt_history: true`. See [sign out](docs/security.md#sign-out).

- Find the page you need in the new [documentation index](docs/README.md). The long guide is now split into [pages](docs/pages.md), [forms](docs/forms.md), [JSON requests](docs/json-requests.md), [translations](docs/translations.md) and [testing](docs/testing.md).
- Decide whether liaison fits your app, and see how PHP becomes types, in [how it works](docs/how-it-works.md).
- Sign out with symfony's own logout and a plain link. It also works after the session has expired.
- Move a page that uses a symfony form type. [Move a twig page](docs/existing-projects.md#move-a-twig-page) lists what a DTO and the `Field` component do differently.
- Give a textarea its saved value. Without it, the next save empties the field. See [name controls with fields](docs/forms.md#name-controls-with-fields).

## 0.12.0 (2026-12-26)

This release types forms, flash messages and partial reloads from your PHP code. Import forms and `reload` from `#liaison/inertia` to get their types. Imports from the inertia adapter work as before.

Generation now fails when a route renders a page but doesn't set `_liaison`.

- Get the draft, errors and result of a form from its endpoint: `<Form :action="Projects.rename({ id })">` and `useForm(Projects.rename({ id }), draft)` need no type arguments. A misspelled field, error, reset name or partial reload fails the type check, and a draft can't be sent to another endpoint. `#liaison/inertia` exports inertia's own functions; only their types differ.
- Name controls with `Projects.rename.fields.name`. It contains the serialized name and attributes such as `required`, `maxlength` and `accept` from your PHP types and constraints, also for nested objects and lists. See [name controls with fields](docs/forms.md#name-controls-with-fields).
- Start with a `Field` component for a label, input and error. `liaison:install` writes it to your own code.
- Show Symfony's validation messages before the visitor submits. The starter's `Field` checks itself when the visitor changes it and then leaves it, and `validate('name')` does the same for your own controls. Your action doesn't run, requests from another origin are refused, and the submit keeps its CSRF check. See [validate before submit](docs/forms.md#validate-before-submit) and [the security rules](docs/security.md#live-validation-requests).
- Read flash messages with their PHP type. `page.flash.saved` follows from `addFlash('liaison', ['saved' => true])`. Remove `flashDataType` from your own `inertia.d.ts`, because it hides the inferred type.
- Use the cases of a backed enum in the frontend, as in `project.status === ProjectStatus.Active`, or list them with `Object.values(ProjectStatus)`.
- Translate a composed key such as ``trans(`ui.status.${project.status}`)``. The type check requires a message for every value and refuses keys that need parameters. See [translations](docs/translations.md).
- Find silent mistakes earlier:
  - Generation fails when a page is rendered on a route without `_liaison: true`, because each visit to it would reload the document.
  - Generation warns about keys that have no message in one of the locales. The Vite server shows the warning too.
  - The type check says that a translation key is unknown, instead of asking for parameters.
  - The browser console names a refused field that has no control in the form, during development only.
- Go to the PHP source from your editor. "Go to definition" on an endpoint, prop, field or enum case opens the controller, DTO property or `render()` call behind it, in Vue, React and Svelte. Generated modules are now JavaScript with declaration files.
- Test a form in one call: `self::submit($client, 'POST', '/projects/42/rename', ['name' => ''])` sends the CSRF token and headers, follows the redirect and returns the page with its errors. See [test a form](docs/testing.md#test-a-form).
- Read typed JSON for a query library with `request(target, { signal })`.
- Use number, checkbox, select and date inputs in a `Form` without a transform. A redirect action now converts HTML values when no file is selected, as it already did for a form with a file. JSON endpoints stay strict. See [checkboxes and empty values](docs/forms.md#checkboxes-and-empty-values).

## 0.11.6 (2026-12-26)

This release changes the documentation and the example app, not the PHP or frontend code.

- Show the saved value again after a failed submit. [Keep or reset the values](docs/forms.md#keep-or-reset-the-values) explains which two `Form` props you need.
- Keep the gap between inline elements when you move Twig markup to React as well as Vue. [Shared styles](docs/existing-projects.md#move-a-twig-page) has the fix for each.
- Copy the [Vue editor](fixtures/app/frontend/components/ProjectEditor.vue) without losing field values. Its inputs stay enabled before hydration, so they reset correctly and keep text that a visitor types early.

## 0.11.5 (2026-12-26)

This release changes the documentation, not the PHP or frontend code.

- Show only the errors of the last submit when a page has several forms, such as one per row. [One form per row](docs/forms.md#one-form-per-row) has an example.
- Choose the port of the Vite development server. The [daily workflow](docs/getting-started.md#daily-workflow) shows the option.

## 0.11.4 (2026-12-26)

- Declare `errors` with an error bag as a page prop. The generated type check now accepts messages nested under the bag's name.
- Choose between the stateless CSRF check, which is the default, and session tokens. [Choose a CSRF strategy](docs/security.md#choose-a-csrf-strategy) compares them and explains what to do with existing `isCsrfTokenValid()` checks when you move a Twig form.
- Write a layout in React or Svelte with the examples in [layout and document](docs/pages.md#add-a-layout).

## 0.11.3 (2026-12-26)

This release improves [server rendering](docs/server-rendering.md) in production.

- Find out why a page wasn't rendered on the server. Failed renders are logged as errors, because Symfony's default production logger drops warnings.
- Stop the renderer at once in docker. It now exits on `SIGTERM` and `SIGINT`; before, docker waited 10 seconds and then killed it.
- Build the renderer image from compose with the complete [docker example](docs/server-rendering.md).
- Serve [shared styles](docs/existing-projects.md#share-styles-with-twig) under a path prefix such as `/team` with `asset()`.
- Look up what a missing property returns and how an error bag changes `props.errors` in the [reference](docs/reference.md#frontend-modules).

## 0.11.2 (2026-12-26)

This release changes the documentation, not the PHP or frontend code.

- Give composer access to the private repository with the command in the [install steps](docs/getting-started.md#install).
- Install the inertia devtools straight from the chrome or firefox store. [Inspect requests](docs/testing.md#inspect-requests) links to both.
- Test a form submission in PHP, including its validation errors, with the example in [test a form](docs/testing.md#test-a-form).

## 0.11.1 (2026-12-26)

This release changes the documentation, not the PHP or frontend code.

- The [README prompt](README.md#add-it-with-a-coding-agent) asks your coding agent to explain how to inspect the new page with the inertia devtools.
- Load a stylesheet from `public/` on liaison pages with a [template of your own](docs/existing-projects.md#share-styles-with-twig).
- Delete the translation files that Flex adds if your app doesn't use symfony translations. The [install steps](docs/getting-started.md#install) name them.

## 0.11.0 (2026-12-26)

- See every page visit, deferred prop, redirect and JSON request in the browser with the [inertia devtools](docs/testing.md#inspect-requests) extension. Its links open the controller, shared props provider or page component in your editor. Liaison records requests in debug mode without any setup; set `liaison.devtools: false` to turn that off.

## 0.10.2 (2026-12-26)

This release changes the documentation and the package contents, not the PHP or frontend code.

- Add liaison with a coding agent. The [README](README.md#add-it-with-a-coding-agent) has a prompt to paste, which points the agent at the docs installed in `vendor/`.
- Follow the links to example code offline. The composer package now includes the example app in `fixtures/app/`.
- Find each task on its own page: [existing projects](docs/existing-projects.md), [security](docs/security.md), [deployment](docs/deployment.md) and [troubleshooting](docs/troubleshooting.md) replace the integration and authentication pages.
- Keep the styles and head tags of your Twig layout on liaison pages.
- Look up the setup details that were missing: the files and dependencies Flex adds, `symfony/mime` for upload constraints, and clearing the `prod` cache after a controller change.

## 0.10.1 (2026-12-25)

- Generate contracts faster in large codebases. PHPStan analyses only the files that render pages or share props, so a first run in an app with 4,500 PHP files takes 2 seconds instead of 35. Page inference no longer keeps a result cache; a run without changes takes as long as one after an edit.

## 0.10.0 (2026-12-25)

This release changes the frontend API and supports React and Svelte alongside Vue.

- Choose a framework with `liaison:install vue`, `react` or `svelte`. Each starter uses inertia's own adapter and `createInertiaApp()`; liaison supplies `resolve`.
- Call endpoints directly: `Projects.show({ id })` returns the URL and method, and `Projects.show.absolute({ id })` returns the full URL. Calls work anywhere after the page starts, not only in Vue setup.
- Import `trans` from `#liaison/translations` and bind another domain with `trans.inDomain('validators')`.
- Type checking compares every page component with the props Symfony renders and names the page that disagrees.
- Pass the framework's render function to `serve(app, render)`. `liaison:doctor` compares the client builds without rendering a page.
- Import `usePoll` from inertia. Set `background: 'pause'` and `mode: 'rest'` to wait for each response and stop in a hidden tab.
- Generate contracts in large codebases. Page inference no longer stops at 512 MB or fails on phpstan findings that have nothing to do with page props.
- Allow `phpdocumentor/reflection-docblock` 5.6 as well as 6.

## 0.9.2 (2026-12-25)

- Keep existing twig layouts intact during installation. The vite plugin still builds liaison assets without requiring the PHP reprise bundle.
- Install contributor dependencies with `pnpm run setup`. Serving the demo and generating contracts no longer install dependencies implicitly.

## 0.9.0 (2026-12-25)

This release changes the frontend API. Import forms, navigation and HTTP state directly from `@inertiajs/vue3`.

- Resolve typed destinations with `useRoutes()` or `createRoutes(getContext)`. Use `RequestOf` and `ResponseOf` with inertia's `useForm` and `useHttp`.
- Submit named file inputs through `Form`. Symfony maps ordinary JSON and multipart POST bodies without a custom envelope.
- Receive the first translated validation message per field after redirects and all messages in JSON 422 responses. Interrupted redirects no longer interfere with retries.
- Applications own cached reads and invalidation. Liaison no longer ships request, submission or query adapters.

## 0.8.0 (2026-12-25)

This pre-1.0 release changes the generated imports, routing and form APIs. It is intended for testing in real applications.

- Generate static controller endpoints. `useRouter()` and `createRouter(getContext)` provide `route` for typed targets and `absolute` for URL strings. Query keys include the requested locale; `queryPrefix(endpoint)` matches every variant.
- Map scalar query parameters on reads and writes. Require mapped write bodies and support JSON lists in `request()` and `useSubmission()`.
- Edit object bodies through `form.fields` and bind file controls with `form.file()`. POST uploads support redirects and JSON results. Liaison encodes multipart requests automatically.
- Await submission results and inspect HTTP failure headers. Successful saves preserve in-flight edits and clear unchanged file selections.
- Import translations from `#liaison/translations` and the SSR entry point from `#liaison/server`.

## 0.5.0 (2026-12-25)

- Reject untypable exports before writing generated files. The console and vite report the failing route and correction.
- Match mapped validation failures to symfony's configured statuses and use the submitted field name for upload errors. Clear optional and indexed errors without changing form defaults.
- Reject unsupported serializer paths and shape-changing contexts. Keep superseded submissions from updating the current draft.
- Enable `encrypt_history` to protect inertia history. The [authentication example](docs/security.md) covers session expiry, permission failures, logout and cache ownership.
- Detect competing vite configurations before scaffolding. Use the [shared build example](docs/existing-projects.md#use-one-vite-build) for an existing root frontend.

## 0.4.0 (2026-12-24)

- Infer scalar query parameters, nested filters and JSON list payloads from Symfony controller attributes.
- Use `request()` for typed JSON, `useForm` or `useSubmission` for editing, and optional TanStack Query or Pinia Colada adapters for shared caching.
- Invalidate every variant of a read with `queryPrefix(Projects.search)`. `RequestOf` describes GET filters and write bodies.
- Keep edits made during a save dirty and reset to the last successfully submitted draft.
- Configure local SSR with `ssr: true` or set `ssr.url` for a private service. `liaison:doctor` checks the client manifest and probes the renderer.
- SSR bounds pending work, skips expired pages and falls back to browser rendering when the client and renderer builds differ.

## 0.3.0 (2026-12-24)

The `basteau/symfony-liaison` package uses the `Basteau\Liaison` PHP namespace, `liaison:` configuration and `#liaison` frontend imports.

## 0.2.0 (2026-12-24)

Breaking change: Liaison is now a Composer bundle (`basteau/symfony-liaison`) for PHP `^8.4.1` and Symfony `^7.4` or `^8.2`.

- `liaison:install` scaffolds an app-owned frontend and preserves existing files. `liaison:generate` supplies contracts, runtime sources and optional public translations.
- PHPStan infers page and shared props. Generated controller and DTO imports retain the full PHP namespace.
- Controller functions return typed targets for Inertia links, redirect forms and JSON requests. `useForm` binds model state to a native form; `useSubmission` supports other field libraries.
- Translation configuration uses explicit domain and key allowlists. `useTranslator` binds a domain before translating.

## 0.1.1 (2026-12-22)

Improved frontend import resolution, link typing and generated route size.

## 0.1.0 (2026-12-22)

Initial release with Symfony and Vue pages, forms, JSON requests, deferred props, translations and optional server rendering.
