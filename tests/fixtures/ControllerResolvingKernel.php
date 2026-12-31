<?php

namespace Nip\Http\Tests\Fixtures;

use Nip\Http\Kernel\Traits\HasControllerResolver;

/**
 * Resolves controllers without the services of FrameworkBundle.
 */
class ControllerResolvingKernel
{
    use HasControllerResolver;

    private function getServiceOf(string $id, string $type): ?object
    {
        return null;
    }
}
