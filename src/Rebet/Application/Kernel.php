<?php

declare(strict_types=1);

namespace Rebet\Application;

use Rebet\Application\Bootstrap\Bootstrapper;
use Rebet\Http\Response;
use Rebet\Tools\Reflection\Reflector;

/**
 * Kernel Class
 *
 * @template I
 * @template R
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
abstract class Kernel
{
    /**
     * Application structure definition
     *
     * @var Structure
     */
    protected Structure $structure;

    /**
     * The channel name
     *
     * @var string
     */
    protected string $channel;

    /**
     * The bootstrappers (the instantiation definitions of Bootstrapper) for this kernel.
     *
     * @var array<int, mixed>
     */
    protected array $bootstrappers;

    /**
     * Create the application kernel
     *
     * @param Structure              $structure
     * @param string                 $channel
     * @param array<int, mixed>|null $bootstrappers the instantiation definitions of Bootstrapper that run in order (default: null for static::defaultBootstrappers())
     */
    public function __construct(Structure $structure, string $channel, array|null $bootstrappers = null)
    {
        $this->structure     = $structure;
        $this->channel       = $channel;
        $this->bootstrappers = $bootstrappers ?? static::defaultBootstrappers();
    }

    /**
     * Get application structure definition
     *
     * @return Structure
     */
    public function structure(): Structure
    {
        return $this->structure;
    }

    /**
     * Get application channel name.
     *
     * @return string
     */
    public function channel(): string
    {
        return $this->channel;
    }

    /**
     * Get the default bootstrappers for this kernel that are used when the bootstrappers are not given to the constructor.
     * If you want to change the default bootstrappers of your application kernel, override this method.
     *
     *   ex)
     *   protected static function defaultBootstrappers(): array
     *   {
     *       return [...parent::defaultBootstrappers(), YourBootstrapper::class];
     *   }
     *
     * NOTE: Each bootstrapper is instantiated just before it bootstraps (see bootstrap()),
     *       so that the constructor of the bootstrapper can use the result of the previous bootstrappers (e.g. env vars, application configuration).
     *
     * @return array<int, mixed> the instantiation definitions of Bootstrapper (class name, [class name, ...args], closure, instance and so on, see Reflector::instantiate())
     */
    abstract protected static function defaultBootstrappers(): array;

    /**
     * Get the bootstrappers for this kernel.
     *
     * @return array<int, mixed> the instantiation definitions of Bootstrapper (see Reflector::instantiate())
     */
    protected function bootstrappers(): array
    {
        return $this->bootstrappers;
    }

    /**
     * Execute bootstrap processes.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        foreach ($this->bootstrappers() as $bootstrapper) {
            Reflector::instantiate($bootstrapper)->bootstrap($this);
        }
    }

    /**
     * Handle the given input data.
     *
     * @param  I|null $input (default: null)
     * @return R
     */
    abstract public function handle($input = null);

    /**
     * Run an action/command by name.
     *
     * @param  string               $action
     * @param  array<string, mixed> $parameters (default: [])
     * @return R
     */
    abstract public function call(string $action, array $parameters = []);

    /**
     * Terminate the application.
     *
     * @return void
     */
    abstract public function terminate(): void;

    /**
     * Get exception handler.
     *
     * @return ExceptionHandler<I, R>
     */
    abstract public function exceptionHandler(): ExceptionHandler;

    /**
     * Report an uncaught exception then display fallback pages(console messages).
     *
     * @param  \Throwable $e
     * @return int        error code for exit()
     */
    abstract public function fallback(\Throwable $e): int;

    /**
     * Report an uncaught exception.
     * Just only report, this function do not response and display result.
     *
     * @param  \Throwable $e
     * @return void
     */
    abstract public function report(\Throwable $e): void;
}
