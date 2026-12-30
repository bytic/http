<?php

namespace Nip\Http\Kernel\Controller;

use Psr\Container\ContainerInterface;
use ReflectionFunctionAbstract;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver as SymfonyArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolverInterface;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadataFactory;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadataFactoryInterface;

/**
 * ArgumentResolver
 *
 * Resolves controller arguments from the request with Symfony's ArgumentResolver,
 * which is final and cannot be extended.
 */
class ArgumentResolver implements ArgumentResolverInterface
{
    private SymfonyArgumentResolver $resolver;

    protected ?ContainerInterface $container;

    /**
     * Constructor.
     *
     * @param ArgumentMetadataFactoryInterface|null $argumentMetadataFactory
     * @param iterable<ValueResolverInterface> $argumentValueResolvers
     * @param ContainerInterface|null $container
     */
    public function __construct(
        ?ArgumentMetadataFactoryInterface $argumentMetadataFactory = null,
        iterable $argumentValueResolvers = [],
        ?ContainerInterface $container = null
    ) {
        $this->resolver = new SymfonyArgumentResolver(
            $argumentMetadataFactory ?? new ArgumentMetadataFactory(),
            $argumentValueResolvers
        );

        $this->container = $container;
    }

    /**
     * Returns the arguments to pass to the controller.
     *
     * @param Request $request A Request instance
     * @param callable $controller A PHP callable
     * @param ReflectionFunctionAbstract|null $reflector
     *
     * @return array An array of arguments to pass to the controller
     */
    public function getArguments(
        Request $request,
        callable $controller,
        ?ReflectionFunctionAbstract $reflector = null
    ): array {
        return $this->resolver->getArguments($request, $controller, $reflector);
    }

    /**
     * Get the container instance.
     *
     * @return ContainerInterface|null
     */
    public function getContainer(): ?ContainerInterface
    {
        return $this->container;
    }

    /**
     * Set the container instance.
     *
     * @param ContainerInterface $container
     * @return $this
     */
    public function setContainer(ContainerInterface $container)
    {
        $this->container = $container;

        return $this;
    }
}
