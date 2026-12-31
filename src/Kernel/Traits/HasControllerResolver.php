<?php

namespace Nip\Http\Kernel\Traits;

use Nip\Http\Kernel\Controller\ArgumentResolver;
use Nip\Http\Kernel\Controller\ControllerResolver;
use Nip\Records\Symfony\HttpKernel\RecordValueResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver as SymfonyArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;

/**
 * Adds controller resolution capabilities to the kernel
 */
trait HasControllerResolver
{
    /**
     * @var ControllerResolverInterface|null
     */
    protected $controllerResolver;

    /**
     * @var ArgumentResolverInterface|null
     */
    protected $argumentResolver;

    /**
     * Get the controller resolver instance.
     *
     * @return ControllerResolverInterface
     */
    public function getControllerResolver(): ControllerResolverInterface
    {
        if ($this->controllerResolver === null) {
            $this->controllerResolver = $this->createControllerResolver();
        }

        return $this->controllerResolver;
    }

    /**
     * Set the controller resolver instance.
     *
     * @param ControllerResolverInterface $resolver
     * @return $this
     */
    public function setControllerResolver(ControllerResolverInterface $resolver)
    {
        $this->controllerResolver = $resolver;

        return $this;
    }

    /**
     * Get the argument resolver instance.
     *
     * @return ArgumentResolverInterface
     */
    public function getArgumentResolver(): ArgumentResolverInterface
    {
        if ($this->argumentResolver === null) {
            $this->argumentResolver = $this->createArgumentResolver();
        }

        return $this->argumentResolver;
    }

    /**
     * Set the argument resolver instance.
     *
     * @param ArgumentResolverInterface $resolver
     * @return $this
     */
    public function setArgumentResolver(ArgumentResolverInterface $resolver)
    {
        $this->argumentResolver = $resolver;

        return $this;
    }

    /**
     * Create a new controller resolver instance.
     *
     * @return ControllerResolverInterface
     */
    protected function createControllerResolver(): ControllerResolverInterface
    {
        return $this->getServiceOf('controller_resolver', ControllerResolverInterface::class)
            ?? new ControllerResolver();
    }

    /**
     * Create a new argument resolver instance.
     *
     * @return ArgumentResolverInterface
     */
    protected function createArgumentResolver(): ArgumentResolverInterface
    {
        $service = $this->getServiceOf('argument_resolver', ArgumentResolverInterface::class);
        if ($service !== null) {
            return $service;
        }

        $container = method_exists($this, 'getApplication')
            ? $this->getApplication()->getContainer()
            : null;

        // An empty list means Symfony's own resolvers
        $resolvers = [];
        if (class_exists(RecordValueResolver::class)) {
            // Loads the records of bytic/orm that a controller asks for
            $resolvers = [new RecordValueResolver(), ...SymfonyArgumentResolver::getDefaultArgumentValueResolvers()];
        }

        return new ArgumentResolver(null, $resolvers, $container);
    }

    /**
     * The service of FrameworkBundle, when it is available.
     */
    private function getServiceOf(string $id, string $type): ?object
    {
        $container = method_exists($this, 'getApplication') ? $this->getApplication()->getContainer() : null;
        if ($container === null || !$container->has($id)) {
            return null;
        }
        $service = $container->get($id);

        return $service instanceof $type ? $service : null;
    }

    /**
     * Resolve the controller from the request.
     *
     * @param Request $request
     * @return callable|false
     */
    protected function resolveController(Request $request): callable|false
    {
        return $this->getControllerResolver()->getController($request);
    }

    /**
     * Resolve the arguments for the controller.
     *
     * @param Request $request
     * @param callable $controller
     * @return array
     */
    protected function resolveArguments(Request $request, callable $controller): array
    {
        return $this->getArgumentResolver()->getArguments($request, $controller);
    }
}
