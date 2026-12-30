<?php

namespace Nip\Http\Tests\Kernel;

use Mockery;
use Nip\Config\Config;
use Nip\Container\Container;
use Nip\Dispatcher\ActionDispatcherMiddleware;
use Nip\Dispatcher\Exceptions\ForwardException;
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
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent as SymfonyResponseEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\ControllerDoesNotReturnResponseException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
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

    public function testSymfonyControllerRunsAfterTheMiddleware(): void
    {
        $kernel = $this->newKernelWithRoutes();
        $events = [];
        foreach ([KernelEvents::CONTROLLER, KernelEvents::CONTROLLER_ARGUMENTS, KernelEvents::RESPONSE] as $name) {
            $kernel->getEventDispatcher()->addListener($name, function ($event) use (&$events, $name) {
                $events[$name] = $event->getRequest()->attributes->get('_route');
            });
        }
        // As the listener of the #[Cache] attribute does
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::CONTROLLER_ARGUMENTS,
            fn ($event) => $event->getRequest()->attributes->set('_added', 'value')
        );
        $added = null;
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::RESPONSE,
            function ($event) use (&$added) {
                $added = $event->getRequest()->attributes->get('_added');
            }
        );

        $response = $kernel->handle(SymfonyRequest::create('/symfony/5'));

        self::assertSame('5 from middleware', $response->getContent());
        self::assertSame('yes', $response->headers->get('X-Middleware'));
        self::assertSame('value', $added);
        self::assertSame(['kernel.controller', 'kernel.controller_arguments', 'kernel.response'], array_keys($events));
        self::assertSame(['symfony'], array_values(array_unique($events)));
        self::assertNull($kernel->getRequestStack()->getCurrentRequest());
    }

    public function testByticRoutesReachTheActionDispatcher(): void
    {
        $response = $this->newKernelWithRoutes()->handle(SymfonyRequest::create('/bytic'));

        self::assertSame('action dispatcher', $response->getContent());
        self::assertSame('yes', $response->headers->get('X-Middleware'));
    }

    public function testResponseObjectOfTheControllerIsKept(): void
    {
        $response = $this->newKernelWithRoutes()->handle(SymfonyRequest::create('/stream'));

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame('yes', $response->headers->get('X-Middleware'));
        self::assertCount(2, $response->headers->getCookies());
    }

    public function testViewEventTurnsControllerResultsIntoResponses(): void
    {
        $kernel = $this->newKernelWithRoutes();
        $kernel->getEventDispatcher()->addListener(KernelEvents::VIEW, function (ViewEvent $event) {
            $event->setResponse(new Response(implode(',', $event->getControllerResult())));
        });

        self::assertSame('a,b', $kernel->handle(SymfonyRequest::create('/view'))->getContent());
    }

    public function testControllerWithoutResponseFails(): void
    {
        $this->expectException(ControllerDoesNotReturnResponseException::class);
        $this->newKernelWithRoutes()->handle(SymfonyRequest::create('/view'), Kernel::MAIN_REQUEST, false);
    }

    public function testSubRequestWithControllerSkipsTheMiddleware(): void
    {
        $request = \Nip\Http\Request::create('/fragment');
        $request->attributes->set('_controller', fn () => new Response('fragment'));

        $response = $this->newKernelWithRoutes()->handle($request, Kernel::SUB_REQUEST);

        self::assertSame('fragment', $response->getContent());
        self::assertFalse($response->headers->has('X-Middleware'));
    }

    public function testKernelCallsTheControllersOfTheDispatcher(): void
    {
        $controller = new class () {
            public array $calls = [];

            public function show(string $id)
            {
            }

            public function callAction($method, $parameters = [])
            {
                $this->calls[] = [$method, $parameters];

                return new Response('called');
            }
        };
        $kernel = $this->newKernelWithRoutes();
        $kernel->getApplication()->share(
            ActionDispatcherMiddleware::class,
            new class ($controller) implements MiddlewareInterface {
                private ?\Closure $caller = null;

                public function __construct(private object $controller)
                {
                }

                public function withControllerCaller(\Closure $caller): static
                {
                    $middleware = clone $this;
                    $middleware->caller = $caller;

                    return $middleware;
                }

                public function process(
                    ServerRequestInterface $request,
                    RequestHandlerInterface $handler
                ): ResponseInterface {
                    return ($this->caller)([$this->controller, 'show'], $request);
                }
            }
        );
        $event = null;
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::CONTROLLER,
            function (ControllerEvent $e) use (&$event) {
                $event = $e;
            }
        );

        $response = $kernel->handle(SymfonyRequest::create('/bytic'));

        self::assertSame('called', $response->getContent());
        self::assertSame('yes', $response->headers->get('X-Middleware'));
        self::assertSame([['show', ['7']]], $controller->calls);
        self::assertSame([$controller, 'show'], $event->getController());
    }

    public function testMethodThatIsNotAnActionIsNotFound(): void
    {
        $controller = new class () {
            public function acceptsAction(string $method): bool
            {
                return $method === 'show';
            }

            public function callAction($method, $parameters = [])
            {
                return new Response('called');
            }

            public function show(string $id)
            {
            }

            public function setLayout($layout)
            {
            }
        };
        $kernel = $this->newKernelWithRoutes();
        $request = fn (string $method) => SymfonyRequest::create('/any')->duplicate(
            attributes: ['_controller' => [$controller, $method], 'id' => '5']
        );

        $response = $kernel->handle($request('show'), Kernel::SUB_REQUEST, false);
        self::assertSame('called', $response->getContent());

        // Without the check this is an error about the missing argument $layout
        $this->expectException(NotFoundHttpException::class);
        $kernel->handle($request('setLayout'), Kernel::SUB_REQUEST, false);
    }

    /**
     * @dataProvider dataLoggers
     */
    #[DataProvider('dataLoggers')]
    public function testExceptionIsReported(string $id): void
    {
        $app = new Application();
        $logger = new class () extends AbstractLogger {
            public array $messages = [];

            public function log($level, $message, array $context = []): void
            {
                $this->messages[] = $level . ': ' . strtok((string) $message, "\n");
            }
        };
        $kernel = $this->newFailingKernel($app);
        $app->share($id, $logger);

        $kernel->handle(SymfonyRequest::create('/foo'));

        self::assertCount(1, $logger->messages);
        self::assertStringContainsString('failed', $logger->messages[0]);
    }

    public static function dataLoggers(): array
    {
        return [['log'], ['logger'], [LoggerInterface::class]];
    }

    public function testExceptionIsReportedWithoutALogger(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', $file);

        try {
            $response = $this->newFailingKernel(new Application())->handle(SymfonyRequest::create('/foo'));
            self::assertSame(500, $response->getStatusCode());
            self::assertStringContainsString('RuntimeException: failed', file_get_contents($file));
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($file);
        }
    }

    private function newFailingKernel(Application $app): Kernel
    {
        Container::setInstance($app->getContainer());
        \Nip\Container\Utility\Container::container(true);
        $app->share('config', new Config(['app' => ['debug' => false]]));
        $kernel = new Kernel($app, Mockery::mock(Router::class));
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::REQUEST,
            fn () => throw new \RuntimeException('failed')
        );

        return $kernel;
    }

    public function testForwardOfByticControllersIsASubRequest(): void
    {
        if (!method_exists(ForwardException::class, 'createSubRequest')) {
            self::markTestSkipped('Requires a bytic/dispatcher that forwards with sub-requests.');
        }

        $forwarded = \Nip\Http\Request::create('/bytic');
        $forwarded->attributes->set('_controller', fn () => new Response('forwarded'));
        $exception = new class ($forwarded) extends ForwardException {
            public function __construct(private $forwarded)
            {
                parent::__construct();
            }

            public function createSubRequest(\Nip\Http\Request $request, callable $current): \Nip\Http\Request
            {
                return $this->forwarded;
            }
        };
        $request = \Nip\Http\Request::create('/bytic');
        $request->attributes->set('_controller', fn () => throw $exception);

        $kernel = $this->newKernelWithRoutes();
        $types = [];
        $kernel->getEventDispatcher()->addListener(
            KernelEvents::RESPONSE,
            function (ResponseEvent $event) use (&$types) {
                $types[] = $event->isMainRequest();
            }
        );

        self::assertSame('forwarded', $kernel->handle($request)->getContent());
        self::assertSame([false, true], $types);
        self::assertSame($request, $kernel->getApplication()->get('request'));
    }

    private function newKernelWithRoutes(): Kernel
    {
        $routes = [
            '/bytic' => ['_route' => 'bytic', 'controller' => 'pages', 'id' => '7'],
            '/symfony/5' => ['_route' => 'symfony', 'id' => '5', '_controller' => function (SymfonyRequest $request, $id) {
                return new Response($id . ' from ' . $request->attributes->get('from'));
            }],
            '/view' => ['_route' => 'view', '_controller' => fn () => ['a', 'b']],
            '/stream' => ['_route' => 'stream', '_controller' => function () {
                $response = new StreamedResponse(fn () => print('streamed'));
                $response->headers->setCookie(Cookie::create('a', '1'));
                $response->headers->setCookie(Cookie::create('b', '2'));

                return $response;
            }],
        ];

        $app = new Application();
        $app->share(ActionDispatcherMiddleware::class, new class () implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return new PsrResponse(200, [], 'action dispatcher');
            }
        });
        $first = new class ($routes) implements MiddlewareInterface {
            public function __construct(private array $routes)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $request = $request->withAttribute('from', 'middleware');
                foreach ($this->routes[$request->getUri()->getPath()] as $name => $value) {
                    $request = $request->withAttribute($name, $value);
                }

                return $handler->handle($request)->withHeader('X-Middleware', 'yes');
            }
        };

        return new class ($app, Mockery::mock(Router::class), $first) extends Kernel {
            public function __construct($app, $router, $first)
            {
                parent::__construct($app, $router);
                $this->middleware = [$first, ActionDispatcherMiddleware::class];
            }
        };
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
