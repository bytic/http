<?php

namespace Nip\Http\Kernel;

use Nip\Application\ApplicationInterface;
use Nip\Dispatcher\ActionDispatcherMiddleware;
use Nip\Http\Kernel\Event\ExceptionEvent;
use Nip\Http\Kernel\Event\FinishRequestEvent;
use Nip\Http\Kernel\Event\RequestEvent;
use Nip\Http\Kernel\Event\ResponseEvent;
use Nip\Http\Kernel\Event\TerminateEvent;
use Nip\Http\Kernel\Middleware\ControllerMiddleware;
use Nip\Http\Request\PsrRequest;
use Nip\Http\Request\SymfonyRequest as BaseNipRequest;
use Nip\Request as NipRequest;
use Nip\Http\Utility\Request as RequestUtility;
use Nip\Http\ServerMiddleware\Dispatcher;
use Nip\Http\ServerMiddleware\Traits\HasServerMiddleware;
use Nip\Router\Middleware\RouteResolverMiddleware;
use Nip\Router\Router;
use Nip\Session\Middleware\StartSession;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Throwable;
use WeakMap;

/**
 * Class Kernel
 * @package Nip\Http\Kernel
 */
class Kernel implements KernelInterface, TerminableInterface
{
    use Traits\CallsControllers;
    use Traits\HandleExceptions;
    use Traits\HasApplication;
    use Traits\HasEventDispatcher;
    use Traits\HasRequestStack;

    use HasServerMiddleware;

    /**
     * The router instance.
     *
     * @var Router
     */
    protected $router;

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [];

    /**
     * The application's route middleware.
     *
     * @var array
     */
    protected $routeMiddleware = [];

    /**
     * ByTIC requests built from plain Symfony ones, so that terminate()
     * works with the same request as handle().
     *
     * @var WeakMap<SymfonyRequest, NipRequest>|null
     */
    private ?WeakMap $convertedRequests = null;

    /**
     * Create a new HTTP kernel instance.
     *
     * @param ApplicationInterface $app
     * @param Router $router
     */
    public function __construct(ApplicationInterface $app, Router $router)
    {
        $this->app = $app;
        $this->router = $router;

        $this->pushMiddleware(StartSession::class);
        $this->pushMiddleware(RouteResolverMiddleware::class);
        $this->pushMiddleware(ActionDispatcherMiddleware::class);
    }

    /**
     * Get the route middleware groups.
     *
     * @return array
     */
    public function getMiddlewareGroups(): array
    {
        return $this->middlewareGroups;
    }

    /**
     * Register a middleware group.
     *
     * @param string $name
     * @param array $middleware
     * @return $this
     */
    public function middlewareGroup(string $name, array $middleware)
    {
        $this->middlewareGroups[$name] = $middleware;

        return $this;
    }

    /**
     * Get the route middleware.
     *
     * @return array
     */
    public function getRouteMiddleware(): array
    {
        return $this->routeMiddleware;
    }

    /**
     * Register a route middleware.
     *
     * @param string $name
     * @param string $middleware
     * @return $this
     */
    public function routeMiddleware(string $name, string $middleware)
    {
        $this->routeMiddleware[$name] = $middleware;

        return $this;
    }

    /**
     * Get a middleware instance by name.
     *
     * @param string $name
     * @return string|null
     */
    public function getMiddleware(string $name): ?string
    {
        return $this->routeMiddleware[$name] ?? null;
    }

    /**
     * Get the middleware instances for a group.
     *
     * @param string $group
     * @return array
     */
    public function getMiddlewareGroup(string $group): array
    {
        return $this->middlewareGroups[$group] ?? [];
    }

    /**
     * Handle an incoming HTTP request.
     *
     * @param SymfonyRequest $request
     * @param int $type
     * @param bool $catch Whether to turn exceptions into a response
     * @return Response
     * @throws Throwable When $catch is false
     */
    public function handle(
        SymfonyRequest $request,
        int $type = HttpKernelInterface::MAIN_REQUEST,
        bool $catch = true
    ): Response {
        $request = $this->prepareRequest($request, $type);

        // Push request to stack for tracking
        $this->pushRequest($request);

        try {
            $this->getApplication()->share('request', $request);

            // Dispatch REQUEST event (Symfony way)
            $event = new RequestEvent($this, $request, $type);
            $this->dispatchEvent($event, KernelEvents::REQUEST);

            // If a response was set during the REQUEST event, return it
            if ($event->hasResponse()) {
                return $this->filterResponse($event->getResponse(), $request, $type);
            }

            // Handle via middleware (backward compatible)
            $response = $this->handleRaw($request, $type);

            // Filter response through event system
            return $this->filterResponse($response, $request, $type);
        } catch (Throwable $e) {
            if (!$catch) {
                throw $e;
            }

            return $this->handleThrowable($e, $request, $type, $catch);
        } finally {
            // Dispatch FINISH_REQUEST event (Symfony way)
            $this->dispatchEvent(new FinishRequestEvent($this, $request, $type), KernelEvents::FINISH_REQUEST);

            // Pop request from stack
            $this->popRequest();
            $parent = $this->getCurrentRequest();
            if ($parent !== null) {
                $this->getApplication()->share('request', $parent);
            }
        }
    }

    /**
     * Front controllers built on symfony/runtime pass a plain HttpFoundation
     * request, while controllers and exception rendering need a ByTIC one.
     */
    protected function prepareRequest(SymfonyRequest $request, int $type = self::MAIN_REQUEST): SymfonyRequest
    {
        if ($request instanceof BaseNipRequest) {
            return $request;
        }

        $this->convertedRequests ??= new WeakMap();
        if (!isset($this->convertedRequests[$request])) {
            $this->convertedRequests[$request] = NipRequest::createFromBase($request);
        }
        $converted = $this->convertedRequests[$request];

        if ($type === self::MAIN_REQUEST) {
            NipRequest::instance($converted);
        }

        return $converted;
    }

    /**
     * Handles a request to convert it to a response.
     *
     * @param Request $request A Request instance
     * @param int $type The type of the request
     *
     * @return Response A Response instance
     *
     * @throws \LogicException       If one of the listener does not behave as expected
     * @throws NotFoundHttpException When controller cannot be found
     */
    protected function handleRaw(Request $request, $type = self::MAIN_REQUEST)
    {
        $symfonyRequest = RequestUtility::ensureSymfony($request);
        if ($symfonyRequest->attributes->has('_controller')) {
            // The controller is already known, as in sub-requests made by Symfony bundles
            return $this->callController($symfonyRequest, $type);
        }

        $psrRequest = new PsrRequest($symfonyRequest, false);
        $psrResponse = (new Dispatcher($this->middlewareFor($symfonyRequest, $type), $this->getApplication()->getContainer()))
            ->dispatch($psrRequest);

        if ($psrResponse instanceof Response) {
            return $psrResponse;
        }

        return $this->getResponseBridge()->toSymfony($psrResponse)
            ?? (new HttpFoundationFactory())->createResponse($psrResponse);
    }

    /**
     * Adds the call to Symfony controllers just before the ByTIC action dispatcher,
     * so that both kinds of routes go through the same middleware.
     */
    private function middlewareFor(Request $request, int $type): array
    {
        $middleware = $this->middleware;
        foreach (array_values($middleware) as $position => $item) {
            if ($item !== ActionDispatcherMiddleware::class && !is_a($item, ActionDispatcherMiddleware::class, true)) {
                continue;
            }

            $controllers = new ControllerMiddleware(
                fn (ServerRequestInterface $psr) => $this->callControllerFromMiddleware($psr, $request, $type)
            );
            $actions = $this->prepareActionDispatcher($item, $request, $type);
            array_splice($middleware, $position, 1, [$controllers, $actions]);
            break;
        }

        return $middleware;
    }

    /**
     * The dispatcher finds the ByTIC controller, and this kernel calls it. Older
     * versions of bytic/dispatcher do both.
     */
    private function prepareActionDispatcher(mixed $middleware, Request $request, int $type): mixed
    {
        $container = $this->getApplication()->getContainer();
        if (is_string($middleware) && $container !== null) {
            $middleware = $container->get($middleware);
        }
        if (!is_object($middleware) || !method_exists($middleware, 'withControllerCaller')) {
            return $middleware;
        }

        return $middleware->withControllerCaller(
            fn (callable $controller, ServerRequestInterface $psr)
                => $this->callControllerFromMiddleware($psr, $request, $type, $controller)
        );
    }

    /**
     * Terminates the request/response cycle.
     *
     * Should be called after sending the response to the client.
     *
     * @param Request $request
     * @param Response $response
     */
    public function terminate(Request $request, Response $response): void
    {
        $request = $this->convertedRequests[$request] ?? $request;

        // Dispatch TERMINATE event (Symfony way)
        $event = new TerminateEvent($this, $request, $response);
        $this->dispatchEvent($event, KernelEvents::TERMINATE);

        // Terminate middleware (backward compatible)
        $this->terminateMiddleware($request, $response);

        // Terminate application
        $this->getApplication()->terminate();
    }

    /**
     * Filters a Response object.
     *
     * @param Response $response
     * @param Request $request
     * @param int $type
     * @return Response
     */
    protected function filterResponse(Response $response, Request $request, int $type): Response
    {
        // Dispatch RESPONSE event (Symfony way)
        $event = new ResponseEvent($this, $request, $type, $response);
        $this->dispatchEvent($event, KernelEvents::RESPONSE);

        return $event->getResponse();
    }

    /**
     * Handles a throwable by trying to convert it to a Response.
     *
     * @param Throwable $e
     * @param Request $request
     * @param int $type
     * @param bool $catch
     * @return Response
     * @throws Throwable
     */
    protected function handleThrowable(Throwable $e, Request $request, int $type, bool $catch): Response
    {
        // Dispatch EXCEPTION event (Symfony way)
        $event = new ExceptionEvent($this, $request, $type, $e);
        $this->dispatchEvent($event, KernelEvents::EXCEPTION);

        // If a response was set during the EXCEPTION event, return it
        if ($event->hasResponse()) {
            return $this->filterResponse($event->getResponse(), $request, $type);
        }

        // If the exception was modified, use the new one
        $e = $event->getThrowable();

        // Report and render exception (backward compatible)
        $this->reportException($e);
        $response = $this->renderException($request, $e);

        return $this->filterResponse($response, $request, $type);
    }

    public function postRouting()
    {
    }
}
