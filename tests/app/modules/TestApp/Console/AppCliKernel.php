<?php

declare(strict_types=1);

namespace TestApp\Console;

use Override;
use Rebet\Application\Bootstrap\EmailValidatorEnable;
use Rebet\Application\Bootstrap\HandleExceptions;
use Rebet\Application\Bootstrap\LetterpressTagCustomizer;
use Rebet\Application\Bootstrap\LoadApplicationConfiguration;
use Rebet\Application\Bootstrap\LoadEnvironmentVariables;
use Rebet\Application\Bootstrap\PropertiesMaskingConfiguration;
use Rebet\Application\Console\CliKernel;

/**
 * AppCliKernel For Unit Tests
 */
class AppCliKernel extends CliKernel
{
    #[Override]
    public function bootstrap(): void
    {
        parent::bootstrap();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    protected static function defaultBootstrappers(): array
    {
        return [
            LoadEnvironmentVariables::class,
            [PropertiesMaskingConfiguration::class, 'masks' => ['password', 'password_confirm']],
            LoadApplicationConfiguration::class,
            HandleExceptions::class,
            LetterpressTagCustomizer::class,
            EmailValidatorEnable::class,
        ];
    }

    #[Override]
    public function exceptionHandler(): AppCliExceptionHandler
    {
        return new AppCliExceptionHandler($this->output);
    }
}
