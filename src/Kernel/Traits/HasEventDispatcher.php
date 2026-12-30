<?php

namespace Nip\Http\Kernel\Traits;

use Nip\Http\Kernel\Event\ControllerEvent;
use Nip\Http\Kernel\Event\ExceptionEvent;
use Nip\Http\Kernel\Event\FinishRequestEvent;
use Nip\Http\Kernel\Event\KernelEvent;
use Nip\Http\Kernel\Event\RequestEvent;
use Nip\Http\Kernel\Event\ResponseEvent;
use Nip\Http\Kernel\Event\TerminateEvent;
use Nip\Http\Kernel\Event\ViewEvent;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Adds event dispatching capabilities to the kernel
 */
trait HasEventDispatcher
{
    /**
     * @var EventDispatcherInterface|null
     */
    protected $eventDispatcher;

    /**
     * Get the event dispatcher instance.
     *
     * @return EventDispatcherInterface
     */
    public function getEventDispatcher(): EventDispatcherInterface
    {
        if ($this->eventDispatcher === null) {
            $this->eventDispatcher = $this->createEventDispatcher();
        }

        return $this->eventDispatcher;
    }

    /**
     * Set the event dispatcher instance.
     *
     * @param EventDispatcherInterface $dispatcher
     * @return $this
     */
    public function setEventDispatcher(EventDispatcherInterface $dispatcher)
    {
        $this->eventDispatcher = $dispatcher;

        return $this;
    }

    /**
     * Create the event dispatcher instance.
     *
     * The dispatcher of the container is used when there is one, so that the
     * listeners of ByTIC packages and Symfony bundles are called.
     *
     * This method can be overridden to use a custom event dispatcher
     * or to configure the dispatcher (e.g., add subscribers).
     *
     * @return EventDispatcherInterface
     */
    protected function createEventDispatcher(): EventDispatcherInterface
    {
        $container = method_exists($this, 'getContainer') ? $this->getContainer() : null;
        $dispatcher = $container !== null && $container->has('event_dispatcher')
            ? $container->get('event_dispatcher')
            : new EventDispatcher();

        // Register any boot subscribers
        $this->registerEventSubscribers($dispatcher);

        return $dispatcher;
    }

    /**
     * Register event subscribers.
     *
     * Override this method in your kernel to register custom event subscribers.
     *
     * @param EventDispatcherInterface $dispatcher
     */
    protected function registerEventSubscribers(EventDispatcherInterface $dispatcher): void
    {
        // Override in child classes to register subscribers
    }

    /**
     * PHP does not autoload the types of parameters, so the ByTIC names of the
     * events must be known before a listener that uses them is called.
     */
    private function loadEventAliases(): void
    {
        foreach (
            [
                KernelEvent::class,
                RequestEvent::class,
                ControllerEvent::class,
                ViewEvent::class,
                ResponseEvent::class,
                ExceptionEvent::class,
                FinishRequestEvent::class,
                TerminateEvent::class,
            ] as $class
        ) {
            class_exists($class);
        }
    }

    /**
     * Dispatch an event to all registered listeners.
     *
     * @param Event $event The event to pass to the listeners
     * @param string|null $eventName The name of the event to dispatch
     * @return Event
     */
    protected function dispatchEvent(Event $event, ?string $eventName = null): Event
    {
        $this->loadEventAliases();

        return $this->getEventDispatcher()->dispatch($event, $eventName);
    }
}
