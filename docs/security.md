# Security

This page shows what liaison protects and what you must add. Every app needs the first two sections. An app with a login also needs the next three.

## Protect every request

A liaison route is a route with `_liaison: true`. A write is a POST, PUT, PATCH or DELETE request.

| Topic | Liaison does | You do |
| --- | --- | --- |
| CSRF | Checks every write to a liaison route before the action runs. A failed check returns `403`. | Send writes with inertia or `useHttp`, not `fetch()`. Protect other routes yourself. |
| Access | Nothing. Symfony decides. | Authorize every read and write, including deferred props and searches. |
| Props | Sends every value you pass to the browser. | Pass DTOs with only the fields that the user may read. |
| Routes and translations | Puts the exported ones in public javascript files. | Export no secrets. Hiding a link or setting `expose: false` doesn't protect a route. |
| Caching | Sends pages with `Cache-Control: private, no-store` and `Vary: X-Inertia`. | Keep these headers in your proxy. Set your own on JSON responses. |
| Other origins | Adds its headers only to writes to the app's own origin. | Never forward `X-CSRF-Token` or `X-Liaison-*` headers to another origin. |

Behind a proxy, set symfony's `trusted_proxies`, `trusted_headers` and `trusted_hosts`, and let the proxy keep the `Origin`, `Referer` and `Sec-Fetch-Site` headers. [Run behind a proxy](deployment.md#run-behind-a-proxy) has the details.

## Check permissions in one place

Decide in a [symfony voter](https://symfony.com/doc/current/security/voters.html). Enforce the decision with an attribute, and send it to the page as a prop.

This example loads `Project` as a doctrine entity, not through the `Projects` service of the other pages. In your own controller, change only `show` and `rename`, and keep your other actions, props and arguments:

```php
// src/Controller/ProjectsController.php
namespace App\Controller;

use App\Dto\ProjectView;
use App\Dto\RenameProject;
use App\Entity\Project;
use Basteau\Liaison\Liaison;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(defaults: ['_liaison' => true])]
final class ProjectsController extends AbstractController
{
    #[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
    #[IsGranted('PROJECT_VIEW', 'project')]
    public function show(Project $project, Liaison $liaison): Response
    {
        return $liaison->render('Projects/Show', [
            'project' => new ProjectView($project->getId(), $project->getName()),
            'can' => ['rename' => $this->isGranted('PROJECT_EDIT', $project)],
        ]);
    }

    #[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
    #[IsGranted('PROJECT_EDIT', 'project')]
    public function rename(
        Project $project,
        #[MapRequestPayload] RenameProject $input,
        EntityManagerInterface $entities,
    ): RedirectResponse {
        $project->setName($input->name);
        $entities->flush();

        return $this->redirectToRoute('project_show', ['id' => $project->getId()]);
    }
}
```

In the page, `v-if="can.rename"` only decides what to show. The attribute protects the action.

## Sign out

Every app with a login needs these steps. Inertia keeps page props in the browser's history. Without steps 1 and 2, the next person who signs in on the same tab can press Back and read them.

1. Encrypt the history. The browser supports this only on HTTPS and localhost. If the file already has a `liaison:` key, add the option under it:

   ```yaml
   # config/packages/liaison.yaml
   liaison:
     encrypt_history: true
   ```

2. Delete the key when the login page opens. Add this line to the `<head>` of your twig login page:

   ```html
   <script>sessionStorage.clear()</script>
   ```

   It also clears everything else that your app keeps in this tab's `sessionStorage`. If your content security policy blocks inline scripts, load the line from a file.

3. Let symfony's logout end on the login page. `login` is the name of its route:

   ```yaml
   # config/packages/security.yaml
   security:
     firewalls:
       main:
         logout:
           target: login
           enable_csrf: true

   framework:
     csrf_protection:
       stateless_token_ids: [logout]
   ```

   With a stateless token, signing out also works after the session has expired.

4. Share the logout URL with every page:

   ```php
   // src/SignOutProps.php
   namespace App;

   use Basteau\Liaison\SharedProps;
   use Symfony\Bundle\SecurityBundle\Security;
   use Symfony\Component\DependencyInjection\Attribute\Autowire;
   use Symfony\Component\HttpFoundation\Request;
   use Symfony\Component\Security\Http\Logout\LogoutUrlGenerator;

   final readonly class SignOutProps implements SharedProps
   {
       public function __construct(
           private Security $security,
           #[Autowire(service: 'security.logout_url_generator')]
           private LogoutUrlGenerator $urls,
       ) {}

       public function share(Request $request): array
       {
           return [
               'signOutUrl' => fn(): ?string => $this->security->getUser() ? $this->urls->getLogoutPath() : null,
           ];
       }
   }
   ```

5. Add a plain link to your [layout](pages.md#add-a-layout). Don't use inertia's `Link`, because signing out must load a new document:

   ```vue
   <!-- frontend/components/SignOut.vue -->
   <script setup lang="ts">
   import { usePage } from '@inertiajs/vue3'

   const page = usePage()
   </script>

   <template>
     <a v-if="page.props.signOutUrl" :href="page.props.signOutUrl">Sign out</a>
   </template>
   ```

This is symfony's own logout, so `delete_cookies`, `clear_site_data` and your logout listeners work.

If users can change without opening this login page, for example with single sign-on, run the line from step 2 on another page that always opens in between.

## Clear state when the user changes

Read this section if your app keeps user data outside page props, or shows sensitive data. The steps in [Sign out](#sign-out) protect only inertia's history in one tab.

- **Other tabs.** They keep their screen and history until someone closes them.
- **Browser storage.** The login page is a new document, so stores and query caches in memory are gone. `localStorage`, IndexedDB and service worker caches stay. Stop saving to them first, and then delete the stored data and any queued writes. Otherwise the app can write old data back.
- **Back/forward cache.** The browser can restore a whole page without a request, even with `no-store`. Inertia then reloads the page if its history was encrypted, but the old screen can show until the server answers. Hide sensitive content on `pagehide` until the server confirms the session.
- **Server rendering.** Create stores and query clients in the `withApp` option of `createInertiaApp()`, which runs for each render. Never keep user data in module scope, because the [renderer](server-rendering.md) shares it between users.

## Handle an expired session

Do the steps in [Sign out](#sign-out) first. Links and forms then need no extra code, because the next one opens the login page. Keep the login route without `_liaison`, so that it loads as a new document.

Text that the visitor typed is lost when the login page opens, but a [live validation request](#live-validation-requests) fails without a message and leaves the page and its text in place.

Failed [JSON requests](json-requests.md) also leave the page open. If your app sends them, open the login page yourself:

1. Return `401` for JSON instead of a redirect:

   ```php
   // src/Security/LoginEntryPoint.php
   namespace App\Security;

   use Symfony\Component\HttpFoundation\JsonResponse;
   use Symfony\Component\HttpFoundation\RedirectResponse;
   use Symfony\Component\HttpFoundation\Request;
   use Symfony\Component\HttpFoundation\Response;
   use Symfony\Component\Security\Core\Exception\AuthenticationException;
   use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

   final class LoginEntryPoint implements AuthenticationEntryPointInterface
   {
       public function start(Request $request, ?AuthenticationException $authException = null): Response
       {
           return $request->getRequestFormat() === 'json'
               ? new JsonResponse(null, 401)
               : new RedirectResponse($request->getBaseUrl() . '/login');
       }
   }
   ```

   Set `entry_point: App\Security\LoginEntryPoint` on the firewall in `config/packages/security.yaml`.

2. Add this to `frontend/app.ts`. Include the base path in the URL if your app has one:

   ```ts
   import { http, HttpResponseError } from '@inertiajs/core'

   http.onError((error) => {
     if (error instanceof HttpResponseError && error.response.status === 401) {
       window.location.assign('/login')
     }
   })
   ```

Don't resend a failed write automatically, not even after a new login. It may have been saved.

## Live validation requests

Read this section if a form [validates before submit](forms.md#validate-before-submit). That request goes to the action's URL with `Precognition: true` and without a CSRF token. If the action maps a DTO or upload, liaison validates the input and doesn't run the action:

- A request from another origin gets a `403`. A proxy that removes `Sec-Fetch-Site`, `Origin` and `Referer` breaks live validation, even if you use session tokens.
- The firewall and attributes such as `#[IsGranted]` apply. A check inside the action doesn't run, so without an attribute, users who may not submit can still see validation messages.
- A constraint such as `UniqueEntity` reveals whether a value exists. Rate-limit public forms where that matters.

## Choose a CSRF strategy

Most apps can skip this section and keep the default. With both strategies, liaison sends the content of the page's `liaison-csrf` meta tag as `X-CSRF-Token`.

| Strategy | Accepts a write when | Use it when |
| --- | --- | --- |
| Stateless (default) | The request has that header, and `Sec-Fetch-Site` is `same-origin`. Without `Sec-Fetch-Site`, `Origin` or `Referer` must match the app. | You have no reason to change it. |
| Session token | `X-CSRF-Token` holds the token from the user's session. | Your policy requires tokens, or a proxy removes or changes the origin headers. |

For session tokens, choose a token ID that isn't in `framework.csrf_protection.stateless_token_ids`:

```yaml
# config/packages/liaison.yaml
framework:
  csrf_protection: true

liaison:
  csrf_id: liaison_form
```

Session tokens change two things:

- After a sign-out or a new sign-in, writes from tabs that were already open get a `403` until they reload.
- Protect routes with `access_control`, not only with attributes. Attributes run after the CSRF check, so an expired session gets a `403` instead of the login page.

When you move a twig form to liaison, [remove its `_token` check](existing-projects.md#move-a-twig-page).

## Next steps

- [Test a form](testing.md#test-a-form), when you want to prove that a user without permission can't save.
- [Run behind a proxy](deployment.md#run-behind-a-proxy), before you put the app behind a proxy or load balancer.
