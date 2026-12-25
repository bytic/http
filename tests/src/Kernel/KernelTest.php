<?php

namespace Nip\Http\Tests\Kernel;

use Mockery;
use Nip\Http\Kernel\Event\RequestEvent;
use Nip\Http\Kernel\Event\TerminateEvent;
use Nip\Http\Kernel\Kernel;
use Nip\Http\Kernel\KernelEvents;
use Nip\Http\Tests\AbstractTest;
use Nip\Http\Tests\Fixtures\Application;
use Nip\Router\Router;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;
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
