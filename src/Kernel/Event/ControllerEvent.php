<?php

namespace Nip\Http\Kernel\Event;

use Symfony\Component\HttpKernel\Event\ControllerEvent as SymfonyControllerEvent;

class_alias(SymfonyControllerEvent::class, ControllerEvent::class);

if (false) {
    /**
     * Another name for Symfony's event, so that the same listeners work with ByTIC and with Symfony bundles.
     *
     * @see SymfonyControllerEvent
     */
    class ControllerEvent extends SymfonyControllerEvent
    {
    }
}
