<?php

declare(strict_types=1);

namespace Rebet\Tools\Reflection;

use Rebet\Tools\Enum\Enumeration;
use Rebet\Tools\Exception\LogicException;
use Rebet\Tools\Tinker\Tinker;
use Rebet\Tools\Translation\Translator;
use Rebet\Tools\Utility\Arrays;
use Rebet\Tools\Utility\Callbacks;
use Rebet\Tools\Utility\Strings;
use Rebet\Tools\Utility\Utils;
use UnitEnum;

/**
 * Reflector Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class Reflector
{
    /**
     * No instantiation
     */
    private function __construct() {}

    /**
     * Get value from an array or object using "dot" notation.
     *
     * ex)
     * Reflector::get($user, 'name');
     * Reflector::get($user, 'bank.name');
     * Reflector::get($user, 'shipping_address.0', $user->address);
     * Reflector::get($_REQUEST, 'opt_in', false);
     * Reflector::get(Foo::class, 'static_property');
     * Reflector::get(Gender::Male, 'label'); // Enumeration: the field or metadata of the enumeration (translated if the field is given to the Translatable attribute)
     *
     * @todo Wiled card access like 'array.*.key' support
     *
     * @param  mixed           $object
     * @param  int|string|null $key        You can use dot notation
     * @param  mixed           $default    (default: null)
     * @param  bool            $accessible (default: false)
     * @return mixed
     *
     * @see DotAccessDelegator
     */
    public static function get($object, $key, $default = null, bool $accessible = false)
    {
        while ($object instanceof DotAccessDelegator) {
            $object = $object->get();
        }
        if ($object === null) {
            return $default;
        }
        if ($key === null || $key === '' || $key === []) { // @phpstan-ignore identical.alwaysFalse (guard for the value that does not follow the documented type, same as Utils::isBlank())
            return self::resolveDotAccessDelegator($object) ;
        }

        // The fast path for the array (it is the most frequent case)
        if (\is_array($object)) {
            if (\array_key_exists($key, $object)) {
                return self::resolveDotAccessDelegator($object[$key]) ?? $default ;
            }
        } elseif (Arrays::accessible($object) && Arrays::exists($object, $key)) {
            return self::resolveDotAccessDelegator($object[$key]) ?? $default ;
        }

        [$current, $rest] = self::splitKey($key);
        if ($rest !== null) {
            // NOTE: The intermediate value is not resolved deeply because it is not returned.
            //       (the DotAccessDelegator of the top level is resolved by the next get())
            $target = $current === '' ? $object : self::fetch($object, $current, $accessible);
            if ($target === null) {
                return $default;
            }
            return static::get($target, $rest, $default, $accessible);
        }

        $value = self::fetch($object, $current, $accessible);
        return $value === null ? $default : self::resolveDotAccessDelegator($value) ;
    }

    /**
     * Fetch the value of given key (that is not dot notation) from an array or object as it is.
     * The DotAccessDelegator in the value is not resolved.
     *
     * @param  mixed  $object
     * @param  string $key
     * @param  bool   $accessible
     * @return mixed  null if the key does not exist or the property is not accessible
     */
    private static function fetch($object, string $key, bool $accessible)
    {
        if (\is_array($object)) {
            return $object[$key] ?? null; // the array has no property
        }
        if (Arrays::accessible($object) && Arrays::exists($object, $key)) {
            return $object[$key];
        }
        if ($object instanceof Enumeration && $object->has($key)) {
            return $object->{$key}();
        }
        if (\is_object($object) && self::declaredProperty($object::class, $key) === null) {
            // The dynamic property is always public, so that it can be read directly without the reflection.
            return \property_exists($object, $key) ? $object->{$key} : null;
        }
        $rp = static::reflectProperty($object, $key);
        if ($rp === null || !static::isAccessibleProperty($rp, $accessible)) {
            return null;
        }
        return static::getPropertyValue($rp, $object);
    }

    /**
     * Split the given dot notation key into the first key and the rest.
     *
     * @param  int|string                       $key
     * @return array{0: string, 1: string|null} [$current, $rest] (the rest is null if the key is not dot notation)
     */
    private static function splitKey(int|string $key): array
    {
        $key = (string) $key;
        $pos = \strpos($key, '.');
        return $pos === false ? [$key, null] : [\substr($key, 0, $pos), \substr($key, $pos + 1)];
    }

    /**
     * It checks whether the property can be accessed in the given accessibility.
     *
     * NOTE: ReflectionProperty::setAccessible() has no effect since PHP 8.1 (every property is always accessible),
     *       so the accessibility must be checked by ourselves.
     *
     * @param  \ReflectionProperty $rp
     * @param  bool                $accessible true for allowing the non-public (protected/private) property
     * @return bool
     */
    protected static function isAccessibleProperty(\ReflectionProperty $rp, bool $accessible): bool
    {
        return $accessible || $rp->isPublic();
    }

    /**
     * Assert that the property can be accessed in the given accessibility.
     *
     * @param  \ReflectionProperty   $rp
     * @param  string                $name       of property for the message
     * @param  bool                  $accessible true for allowing the non-public (protected/private) property
     * @return void
     * @throws \OutOfBoundsException when the non-public property is accessed without the accessible
     */
    protected static function assertAccessibleProperty(\ReflectionProperty $rp, string $name, bool $accessible): void
    {
        if (!static::isAccessibleProperty($rp, $accessible)) {
            throw new \OutOfBoundsException("Nested key '{$name}' can not access.");
        }
    }

    /**
     * Get the ReflectionProperty of given property name.
     *
     * Note: `property_exists()` finds public/protected/private properties declared on the given
     * object's own class, and also dynamic (not declared anywhere) properties, but NOT a private
     * property declared on an ANCESTOR class when given a subclass instance/name (such a property
     * is not visible outside its declaring class). For that case, walk up the hierarchy via
     * `ReflectionClass::getParentClass()` to find the class that actually declares it.
     *
     * @param  mixed                    $object
     * @param  string                   $property
     * @return \ReflectionProperty|null
     */
    public static function reflectProperty($object, string $property): \ReflectionProperty|null
    {
        if (\is_object($object)) {
            $class = $object::class;
        } elseif (\is_string($object) && \class_exists($object)) {
            $class = $object;
        } else {
            return null;
        }

        $declared = self::declaredProperty($class, $property);
        if ($declared !== null) {
            return $declared;
        }

        // The dynamic property depends on the object, so that it is not cached.
        return \is_object($object) && \property_exists($object, $property) ? new \ReflectionProperty($object, $property) : null;
    }

    /**
     * Get the declared property of given class (including the private property of the ancestor class).
     *
     * The result is cached for each class, because the class definition never changes while the process is running.
     *
     * @param  class-string             $class
     * @param  string                   $property
     * @return \ReflectionProperty|null
     */
    private static function declaredProperty(string $class, string $property): \ReflectionProperty|null
    {
        static $DECLARED_CACHE = [];

        if (!isset($DECLARED_CACHE[$class]) || !\array_key_exists($property, $DECLARED_CACHE[$class])) {
            $declared = null;
            for ($rc = new \ReflectionClass($class); $rc !== false; $rc = $rc->getParentClass()) {
                if ($rc->hasProperty($property)) {
                    $declared = $rc->getProperty($property);
                    break;
                }
            }
            $DECLARED_CACHE[$class][$property] = $declared;
        }
        return $DECLARED_CACHE[$class][$property];
    }

    /**
     * Get the property value of given object/class, supporting static properties where $object may be a class name string.
     *
     * @param  \ReflectionProperty $rp
     * @param  object|string       $object
     * @return mixed
     */
    protected static function getPropertyValue(\ReflectionProperty $rp, $object)
    {
        return $rp->isStatic() ? $rp->getValue() : $rp->getValue($object) ;
    }

    /**
     * Set the property value of given object/class, supporting static properties where $object may be a class name string.
     *
     * @param  \ReflectionProperty $rp
     * @param  object|string       $object
     * @param  mixed               $value
     * @return void
     */
    protected static function setPropertyValue(\ReflectionProperty $rp, $object, $value): void
    {
        if ($rp->isStatic()) {
            $rp->setValue(null, $value);
        } else {
            $rp->setValue($object, $value);
        }
    }

    /**
     * Resolve DotAccessDelegator.
     *
     * @param  mixed $object
     * @return mixed
     */
    private static function resolveDotAccessDelegator($object)
    {
        // The fast path for the DotAccessDelegator that returns the scalar (e.g. ConfigReferrer of the locale)
        while ($object instanceof DotAccessDelegator) {
            $object = $object->get();
        }
        if (!\is_array($object) && !\is_object($object)) {
            return $object; // the scalar, null and resource never contain the DotAccessDelegator
        }
        $changed = false;
        return self::resolveDelegators($object, $changed);
    }

    /**
     * Resolve the DotAccessDelegator in the given value recursively.
     *
     * The array and the object are copied (cloned) only when it contains the DotAccessDelegator (copy-on-write),
     * so that the original array and object are never changed.
     *
     * @param  mixed $value
     * @param  bool  $changed set true when the given value (or the array) is changed
     * @return mixed
     */
    private static function resolveDelegators($value, bool &$changed)
    {
        while ($value instanceof DotAccessDelegator) {
            $value   = $value->get();
            $changed = true;
        }

        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                if (\is_array($item) || \is_object($item)) {
                    $item_changed = false;
                    $resolved     = self::resolveDelegators($item, $item_changed);
                    if ($item_changed) {
                        $value[$key] = $resolved;
                        $changed     = true;
                    }
                }
            }
            return $value;
        }

        if (
            !\is_object($value)
            || (\is_iterable($value) && !($value instanceof \ArrayAccess))
            || $value instanceof Tinker
            || $value instanceof \UnitEnum    // enum is immutable (e.g. the read-only name and value can not be modified)
        ) {
            return $value;
        }

        // NOTE: The object is cloned only when it contains the DotAccessDelegator (copy-on-write) to keep the original object as it is,
        //       because the original object may be shared (e.g. the object in the configuration of each layer).
        $resolved_object = $value;
        foreach ($value as $key => $item) {
            if (\is_array($item) || \is_object($item)) {
                $item_changed = false;
                $resolved     = self::resolveDelegators($item, $item_changed);
                if ($item_changed) {
                    if (!Arrays::accessible($value) && property_exists($value, (string) $key) && (new \ReflectionProperty($value, (string) $key))->isReadOnly()) {
                        $class = $value::class;
                        throw new LogicException("Unable to resolve the DotAccessDelegator in {$class}::\${$key}, because the property is readonly (the object that contains the DotAccessDelegator is resolved in the clone to keep the original object as it is).");
                    }
                    if ($resolved_object === $value) {
                        if (!(new \ReflectionClass($value))->isCloneable()) {
                            $class = $value::class;
                            throw new LogicException("Unable to resolve the DotAccessDelegator in {$class}, because {$class} is not cloneable (the object that contains the DotAccessDelegator is resolved in the clone to keep the original object as it is).");
                        }
                        $resolved_object = clone $value;
                        $changed         = true;
                    }
                    static::set($resolved_object, $key, $resolved, true);
                }
            }
        }

        return $resolved_object;
    }

    /**
     * Resolve the DotAccessDelegator in the given array recursively (the objects in the array are not resolved).
     * The array is copied only when it contains the DotAccessDelegator (copy-on-write).
     *
     * @param  array<int|string, mixed> $array
     * @param  bool                     $changed set true when the given array is changed
     * @return array<int|string, mixed>
     */
    private static function resolveDelegatorsInArray(array $array, bool &$changed): array
    {
        foreach ($array as $key => $item) {
            $item_changed = false;
            while ($item instanceof DotAccessDelegator) {
                $item         = $item->get();
                $item_changed = true;
            }
            if (\is_array($item)) {
                $item = self::resolveDelegatorsInArray($item, $item_changed);
            }
            if ($item_changed) {
                $array[$key] = $item;
                $changed     = true;
            }
        }
        return $array;
    }

    /**
     * Set a value to an array or object.
     *
     * Please be aware that if you set a value with this method,
     * the DotAccessDelegator structure of the target object data will be lost.
     *
     * ex)
     * Reflector::set($user, 'name', 'new name');
     * Reflector::set($user, 'bank.name', 'new bank');
     * Reflector::set($user, 'shipping_address.0', $user->address);
     * Reflector::set($_REQUEST, 'opt_in', false);
     * Reflector::has(Foo::class, 'static_property', 'value');
     *
     * @param  array<mixed>|object|string $object
     * @param  int|string|null            $key        You can use dot notation. null appends the value (like `$array[] = $value`).
     * @param  mixed                      $value
     * @param  bool                       $accessible (default: false) ... Valid only for objects
     * @return void
     * @throws \OutOfBoundsException
     */
    public static function set(array|object|string &$object, int|string|null $key, mixed $value, bool $accessible = false): void
    {
        while ($object instanceof DotAccessDelegator) {
            $object = $object->get();
        }
        if (Arrays::accessible($object) && ($key === null || Arrays::exists($object, $key))) {
            if ($key === null) {
                $object[] = $value;
            } else {
                $object[$key] = $value;
            }
            return;
        }
        [$current, $rest] = $key === null ? [null, null] : self::splitKey($key);
        if ($rest !== null) {
            if (Arrays::accessible($object) && \array_key_exists($current, $object)) {
                static::set($object[$current], $rest, $value, $accessible);
                return;
            }
            $rp = static::reflectProperty($object, $current);
            if ($rp !== null) {
                static::assertAccessibleProperty($rp, $current, $accessible);
                $target = static::getPropertyValue($rp, $object);
                static::set($target, $rest, $value, $accessible);
                static::setPropertyValue($rp, $object, $target);
                return;
            }
            if (Arrays::accessible($object)) {
                throw new \OutOfBoundsException("Nested parent key '{$current}' does not exist.");
            }
            throw new \OutOfBoundsException("Nested key '{$current}' does not exist.");
        }

        $rp = static::reflectProperty($object, $current);
        if ($rp !== null) {
            static::assertAccessibleProperty($rp, $current, $accessible);
            static::setPropertyValue($rp, $object, $value);
            return;
        }
        if (Arrays::accessible($object)) {
            $object[$current] = $value;
            return;
        }
        throw new \OutOfBoundsException("Nested key '{$current}' does not exist.");
    }

    /**
     * It checks whether an array or object has a given property.
     *
     * ex)
     * Reflector::has($user, 'name');
     * Reflector::has($user, 'bank.name');
     * Reflector::has($user, 'shipping_address.0');
     * Reflector::has($_REQUEST, 'opt_in');
     * Reflector::has(Foo::class, 'static_property');
     *
     * @param  array<mixed>|object|null $object
     * @param  int|string               $key        You can use dot notation
     * @param  bool                     $accessible (default: false) ... Valid only for objects
     * @return bool
     */
    public static function has($object, $key, bool $accessible = false)
    {
        while ($object instanceof DotAccessDelegator) {
            $object = $object->get();
        }
        if ($object === null) {
            return false;
        }

        [$current, $rest] = self::splitKey($key);
        $nest_obj         = null;
        if (Arrays::accessible($object) && Arrays::exists($object, $current)) {
            $nest_obj = $object[$current];
        } else {
            if ($object instanceof Enumeration && $object->has($current)) {
                $nest_obj = $object->{$current}();
            } elseif (\is_object($object) && self::declaredProperty($object::class, $current) === null) {
                // The dynamic property is always public, so that it can be read directly without the reflection.
                if (!\property_exists($object, $current)) {
                    return false;
                }
                $nest_obj = $object->{$current};
            } else {
                $rp = static::reflectProperty($object, $current);
                if ($rp === null) {
                    return false;
                }
                if (!static::isAccessibleProperty($rp, $accessible)) {
                    return false;
                }
                $nest_obj = static::getPropertyValue($rp, $object);
                // $nest_obj = $object->{$current};
            }
        }
        while ($nest_obj instanceof DotAccessDelegator) {
            $nest_obj = $nest_obj->get();
        }

        return $rest === null ? true : static::has($nest_obj, $rest, $accessible);
    }

    /**
     * Remove a key/property from an array or object (only public properties).
     * When applying this method to an object property, the end property of dot notation must be public.
     *
     * ex)
     * Reflector::remove($user, 'name');
     * Reflector::remove($user, 'bank.name');
     * Reflector::remove($user, 'shipping_address.0');
     * Reflector::remove($_REQUEST, 'opt_in');
     *
     * @param  array<mixed>|object   $object
     * @param  int|string            $key        You can use dot notation
     * @param  bool                  $accessible (default: false) ... Valid only for objects
     * @return mixed                 removed value
     * @throws \OutOfBoundsException
     */
    public static function remove(&$object, $key, bool $accessible = false)
    {
        while ($object instanceof DotAccessDelegator) {
            $object = $object->get();
        }
        if (Arrays::accessible($object) && Arrays::exists($object, $key)) {
            $ret = $object[$key];
            unset($object[$key]);
            return self::resolveDotAccessDelegator($ret);
        }
        [$current, $rest] = self::splitKey($key);
        if ($rest !== null) {
            if (Arrays::accessible($object) && \array_key_exists($current, $object)) {
                return static::remove($object[$current], $rest, $accessible);
            }
            $rp = static::reflectProperty($object, $current);
            if ($rp !== null) {
                static::assertAccessibleProperty($rp, $current, $accessible);
                $target = static::getPropertyValue($rp, $object);
                $ret    = static::remove($target, $rest, $accessible);
                static::setPropertyValue($rp, $object, $target);
                return self::resolveDotAccessDelegator($ret);
            }
            if (Arrays::accessible($object)) {
                throw new \OutOfBoundsException("Nested parent key '{$current}' does not exist.");
            }
            throw new \OutOfBoundsException("Nested key '{$current}' does not exist.");
        }

        $rp = static::reflectProperty($object, $current);
        if ($rp !== null) {
            if ($rp->isPublic()) {
                $ret = $object->$current;
                unset($object->$current);
                return self::resolveDotAccessDelegator($ret);
            }
            throw new \OutOfBoundsException("Nested key '{$current}' can not access.");
        }
        if (Arrays::accessible($object)) {
            $ret = $object[$current] ?? null;
            unset($object[$current]);
            return self::resolveDotAccessDelegator($ret);
        }
        throw new \OutOfBoundsException("Nested key '{$current}' does not exist.");
    }

    /**
     * Converts the data type of the given object.
     * This method attempts type conversion by the following procedure.
     * If conversion is impossible, null is returned.
     *
     *   $converted = Reflector::convert($value, $type);
     *
     * 　1. When $type is null:
     *      -> return $value
     *
     * 　2. When $value is null:
     *      -> return null
     *
     * 　3. When $type is 'array':
     *      -> @see Rebet\Tools\Utility\Arrays::toArray()
     *
     * 　4. When $type is 'string':
     *      -> If $value is string then return $value (no convert)
     *      -> If $value is resource then return null
     *      -> If $value is scalar then return type casted value
     *      -> If $value has __toSring() method then invoke that
     *      -> If $value is array or ArrayAccess then return json encoded value
     *      -> If $value is object and instanceof JsonSerializable then call jsonSerialize()
     *         -> $And then if $serialize is scalar then return (string)$value
     *         -> $And then if $serialize is array or ArrayAccess then return json encoded value
     *      -> Otherwise return null
     *
     * 　6. When $type is \Closure:
     *      -> If $value is object and instanceof \Closure then return $value (no convert)
     *      -> If $value is callable then call \Closure::fromCallable()
     *      -> Otherwise return null
     *
     * 　7. When $type is scaler(int|float|bool):
     *      -> If $value is_{$type}() then return $value
     *      -> If $value is '' or array then return null
     *      -> If $value is scaler then invoke {$type}val($value)
     *      -> If $value has convertTo($type) method then invoke that and check return value type
     *      -> If $value has to{$type<without namespace>}() method then invoke that and check return value type
     *      -> Otherwise return null
     *
     *   8. When $type is native enum (that is not Convertible):
     *      -> If $type is backed enum then invoke tryFrom() with $value that is converted to the backing type (int|string)
     *      -> If $type is pure enum then return the case that has the name of $value
     *      -> Otherwise return null
     *
     *   9. When $type is object:
     *      -> If $type has valueOf($value) static method then invoke that and check return value type
     *      -> If $type has of($value) static method then invoke that and check return value type
     *      -> If $value has convertTo($type) method then invoke that and check return value type
     *      -> If $value has to{$type<without namespace>}() method then invoke that and check return value type
     *      -> Otherwise return null
     *
     * @see Convertible
     *
     * @param  mixed       $value
     * @param  string|null $type
     * @return mixed
     */
    public static function convert($value, string|null $type)
    {
        try {
            if ($type === null) {
                return $value;
            }
            if ($value === null) {
                return null;
            }
            if (static::typeOf($value, $type)) {
                return $value;
            }

            switch ($type) {
                case 'array':
                    //---------------------------------------------
                    // To Array
                    //---------------------------------------------
                    return Arrays::toArray($value);

                case 'string':
                    //---------------------------------------------
                    // To String
                    //---------------------------------------------
                    // NOTE: The string value is returned by typeOf() check above.
                    if (is_resource($value)) {
                        return null;
                    }
                    if (is_scalar($value)) {
                        return (string) $value;
                    }
                    if (is_object($value) && method_exists($value, '__toString')) {
                        return $value->__toString();
                    }
                    if (Arrays::accessible($value)) {
                        return json_encode(Arrays::toArray($value));
                    }
                    if (is_object($value) && $value instanceof \JsonSerializable) {
                        $json = $value->jsonSerialize();
                        if (is_scalar($json)) {
                            return (string) $json;
                        }
                        if (Arrays::accessible($json)) {
                            return json_encode(Arrays::toArray($json));
                        }
                    }
                    return null;

                case 'callable':
                    //---------------------------------------------
                    // To Callable
                    //---------------------------------------------
                    // NOTE: The callable value is returned by typeOf() check above, so that the other value can not be converted.
                    return null;

                case \Closure::class:
                    //---------------------------------------------
                    // To Closure
                    //---------------------------------------------
                    // NOTE: The Closure value is returned by typeOf() check above.
                    if (is_callable($value)) {
                        return \Closure::fromCallable($value);
                    }
                    return null;

                case 'int':
                case 'float':
                case 'bool':
                    //---------------------------------------------
                    // To Scalar (int|float|bool)
                    //---------------------------------------------
                    if ($value === '' || is_array($value)) {
                        return null;
                    }
                    if (is_scalar($value)) {
                        $convertor = "{$type}val";
                        return $convertor($value);
                    }
                    return
                        static::tryConvertByMember($value, 'convertTo', $type)
                        ?? static::tryConvertByMember($value, "to" . ucfirst($type), $type)
                    ;

                case 'stdClass':
                    //---------------------------------------------
                    // To stdClass Object
                    //---------------------------------------------
                    return (object) $value;

                default:
                    //---------------------------------------------
                    // To enum
                    //---------------------------------------------
                    if (is_subclass_of($type, UnitEnum::class) && !is_subclass_of($type, Convertible::class)) {
                        if (!is_subclass_of($type, \BackedEnum::class)) {
                            foreach ($type::cases() as $case) {
                                if ($case->name === $value) {
                                    return $case;
                                }
                            }
                            return null;
                        }
                        if (!is_scalar($value) || is_bool($value)) {
                            return null;
                        }
                        $backing = self::backingTypeOf($type);
                        $value   = $backing === 'int' ? filter_var($value, FILTER_VALIDATE_INT) : (string) $value ;
                        return $value === false ? null : $type::tryFrom($value);
                    }

                    //---------------------------------------------
                    // To Other Object
                    //---------------------------------------------
                    return
                        static::tryConvertByStatic($type, 'valueOf', $value)
                        ?? static::tryConvertByStatic($type, 'of', $value)
                        ?? static::tryConvertByMember($value, 'convertTo', $type)
                        ?? static::tryConvertByMember($value, "to" . (new \ReflectionClass($type))->getShortName(), $type) // the reflection is created only when it is needed
                    ;
            }
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Get the backing type name of given backed enum. (the result is cached for each enum)
     *
     * @param  class-string<\BackedEnum> $type
     * @return string|null               'int' or 'string'
     */
    private static function backingTypeOf(string $type): string|null
    {
        static $BACKING_CACHE = [];
        return $BACKING_CACHE[$type] ??= (new \ReflectionEnum($type))->getBackingType()?->getName();
    }

    /**
     * Try to convert another type using static method of given type.
     *
     * @param  string $type
     * @param  string $method
     * @param  mixed  $value
     * @return mixed
     */
    protected static function tryConvertByStatic(string $type, string $method, $value)
    {
        try {
            if (method_exists($type, $method)) {
                $converted = $type::$method($value);
                if (static::typeOf($converted, $type)) {
                    return $converted;
                }
            }
            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Try to convert another type using member method of given object.
     *
     * @param  mixed  $value
     * @param  string $method
     * @param  string $type
     * @return mixed
     */
    protected static function tryConvertByMember($value, string $method, string $type)
    {
        try {
            if (is_object($value) && method_exists($value, $method)) {
                $rm        = new \ReflectionMethod($value, $method);
                $converted = $rm->getNumberOfParameters() === 0 ? $value->$method() : $value->$method($type);
                if (static::typeOf($converted, $type)) {
                    return $converted;
                }
            }
            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * It checks whether the target value is the given Type
     * # If value is null then return false
     * # If type is null then return true
     *
     * @param  mixed       $value
     * @param  string|null $type  type or class
     * @return boolean
     */
    public static function typeOf($value, string|null $type): bool
    {
        if ($type === null || $type === 'mixed') {
            return true;
        }
        if ($value === null) {
            return false;
        }
        if (is_object($value) && $value instanceof $type) {
            return true;
        }
        $type_check = "is_{$type}";
        if (function_exists($type_check) && $type_check($value)) {
            return true;
        }

        return false;
    }

    /**
     * Get type or class name given value.
     *
     * @param  mixed       $value
     * @return string|null
     */
    public static function getType($value): string|null
    {
        if ($value === null) {
            return null;
        }
        if (is_object($value)) {
            return $value::class;
        }
        foreach (['string', 'array', 'int', 'float', 'bool', 'callable', 'resource', 'iterable'] as $type) {
            $type_check = "is_{$type}";
            if ($type_check($value)) {
                return $type;
            }
        }
        return null;
    }

    /**
     * Get type or class name which is a type hint as a character string.
     * > If type hint is nothing then return null.
     *
     * @param  \ReflectionParameter|\ReflectionProperty|null $target
     * @return string|null
     */
    public static function getTypeHint($target): string|null
    {
        if ($target === null) {
            return null;
        }
        $type = $target->getType();
        if ($type instanceof \ReflectionNamedType) {
            return $type->getName();
        }

        return null;
    }

    /**
     * Get type or class name which is a type hint as a character string from given function parameter.
     * > If type hint is nothing then return null.
     *
     * @param  callable|null $function
     * @param  int           $param_index
     * @return string|null
     */
    public static function getParameterTypeHintOf(callable|null $function, int $param_index): string|null
    {
        if ($function === null) {
            return null;
        }
        $function = new \ReflectionFunction(\Closure::fromCallable($function));
        return static::getTypeHint($function->getParameters()[$param_index] ?? null);
    }

    /**
     * Get type or class name which is a type hint as a character string from given class/object property.
     * > If type hint is nothing then return null.
     *
     * @param  string|object|null $object_or_class
     * @param  string             $property        name
     * @return string|null
     */
    public static function getPropertyTypeHintOf($object_or_class, string $property): string|null
    {
        if ($object_or_class === null) {
            return null;
        }
        $class = new \ReflectionClass($object_or_class);
        return $class->hasProperty($property) ? static::getTypeHint($class->getProperty($property)) : null ;
    }

    /**
     * Convert to args array from given positional, named or mixed values list.
     * NOTE: Named arguments must come after positional arguments.
     *
     * @param  \ReflectionParameter[]   $parameters   of target function/method/constructor.
     * @param  array<int|string, mixed> $values       that positional, named or mixed.
     * @param  bool                     $type_convert (default: false)
     * @return array<int|string, mixed>
     */
    public static function toArgs(array $parameters, array $values, bool $type_convert = false): array
    {
        $values = static::toNamedArgs($parameters, $values);
        $args   = [];
        foreach ($parameters as $parameter) {
            $name          = $parameter->name ;
            $type          = static::getTypeHint($parameter);
            $is_optional   = $parameter->isOptional();
            $is_variadic   = $parameter->isVariadic();
            $is_nullable   = $parameter->allowsNull();
            $is_defined    = array_key_exists($name, $values);
            $default_value = $is_optional && !$is_variadic ? $parameter->getDefaultValue() : ($is_variadic ? [] : null) ;
            $value         = $values[$name] ?? $default_value ;
            if (!$is_optional && (!$is_defined || (!$is_nullable && $value === null))) {
                throw new LogicException("Parameter '{$name}' is requierd.");
            }

            if ($type_convert) {
                $converter = function ($value) use ($type, $name) {
                    $converted = static::convert($value, $type) ;
                    if ($value !== null && $converted === null) {
                        throw new LogicException("Parameter {$name}(=" . Strings::stringify($value) . ") can not convert to {$type}.");
                    }
                    return $converted;
                };
            } else {
                $converter = fn($value) => $value ;
            }

            if ($is_variadic) {
                $args = array_merge($args, array_map($converter, (array) $value));
            } else {
                $args[] = $converter($value);
            }
        }
        return $args;
    }

    /**
     * Convert to named args array from given positional (or mixed) args list.
     * NOTE: Named arguments must come after positional arguments.
     *
     * @param  \ReflectionParameter[]   $parameters of target function/method/constructor.
     * @param  array<int|string, mixed> $values     that positional, named or mixed.
     * @return array<int|string, mixed> that named args map
     * @throws LogicException
     */
    public static function toNamedArgs(array $parameters, array $values): array
    {
        if (empty($values)) {
            return [];
        }

        $positional = [];
        $named      = [];
        foreach ($values as $key => $value) {
            if (is_int($key)) {
                if (!empty($named)) {
                    throw new LogicException("Named arguments must come after positional arguments.");
                }
                $positional[$key] = $value;
                continue;
            }

            $named[$key] = $value;
        }

        $args = [];
        foreach ($parameters as $i => $parameter) {
            if (empty($values)) {
                break;
            }

            $name = $parameter->name;
            if (!empty($positional)) {
                if (array_key_exists($name, $named)) {
                    throw new LogicException("Named arguments of '{$name}' duplicate to " . Translator::ordinalize($i + 1, 'en') . " positional arguments.");
                }
                if ($parameter->isVariadic()) {
                    $args[$name] = array_merge($values);
                    break;
                }
                $args[$name] = Arrays::remove($positional, $idx = key($positional));
                unset($values[$idx]);
                continue;
            }

            if (array_key_exists($name, $named)) {
                $args[$name] = $named[$name];
                unset($values[$name]);
                continue;
            }

            if ($parameter->isVariadic()) {
                $args[$name] = array_merge($values);
                break;
            }
        }
        return $args;
    }

    /**
     * Merge two ordered or named args array to one named args.
     *
     * @param  \ReflectionParameter[]   $parameters of target function/method/constructor.
     * @param  array<int|string, mixed> $defaults   that ordered or named default args.
     * @param  array<int|string, mixed> $args       that ordered or named.
     * @return array<int|string, mixed>
     */
    public static function mergeArgs(array $parameters, array $defaults, array $args): array
    {
        return array_merge(
            static::toNamedArgs($parameters, $defaults),
            static::toNamedArgs($parameters, $args),
        );
    }

    /**
     * Invoke a method of given object/class
     *
     * @param  string|object            $object
     * @param  string                   $method
     * @param  array<int|string, mixed> $args         that ordered or named (default: [])
     * @param  boolean                  $accessible   (default: false)
     * @param  boolean                  $type_convert (default: false)
     * @return mixed
     * @throws \ReflectionException     when the non-public method is invoked without the accessible
     */
    public static function invoke($object, string $method, array $args = [], bool $accessible = false, bool $type_convert = false)
    {
        $method = new \ReflectionMethod($object, $method);
        if (!$accessible && !$method->isPublic()) {
            throw new \ReflectionException("Trying to invoke non-public method {$method->getDeclaringClass()->getName()}::{$method->getName()}() (Please set accessible true if you need).");
        }
        return $method->invoke(is_object($object) ? $object : null, ...static::toArgs($method->getParameters(), $args, $type_convert));
    }

    /**
     * Evaluate a given function
     *
     * @param  callable                 $function
     * @param  array<int|string, mixed> $args         that ordered or named (default: [])
     * @param  boolean                  $type_convert (default: false)
     * @return mixed
     */
    public static function evaluate(callable $function, array $args = [], bool $type_convert = false)
    {
        $function = new \ReflectionFunction($function);
        return $function->invoke(...static::toArgs($function->getParameters(), $args, $type_convert));
    }

    /**
     * Create a new instance of given class.
     *
     * @param  string                   $class
     * @param  array<int|string, mixed> $args         that ordered or named (default: [])
     * @param  bool                     $type_convert (default: false)
     * @return mixed
     */
    public static function create(string $class, array $args = [], bool $type_convert = false)
    {
        $rc          = new \ReflectionClass($class);
        $constractor = $rc->getConstructor();
        return $rc->newInstanceArgs(static::toArgs($constractor ? $constractor->getParameters() : [], $args, $type_convert));
    }

    /**
     * Instantiate based on the definition object.
     * The definition objects that instance creation can deal with are as follows.
     *
     *  string :
     *    - {ClassName}
     *    - {ClassName}::{factoryMathod}
     *      => Instantiate the target class with a constructor/factory method without arguments.
     *
     *  \Closure :
     *    - function() { ... }
     *    - \Closure::fromCallable( ... )
     *      => Just return execute result of closure without arguments.
     *
     *  array :
     *    {Factory} is able to set string ('{ClassName}', '{ClassName}::{factoryMathod}') or \Closure.
     *    - [{Factory}, arg1, arg2, ..., '@setup' => function($instance){ ... }]
     *    - [{Factory}, 'arg1' => value1, 'arg2' => value2, ..., '@setup' => function($instance){ ... }]
     *    - ['@factory' => {Factory}, 'arg1' => value1, 'arg2' => value2, ..., '@setup' => function($instance){ ... }]
     *      ⇒ Instantiate the target class with a constructor/factory method/closure with orderd/named arguments.
     *      NOTE:
     *        If the given args contains '@setup' callback `function($instance) { ... }` then invoke the callback with created new instance.
     *
     *  brank : (= null, '', [])
     *       ⇒ return null
     *
     *  other : (= already instantiated)
     *       ⇒ return input value
     *
     * If the $callable is true then the callable definition (closure, callable string like 'Class::method' or 'strlen',
     * callable array like [$object, 'method'] and invokable object) is returned as it is (it is treated as a value, not as a factory).
     * It is useful for the configuration that accepts both the callable and the instantiation definition (e.g. listeners, processors).
     * NOTE: The result is not checked whether it is callable or not, because some of the users accept the non callable object too.
     *
     * The DotAccessDelegator (e.g. Config::refer(), Config::promise()) of the definition itself and in the arrays of the definition
     * (recursively) is resolved before the instantiation, so that the shared configuration can be given to the argument.
     *   ex) [FooDriver::class, 'locale' => Config::refer(App::class, 'locale')]
     * NOTE: The DotAccessDelegator in the objects (e.g. the instance given as an argument) is not resolved,
     *       because the instance is passed as it is (and it may have the circular reference).
     *
     * @param  mixed $config
     * @param  bool  $callable true if the callable definition is returned as it is (default: false)
     * @return mixed
     */
    public static function instantiate($config, bool $callable = false)
    {
        while ($config instanceof DotAccessDelegator) {
            $config = $config->get();
        }
        if (\is_array($config)) {
            $changed = false;
            $config  = self::resolveDelegatorsInArray($config, $changed);
        }
        if ($callable && \is_callable($config)) {
            return $config;
        }
        if (Utils::isBlank($config)) {
            return null;
        }
        if ($config instanceof \Closure) {
            return $config();
        }
        if (is_string($config)) {
            [$class, $method] = Strings::split($config, '::', 2);
            return empty($method) ? new $class() : $class::$method() ;
        }
        if (is_array($config)) {
            $factory = static::remove($config, '@factory') ?? static::remove($config, 0);
            if ($factory === null) {
                throw new LogicException("Unable to instantiate, because of '@factory' or zero index valule is undefined.");
            }

            $setup  = static::remove($config, '@setup') ?? Callbacks::echoBack();
            $config = array_merge($config);
            if (!is_string($factory)) {
                return $setup(is_callable($factory) ? static::evaluate($factory, $config) : $factory);
            }
            [$class, $method] = Strings::split($factory, '::', 2);
            return $setup(empty($method) ? static::create($class, $config) : static::invoke($class, $method, $config)) ;
        }
        return $config;
    }

    /**
     * It checks the class or object uses given trait.
     *
     * @param  object|string $target
     * @param  string        $trait
     * @return boolean
     */
    public static function uses($target, string $trait): bool
    {
        $classes = array_merge([$target], class_parents($target));
        foreach ($classes as $class) {
            if (in_array($trait, class_uses($class), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get caller function name.
     *
     * @return string|null
     */
    public static function caller(): string|null
    {
        return debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2]['function'] ?? null ;
    }
}
