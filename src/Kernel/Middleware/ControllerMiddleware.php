<?php

namespace Nip\Http\Kernel\Middleware;

use Closure;
use Nip\Http\ServerMiddleware\Middlewares\ServerMiddlewareInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Calls the controller of routes that have a "_controller", as Symfony routes do.
 * Other requests go on to the ByTIC action dispatcher.
 */
class ControllerMiddleware implements ServerMiddlewareInterface
{
    /**
     * @param Closure(ServerRequestInterface): ResponseInterface $callController
     */
    public function __construct(private Closure $callController)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getAttribute('_controller') === null) {
            return $handler->handle($request);
        }

        return ($this->callController)($request);
    }
}
