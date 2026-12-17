<?php

declare(strict_types=1);

namespace Rebet\Http\Session;

use Override;
use Rebet\Http\Session\Storage\Bag\AttributeBag;
use Rebet\Http\Session\Storage\Bag\FlashBag;
use Rebet\Http\Session\Storage\Bag\MetadataBag;
use Rebet\Http\Session\Storage\SessionStorage;
use Rebet\Tools\Config\Configurable;
use Rebet\Tools\Exception\LogicException;
use Rebet\Tools\Utility\Securities;
use Rebet\Tools\Utility\Strings;
use Symfony\Component\HttpFoundation\Session\SessionBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageInterface;

/**
 * Session Class
 *
 * @package   Rebet
 * @author    github.com/rain-noise
 * @copyright Copyright (c) 2018 github.com/rain-noise
 * @license   MIT License https://github.com/rebet/rebet/blob/master/LICENSE
 */
class Session implements SessionInterface
{
    use Configurable;

    /**
     * {@inheritDoc}
     * @see https://github.com/rebet/rebet/blob/master/skeltons/app/config/http.lp.php
     */
    #[Override]
    public static function defaultConfig()
    {
        return [
            'storage' => SessionStorage::class, // @rebet-instantiable
        ];
    }

    /**
     * Current Session instance.
     *
     * @var Session|null
     */
    private static $current = null;

    /**
     * Session storage for this Session.
     *
     * @var SessionStorageInterface
     */
    protected $storage;

    /**
     * Create the session.
     *
     * @param SessionStorageInterface|null $storage (default: depend on configure)
     */
    public function __construct(SessionStorageInterface|null $storage = null)
    {
        $this->storage = $storage ?? static::configInstantiate('storage', expect: SessionStorageInterface::class);
        $this->storage->registerBag(new AttributeBag('attributes'));
        $this->storage->registerBag(new FlashBag('flashes'));
        self::$current = $this;
    }

    /**
     * Reset the current (latest instantiate) session instance and clear its storage.
     */
    public static function reset(): void
    {
        if (self::$current) {
            self::$current->storage->clear();
            self::$current = null;
        }
    }

    /**
     * Get the current (latest instantiate) session instance.
     */
    public static function current(): self|null
    {
        return self::$current;
    }

    /**
     * It checks exists the given name property in attribute session bag.
     *
     * @param  string $name
     * @return bool
     */
    #[Override]
    public function has(string $name): bool
    {
        return $this->attribute()->has($name);
    }

    /**
     * Get the value from attribute session bag.
     *
     * @param  string $name
     * @param  mixed  $default
     * @return mixed
     */
    #[Override]
    public function get(string $name, mixed $default = null): mixed
    {
        return $this->attribute()->get($name, $default);
    }

    /**
     * Set the value to attribute session bag.
     *
     * @param  string $name
     * @param  mixed  $value
     * @return void
     */
    #[Override]
    public function set(string $name, mixed $value): void
    {
        $this->attribute()->set($name, $value);
    }

    /**
     * Get the all attributes from attribute session bag.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function all(): array
    {
        return $this->attribute()->all();
    }

    /**
     * Replace the all attributes of attribute session bag.
     *
     * @param  array<string, mixed> $attributes
     * @return void
     */
    #[Override]
    public function replace(array $attributes): void
    {
        $this->attribute()->initialize($attributes);
    }

    /**
     * Remove the value from attribute session bag.
     *
     * @param  string $name
     * @return mixed
     */
    #[Override]
    public function remove(string $name): mixed
    {
        return $this->attribute()->remove($name);
    }

    /**
     * Clear all attributes of attribute session bag.
     *
     * @return void
     */
    #[Override]
    public function clear(): void
    {
        $this->storage->clear();
    }

    /**
     * Get the attributes session bag.
     *
     * @return AttributeBag
     */
    public function attribute(): AttributeBag
    {
        $bag = $this->storage->getBag('attributes');
        if (!$bag instanceof AttributeBag) {
            throw new LogicException('The "attributes" bag is not an AttributeBag.');
        }
        return $bag;
    }

    /**
     * Get the flashes session bag.
     *
     * @return FlashBag
     */
    public function flash(): FlashBag
    {
        $bag = $this->storage->getBag('flashes');
        if (!$bag instanceof FlashBag) {
            throw new LogicException('The "flashes" bag is not a FlashBag.');
        }
        return $bag;
    }

    /**
     * Get the meta data bag.
     *
     * @return MetadataBag
     */
    public function meta(): MetadataBag
    {
        return $this->getMetadataBag();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getMetadataBag(): MetadataBag
    {
        $bag = $this->storage->getMetadataBag();
        if (!$bag instanceof MetadataBag) {
            throw new LogicException('The metadata bag is not a Rebet MetadataBag.');
        }
        return $bag;
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function registerBag(SessionBagInterface $bag): void
    {
        $this->storage->registerBag($bag);
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getBag(string $name): SessionBagInterface
    {
        return $this->storage->getBag($name);
    }

    /**
     * Start the session
     *
     * @return boolean
     */
    #[Override]
    public function start(): bool
    {
        return $this->storage->start();
    }

    /**
     * It checks the session is started.
     *
     * @return boolean
     */
    #[Override]
    public function isStarted(): bool
    {
        return $this->storage->isStarted();
    }

    /**
     * Invalidates the current session.
     *
     * Clears all session attributes and flashes and regenerates the
     * session and deletes the old session from persistence.
     *
     * @param int|null $lifetime Sets the cookie lifetime for the session cookie. A null value
     *                           will leave the system settings unchanged, 0 sets the cookie
     *                           to expire with browser session. Time is in seconds, and is
     *                           not a Unix timestamp.
     *
     * @return bool True if session invalidated, false if error
     */
    #[Override]
    public function invalidate(int|null $lifetime = null): bool
    {
        $this->storage->clear();
        return $this->migrate(true, $lifetime);
    }

    /**
     * Migrates the current session to a new session id while maintaining all
     * session attributes.
     *
     * @param bool     $destroy  Whether to delete the old session or leave it to garbage collection
     * @param int|null $lifetime Sets the cookie lifetime for the session cookie. A null value
     *                           will leave the system settings unchanged, 0 sets the cookie
     *                           to expire with browser session. Time is in seconds, and is
     *                           not a Unix timestamp.
     *
     * @return bool True if session migrated, false if error
     */
    #[Override]
    public function migrate(bool $destroy = false, int|null $lifetime = null): bool
    {
        return $this->storage->regenerate($destroy, $lifetime);
    }

    /**
     * Force the session to be saved and closed.
     *
     * This method is generally not required for real sessions as
     * the session will be automatically saved at the end of
     * code execution.
     *
     * @return void
     */
    #[Override]
    public function save(): void
    {
        $this->storage->save();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getId(): string
    {
        return $this->storage->getId();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function setId(string $id): void
    {
        if ($this->storage->getId() !== $id) {
            $this->storage->setId($id);
        }
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getName(): string
    {
        return $this->storage->getName();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function setName(string $name): void
    {
        $this->storage->setName($name);
    }

    /**
     * Get and Set the session ID.
     *
     * @param  string|null $id (default: null)
     * @return string|self
     */
    public function id(string|null $id = null)
    {
        if ($id === null) {
            return $this->getId();
        }
        $this->setId($id);
        return $this;
    }

    /**
     * Peek the CSRF token value.
     * Note: without scope then token will be reusable, with scope then token will be one time token.
     *
     * @param  mixed       ...$scopes
     * @return string|null
     */
    public function token(...$scopes): string|null
    {
        $key = static::createTokenKey(...$scopes);
        return empty($scopes) ? $this->attribute()->get($key) : $this->flash()->peek($key);
    }

    /**
     * Generate the CSRF token value and set it to session.
     * Note: without scope then token will be reusable, with scope then token will be one time token.
     *
     * @param  mixed  ...$scopes
     * @return string of generated token
     */
    public function generateToken(...$scopes): string
    {
        $token = Securities::randomCode(40);
        $key   = static::createTokenKey(...$scopes);
        empty($scopes) ? $this->attribute()->set($key, $token) : $this->flash()->set($key, $token) ;
        return $token;
    }

    /**
     * Generate the reusable (not one time) CSRF token value when the token still not set.
     * If the token already set, then just return it.
     *
     * @return string
     */
    public function initReusableToken(): string
    {
        $token = $this->token();
        if (empty($token)) {
            $token = $this->generateToken();
        }
        return $token;
    }

    /**
     * Verify the CSRF token value.
     * Note: without scope then token will be reusable, with scope then token will be one time token.
     *
     * @param  string|null $token
     * @param  mixed       ...$scopes
     * @return bool
     */
    public function verifyToken(string|null $token, ...$scopes): bool
    {
        $key    = static::createTokenKey(...$scopes);
        $expect = empty($scopes) ? $this->attribute()->get($key) : $this->flash()->get($key);
        return $token === null || $expect == null ? false : hash_equals($token, $expect);
    }

    /**
     * Create token key from given scope.
     *
     * @param  mixed          ...$scopes
     * @return string
     * @throws LogicException when token scope contains ':'.
     */
    public static function createTokenKey(...$scopes): string
    {
        if (empty($scopes)) {
            return '_token';
        }
        foreach ($scopes as $scope) {
            if (Strings::contains("{$scope}", ':')) {
                throw new LogicException("Invalid token scope name '{$scope}' found. Token scope can not contains ':'.");
            }
        }
        return '_token:' . implode(':', $scopes);
    }

    /**
     * Analyze token scope from given key.
     *
     * @param  string             $key
     * @return array<int, string>
     * @throws LogicException     when invalid token key was given.
     */
    public static function analyzeTokenScope(string $key): array
    {
        if (!Strings::startsWith($key, '_token')) {
            throw new LogicException("Invalid token key '{$key}' was given. Token key must be starts with '_token'.");
        }
        $scopes = Strings::trim(Strings::ltrim($key, '_token', 1), ':');
        return empty($scopes) ? [] : explode(':', $scopes) ;
    }

    /**
     * Save inherit-data for next request.
     *
     * @param  string                    $name
     * @param  mixed                     $data
     * @param  string|array<int, string> $wildcard of request path without route prefix (default: '*')
     * @return self
     */
    public function saveInheritData(string $name, $data, $wildcard = '*'): self
    {
        $flash = $this->flash();
        $flash->set("_inherit_{$name}", array_merge(
            $flash->peek("_inherit_{$name}", []),
            [[(array) $wildcard, $data]],
        ));
        return $this;
    }

    /**
     * Load inherit-data of given request path if exists.
     * Note: This method remove all of inherit-data of given name.
     *
     * @param  string       $name
     * @param  string       $request_path without route prefix
     * @param  mixed        $default      (default: [])
     * @return array<mixed>
     */
    public function loadInheritData(string $name, string $request_path, $default = []): array
    {
        $flash   = $this->flash();
        $inherit = [];
        foreach ($flash->get("_inherit_{$name}", []) as $key => [$wildcard, $data]) {
            if (Strings::wildmatch($request_path, $wildcard)) {
                $inherit = array_merge($inherit, $data);
            }
        }
        return empty($inherit) ? $default : $inherit ;
    }
}
