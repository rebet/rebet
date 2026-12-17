<?php

declare(strict_types=1);

namespace Rebet\Tools\Translation;

use Override;
use Rebet\Tools\Config\Configurable;
use Rebet\Tools\Utility\Arrays;
use Rebet\Tools\Utility\Strings;

/**
 * Translator Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class Translator
{
    use Configurable;

    /**
     * {@inheritDoc}
     * @see https://github.com/rebet/rebet/blob/master/skeltons/app/config/tools.lp.php
     */
    #[Override]
    public static function defaultConfig()
    {
        return [
            'dictionary'      => FileDictionary::class, // @rebet-instantiable
            'resource_adder'  => [
                FileDictionary::class => function (FileDictionary $dictionary, ...$args): void { $dictionary->addLibraryResource(...$args); },
            ],
            'locale'          => \locale_get_default(),
            'fallback_locale' => 'en',
            'ordinalize'      => [
                'en' => fn(int $num) => in_array($num % 100, [11, 12, 13]) ? $num . 'th' : $num . (['th', 'st', 'nd', 'rd'][$num % 10] ?? 'th'),
            ],
        ];
    }

    /**
     * Dictionary
     *
     * @var Dictionary|null
     */
    protected static $dictionary = null;

    /**
     * No instantiation
     */
    private function __construct() {}

    /**
     * Add resource to the dictionary if will use the specified dictionary class.
     *
     * @param  string $class   of dictionary
     * @param  mixed  ...$args of dictionary resource parameters
     * @return void
     */
    public static function addResourceTo(string $class, ...$args): void
    {
        $dictionary = static::dictionary();
        if ($dictionary instanceof $class) {
            $resource_adder = static::config('resource_adder.' . $class, false);
            if ($resource_adder) {
                call_user_func($resource_adder, $dictionary, ...$args);
            }
        }
    }

    /**
     * Get the dictionary.
     *
     * @return Dictionary
     */
    public static function dictionary(): Dictionary
    {
        if (static::$dictionary === null) {
            static::$dictionary = static::configInstantiate('dictionary', expect: Dictionary::class);
        }
        return static::$dictionary;
    }

    /**
     * Get the locale.
     *
     * @return string|null
     */
    public static function getLocale(): string|null
    {
        return static::config('locale', false);
    }

    /**
     * Set locale by given locale
     *
     * @param  string      $locale          (default: null)
     * @param  string|null $fallback_locale if null given then do nothing (default: null)
     * @return void
     */
    public static function setLocale(string $locale, string|null $fallback_locale = null): void
    {
        static::setConfig(['locale' => $locale]);
        if ($fallback_locale !== null) {
            self::setConfig(['fallback_locale' => $fallback_locale]);
        }
    }

    /**
     * Get the fallback locale.
     *
     * @return string
     */
    public static function getFallbackLocale(): string
    {
        return static::config('fallback_locale');
    }

    /**
     * Reset the given language group resouces.
     *
     * @return void
     */
    public static function reset(): void
    {
        static::$dictionary = null;
    }

    /**
     * Get the grammar of given name.
     * This method get the value named "@{$name}" from translation resource.
     *
     * @param  string      $group
     * @param  string      $name
     * @param  mixed       $default (default: null)
     * @param  string|null $locale  (default: null)
     * @return mixed
     */
    public static function grammar(string $group, string $name, $default = null, string|null $locale = null)
    {
        return static::dictionary()->grammar($group, $name, $locale ?? static::config('locale'), $default);
    }

    /**
     * Get the translation for the given key.
     * If can not translate the given key then return null.
     *
     * This translator normally recursive search for translated text by given nested key, like below.
     *
     *  1) First, try to get 'custom.nested.key'
     *  2) If not found then try to get 'nested.key'
     *  3) If not found then try to get 'key'
     *  4) If still can not find it then return null
     *
     * If this behavior is not desirable, you can suppress recursive search by $recursive option.
     *
     * @param  string|null          $key         "{$group}.{$key}"
     * @param  array<string, mixed> $replacement (default: [])
     * @param  int|string|null      $selector    (default: null)
     * @param  bool                 $recursive   (default: true)
     * @param  string               $locale      (default: depend on configure)
     * @return string|null
     */
    public static function get(string|null $key, array $replacement = [], $selector = null, bool $recursive = true, string|null $locale = null): string|null
    {
        if ($key === null) {
            return null;
        }
        [$group, $key] = Strings::split($key, '.', 2);
        if ($key === null) {
            return null;
        }

        $locale ??= static::config('locale');
        $fallback   = static::config('fallback_locale');
        $dictionary = static::dictionary();
        $sentence   = $dictionary->sentence($group, $key, $locale === $fallback ? [$locale] : [$locale, $fallback], $selector, $recursive);
        if ($sentence === null || empty($replacement)) {
            return $sentence;
        }

        // The delimiter is needed only when the replacement contains the array (or the iterable) value.
        $delimiter = ', ';
        foreach ($replacement as $value) {
            if (is_iterable($value)) {
                $delimiter = $dictionary->grammar($group, 'delimiter', $locale, ', ');
                break;
            }
        }
        return static::replace($sentence, $replacement, $delimiter);
    }

    /**
     * Replace the placeholder in translation text by given replacement.
     *
     * @param  string|null          $sentence
     * @param  array<string, mixed> $replacement
     * @param  string               $delimiter   for join array to string (default: ', ')
     * @return string|null
     */
    public static function replace(string|null $sentence, array $replacement, string $delimiter = ', '): string|null
    {
        if ($sentence === null) {
            return null;
        }

        if (empty($replacement)) {
            return $sentence;
        }

        // NOTE: strtr() replaces the longest placeholder first (e.g. ':name_kana' is prior to ':name'),
        //       and the replaced value is never replaced again.
        $pairs = [];
        foreach ($replacement as $key => $value) {
            $pairs[':' . $key] = (string) (Arrays::implode($value, $delimiter) ?? $value ?? '');
        }

        return strtr($sentence, $pairs);
    }

    /**
     * Set the ordinalize callback for given locale.
     *
     * @param  string   $locale
     * @param  callable $ordinalize function($number):mixed
     * @return void
     */
    public static function setOrdinalize(string $locale, callable $ordinalize): void
    {
        static::setConfig(['ordinalize' => [$locale => \Closure::fromCallable($ordinalize)]]);
    }

    /**
     * Get the ordinalize number for given locale.
     * If the ordinalize for given locale is nothing then return given number as it is.
     *
     * @param  integer     $num
     * @param  string|null $locale (default: depend on self locale)
     * @return string
     */
    public static function ordinalize(int $num, string|null $locale = null): string
    {
        $locale ??= static::config('locale');
        $ordinalize = static::config("ordinalize.{$locale}", false, fn(int $num) => $num);
        return (string) $ordinalize($num);
    }
}
