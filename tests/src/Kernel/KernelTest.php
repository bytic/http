<?php

namespace Nip\Http\Tests\Kernel;

use Mockery;
use Nip\Http\Kernel\Event\FinishRequestEvent;
use Nip\Http\Kernel\Event\RequestEvent;
use Nip\Http\Kernel\Event\ResponseEvent;
use Nip\Http\Kernel\Event\TerminateEvent;
use Nip\Http\Kernel\Kernel;
use Nip\Http\Kernel\KernelEvents;
use Nip\Http\RequestStack;
use Nip\Http\Tests\AbstractTest;
use Nip\Http\Tests\Fixtures\Application;
use Nip\Router\Router;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent as SymfonyResponseEvent;
use Symfony\Component\HttpKernel\TerminableInterface;

class KernelTest extends AbstractTest
{
    protected function tearDown(): void
    {
        parent::tearDown();
        Mockery::close();
    }

    public function testHandleConvertsPlainSymfonyRequests(): void
    {
        $kernel = $this->newKernel();
        $request = SymfonyRequest::create('/foo?bar=1');

        $kernel->handle($request);

        $handled = $kernel->getApplication()->get('request');
        self::assertInstanceOf(\Nip\Request::class, $handled);
        self::assertSame('/foo', $handled->getPathInfo());
        self::assertSame($handled, \Nip\Request::instance());
    }

    public function testHandleKeepsByticRequests(): void
    {
        $kernel = $this->newKernel();
        $request = \Nip\Http\Request::create('/foo');

        $kernel->handle($request);

        self::assertSame($request, $kernel->getApplication()->get('request'));
    }

    public function testTerminateUsesTheHandledRequest(): void
    {
        $kernel = $this->newKernel();
        self::assertInstanceOf(TerminableInterface::class, $kernel);

        $terminated = null;
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::TERMINATE,
            function (TerminateEvent $event) use (&$terminated) {
                $terminated = $event->getRequest();
            }
        );

        $request = SymfonyRequest::create('/foo');
        $kernel->terminate($request, $kernel->handle($request));

        self::assertSame($kernel->getApplication()->get('request'), $terminated);
        self::assertTrue($kernel->getApplication()->terminated);
    }

    public function testTerminateKeepsUnknownRequests(): void
    {
        $kernel = $this->newKernel();
        $terminated = null;
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::TERMINATE,
            function (TerminateEvent $event) use (&$terminated) {
                $terminated = $event->getRequest();
            }
        );

        $request = SymfonyRequest::create('/foo');
        $kernel->terminate($request, new Response());

        self::assertSame($request, $terminated);
    }

    /**
     * Listeners of Symfony bundles are typed with Symfony's events.
     */
    public function testListenersCanUseSymfonyEvents(): void
    {
        $kernel = $this->newKernel();
        $events = [];
        $dispatcher = $kernel->getEventDispatcher();
        $dispatcher->addListener(KernelEvents::RESPONSE, function (SymfonyResponseEvent $event) use (&$events) {
            $events[] = $event;
        });
        $dispatcher->addListener(KernelEvents::RESPONSE, function (ResponseEvent $event) use (&$events) {
            $events[] = $event;
        });
        $dispatcher->addListener(KernelEvents::FINISH_REQUEST, function (FinishRequestEvent $event) use (&$events) {
            $events[] = $event;
        });

        $kernel->handle(SymfonyRequest::create('/foo'));

        self::assertCount(3, $events);
        self::assertSame($kernel, $events[0]->getKernel());
    }

    public function testUsesTheServicesOfTheContainer(): void
    {
        $app = new Application();
        $app->share('event_dispatcher', $dispatcher = new EventDispatcher());
        $app->share('request_stack', $requestStack = new RequestStack());
        $kernel = new Kernel($app, Mockery::mock(Router::class));

        self::assertSame($dispatcher, $kernel->getEventDispatcher());
        self::assertSame($requestStack, $kernel->getRequestStack());
    }

    public function testExceptionIsThrownWhenNotCaught(): void
    {
        $kernel = new Kernel(new Application(), Mockery::mock(Router::class));
        $exception = new \RuntimeException('failed');
        $kernel->getEventDispatcher()->addListener(KernelEvents::REQUEST, fn () => throw $exception);

        try {
            $kernel->handle(SymfonyRequest::create('/foo'), Kernel::MAIN_REQUEST, false);
            self::fail('The exception was not thrown');
        } catch (\RuntimeException $e) {
            self::assertSame($exception, $e);
        }
        self::assertNull($kernel->getRequestStack()->getCurrentRequest());
    }

    private function newKernel(): Kernel
    {
        $kernel = new Kernel(new Application(), Mockery::mock(Router::class));
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::REQUEST,
            fn (RequestEvent $event) => $event->setResponse(new Response('ok'))
        );

        return $kernel;
    }
}
