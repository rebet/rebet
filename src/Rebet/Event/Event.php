<?php

declare(strict_types=1);

namespace Rebet\Event;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Rebet\Tools\Config\Config;
use Rebet\Tools\Config\Configurable;
use Rebet\Tools\Exception\LogicException;
use Rebet\Tools\Reflection\Reflector;

/**
 * Event Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class Event
{
    use Configurable;

    /**
     * {@inheritDoc}
     * @see https://github.com/rebet/rebet/blob/master/skeltons/app/config/event.lp.php
     */
    #[Override]
    public static function defaultConfig()
    {
        return [
            'listeners' => [], // @rebet-instantiable list
        ];
    }

    /**
     * The compiled listeners.
     *
     * @var array<string, array<int, mixed>>|null [event => [listener, ...]]
     */
    protected static $listeners = null;

    /**
     * The PSR-14 EventDispatcherInterface adapter instance.
     *
     * @var EventDispatcherInterface|null
     */
    protected static EventDispatcherInterface|null $psr_adapter = null;

    /**
     * Get the PSR-14 EventDispatcherInterface adapter instance.
     *
     * @return EventDispatcherInterface
     */
    public static function psrDispatcher(): EventDispatcherInterface
    {
        if (static::$psr_adapter !== null) {
            return static::$psr_adapter;
        }

        return static::$psr_adapter = new class implements EventDispatcherInterface {
            #[Override]
            public function dispatch(object $event)
            {
                Event::dispatch($event);
                return $event;
            }
        };
    }

    /**
     * No instantiation
     */
    private function __construct() {}

    /**
     * Reset the compiled listeners.
     *
     * @return void
     */
    public static function reset(): void
    {
        Config::reset(static::class);
        static::$listeners = null;
    }

    /**
     * Add event listener.
     * An event listener must be the callable like function(EventClass $event) with type hinting of event class,
     * or the instantiation definition of the class that has handle(EventClass $event) method (see Reflector::instantiate()).
     *
     * @param  mixed $listeners
     * @return void
     */
    public static function listen($listeners): void
    {
        $listeners = is_array($listeners) ? $listeners : func_get_args() ;
        static::setConfig(['listeners>' => $listeners]);
        if (static::$listeners !== null) {
            foreach ($listeners as $listener) {
                [$event, $listener]          = static::resolve($listener);
                static::$listeners[$event][] = $listener;
            }
        }
    }

    /**
     * Dispatch the event to listeners.
     *
     * @param  mixed $event
     * @return void
     */
    public static function dispatch($event): void
    {
        static::compile();
        foreach (static::$listeners as $listen => $listeners) {
            if (!Reflector::typeOf($event, $listen)) {
                continue;
            }
            foreach ($listeners as $listener) {
                $listener($event);
            }
        }
    }

    /**
     * Compile the event listeners.
     *
     * @return void
     */
    protected static function compile(): void
    {
        if (static::$listeners !== null) {
            return;
        }

        static::$listeners = [];
        foreach (static::config('listeners', false, []) as $listener) {
            [$event, $listener]          = static::resolve($listener);
            static::$listeners[$event][] = $listener;
        }
    }

    /**
     * Resolve what event should be listened the given listener.
     *
     * @param  mixed                           $listener
     * @return array{0: string|null, 1: mixed} [event, listener]
     */
    protected static function resolve($listener): array
    {
        if (!is_callable($listener)) {
            $listener = Reflector::instantiate($listener);
        }
        if (\is_object($listener) && method_exists($listener, 'handle')) {
            $listener = $listener->handle(...); // NOTE: The handle() method is prior to __invoke() as same as Pipeline.
        }
        if (!is_callable($listener)) {
            throw new LogicException("Event listener " . get_debug_type($listener) . " must have 'handle' method or callable.");
        }
        return [Reflector::getParameterTypeHintOf($listener, 0), $listener];
    }
}
