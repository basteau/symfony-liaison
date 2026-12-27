# How liaison works

This page explains what happens between your controller and your page. You don't need it to build a page.

Liaison does two separate jobs. Before the browser is involved, it turns PHP declarations into typescript. During a request, it translates between symfony and [inertia](https://inertiajs.com), the library that loads pages without a full reload.

## PHP becomes types

`liaison:generate` starts your symfony app but runs none of your controllers. It has two sources:

- **PHPStan reads code.** It finds each `render()` and `addFlash()` call and works out the types of the props and flash messages.
- **Symfony supplies metadata.** Your routes become endpoints, the functions that give a page its URLs. Return types, request classes, enums, constraints and translations become types, field attributes and typed translation keys.

This is why page names and prop names must be visible in the code. Liaison refuses what it can't read instead of typing it as `any`. [Limitations](reference.md#limitations) lists the cases.

Types disappear in the browser, so only symfony can check what a visitor sends.

## What a request does

The following diagram shows a first visit, a link and a form:

```mermaid
sequenceDiagram
  participant B as Browser
  participant S as Symfony
  B->>S: Open /projects
  S-->>B: HTML with page name and props
  B->>S: Click a link
  S-->>B: JSON with page name and props
  B->>S: Submit a form
  S-->>B: Redirect
  B->>S: Follow the redirect
  S-->>B: JSON with page name and props
```

- **First visit.** `render()` returns an HTML document with the page name and props. The browser loads the component and shows it.
- **Link.** Inertia sends the same request with an extra header, so `render()` returns only JSON. Inertia swaps the component. If the assets or the locale changed, the browser loads a new document instead.
- **Form.** Liaison checks that the request comes from your app. Symfony then validates the input and runs your action, which redirects to a page. If the input is invalid, the action doesn't run and the browser returns to the form with the errors.
- **Live validation.** When a visitor leaves a changed field, the browser can ask symfony to check it. Your action doesn't run.

## When liaison fits

Liaison fits one team with one app. It doesn't fit a frontend with its own team and release schedule, because pages and controllers deploy together. For a mobile app or another client, build a separate, stable API.

Symfony already has routing, validation and authorization. A second set of rules in the frontend would drift from the first. Inertia already handles navigation, history and form state. Liaison therefore adds types to inertia's functions and leaves their behavior alone.

You give up some freedom in return:

- Actions must declare exact types. Dynamic props and responses such as `JsonResponse` don't work.
- Changes in PHP need a generation step, and your build needs PHP and phpstan.
