<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Runtime\Deferred;
use Kuleuven\Liaison\Runtime\PageProps;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PagePropsTest extends TestCase
{
    public function testDeferredProviderOnlyRunsForMatchingPartial(): void
    {
        $calls = 0;
        $activity = new Deferred(static function () use (&$calls): array {
            ++$calls;

            return ['created'];
        }, 'details');
        $props = ['title' => 'Project', 'activity' => $activity];
        $request = Request::create('/projects/12');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Projects/Index',
            'X-Inertia-Partial-Data' => 'activity',
        ]);

        $full = PageProps::resolve($request, 'Projects/Show', $props);
        self::assertSame(['title' => 'Project'], $full->values);
        self::assertSame(['details' => ['activity']], $full->deferred);
        self::assertSame(0, $calls);

        $request->headers->set('X-Inertia-Partial-Component', 'Projects/Show');
        $partial = PageProps::resolve($request, 'Projects/Show', $props);
        self::assertSame(['activity' => ['created']], $partial->values);
        self::assertSame([], $partial->deferred);
        self::assertSame(1, $calls);
    }

    public function testNestedPartialSkipsExcludedProvidersAndSimilarNames(): void
    {
        $request = Request::create('/projects');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Projects',
            'X-Inertia-Partial-Data' => 'user.name, user.email, projects',
            'X-Inertia-Partial-Except' => 'user.email',
        ]);

        $excluded = static fn() => self::fail('Excluded provider was evaluated.');
        $partial = PageProps::resolve($request, 'Projects', [
            'user' => ['name' => 'Lee', 'email' => $excluded, 'id' => 1],
            'username' => $excluded,
            'projects' => [['id' => 45]],
        ]);

        self::assertSame(['user' => ['name' => 'Lee'], 'projects' => [['id' => 45]]], $partial->values);
    }

    public function testSelectsDottedDtoFieldsAfterSerialization(): void
    {
        $request = Request::create('/projects/12');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Projects/Show',
            'X-Inertia-Partial-Data' => 'project.name',
        ]);

        $partial = PageProps::resolve($request, 'Projects/Show', [
            'project' => (object) ['id' => '12', 'name' => 'Orchard'],
            'activity' => static fn() => self::fail('Unrequested provider was evaluated.'),
        ], static fn(array $props): array => ['project' => (array) $props['project']]);

        self::assertSame(['project' => ['name' => 'Orchard']], $partial->values);
    }
}
