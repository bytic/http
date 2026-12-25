<?php

namespace Nip\Http\Kernel\Traits;

use Nip\Http\Kernel\KernelEvents;
use Nip\Http\Response\PsrResponseBridge;
use Nip\Http\Utility\Request as RequestUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\ControllerDoesNotReturnResponseException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Calls Symfony controllers with the same events as Symfony's HttpKernel.
 */
trait CallsControllers
{
    use HasControllerResolver;

    private ?PsrResponseBridge $responseBridge = null;

    protected function getResponseBridge(): PsrResponseBridge
    {
        return $this->responseBridge ??= new PsrResponseBridge();
    }

    /**
     * Calls the controller at the end of the middleware stack.
     */
    protected function callControllerFromMiddleware(
        ServerRequestInterface $psrRequest,
        Request $original,
        int $type
    ): ResponseInterface {
        $request = RequestUtility::ensureSymfony($psrRequest);
        if ($request === $original) {
            return $this->getResponseBridge()->toPsr($this->callController($request, $type));
        }

        // Middleware may pass on a copy of the request. The listeners of the
        // response still get the original one, so it needs the route too.
        $original->attributes->add($request->attributes->all());
        $this->popRequest();
        $this->pushRequest($request);
        try {
            return $this->getResponseBridge()->toPsr($this->callController($request, $type));
        } finally {
            $this->popRequest();
            $this->pushRequest($original);
        }
    }

    protected function callController(Request $request, int $type): Response
    {
        $controller = $this->getControllerResolver()->getController($request);
        if ($controller === false) {
            throw new NotFoundHttpException(
                sprintf('Unable to find the controller for path "%s".', $request->getPathInfo())
            );
        }

        $event = new ControllerEvent($this, $controller, $request, $type);
        $this->dispatchEvent($event, KernelEvents::CONTROLLER);
        $controller = $event->getController();

        $arguments = $this->getArgumentResolver()->getArguments(
            $request,
            $controller,
            $event->getControllerReflector()
        );
        $event = new ControllerArgumentsEvent($this, $event, $arguments, $request, $type);
        $this->dispatchEvent($event, KernelEvents::CONTROLLER_ARGUMENTS);
        $controller = $event->getController();

        $result = $controller(...$event->getArguments());
        if ($result instanceof Response) {
            return $result;
        }

        $viewEvent = new ViewEvent($this, $request, $type, $result, $event);
        $this->dispatchEvent($viewEvent, KernelEvents::VIEW);
        if ($viewEvent->hasResponse()) {
            return $viewEvent->getResponse();
        }

        throw new ControllerDoesNotReturnResponseException(
            sprintf(
                'The controller must return a "%s" object but it returned %s.',
                Response::class,
                get_debug_type($result)
            ),
            $controller,
            __FILE__,
            __LINE__
        );
    }
}
