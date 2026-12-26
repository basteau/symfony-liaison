# Security and authentication

Symfony Security owns the session, login, logout and authorization. Liaison does not install a firewall or decide which failures mean “sign in”.

The [fixture firewall](../fixtures/app/config/packages/security.yaml) protects pages, JSON endpoints and logout with `ROLE_USER`. Alice also has `ROLE_EDITOR`; `viewer` does not. The [rename action](../fixtures/app/src/Controller/Projects/ProjectsController.php) checks that permission before saving. For object-specific permissions, check a voter against the actual object.

Share only what the browser needs. The [shared props provider](../fixtures/app/src/SharedPageProps.php) reads the current user per request and sends a display identifier, not a session, token or user entity. A UI permission hint can go stale; it never grants access.

## Protect every request

- Authorize every read and write in Symfony, including partial reloads, deferred data and search. Exported routes and catalogs are public. Hiding a link or excluding a route from generation does not protect it. Use explicit DTOs rather than exposing entities or sensitive getters.
- Keep the app same-origin. On unsafe Liaison requests the server checks CSRF. The client sends the `liaison-csrf` meta value as `X-CSRF-Token` and the current path and query as `X-Liaison-Page`. Preserve `X-Liaison-Submission` through inertia writes and their redirects so errors belong to one attempt. Never forward these headers to another origin. Configure trusted hosts and proxies for the browser's actual scheme, host, port and base path.
- Preserve private, no-store page responses and `Vary: X-Inertia` through proxies. Never share request-specific routing, translations or user state between [server-rendered (SSR)](deployment.md#server-rendering) requests.

## Check permissions in one place

Decide in a Symfony voter, enforce the decision with an attribute on the action and send it to the page as a prop:

```php
#[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
public function show(Project $project, Liaison $liaison): Response
{
    return $liaison->render('Projects/Show', [
        'project' => ProjectView::from($project),
        'can' => ['rename' => $this->isGranted('PROJECT_EDIT', $project)],
    ]);
}

#[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
#[IsGranted('PROJECT_EDIT', 'project')]
public function rename(Project $project, #[MapRequestPayload] RenameProject $input): RedirectResponse
```

The page gets `can: { rename: boolean }` in its `Props`, so `v-if="can.rename"` is typed. The prop only decides what to show; the attribute protects the action, also for [live validation](#live-validation-requests).

## Choose a CSRF strategy

Liaison checks every write to a `_liaison` route before your controller runs, and the client sends what the check needs. Both strategies come from Symfony:

| Strategy | Accepts a write when | Use it when |
| --- | --- | --- |
| Stateless (default) | `Sec-Fetch-Site` is `same-origin`. Browsers that don't send it need an `Origin` or `Referer` that matches the app. | In most apps. Behind a proxy, configure [trusted proxies](deployment.md#build-and-deploy) so that the `Origin` check knows the public URL. |
| Session token | `X-CSRF-Token` holds the token from the user's session. | Your policy requires tokens, or a proxy removes or changes the origin headers. |

For session tokens, choose a token ID and keep it out of `framework.csrf_protection.stateless_token_ids`:

```yaml
# config/packages/liaison.yaml
framework:
  csrf_protection: true

liaison:
  csrf_id: liaison_form
```

The page reads its token once, when the document loads. Signing out, or signing in as another user, ends that token, so writes from a tab that was already open get a `403` until it reloads. The stateless check doesn't have this limit. Redirect validation needs a session with either strategy.

When you move a Twig form, remove its `_token` field and the controller's `isCsrfTokenValid()` call or `#[IsCsrfTokenValid]` attribute. Liaison doesn't send `_token`, so they would reject every write. Keep them on routes without `_liaison`.

## Live validation requests

[Live validation](guide.md#validate-before-submit) posts the draft to the action's URL with the header `Precognition: true`. Inertia's client can't add the CSRF token to that request, so Liaison handles it separately:

- It answers only requests from the app's own origin and refuses others with `403`. This holds for both CSRF strategies. If a proxy removes `Sec-Fetch-Site`, `Origin` and `Referer`, live validation gets a `403` while a submit with a session token still works.
- It replaces the action, so nothing is saved. The submit that follows still needs its own CSRF check.
- Your firewall and access attributes on the action, such as `#[IsGranted]`, apply as usual. A check inside the action doesn't run, so without an attribute a visitor who may not submit can still see validation messages.

Constraints run more often than with a submit. A constraint such as `UniqueEntity` tells the visitor whether a value exists, as a submit does. Limit the rate of public forms where that matters.

## Choose the response by request type

The fixture's [entry point](../fixtures/app/src/Security/LoginEntryPoint.php) uses the route's JSON format, not the request body. A redirecting form can send JSON too.

| Situation | Server response | Application behavior |
| --- | --- | --- |
| Unauthenticated document | Redirect to the Twig login route | Submit Symfony's CSRF-protected login form and load a new document. |
| Expired Inertia visit or redirecting write | The redirect reaches a non-Liaison login GET. Liaison returns `409` with `X-Inertia-Location`. | Handle Inertia's `location` event for that login URL and leave the current app. Do not resubmit the write. |
| Expired protected JSON read or write | `401` JSON, not a redirect to HTML | The fixture marks these responses with `X-Session-Required: true`. Its mounted layout handles same-origin marked failures once, even when requests overlap. |
| Missing editor permission | `403` with the fixture's `X-Project-Denial: permission` | Explain the denial. Keep the draft and the current identity. |
| Missing or invalid CSRF marker | Unmarked `403` before controller execution | Keep the draft. Do not infer permission denial or expiry from status alone. Check the document's CSRF meta tag, request headers, origin and proxy configuration. |

`X-Session-Required` and `X-Project-Denial` are application conventions, not Liaison requirements. Never display server exception bodies or parse error text to classify a denial. For other `403` responses, show a generic failure.

Do not automatically retry failed writes, including after login, a timeout or a CSRF refresh. A lost response does not prove that nothing changed. Reconcile with the server first and let the user decide whether to submit again. Disable automatic retries of authentication failures in your query library.

Use inertia's `onHttpException` callback for an unexpected HTTP response. The [editor](../fixtures/app/frontend/components/ProjectEditor.vue) checks both the status and the application header before showing a permission denial. Field validation follows the normal `errors` path instead.

## Invalidate history before leaving

```yaml
# config/packages/liaison.yaml
liaison:
  encrypt_history: true
```

This defaults to `false`. When enabled, Liaison sets Inertia's `encryptHistory` flag on the initial page and subsequent pages, including partial responses. Inertia needs Web Crypto in a secure context (HTTPS or local development) and usable session storage. The flag protects Inertia history state, not URLs, HTML, network responses, live JavaScript memory or application storage. Do not put secrets in props.

The fixture posts a CSRF-protected JSON command to `/sign-out`. Symfony logs out the user and the command returns `204`. Only after confirmation does the [layout](../fixtures/app/frontend/layouts/AppLayout.vue) call `router.clearHistory()`, clear its TanStack Query client and use `window.location.replace()` to open the local login page. A failed logout is not confirmation. An explicit session-expired signal independently takes the same exit.

Use a trusted destination, not a redirect URL supplied by a failed request. Login starts a new app rather than reusing a persistent layout. Use the same full-document boundary for account or tenant switches.

`router.clearHistory()` discards the current tab's Inertia history key. It does not delete browser history. Back to an old encrypted entry requires fresh data instead of restoring the old props. It cannot invalidate entries that were stored unencrypted.

## State your app owns

- Query clients, Pinia stores, remembered drafts, optimistic updates and offline queues belong to the app. Stop polling, cancel pending reads, ignore late results from the old identity and clear private state before leaving. Cancellation is not rollback. Do not carry queued mutations into another account.
- A URL alone cannot identify the signed-in user. Use a separate cache per identity or partition by user and tenant. Stop persistence before purging stored snapshots and queued writes; otherwise an old client can write them back. Include service workers, IndexedDB and browser storage in that policy. A full reload alone does not clear them.
- Create stores and query clients per app, for example in the `withApp` option of `createInertiaApp()`, which also runs for each SSR render. Never keep user data, a login redirect guard or a query client in server module scope. Keep personalized responses out of shared caches.
- The browser's back/forward cache (BFCache) can restore an entire document without requesting it again. `private, no-store` and encrypted history are not a guarantee against a stale screen. For sensitive pages, conceal private content before suspension and revalidate on a persisted `pageshow` before revealing it.
- Cookies can change across tabs while memory and history keys remain tab-local. Clearing one tab cannot erase another tab's state. If needed, notify other tabs of identity changes, clear each tab separately and recheck the server on resume. Never rely on broadcasts for authorization.
