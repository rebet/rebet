<?php

declare(strict_types=1);

namespace App\Http;

use Override;
use Rebet\Application\Bootstrap\EmailValidatorEnable;
use Rebet\Application\Bootstrap\HandleExceptions;
use Rebet\Application\Bootstrap\LetterpressTagCustomizer;
use Rebet\Application\Bootstrap\LoadApplicationConfiguration;
use Rebet\Application\Bootstrap\LoadEnvironmentVariables;
use Rebet\Application\Bootstrap\LoadRoutingConfiguration;
use Rebet\Application\Bootstrap\PropertiesMaskingConfiguration;
use Rebet\Application\Http\WebKernel;

/**
 * Web Kernel Class For {! $code_name !} Application
 *
 * NOTE: If we want to change WEB Kernel, we can do it by override methods of this class.
 */
class AppWebKernel extends WebKernel
{
    /**
     * Get the default bootstrappers for our application WEB kernel.
     *
     * Here you may define the bootstrap processes that run, in order, before the WEB kernel starts handling.
     * Each bootstrapper is the instantiation definition of Rebet\Application\Bootstrap\Bootstrapper
     * (class name, [class name, 'arg' => value, ...], closure and so on, see Reflector::instantiate()),
     * and it is instantiated just before it bootstraps.
     *
     * NOTE: Bootstrappers run in the order listed here, and some of the preinstalled ones depend on an earlier one
     *       having already run (ex, 'LoadApplicationConfiguration' expects env vars to be available, so it must run
     *       after 'LoadEnvironmentVariables').
     *
     * Preinstalled Bootstrappers (in order, same as parent::defaultBootstrappers()):
     *  - Rebet\Application\Bootstrap\LoadEnvironmentVariables::class
     *  - [Rebet\Application\Bootstrap\PropertiesMaskingConfiguration::class, 'masks' => ['password', 'password_confirm']]
     *  - Rebet\Application\Bootstrap\LoadApplicationConfiguration::class
     *  - Rebet\Application\Bootstrap\LoadRoutingConfiguration::class
     *  - Rebet\Application\Bootstrap\HandleExceptions::class
     *  - Rebet\Application\Bootstrap\LetterpressTagCustomizer::class
     *  - Rebet\Application\Bootstrap\EmailValidatorEnable::class
     *
     * @return array<int, mixed>
     */
    #[Override]
    protected static function defaultBootstrappers(): array
    {
        return [
            // --- You can add/change/remove only what you need for your application specific bootstrap process ---
            LoadEnvironmentVariables::class,
            [PropertiesMaskingConfiguration::class, 'masks' => ['password', 'password_confirm']],
            LoadApplicationConfiguration::class,
            LoadRoutingConfiguration::class,
            HandleExceptions::class,
            LetterpressTagCustomizer::class,
            EmailValidatorEnable::class,
        ];
    }

    /**
     * Get our application exception handler for WEB.
     *
     * @return AppWebExceptionHandler
     */
    #[Override]
    public function exceptionHandler(): AppWebExceptionHandler
    {
        return new AppWebExceptionHandler();
    }
}
