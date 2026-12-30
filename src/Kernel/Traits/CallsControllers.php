<?php

namespace Nip\Http\Kernel\Traits;

use Nip\Dispatcher\Exceptions\ForwardException;
use Nip\Http\Kernel\KernelEvents;
use Nip\Http\Request\PsrRequest;
use Nip\Http\Response\PsrResponseBridge;
use Nip\Http\Utility\Request as RequestUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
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
        int $type,
        ?callable $controller = null
    ): ResponseInterface {
        $request = RequestUtility::ensureSymfony($psrRequest);
        if ($request === $original) {
            return $this->getResponseBridge()->toPsr($this->callController($request, $type, $controller));
        }

        // Middleware may pass on a copy of the request. The listeners of the response still
        // get the original one, so it needs the route and what the other listeners add.
        $original->attributes->add($request->attributes->all());
        $this->popRequest();
        $this->pushRequest($request);
        try {
            return $this->getResponseBridge()->toPsr($this->callController($request, $type, $controller));
        } finally {
            $original->attributes->add($request->attributes->all());
            $this->popRequest();
            $this->pushRequest($original);
        }
    }

    protected function callController(Request $request, int $type, ?callable $controller = null): Response
    {
        $controller ??= $this->getControllerResolver()->getController($request);
        if ($controller === false) {
            throw new NotFoundHttpException(
                sprintf('Unable to find the controller for path "%s".', $request->getPathInfo())
            );
        }

        $this->assertControllerAcceptsAction($controller, $request);

        $event = new ControllerEvent($this, $controller, $request, $type);
        $this->dispatchEvent($event, KernelEvents::CONTROLLER);
        if ($event->getController() !== $controller) {
            $controller = $event->getController();
            $this->assertControllerAcceptsAction($controller, $request);
        }

        $arguments = $this->getArgumentResolver()->getArguments(
            $request,
            $controller,
            $event->getControllerReflector()
        );
        $event = new ControllerArgumentsEvent($this, $event, $arguments, $request, $type);
        $this->dispatchEvent($event, KernelEvents::CONTROLLER_ARGUMENTS);
        $controller = $event->getController();

        try {
            $result = $this->invokeController($controller, $event->getArguments(), $request);
        } catch (ForwardException $exception) {
            if (!method_exists($exception, 'createSubRequest')) {
                throw $exception;
            }

            return $this->handle($exception->createSubRequest($request, $controller), self::SUB_REQUEST, false);
        }
        if ($result instanceof Response) {
            return $result;
        }
        if ($result instanceof ResponseInterface) {
            return (new HttpFoundationFactory())->createResponse($result);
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

    /**
     * The action can come from the URL. A method that is not an action has to give a 404,
     * and not an error about arguments that the request does not have.
     */
    private function assertControllerAcceptsAction(callable $controller, Request $request): void
    {
        if (!is_array($controller) || !is_object($controller[0]) || !method_exists($controller[0], 'acceptsAction')) {
            return;
        }

        if (!$controller[0]->acceptsAction((string) $controller[1])) {
            throw new NotFoundHttpException(
                sprintf('Unable to find the controller for path "%s".', $request->getPathInfo())
            );
        }
    }

    /**
     * ByTIC controllers run their own steps around the action, such as beforeAction().
     */
    private function invokeController(callable $controller, array $arguments, Request $request): mixed
    {
        if (!is_array($controller) || !is_object($controller[0]) || !method_exists($controller[0], 'callAction')) {
            return $controller(...$arguments);
        }

        [$instance, $method] = $controller;
        // The dispatcher has already set it, but Symfony routes can use these controllers too
        if (
            method_exists($instance, 'setRequest')
            && method_exists($instance, 'getRequest')
            && $instance->getRequest() === null
        ) {
            $instance->setRequest(new PsrRequest($request, false));
        }

        return $instance->callAction($method, $arguments);
    }
}
