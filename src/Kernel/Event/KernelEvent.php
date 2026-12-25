<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\KernelEvent as SymfonyKernelEvent;

class_alias(SymfonyKernelEvent::class, KernelEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyKernelEvent
     */
    class KernelEvent extends SymfonyKernelEvent
    {
    }
}
