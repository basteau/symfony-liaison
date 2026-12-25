# Authentication and account changes

Symfony Security owns the session, login, logout and authorization. Liaison does not install a firewall or decide which failures mean “sign in”. The [fixture firewall](../fixtures/app/config/packages/security.yaml) protects pages, JSON endpoints and logout with `ROLE_USER`. Alice also has `ROLE_EDITOR`; `viewer` does not. The [rename action](../fixtures/app/src/Controller/Projects/ProjectsController.php) checks that permission before saving. For object-specific permissions, check a voter against the actual object. Check access on every request, including partial reloads, deferred data, search and writes.

Share only what the browser needs. The [shared props provider](../fixtures/app/src/SharedPageProps.php) reads the current user per request and sends a display identifier, not a session, token or user entity. A UI permission hint can go stale; it never grants access.

## Choose the response by request type

The fixture's [entry point](../fixtures/app/src/Security/LoginEntryPoint.php) uses the route's JSON format, not the request body. A redirecting form can send JSON too.

| Situation | Server response | Application behavior |
| --- | --- | --- |
| Unauthenticated document | Redirect to the Twig login route | Submit Symfony's CSRF-protected login form and load a new document. |
| Expired Inertia visit or redirecting write | The redirect reaches a non-Liaison login GET. Liaison returns `409` with `X-Inertia-Location`. | Handle Inertia's `location` event for that login URL and leave the current app. Do not resubmit the write. |
| Expired protected JSON read or write | `401` JSON, not a redirect to HTML | The fixture marks these responses with `X-Session-Required: true`. Its mounted layout handles same-origin marked failures once, even when requests overlap. |
| Missing editor permission | `403` with the fixture's `X-Project-Denial: permission` | Explain the denial. Keep the draft and the current identity. |
| Missing or invalid CSRF marker | Unmarked `403` before controller execution | Keep the draft. Do not infer permission denial or expiry from status alone. Check the document's CSRF meta tag, request headers, origin and proxy configuration. |

The two custom headers are application conventions, not Liaison requirements. Never display server exception bodies or parse error text to classify a denial. For other `403` responses, show a generic failure. Do not automatically retry failed writes, including after login, a timeout or a CSRF refresh. A lost response does not prove that nothing changed. Reconcile with the server first and let the user decide whether to submit again. Disable automatic retries of authentication failures in your query library.

For a form or submission, check the failure category before reading HTTP headers. For example, the fixture's editor can recognize a permission denial without treating every `403` as one:

```ts
const { failure } = form
if (failure?.category === 'http' && failure.status === 403 &&
    failure.headers.get('X-Project-Denial') === 'permission') {
  // Explain the denial and keep the draft.
}
```

## Invalidate history before leaving

```yaml
# config/packages/liaison.yaml
liaison:
  encrypt_history: true
```

This defaults to `false`. When enabled, Liaison sets Inertia's `encryptHistory` flag on the initial page and subsequent pages, including partial responses. Inertia needs Web Crypto in a secure context (HTTPS or local development) and usable session storage. The flag protects Inertia history state, not URLs, HTML, network responses, live JavaScript memory or application storage. Do not put secrets in props.

The fixture posts a CSRF-protected JSON command to `/sign-out`. Symfony logs out the user and the command returns `204`. Only after confirmation does the [layout](../fixtures/app/frontend/layouts/AppLayout.vue) call `router.clearHistory()`, clear its TanStack Query client and use `window.location.replace()` to open the local login page. A failed logout is not confirmation. An explicit session-expired signal independently takes the same exit. Use a trusted destination, not a redirect URL supplied by a failed request. Login starts a new app rather than reusing a persistent layout. Use the same full-document boundary for account or tenant switches.

`router.clearHistory()` discards the current tab's Inertia history key. It does not delete browser history. Back to an old encrypted entry requires fresh data instead of restoring the old props. It cannot invalidate entries that were stored unencrypted.

## State your app owns

- `request()` does not cache. Query clients, Pinia stores, remembered drafts, optimistic updates and offline queues belong to the app. Stop polling, cancel pending reads, ignore late results from the old identity and clear private state before leaving. Cancellation is not rollback. Do not carry queued mutations into another account.
- Generated query keys describe the request, not the signed-in user. Use a separate cache per identity or partition by user and tenant. Stop persistence before purging stored snapshots and queued writes; otherwise an old client can write them back. Include service workers, IndexedDB and browser storage in that policy. A full reload alone does not clear them.
- Create stores and query clients per app in `setup`, including each SSR render. Never keep user data, a login redirect guard or a query client in server module scope. Keep personalized responses out of shared caches.
- The browser's back/forward cache (BFCache) can restore an entire document without requesting it again. `private, no-store` and encrypted history are not a guarantee against a stale screen. For sensitive pages, conceal private content before suspension and revalidate on a persisted `pageshow` before revealing it.
- Cookies can change across tabs while memory and history keys remain tab-local. Clearing one tab cannot erase another tab's state. If needed, notify other tabs of identity changes, clear each tab separately and recheck the server on resume. Never rely on broadcasts for authorization.
