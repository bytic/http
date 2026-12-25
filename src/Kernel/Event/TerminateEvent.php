<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\TerminateEvent as SymfonyTerminateEvent;

class_alias(SymfonyTerminateEvent::class, TerminateEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyTerminateEvent
     */
    class TerminateEvent extends SymfonyTerminateEvent
    {
    }
}
