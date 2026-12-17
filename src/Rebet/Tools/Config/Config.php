<?php

declare(strict_types=1);

namespace Rebet\Tools\Config;

use Rebet\Tools\Config\Exception\ConfigNotDefineException;
use Rebet\Tools\Exception\LogicException;
use Rebet\Tools\Reflection\DotAccessDelegator;
use Rebet\Tools\Reflection\Reflector;
use Rebet\Tools\Utility\Arrays;
use Rebet\Tools\Utility\OverrideOption;
use Rebet\Tools\Utility\Strings;
use Rebet\Tools\Utility\Utils;

/**
 * Config Class
 *
 * Classes that handle various settings in a unified way.
 * The configuration of this class has the following four layers of settings,
 *
 *  1. Library     Configuration (Low priority)
 *  2. Framework   Configuration
 *  3. Application Configuration
 *  4. Runtime     Configuration (High priority)
 *
 * You can overwrite the setting according by the higher priority layer.
 * In addition, each setting is defined / operated as follows.
 *
 *  1. Library Configuration
 *     => Implementation of Configurable Trait in each class definition
 *  2. Framework Configuration
 *     => Set / overwrite with Config::framework() in framework initialization processing
 *  3. Application Configuration
 *     => Set / overwrite with Config::application() in application initialization processing
 *  4. Runtime Configuration
 *     => Set / overwrite with Config::runtime() during application execution
 *     => The individual configration methods of the Configurable implementation class that using protected Configurable::setConfig() method.
 *
 * Note: The behaviors behave like Rebet\Tools\Utility\Arrays::override($lower_layer, $higher_layer, $option, OverrideOption::PREPEND) in the above layer overwriting.
 *
 * Instantiable Configuration:
 *  The configuration item that is tagged by the comment `@rebet-instantiable` (single), `@rebet-instantiable list`
 *  or `@rebet-instantiable map` accepts the instantiation definition of Reflector::instantiate()
 *  (class name, [class name, args...], ['@factory' => ..., args...], closure factory, instance and so on).
 *  It is instantiated by the class that uses the configuration, and the class decides how to instantiate it
 *  (whether the callable definition is used as it is by `callable`, and what class the instance must be by `expect`).
 *
 *  The tag only shows that the item accepts the instantiation definition, and the typical API for each tag is as follows.
 *
 *    - `@rebet-instantiable`      => Config::instantiate()     / Configurable::configInstantiate()
 *    - `@rebet-instantiable list` => Config::instantiateList() / Configurable::configInstantiateList()
 *    - `@rebet-instantiable map`  => Config::instantiateMap()  / Configurable::configInstantiateMap()
 *
 *  The class may also instantiate each element by itself, when the element is instantiated on demand (e.g. Auth guards
 *  by Config::instantiate() for each key) or it needs the own resolution (e.g. Event listeners and Router middlewares
 *  by Reflector::instantiate() for each element).
 *
 *    ex) 'dictionary' => FileDictionary::class, // @rebet-instantiable
 *
 * @see Rebet\Tools\Config\Configurable
 * @see Rebet\Tools\Utility\Arrays
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class Config
{
    /**
     * No instantiation
     */
    private function __construct() {}

    /**
     * Configuration setting
     * The structure is as follows
     *
     * config = [
     *    'Layer' => [
     *       'Section' => [
     *           'key' => value,
     *       ],
     *    ],
     * ]
     *
     * @var array<string, array<string, array<string, mixed>>>
     */
    protected static $config = [
        Layer::LIBRARY     => [],
        Layer::FRAMEWORK   => [],
        Layer::APPLICATION => [],
        Layer::RUNTIME     => [],
    ];

    /**
     * Compiled option setting
     *
     * compiled = [
     *   'Section' => [
     *       'key' => value,
     *   ],
     * ]
     *
     * @var array<string, array<string, mixed>>
     */
    protected static $compiled = [];

    /**
     * Reset configration data of given section.
     * If the null given then reset all data.
     *
     * @param  string|null $section   (default: null)
     * @param  string      ...$layers list of Layer::* (default: all layers)
     * @return void
     */
    public static function reset(string|null $section = null, string ...$layers): void
    {
        $layers = empty($layers) ? [Layer::LIBRARY, Layer::FRAMEWORK, Layer::APPLICATION, Layer::RUNTIME] : $layers ;
        if ($section === null) {
            foreach ($layers as $layer) {
                static::$config[$layer] = [];
            }
            static::$compiled = [];
        } else {
            foreach ($layers as $layer) {
                unset(static::$config[$layer][$section]);
            }
            unset(static::$compiled[$section]);
        }
    }

    /**
     * Get all of configuration settings as dump string.
     *
     * Note:
     *  - Unused library configuration settings that have not yet been loaded are not included.
     *
     * @return string
     */
    public static function dump(string ...$sections): string
    {
        static::all(); // Load the library configuration via ConfigReferrer by call all() method once.
        return Strings::stringify(static::all(...$sections));
    }

    /**
     * Get all of configuration settings.
     *
     * Note:
     *  - Unused library configuration settings that have not yet been loaded are not included.
     *  - The library configuration setting loaded via ConfigReferrer by calling this method
     *    it may not be included in the return value of this method.
     *
     * @param  string               ...$sections (default: all)
     * @return array<string, mixed>
     */
    public static function all(string ...$sections): array
    {
        $target = empty($sections) ? static::$compiled : [] ;
        foreach ($sections as $section) {
            $target[$section] = static::$compiled[$section] ?? null ;
        }
        return Reflector::get($target, null, []);
    }

    /**
     * Compile the config setting of the target section.
     * This compilation is overwrite setting by Arrays::override(..., OverrideOption::PREPEND) of each layer information.
     *
     * @param  string $section
     * @return void
     */
    protected static function compile(string $section): void
    {
        $compiled = static::$config[Layer::LIBRARY][$section] ?? [];
        foreach ([Layer::FRAMEWORK, Layer::APPLICATION, Layer::RUNTIME] as $layer) {
            if (isset(static::$config[$layer][$section])) {
                $config   = static::$config[$layer][$section];
                $compiled = Arrays::override(
                    $compiled,
                    $config,
                    static::getLibraryConfigOverrideOptions($section),
                    OverrideOption::PREPEND,
                    function ($base, $diff, $option, $default_array_override_option) {
                        if ($base instanceof DotAccessDelegator || $diff instanceof DotAccessDelegator) {
                            return static::promise(function () use ($base, $diff, $option, $default_array_override_option) {
                                $base = $base instanceof DotAccessDelegator ? $base->get() : $base ;
                                $diff = $diff instanceof DotAccessDelegator ? $diff->get() : $diff ;
                                return Arrays::override($base, $diff, $option, $default_array_override_option);
                            }, false);
                        }
                        return null;
                    },
                );
            }
        }

        static::$compiled[$section] = $compiled;
    }

    /**
     * Set / overwrite the configuration of the target layer.
     * This compilation is overwrite setting by Arrays::override(..., OverrideOption::PREPEND) of each layer information.
     *
     * @param  string                              $layer
     * @param  array<string, array<string, mixed>> $config
     * @return void
     */
    protected static function put(string $layer, array $config): void
    {
        foreach (\array_keys($config) as $section) {
            static::$config[$layer][$section] = Arrays::override(
                static::$config[$layer][$section] ?? [],
                $config[$section],
                static::getLibraryConfigOverrideOptions($section),
                OverrideOption::PREPEND,
            );
            static::loadLibraryConfig($section);
            static::compile($section);
        }
    }

    /**
     * Set the framework layer config.
     * This compilation is overwrite setting by Arrays::override(..., OverrideOption::PREPEND) of each layer information.
     *
     * ex)
     * Config::framework([
     *     Dao::class => [
     *         'database' => 'rebet',
     *         'user' => 'rebet',
     *         'password' => 'password',
     *     ],
     *     DateTime::class => [
     *         'default_format' => 'Y/m/d H:i:s',
     *     ],
     *     'SectionName' => [
     *          'key' => 'value',
     *     ],
     * ]);
     *
     * @param  array<string, array<string, mixed>> $config
     * @return void
     */
    public static function framework(array $config): void
    {
        self::put(Layer::FRAMEWORK, $config);
    }

    /**
     * Set the application layer config.
     * This compilation is overwrite setting by Arrays::override(..., OverrideOption::PREPEND) of each layer information.
     *
     * ex)
     * Config::application([
     *     Dao::class => [
     *         'database' => 'rebet',
     *         'user' => 'rebet',
     *         'password' => 'password',
     *     ],
     *     DateTime::class => [
     *         'default_format' => 'Y/m/d H:i:s',
     *     ],
     *     'SectionName' => [
     *          'key' => 'value',
     *     ],
     * ]);
     *
     * @param  array<string, array<string, mixed>> $config
     * @return void
     */
    public static function application(array $config): void
    {
        self::put(Layer::APPLICATION, $config);
    }

    /**
     * Set the runtime layer config.
     * This compilation is overwrite setting by Arrays::override(..., OverrideOption::PREPEND) of each layer information.
     *
     * ex)
     * Config::runtime([
     *     Dao::class => [
     *         'database' => 'rebet',
     *         'user' => 'rebet',
     *         'password' => 'password',
     *     ],
     *     DateTime::class => [
     *         'default_format' => 'Y/m/d H:i:s',
     *     ],
     *     'SectionName' => [
     *          'key' => 'value',
     *     ],
     * ]);
     *
     * @param  array<string, array<string, mixed>> $config
     * @return void
     */
    public static function runtime(array $config): void
    {
        self::put(Layer::RUNTIME, $config);
    }

    /**
     * It checks the configuration setting for the given target is defined.
     * Note: This method will throw an exception if the key selector contains only numeric values.
     *
     * @param  array<string, mixed> $config
     * @param  string               $section
     * @param  string|null          $key     can contains dot notation
     * @return bool
     * @throws LogicException
     */
    protected static function isDefine(array $config, string $section, string|null $key): bool
    {
        if (Utils::isBlank($key)) {
            return isset($config[$section]);
        }
        return isset($config[$section]) && Reflector::has($config[$section], $key) ;
    }

    /**
     * Check the format of the access key.
     *
     * @param  string|null    $key
     * @return void
     * @throws LogicException
     */
    protected static function validateKey(string|null $key): void
    {
        static $VALID_KEYS = [];

        if ($key === null || $key === '' || isset($VALID_KEYS[$key])) {
            return;
        }
        foreach (\explode('.', $key) as $value) {
            if (\ctype_digit($value)) {
                throw new LogicException("Invalid config key access, the key '{$key}' contains digit only part.");
            }
        }
        // The valid key is memorized, because the same keys are validated repeatedly. (the number of the keys is limited)
        $VALID_KEYS[$key] = true;
    }

    /**
     * Get the configuration value of given key.
     * If blank is given as the key name, all configuration settings will be acquired.
     *
     * Note:
     *  - This method will throw an exception if the key selector contains only numeric values.
     *  - When access with index specification is required, please access the target array individually after acquiring the data.
     *
     * @param  string                   $section
     * @param  string|null              $key      can contains dot notation (default: null)
     * @param  bool                     $required (default: true) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  mixed                    $default  (default: null)
     * @return mixed
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    public static function get(string $section, string|null $key = null, bool $required = true, $default = null)
    {
        static::validateKey($key);
        if (!isset(static::$compiled[$section])) {
            static::setup($section); // the compiled section is always set up (the library config is loaded before the compile)
        }
        $value = Reflector::get(static::$compiled[$section] ?? null, $key);
        if ($required && ($value === null || $value === '' || $value === [])) {
            throw new ConfigNotDefineException("Required config {$section}" . ($key ? ".{$key}" : "") . " is blank or not define.");
        }
        return $value ?? $default;
    }

    /**
     * Load library configuration from given section.
     *
     * @param  string $section
     * @return void
     */
    protected static function loadLibraryConfig(string $section): void
    {
        if (isset(static::$config[Layer::LIBRARY][$section])) {
            return;
        }
        static::$config[Layer::LIBRARY][$section] = method_exists($section, 'defaultConfig') ? $section::defaultConfig() : [] ;
    }

    /**
     * Get library configuration override options from given section.
     *
     * @param  string               $section
     * @return array<string, mixed>
     */
    protected static function getLibraryConfigOverrideOptions(string $section): array
    {
        return method_exists($section, 'defaultConfigOverrideOptions') ? $section::defaultConfigOverrideOptions() : [] ;
    }

    /**
     * Create an instance from the configuration settings using Reflector::instantiate().
     *
     * The DotAccessDelegator (e.g. Config::refer(), Config::promise()) in the definition is resolved
     * every time it is instantiated, so that the shared configuration can be given to the argument.
     *   ex) 'driver' => [FooDriver::class, 'locale' => Config::refer(App::class, 'locale')]
     *
     * NOTE: The runtime args are not supported, because the caller that gives the args must know the constructor of
     *       the configured class (it spoils the replaceability of the configuration). If you need the runtime value then
     *       set it to the instance after the instantiation, or configure the factory and get it by $callable = true.
     *
     * The $callable and $expect are decided by the class that uses the configuration (not by the configuration).
     *  - $callable : If true then the callable definition (closure, callable string/array, invokable object) is returned as it is.
     *                See Reflector::instantiate().
     *  - $expect   : If the class/interface name(s) is given then the instance is checked whether it is an instance of any of the given classes.
     *                The callable that is returned as it is (by $callable = true) is not checked.
     *                The null (the blank configuration that is not required) is returned as it is without the check.
     *
     * @see Rebet\Tools\Reflection\Reflector::instantiate()
     *
     * @param  string                                $section
     * @param  string                                $key      can contains dot notation
     * @param  bool                                  $required (default: true) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  mixed                                 $default  (default: null)
     * @param  bool                                  $callable true if the callable definition is returned as it is (default: false)
     * @param  class-string|array<class-string>|null $expect   the class/interface name(s) that the instance must be one of (default: null for no check)
     * @return mixed
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    public static function instantiate(string $section, string $key, bool $required = true, $default = null, bool $callable = false, array|string|null $expect = null)
    {
        if ($required) {
            if (!static::has($section, $key)) {
                throw new ConfigNotDefineException("Unable to instantiate '{$key}' in " . Arrays::last(explode('\\', $section)) . ". Undefined configure '{$section}.{$key}'.");
            }
        }
        $config = self::get($section, $key, $required, $default); // the DotAccessDelegator in the definition is resolved by get()
        if ($callable && \is_callable($config)) {
            return $config;
        }
        $instance = Reflector::instantiate($config);
        if ($instance !== null) {
            static::assertExpected($section, $key, $instance, $expect);
        }
        return $instance;
    }

    /**
     * Create the list of the instances from the configuration settings (the list of the instantiation definitions) using Reflector::instantiate().
     * The indexes of the list are renumbered (the configuration that has the named keys is also accepted).
     *
     * Each element is instantiated as same as Config::instantiate() (see the $callable and $expect), but
     * the null (blank) element is kept as null, so it fails the check when the $expect is given.
     *
     * @param  string                                $section
     * @param  string                                $key      can contains dot notation
     * @param  bool                                  $required (default: false) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  bool                                  $callable true if the callable definition is used as it is (default: false)
     * @param  class-string|array<class-string>|null $expect   the class/interface name(s) that each instance must be one of (default: null for no check)
     * @return array<int, mixed>
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    public static function instantiateList(string $section, string $key, bool $required = false, bool $callable = false, array|string|null $expect = null): array
    {
        return array_values(static::instantiateElements($section, $key, $required, $callable, $expect));
    }

    /**
     * Create the map of the instances from the configuration settings (the map of the instantiation definitions) using Reflector::instantiate().
     * The keys of the map are kept.
     *
     * Each element is instantiated as same as Config::instantiateList().
     *
     * @param  string                                $section
     * @param  string                                $key      can contains dot notation
     * @param  bool                                  $required (default: false) ... If this value is true then throw an exception when the configuration value is blank.
     * @param  bool                                  $callable true if the callable definition is used as it is (default: false)
     * @param  class-string|array<class-string>|null $expect   the class/interface name(s) that each instance must be one of (default: null for no check)
     * @return array<int|string, mixed>
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    public static function instantiateMap(string $section, string $key, bool $required = false, bool $callable = false, array|string|null $expect = null): array
    {
        return static::instantiateElements($section, $key, $required, $callable, $expect);
    }

    /**
     * Instantiate each element of the configuration settings (the list/map of the instantiation definitions).
     *
     * @param  string                                $section
     * @param  string                                $key
     * @param  bool                                  $required
     * @param  bool                                  $callable
     * @param  class-string|array<class-string>|null $expect
     * @return array<int|string, mixed>              the keys are kept
     * @throws ConfigNotDefineException
     * @throws LogicException
     */
    protected static function instantiateElements(string $section, string $key, bool $required, bool $callable, array|string|null $expect): array
    {
        $definitions = self::get($section, $key, $required, []); // the DotAccessDelegator in the definitions is resolved by get()
        if (!\is_array($definitions)) {
            throw new LogicException("Invalid {$section}.{$key}, the list/map of the instantiation definitions is expected but " . get_debug_type($definitions) . " given.");
        }

        $instances = [];
        foreach ($definitions as $index => $definition) {
            if ($callable && \is_callable($definition)) {
                $instances[$index] = $definition; // the callable that is used as it is is not checked by the $expect
                continue;
            }
            $instances[$index] = Reflector::instantiate($definition);
            static::assertExpected($section, "{$key}.{$index}", $instances[$index], $expect);
        }
        return $instances;
    }

    /**
     * Assert the given instance is an instance of any of the expected classes.
     *
     * @param  string                                $section
     * @param  string                                $key
     * @param  mixed                                 $instance
     * @param  class-string|array<class-string>|null $expect   (null or empty array for no check)
     * @return void
     * @throws LogicException                        when the given instance is not an instance of any of the expected classes.
     */
    protected static function assertExpected(string $section, string $key, $instance, array|string|null $expect): void
    {
        $expects = (array) $expect;
        if (empty($expects)) {
            return;
        }
        foreach ($expects as $class) {
            if ($instance instanceof $class) {
                return;
            }
        }
        throw new LogicException("Invalid {$section}.{$key}, the instance of " . implode('|', $expects) . " is expected but " . get_debug_type($instance) . " given.");
    }

    /**
     * It Checks the configuration of the config is defined.
     *
     * Note:
     *  - This method will throw an exception if the key selector contains only numeric values.
     *  - When access with index specification is required, please access the target array individually after acquiring the data.
     *
     * @param  string         $section
     * @param  string         $key     can contains dot notation
     * @return bool
     * @throws LogicException
     */
    public static function has(string $section, string $key): bool
    {
        static::validateKey($key);
        static::setup($section);
        return static::isDefine(static::$compiled, $section, $key);
    }

    /**
     * Setup the configuration settings for the given section
     *
     * @param  string $section
     * @return void
     */
    protected static function setup(string $section): void
    {
        if (!isset(static::$config[Layer::LIBRARY][$section])) {
            static::loadLibraryConfig($section);
            static::compile($section);
        }
        if (!isset(static::$compiled[$section])) {
            static::compile($section);
        }
    }

    /**
     * Returns the referrer that shares the configuration settings of other section / keys.
     *
     * ex)
     * public static function defaultConfig() {
     *     return [
     *         'default_format'   => 'Y-m-d H:i:s',
     *         'default_timezone' => Config::refer(Other::class, 'timezone', date_default_timezone_get() ?: 'UTC'),
     *     ];
     * }
     *
     * @param  string         $section to refer
     * @param  string         $key     to refer can contains dot notation (default: null)
     * @param  mixed          $default when the referral configuration value is blank (default: null)
     * @return ConfigReferrer
     */
    public static function refer(string $section, string|null $key = null, $default = null): ConfigReferrer
    {
        static::validateKey($key);
        return new ConfigReferrer($section, $key, $default);
    }

    /**
     * Returns a delay evaluation formula that delays the set value confirmation until its setting is referenced.
     *
     * @param  \Closure      $promise
     * @param  bool          $only_once (default: true)
     * @return ConfigPromise
     */
    public static function promise(\Closure $promise, bool $only_once = true): ConfigPromise
    {
        return new ConfigPromise($promise, $only_once);
    }
}
