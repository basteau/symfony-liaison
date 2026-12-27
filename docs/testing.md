# Testing

Check what your controllers send to a page, submit forms from PHP and test components without a server. Start with a page test. The other sections don't depend on each other.

## Test a page

Install symfony's test tools:

```sh
composer require --dev symfony/test-pack
```

Let tests render pages without a frontend build. Add this setting:

```yaml
# config/packages/liaison.yaml
when@test:
    liaison:
        entrypoints_file: ''
```

Then use the `PageAssertions` trait. This tests the page from [render a page](pages.md#render-a-page):

```php
<?php
// tests/ProjectsTest.php

namespace App\Tests;

use Basteau\Liaison\Test\PageAssertions;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ProjectsTest extends WebTestCase
{
    use PageAssertions;

    protected function setUp(): void
    {
        // Undo earlier renames. With a database, load your test data here.
        (new Filesystem())->remove(dirname(__DIR__) . '/var/projects.json');
    }

    public function testShow(): void
    {
        $client = self::createClient();
        $client->request('GET', '/projects/42');

        self::assertPage($client->getResponse(), 'Projects/Show', ['project.name' => 'Orchard']);
    }
}
```

Run it with `php bin/phpunit`. If the page requires a user, call symfony's `$client->loginUser($user)` before the request.

`assertPage()` compares the page name and the props that you list. Use a dot for a value inside a prop, such as `projects.0.name`. Values must be identical, as with `assertSame()`.

For anything else, `self::page($response)` returns the whole page as an array. For example, this checks that a prop isn't sent:

```php
self::assertArrayNotHasKey('activity', self::page($client->getResponse())['props']);
```

[Deferred props](pages.md#load-props-later) are absent from the first response, and the test doesn't call their functions. Test the service behind them separately.

## Test a form

Load the page that contains the form, then call `submit()` with the URL of the action:

```php
// tests/ProjectsTest.php
public function testRename(): void
{
    $client = self::createClient();
    $client->request('GET', '/projects/42');

    $response = self::submit($client, 'POST', '/projects/42/rename', ['name' => '']);
    self::assertPage($response, 'Projects/Show', ['errors' => ['name' => 'Enter a name.']]);

    $response = self::submit($client, 'POST', '/projects/42/rename', ['name' => 'Maple']);
    self::assertPage($response, 'Projects/Show', ['errors' => [], 'project.name' => 'Maple']);
}
```

`submit()` sends the CSRF token and follows the redirect, as the browser does. It returns the response that the visitor sees next.

**Permissions.** If the action refuses the request, you get that response. Test this even if the page hides the button:

```php
self::assertSame(403, self::submit($client, 'POST', '/projects/42/rename', ['name' => 'Maple'])->getStatusCode());
```

**Uploads.** Pass an `UploadedFile` with `test: true`. If the action moves the file, pass a copy, because the original is moved too:

```php
$cover = new UploadedFile($copy, 'cover.png', test: true);
$response = self::submit($client, 'POST', '/projects/42/rename', ['name' => 'Maple', 'cover' => $cover]);
```

**JSON actions.** `submit()` also works for a [JSON write](json-requests.md#send-a-json-request) and returns its JSON response. Load the page again before the next `submit()`. For a JSON read, use `$client->request('GET', '/data/projects?q=orchard')`.

## Test a component

Component tests run with [vitest](https://vitest.dev/guide/) and use the vite config that liaison installed. Install the tools for vue:

```sh
pnpm --dir frontend add -D vitest @vue/test-utils happy-dom
```

Endpoints and `trans` need the locale and URL of a request. A component test has no request, so call `start()` first. This example tests the `ProjectStatusLabel` component from [compose a key](translations.md#compose-a-key):

```ts
// frontend/components/ProjectStatusLabel.test.ts
// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { beforeAll, expect, it } from 'vitest'
import { start } from '#liaison'
import type { ProjectView } from '#liaison/App/Dto/ProjectView'
import ProjectStatusLabel from './ProjectStatusLabel.vue'

beforeAll(() => start({ locale: 'en' }))

const project = { id: '42', name: 'Orchard', status: 'archived' } satisfies ProjectView

it('shows the translated status', () => {
  const label = mount(ProjectStatusLabel, { props: { status: project.status } })

  expect(label.text()).toBe('Archived')
})
```

`satisfies ProjectView` makes the type check fail when the PHP DTO changes and the test data doesn't.

Generate the types before you run the tests:

```sh
pnpm --dir frontend run typecheck
pnpm --dir frontend exec vitest run
```

Inertia's `Head` only works in a running app. Test the components inside such a page, or test the page in a browser.

## Test in a browser

Only a browser test runs javascript and PHP together. Write one for your most important form, with a tool such as playwright. Use a database that you can throw away. The example app has [such a test](../fixtures/app/tests/browser/journey.test.ts).

## Inspect requests

The inertia devtools show each request with its props, body and route while you develop. Liaison supports them without configuration.

1. Install the extension for [chrome](https://chromewebstore.google.com/detail/inertiajs-devtools/cbaffpghpcbmgbnlpamegieokkpdlnih) or [firefox](https://addons.mozilla.org/en-US/firefox/addon/inertia-js-devtools/).
2. Run `pnpm --dir frontend run dev`.
3. Open a liaison page, open the browser's developer tools and choose the **Inertia** tab.

Select a request to see its details. File names open the controller or the page component in your editor. Inertia's docs [describe the panel](https://inertiajs.com/docs/devtools).

Liaison records requests only in debug mode. It keeps the last 100 in symfony's cache directory.

> [!WARNING]
> Anyone who has the ID of a recorded request can read it without signing in. The ID is random, and only that response contains it. Liaison replaces fields and headers that look like passwords, tokens, API keys or cookies with `[REDACTED]`, but it stores URLs and all other values unchanged.

To turn recording off, set `liaison.devtools` to `false`.

## Next steps

- [Build and deploy](deployment.md#build-and-deploy), when your tests pass locally.
