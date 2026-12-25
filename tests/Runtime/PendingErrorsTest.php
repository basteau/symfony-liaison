<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Runtime\PageProps;
use Basteau\Liaison\Runtime\PageSession;
use Basteau\Liaison\Runtime\PendingErrors;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class PendingErrorsTest extends TestCase
{
    public function testFormsAndReturnPagesDoNotOverwriteOrConsumeEachOthersErrors(): void
    {
        $request = self::request();
        PendingErrors::store($request, '/projects/1', ['name' => 'Rename required'], 'rename');
        PendingErrors::store($request, '/projects/1', ['email' => 'Invite required'], 'invite');
        PendingErrors::store($request, '/projects/2', ['name' => 'Other project'], 'rename');
        self::assertNull(PendingErrors::pull($request, '/projects/1', false));
        $request->headers->set('X-Inertia-Error-Bag', 'rename');
        self::assertNull(PendingErrors::pull($request, '/unrelated', false));
        self::assertSame(
            ['rename' => ['name' => 'Rename required']],
            PendingErrors::pull($request, '/projects/1', false),
        );
        self::assertNull(PendingErrors::pull($request, '/projects/1', false));
        self::assertSame(
            ['rename' => ['name' => 'Other project']],
            PendingErrors::pull($request, '/projects/2', false),
        );
        $request->headers->set('X-Inertia-Error-Bag', 'invite');
        self::assertSame(
            ['invite' => ['email' => 'Invite required']],
            PendingErrors::pull($request, '/projects/1', false),
        );
        self::assertFalse($request->getSession()->has('_liaison.errors'));
    }

    public function testInterruptedRedirectCannotLeakIntoARetryOrAnotherTab(): void
    {
        $request = self::request();
        foreach (['', 'rename'] as $bag) {
            $request->headers->set('X-Inertia-Error-Bag', $bag);
            $request->headers->set('X-Liaison-Submission', 'first');
            PendingErrors::store($request, '/edit', ['name' => 'Required']);
            $request->headers->remove('X-Liaison-Submission');
            self::assertNull(PendingErrors::pull($request, '/edit', false));
            $request->headers->set('X-Liaison-Submission', 'retry');
            self::assertNull(PendingErrors::pull($request, '/edit', false));
            $request->headers->set('X-Liaison-Submission', 'first');
            self::assertNotNull(PendingErrors::pull($request, '/edit', false));
        }
    }

    public function testInterruptedVisitsEvictTheOldestBagAcrossPages(): void
    {
        $request = self::request();
        for ($i = 0; $i <= 32; ++$i) {
            PendingErrors::store($request, "/projects/$i", ['name' => "Error $i"]);
        }
        self::assertNull(PendingErrors::pull($request, '/projects/0', false));
        self::assertSame(['name' => 'Error 1'], PendingErrors::pull($request, '/projects/1', false));
        self::assertSame(['name' => 'Error 32'], PendingErrors::pull($request, '/projects/32', false));
    }

    public function testExplicitBagOverridesTheHeaderAndWrapsExactlyOnce(): void
    {
        $request = self::request();
        $request->headers->set('X-Inertia-Error-Bag', 'header');
        PendingErrors::store($request, '/projects', ['name' => 'Required'], 'explicit');
        self::assertNull(PendingErrors::pull($request, '/projects', false));
        $request->headers->set('X-Inertia-Error-Bag', 'explicit');
        self::assertSame(['explicit' => ['name' => 'Required']], PendingErrors::pull($request, '/projects', false));
    }

    public function testHeaderBagIsUsedAndOnlyTheSameFormIsReplaced(): void
    {
        $request = self::request();
        PendingErrors::store($request, '/projects', ['name' => 'Unbagged']);
        $request->headers->set('X-Inertia-Error-Bag', 'rename');
        PendingErrors::store($request, '/projects', ['name' => 'Old']);
        PendingErrors::store($request, '/projects', ['name' => 'New']);
        self::assertSame(['rename' => ['name' => 'New']], PendingErrors::pull($request, '/projects', false));
        $request->headers->remove('X-Inertia-Error-Bag');
        self::assertSame(['name' => 'Unbagged'], PendingErrors::pull($request, '/projects', false));
        self::assertNull(PendingErrors::pull($request, '/projects', false));
    }

    public function testPartialRedirectMustMatchTheFormSelection(): void
    {
        $request = self::request();
        $request->headers->set('X-Inertia-Error-Bag', 'rename');
        $request->headers->set('X-Inertia-Partial-Component', 'Projects/Show');
        $request->headers->set('X-Inertia-Partial-Data', 'project');
        $request->headers->set('X-Inertia-Partial-Except', 'activity');
        PendingErrors::store($request, '/projects/1', ['name' => 'Required']);
        foreach ([
            'X-Inertia-Partial-Component' => 'Other',
            'X-Inertia-Partial-Data' => 'activity',
            'X-Inertia-Partial-Except' => 'project',
            'X-Inertia-Error-Bag' => 'invite',
        ] as $header => $value) {
            $original = $request->headers->get($header);
            $request->headers->set($header, $value);
            self::assertNull(PendingErrors::pull($request, '/projects/1', true));
            $request->headers->set($header, $original);
        }
        self::assertSame(['rename' => ['name' => 'Required']], PendingErrors::pull($request, '/projects/1', true));
    }

    public function testFullRedirectMayDropPartialSelectionButDocumentsCannotConsumeBags(): void
    {
        $request = self::request();
        $request->headers->set('X-Inertia-Partial-Component', 'Projects/Show');
        $request->headers->set('X-Inertia-Partial-Data', 'project');
        PendingErrors::store($request, '/projects/1', ['name' => 'Required']);
        $request->headers->remove('X-Inertia-Partial-Component');
        $request->headers->remove('X-Inertia-Partial-Data');
        self::assertSame(['name' => 'Required'], PendingErrors::pull($request, '/projects/1', false));
        PendingErrors::store($request, '/projects/1', ['name' => 'Required'], 'rename');
        $request->headers->remove('X-Inertia');
        self::assertNull(PendingErrors::pull($request, '/unrelated', false));
        self::assertNull(PendingErrors::pull($request, '/projects/1', false));
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('X-Inertia-Error-Bag', 'rename');
        self::assertSame(['rename' => ['name' => 'Required']], PendingErrors::pull($request, '/projects/1', false));
    }

    public function testPageSessionDoesNotConsumeErrorsOnHeadPrefetchOrStatelessRequests(): void
    {
        $request = self::request();
        PendingErrors::store($request, '/projects', ['name' => 'Required']);
        $page = ['props' => ['errors' => []], 'url' => '/projects'];
        $props = PageProps::resolve($request, 'Projects/Index', []);
        $serializer = $this->createStub(NormalizerInterface::class);
        $request->setMethod('HEAD');
        self::assertSame($page, PageSession::apply($request, $page, $props, $serializer));
        $request->setMethod('GET');
        $request->headers->set('Purpose', 'prefetch');
        self::assertSame($page, PageSession::apply($request, $page, $props, $serializer));
        $request->headers->remove('Purpose');
        $request->attributes->set('_stateless', true);
        self::assertSame($page, PageSession::apply($request, $page, $props, $serializer));
        $request->attributes->remove('_stateless');
        $received = PageSession::apply($request, $page, $props, $serializer)['props'];
        self::assertIsArray($received);
        self::assertSame(['name' => 'Required'], $received['errors']);
        self::assertSame($page, PageSession::apply($request, $page, $props, $serializer));
    }

    private static function request(): Request
    {
        $request = Request::create('/projects');
        $request->headers->set('X-Inertia', 'true');
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }
}
