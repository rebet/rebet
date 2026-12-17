<?php

declare(strict_types=1);

namespace Rebet\Tools\Config;

use Rebet\Tools\Config\Exception\ConfigNotDefineException;
use Rebet\Tools\Exception\LogicException;
use Rebet\Tools\Reflection\DotAccessDelegator;
use Rebet\Tools\Utility\Arrays;
use Rebet\Tools\Utility\OverrideOption;

/**
 * Configurable Trait
 *
 * By implementing this trait, config can be used in the target class in the following form.
 *
 *   self::config('key');  // or static::config('key');
 *
 * Also, you can access the configuration settings from the outside as follows.
 *
 *   ConfigurableImplements::config('key');
 *
 * The above access is synonymous with the following code.
 *
 *   Config::get(ConfigurableImplements::class, 'key');
 *
 * Therefore, the default configuration settings implemented by this trait can be overwritten as follows.
 *
 *   Config::application([
 *       ConfigurableImplement::class => [
 *           'key' => 'new value'
 *       ]
 *   ]);
 *
 * @see Rebet\Tools\Config\Config
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
trait Configurable
{
    /**
     * Default config settings.
     * Define default settings of the library in each trait implemantion class.
     * Since the settings returned here are automatically classified into sections of the trait implementation class name,
     * Section specification is unnecessary.
     *
     * ex)
     * // Examples of definitions in classes related to databases
     * public static function defaultConfig() {
     *     return [
     *         'driver'   => 'mysql',
     *         'host'     => 'localhost',
     *         'port'     => 3306,
     *         'database' => null,
     *         'user'     => null,
     *     ];
     * }
     *
     * // Examples of definitions in classes related to date and time
     * public static function defaultConfig() {
     *     return [
     *         'default_format'   => 'Y-m-d H:i:s',
     *         'default_timezone' => Config::refer(Other::class, 'timezone', date_default_timezone_get() ?: 'UTC'),
     *     ];
     * }
     *
     * // Copy and overwrite new setting from specified class (this case will setting not be shared between specified class and own class)
     * public static function defaultConfig() {
     *     return static::copyConfigFrom(parent::class, [
     *         'default_format' => 'M d, Y g:i A',
     *         'new_key'        => 'new_value',
     *     ]);
     * }
     *
     * // Share the setting with specified class
     * public static function defaultConfig() {
     *     return static::shareConfigWith(parent::class, [
     *         'default_format' => 'Y-m-d',
     *     ]);
     * }
     *
     * @return array<string, mixed>|DotAccessDelegator
     */
    abstract public static function defaultConfig() ;

    /**
     * Get default config override options.
     * This method returns an empty setting (or parents setting) by default, so if you want to control the default override behavior you should override this method.
     * For example, if you are using the configInstantiate() method in your library, the setting should set REPLACE as the default behavior.
     * You should also define default settings so that application layer settings work naturally if the order of settings that require arrays affects behavior.
     *
     * @return array<string, mixed>
     */
    public static function defaultConfigOverrideOptions(): array
    {
        return ($parent = get_parent_class(static::class)) && method_exists($parent, 'defaultConfigOverrideOptions') ? $parent::defaultConfigOverrideOptions() : [] ;
    }

    /**
     * Copy and differentially override the default config setting from the given class (usually parent::class).
     *
     * Note:
     * Please be aware that it is the copy of the setting in the initial state that is inherited.
     * It means the setting change content of the parent class is not followed.
     * (The settings between subclass and parent class is completely different)
     *
     * @see self::shareConfigWith()
     *
     * @param  string               $class
     * @param  array<string, mixed> $diff  (default: [])
     * @return array<string, mixed>
     */
    protected static function copyConfigFrom(string $class, array $diff = []): array
    {
        return Arrays::override($class::defaultConfig(), $diff, $class::defaultConfigOverrideOptions(), OverrideOption::PREPEND);
    }

    /**
     * Share and differentially override the config setting with the given class (usually parent::class).
     *
     * Note:
     * It overrides the setting based on the final setting of the given class.
     * It means the upper layer settings of given class weaker than the diff settings.
     *
     * @see self::copyConfigFrom()
     *
     * @param  string               $class
     * @param  array<string, mixed> $diff  (default: [])
     * @return ConfigPromise
     */
    protected static function shareConfigWith(string $class, array $diff = []): ConfigPromise
    {
        return Config::promise(fn() => Arrays::override($class::config(), $diff, $class::defaultConfigOverrideOptions(), OverrideOption::PREPEND), false);
    }

    /**
     * Get the own configuration setting.
     * If blank is given as the key name, all configuration settings will be acquired.
     *
     * @param  string|null              $key      can contains dot notation (default: null)
     * @param  bool                     $required (default: true) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  mixed                    $default  (default: null)
     * @return mixed
     * @throws ConfigNotDefineException
     */
    public static function config(string|null $key = null, bool $required = true, $default = null)
    {
        return Config::get(static::class, $key, $required, $default);
    }

    /**
     * Create an instance from the own configuration settings using Reflector::instantiate().
     *
     * @see Rebet\Tools\Config\Config::instantiate()
     * @see Rebet\Tools\Reflection\Reflector::instantiate()
     *
     * @param  string                                $key      can contains dot notation
     * @param  bool                                  $required (default: true) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  mixed                                 $default  (default: null)
     * @param  bool                                  $callable true if the callable definition is returned as it is (default: false)
     * @param  class-string|array<class-string>|null $expect   the class/interface name(s) that the instance must be one of (default: null for no check)
     * @return mixed
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    protected static function configInstantiate(string $key, bool $required = true, $default = null, bool $callable = false, array|string|null $expect = null)
    {
        return Config::instantiate(static::class, $key, $required, $default, $callable, $expect);
    }

    /**
     * Create the list of the instances from the own configuration settings using Reflector::instantiate().
     *
     * @see Rebet\Tools\Config\Config::instantiateList()
     *
     * @param  string                                $key      can contains dot notation
     * @param  bool                                  $required (default: false) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  bool                                  $callable true if the callable definition is used as it is (default: false)
     * @param  class-string|array<class-string>|null $expect   the class/interface name(s) that each instance must be one of (default: null for no check)
     * @return array<int, mixed>
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    protected static function configInstantiateList(string $key, bool $required = false, bool $callable = false, array|string|null $expect = null): array
    {
        return Config::instantiateList(static::class, $key, $required, $callable, $expect);
    }

    /**
     * Create the map of the instances from the own configuration settings using Reflector::instantiate().
     *
     * @see Rebet\Tools\Config\Config::instantiateMap()
     *
     * @param  string                                $key      can contains dot notation
     * @param  bool                                  $required (default: false) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  bool                                  $callable true if the callable definition is used as it is (default: false)
     * @param  class-string|array<class-string>|null $expect   the class/interface name(s) that each instance must be one of (default: null for no check)
     * @return array<int|string, mixed>
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    protected static function configInstantiateMap(string $key, bool $required = false, bool $callable = false, array|string|null $expect = null): array
    {
        return Config::instantiateMap(static::class, $key, $required, $callable, $expect);
    }

    /**
     * Update own configuration settings by given config.
     * This method adds the configuration setting of the runtime layer.
     *
     * @param array<string, mixed> $config
     */
    protected static function setConfig(array $config): void
    {
        Config::runtime([static::class => $config]);
    }

    /**
     * It clears own configuration setting.
     *
     * @param string ...$layers (default: all layers)
     */
    protected static function clearConfig(string ...$layers): void
    {
        Config::reset(static::class, ...$layers);
    }
}
