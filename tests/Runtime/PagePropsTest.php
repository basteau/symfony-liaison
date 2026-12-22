<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Runtime\PageProps;
use Kuleuven\Liaison\Runtime\Prop;
use Kuleuven\Liaison\SharedProps;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class PagePropsTest extends TestCase
{
    public function testUnnamedPropErrorExplainsHowToPassTheValue(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Page 'Projects/Show' needs named props. Pass an associative array");

        PageProps::resolve(Request::create('/'), 'Projects/Show', ['Orchard']);
    }

    public function testReservedPropErrorIdentifiesThePageAndKey(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Page 'Projects/Show' uses the reserved prop 'errors'");

        PageProps::resolve(Request::create('/'), 'Projects/Show', ['errors' => null]);
    }

    public function testOnlySelectedSessionPropsAreShared(): void
    {
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->getSession()->set('theme', 'dark');
        $request->getSession()->set('internal', 'private');
        $provider = new class implements SharedProps {
            public function share(Request $request): array
            {
                return ['theme' => static fn() => $request->getSession()->get('theme')];
            }
        };

        $page = PageProps::resolve($request, 'About', [], providers: [$provider]);
        self::assertSame(['theme' => 'dark'], $page->values);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Page 'About' defines 'theme' twice");
        PageProps::resolve($request, 'About', ['theme' => null], providers: [$provider]);
    }

    public function testPartialReloadSkipsUnrequestedSharedValues(): void
    {
        $provider = $this->createStub(SharedProps::class);
        $provider->method('share')->willReturn(['viewer' => static fn() => self::fail('Unrequested viewer loaded.')]);
        $request = Request::create('/');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Projects',
            'X-Inertia-Partial-Data' => 'total',
        ]);

        $page = PageProps::resolve($request, 'Projects', ['total' => 3], providers: [$provider]);
        self::assertSame(['total' => 3], $page->values);
        self::assertSame(['viewer'], $page->sharedKeys);
    }

    public function testDeferredProviderOnlyRunsForMatchingPartial(): void
    {
        $calls = new \ArrayObject();
        $activity = new Prop(static function () use ($calls): array {
            $calls->append('activity');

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
        self::assertSame(['deferredProps' => ['details' => ['activity']]], $full->metadata);
        self::assertCount(0, $calls);

        $request->headers->set('X-Inertia-Partial-Component', 'Projects/Show');
        $partial = PageProps::resolve($request, 'Projects/Show', $props);
        self::assertSame(['activity' => ['created']], $partial->values);
        self::assertSame([], $partial->metadata);
        self::assertCount(1, $calls);
    }

    public function testAFailingDeferredPropLeavesTheOthersInItsGroup(): void
    {
        $failure = new \RuntimeException('Service offline');
        $partial = PageProps::resolve(self::partial('activity,members'), 'Show', [
            'activity' => new Prop(static fn() => throw $failure, 'default'),
            'members' => new Prop(static fn(): array => ['Lee'], 'default'),
        ]);

        self::assertSame(['members' => ['Lee']], $partial->values);
        self::assertSame(['rescuedProps' => ['activity']], $partial->metadata);
        self::assertSame(['activity' => $failure], $partial->failures);
    }

    public function testOptionalPropOnlyLoadsWhenItIsNamed(): void
    {
        $props = ['title' => 'Team', 'members' => new Prop(static fn(): array => ['Lee'], optional: true)];

        $full = PageProps::resolve(Request::create('/'), 'Show', $props);
        self::assertSame(['title' => 'Team'], $full->values);
        self::assertSame([], $full->metadata);
        $request = self::partial('');
        $request->headers->set('X-Inertia-Partial-Except', 'other');
        self::assertSame(['title' => 'Team'], PageProps::resolve($request, 'Show', $props)->values);
        self::assertSame(['members' => ['Lee']], PageProps::resolve(self::partial('members'), 'Show', $props)->values);
    }

    public function testOnlyPartialReloadsMergeLists(): void
    {
        $props = [
            'log' => new Prop(static fn(): array => [1], merge: true, matchOn: 'id'),
            'title' => 'Team',
        ];

        self::assertSame([], PageProps::resolve(Request::create('/'), 'Show', $props)->metadata);
        self::assertSame(
            ['mergeProps' => ['log'], 'matchPropsOn' => ['log.id']],
            PageProps::resolve(self::partial('log'), 'Show', $props)->metadata,
        );
        self::assertSame([], PageProps::resolve(self::partial('title'), 'Show', $props)->metadata);
        $reset = self::partial('log');
        $reset->headers->set('X-Inertia-Reset', 'log');
        self::assertSame([], PageProps::resolve($reset, 'Show', $props)->metadata);
    }

    public function testScrollPropsFollowTheDirectionOfTheRequest(): void
    {
        $scroll = ['pageName' => 'page', 'previousPage' => 1, 'nextPage' => null, 'currentPage' => 2];
        $props = ['log' => new Prop(static fn(): array => [1], merge: true, scroll: $scroll)];
        $metadata = static fn(Request $request): array => PageProps::resolve($request, 'Show', $props)->metadata;

        $scrollProps = ['log' => [...$scroll, 'reset' => false]];
        self::assertSame(['scrollProps' => $scrollProps], $metadata(Request::create('/')));
        self::assertSame(['scrollProps' => $scrollProps, 'mergeProps' => ['log']], $metadata(self::partial('log')));
        $request = self::partial('log');
        $request->headers->set('X-Inertia-Infinite-Scroll-Merge-Intent', 'prepend');
        self::assertSame(['scrollProps' => $scrollProps, 'prependProps' => ['log']], $metadata($request));
        $request->headers->set('X-Inertia-Reset', 'log');
        self::assertSame(['scrollProps' => ['log' => [...$scroll, 'reset' => true]]], $metadata($request));
    }

    private static function partial(string $only): Request
    {
        $request = Request::create('/');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Show',
            'X-Inertia-Partial-Data' => $only,
        ]);

        return $request;
    }

    public function testNestedDeferredPropNamesItsPath(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Prop 'project.activity' uses defer()");

        PageProps::resolve(Request::create('/'), 'Projects/Show', [
            'project' => ['activity' => new Prop(static fn(): int => 1, 'default')],
        ]);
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

    public function testPartialReloadKeepsNestedListsIntact(): void
    {
        $request = Request::create('/');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Team',
            'X-Inertia-Partial-Data' => 'team.members.1.name',
            'X-Inertia-Partial-Except' => 'team.members.0',
        ]);
        $members = [['name' => 'Lee'], ['name' => 'Luc', 'role' => 'editor']];
        $partial = PageProps::resolve($request, 'Team', ['team' => ['members' => $members, 'count' => 2]]);
        self::assertSame(['team' => ['members' => $members]], $partial->values);
    }

    public function testSelectsDottedDtoFieldsAfterSerialization(): void
    {
        $request = Request::create('/projects/12');
        $request->headers->add([
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Projects/Show',
            'X-Inertia-Partial-Data' => 'project.name',
        ]);

        $partial = PageProps::resolve(
            $request,
            'Projects/Show',
            [
                'project' => (object) ['id' => '12', 'name' => 'Orchard'],
                'activity' => static fn() => self::fail('Unrequested provider was evaluated.'),
            ],
            static fn(array $props): array => ['project' => (array) $props['project']],
        );

        self::assertSame(['project' => ['name' => 'Orchard']], $partial->values);
    }
}
