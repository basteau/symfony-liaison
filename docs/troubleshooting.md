# Troubleshooting

Search this page for the message you see. If there is no message, look for the symptom in the section where the problem appears. Most messages say how to fix the problem, so this page lists only the ones that need more. In messages, `…` stands for a name from your app.

## Installation

| Symptom | Cause | Fix |
| --- | --- | --- |
| Composer can't clone the repository or asks for github credentials | Composer has no read access | Store a token as in [install the bundle](getting-started.md#install-the-bundle). |
| `There are no commands defined in the "liaison" namespace.` | The bundle isn't enabled | Add it to [`config/bundles.php`](getting-started.md#install-the-bundle). |
| `Found frontend/vite.config.ts. Refusing to add a competing vite.config.mts.` | The directory already has a vite config | [Choose another directory](existing-projects.md#choose-your-directories) or [use one vite build](existing-projects.md#use-one-vite-build). |

## Generation

In development, vite shows generation errors in the browser under "Liaison could not generate the TypeScript files."

| Symptom | Cause | Fix |
| --- | --- | --- |
| `props must have a statically known array shape` | The props come from an `array` without known keys | Write the array in the `render()` call, or describe it with `@return array{project: ProjectView}`. |
| `uses unsupported or unknown type 'mixed'` | PHPStan can't tell the type of a prop | Add a PHP type, or PHPDoc such as `list<ProjectView>`. |
| `uses unsupported or unknown type 'Basteau\Liaison\Runtime\Prop…'` | `defer()`, `optional()`, `merge()` or `scroll()` is inside another value | Move it to the top level of the props array. |
| `Invalid page inference directory '…'` | A directory in `analysis_dirs` doesn't exist or contains `*` | List existing directories without a wildcard. |
| `Declare Response for a page, or a DTO with format: json.` | The action returns `JsonResponse` or declares no type | Declare a [supported return type](reference.md#method-format-and-return-type), or set `options: { expose: false }` if no page uses the route. |
| TypeScript can't find `#liaison/App/Controller/…` | The route isn't enabled or exposed, or the import path isn't the full class name | Run `php bin/console debug:router <name>` and check `_liaison`, `expose` and the class. |
| `Props` are missing or old | Generation failed, or the PHP file is outside `analysis_dirs` | Run `php bin/console liaison:generate` and check [`analysis_dirs`](reference.md#configuration). |
| Type error in `generated/pages.check.ts` | The page named in the comment expects other props than symfony sends | Import the page's [`Props`](pages.md#render-a-page), or change the `render()` call. |
| Type error for an unknown translation key | The key isn't exported | Check `domains` and `keys_patterns` in [`translations`](translations.md#export-messages), then generate again. |

## Pages in the browser

| Symptom | Cause | Fix |
| --- | --- | --- |
| `Missing Vite entry 'liaison' in …` | The vite config has no input called `liaison` | Add it as in [use one vite build](existing-projects.md#use-one-vite-build). |
| Blank page | The asset manifest points to a vite server that stopped, or an asset fails to load | Start vite again or run a build. Then check the failed requests in the browser. |
| `The Twig shell is missing the liaison-csrf meta tag.` | A custom template dropped the tag | Extend `@Liaison/app.html.twig`. See [change the HTML document](pages.md#change-the-html-document). |
| A link reloads the whole document | The target route has no `_liaison: true` | Add it if the target is a liaison page. A twig page needs the reload. |
| The inertia devtools stay empty | Symfony isn't in debug mode, or recording is off | Set `APP_DEBUG=1` and check `liaison.devtools`. The response must have an `X-Inertia-Devtools-Id` header. |

## Forms

| Symptom | Cause | Fix |
| --- | --- | --- |
| 403 `Invalid CSRF token.` In production, only symfony's log has this message | The token or the origin of the request is wrong, often behind a proxy. With server rendering, the visitor may have submitted the form [before hydration](server-rendering.md#disable-forms-until-hydration) | Check the [proxy settings](deployment.md#run-behind-a-proxy) and the [CSRF strategy](security.md#choose-a-csrf-strategy). With session tokens, reload tabs that were open during a sign-in. |
| 403 `Validation request from another origin.` | Live validation arrived without a matching origin header | Let the proxy keep `Sec-Fetch-Site` and `Origin`. See [live validation requests](security.md#live-validation-requests). |
| Another 403 | An access rule, or a leftover `isCsrfTokenValid()` check in the action | Remove the leftover check. Then check the visitor's permissions. |
| An error page with 422 instead of field errors | The form didn't use inertia, there is no session, or the form isn't on a `_liaison` GET page | Use `Form` or `useForm`, and check the [conditions for a redirect](reference.md#validation-responses). |
| `This value should be of type string.` | A required field is missing from the request | Add a control, or give the property a default. See [missing properties](reference.md#missing-properties). |
| Save seems to do nothing, or the console shows `[Liaison] Symfony refused "…", but the form has no control for it` | The page doesn't render the error, often because the DTO has a property that the form doesn't send | [Render the error](forms.md#show-errors). For a missing control, add it or give the property a default. |
| 415 `Expected JSON or multipart/form-data.` | An action with uploads received another content type | Submit with `Form` or `useForm`, and don't set `Content-Type` yourself. |

## Production

| Symptom | Cause | Fix |
| --- | --- | --- |
| 500 after a code change | The `prod` cache is older than the code | Run `APP_ENV=prod php bin/console cache:clear`. |
| Page source has no `data-server-rendered` | Server rendering is off for the page, or it failed | Search the log for `Liaison SSR failed`. Then run `php bin/console liaison:doctor --ssr` where the app runs. |
