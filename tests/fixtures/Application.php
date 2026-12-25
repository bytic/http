<?php

namespace Nip\Http\Tests\Fixtures;

use Nip\Application\ApplicationInterface;
use Nip\Container\Container;

/**
 * The parts of the application that the kernel relies on.
 */
class Application implements ApplicationInterface
{
    public bool $terminated = false;

    private Container $container;

    public function __construct()
    {
        $this->container = new Container();
    }

    public function getContainer(): Container
    {
        return $this->container;
    }

    public function share($alias, $concrete = null): void
    {
        $this->container->share($alias, $concrete);
    }

    public function get($alias)
    {
        return $this->container->get($alias);
    }

    public function terminate(): void
    {
        $this->terminated = true;
    }
}
