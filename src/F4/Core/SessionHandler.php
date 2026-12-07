<?php

declare(strict_types=1);

namespace F4\Core;

use InvalidArgumentException;
use LogicException;
use RuntimeException;
use SessionHandlerInterface as PhpSessionHandlerInterface;
use SessionIdInterface;
use SessionUpdateTimestampHandlerInterface;

use F4\Config;
use F4\Core\SessionHandlerInterface;

use function array_diff_key;
use function array_flip;
use function array_keys;
use function bin2hex;
use function headers_sent;
use function implode;
use function ini_get;
use function is_string;
use function preg_match;
use function random_bytes;
use function session_id;
use function session_name;
use function session_regenerate_id;
use function session_set_cookie_params;
use function session_set_save_handler;
use function session_start;
use function session_status;
use function session_unset;
use function session_write_close;

/**
 * A session handler that registers itself with PHP, applies its own cookie name and cookie
 * parameters, and stores data in $storage. Session ini settings come from php.ini.
 *
 * When no storage is given, PHP's native storage (files, redis, ...) is used through a composed
 * \SessionHandler. PHP advises against extending \SessionHandler, so it is wrapped, not extended.
 * To customize storage, either pass a \SessionHandlerInterface as $storage, or extend this class
 * and override the storage methods.
 */
class SessionHandler implements SessionHandlerInterface
{
    protected const array COOKIE_PARAMETER_KEYS = ['lifetime', 'path', 'domain', 'secure', 'httponly', 'samesite'];

    /**
     * Whether PHP's live session is this handler's: the one with the id this handler last had open.
     * Each handler has its own cookie name, so another handler's session has a different id.
     */
    public bool $started {
        get => session_status() === PHP_SESSION_ACTIVE && session_id() === $this->sessionId;
    }
    protected PhpSessionHandlerInterface $storage;
    /**
     * The id this handler's session had when it was last open in this request, if any.
     */
    protected ?string $sessionId = null;
    protected array $parameters = [];

    public function __construct(
        ?PhpSessionHandlerInterface $storage = null,
        protected string $name = Config::SESSION_COOKIE_NAME,
        array $parameters = [],
    ) {
        $this->storage = $storage ?? new \SessionHandler();
        $this->setParameters([
            'lifetime' => Config::SESSION_LIFETIME,
            'path' => Config::SESSION_PATH,
            'domain' => Config::SESSION_DOMAIN ?? '',
            'secure' => Config::SESSION_SECURE_ONLY,
            'httponly' => Config::SESSION_HTTP_ONLY,
            'samesite' => Config::SESSION_SAME_SITE,
            ...$parameters,
        ]);
    }

    // Session control

    public function start(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            throw new LogicException(message: 'A session is already active, it must be closed before another one is started');
        }
        if (headers_sent()) {
            throw new RuntimeException(message: 'Failed to start session: headers already sent');
        }
        if (!session_set_save_handler($this, false)) {
            return false;
        }
        session_name($this->name);
        // PHP refuses cookie parameters when php.ini disables cookies, and they would not be used
        if (ini_get('session.use_cookies') && !session_set_cookie_params($this->parameters)) {
            return false;
        }
        $this->selectSessionId();
        if (!session_start()) {
            return false;
        }
        $this->sessionId = session_id();
        return true;
    }
    public function commit(): bool
    {
        return session_status() !== PHP_SESSION_ACTIVE || session_write_close();
    }
    public function get(?string $key = null): mixed
    {
        $this->ensureStarted();
        return $key === null ? $_SESSION : ($_SESSION[$key] ?? null);
    }
    public function set(string $key, mixed $value): mixed
    {
        $this->ensureStarted();
        return $_SESSION[$key] = $value;
    }
    public function regenerate(bool $deleteOldSession = false): bool
    {
        $this->ensureStarted();
        if (!session_regenerate_id($deleteOldSession)) {
            throw new RuntimeException(message: 'Failed to regenerate the session ID');
        }
        $this->sessionId = session_id();
        return true;
    }
    public function reset(): bool
    {
        $this->ensureStarted();
        if (!session_unset()) {
            throw new RuntimeException(message: 'Failed to reset the session');
        }
        return true;
    }
    public function getName(): string
    {
        return $this->name;
    }
    public function setName(string $name): bool
    {
        $this->name = $name;
        return true;
    }
    public function getParameters(): array
    {
        return $this->parameters;
    }
    public function setParameters(array $parameters): bool
    {
        if ($unknown = array_diff_key($parameters, array_flip(static::COOKIE_PARAMETER_KEYS))) {
            throw new InvalidArgumentException(message: 'Unknown session cookie parameters: ' . implode(separator: ', ', array: array_keys($unknown)));
        }
        $this->parameters = [...$this->parameters, ...$parameters];
        return true;
    }

    // Storage, delegated to $storage

    public function open(string $path, string $name): bool
    {
        return $this->storage->open($path, $name);
    }
    public function close(): bool
    {
        return $this->storage->close();
    }
    public function read(string $id): string|false
    {
        return $this->storage->read($id);
    }
    public function write(string $id, string $data): bool
    {
        return $this->storage->write($id, $data);
    }
    public function destroy(string $id): bool
    {
        return $this->storage->destroy($id);
    }
    public function gc(int $max_lifetime): int|false
    {
        return $this->storage->gc($max_lifetime);
    }
    public function create_sid(): string
    {
        if ($this->storage instanceof SessionIdInterface) {
            return $this->storage->create_sid();
        }
        /**
         * Storage without its own id generator gets an id in PHP's default format: 32 hex characters,
         * 128 random bits. PHP's own generator is not reachable here: \SessionHandler::create_sid()
         * needs an open native handler, and session_create_id() would call back into this method.
         */
        return bin2hex(random_bytes(16));
    }
    public function validateId(string $id): bool
    {
        // An id this handler already had open in this request is known, even if nothing was stored yet
        if ($id === $this->sessionId) {
            return true;
        }
        if ($this->storage instanceof SessionUpdateTimestampHandlerInterface) {
            return $this->storage->validateId($id);
        }
        // Storage without its own validation, such as PHP's native one: an id is known when reading
        // it finds data, as PHP does for user handlers.
        $data = $this->storage->read($id);
        if ($data === false) {
            // The read failed, which says nothing about the id. Accept it, so that the session's own
            // read in session_start() reports the failure, instead of replacing or deleting the session.
            return true;
        }
        if ($data === '') {
            // Unknown. Reading may have created an empty record (the native files store does), so
            // remove it. Only a record without data can get here, so nothing is lost.
            $this->storage->destroy($id);
            return false;
        }
        return true;
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        if ($this->storage instanceof SessionUpdateTimestampHandlerInterface) {
            return $this->storage->updateTimestamp($id, $data);
        }
        return $this->write($id, $data);
    }

    /**
     * Chooses the id for the session about to start: the one this handler had open earlier in the
     * request, or else its own cookie. PHP keeps the previous session's id after a switch, so the
     * cookie has to be selected explicitly; without a valid one, PHP generates a fresh id.
     */
    protected function selectSessionId(): void
    {
        if ($this->sessionId !== null) {
            session_id($this->sessionId);
            return;
        }
        if (session_id() === '') {
            return;
        }
        $cookieId = ini_get('session.use_cookies') ? ($_COOKIE[$this->name] ?? '') : '';
        $isValidId = is_string($cookieId) && preg_match('/^[a-zA-Z0-9,-]{1,256}$/', $cookieId) === 1;
        session_id($isValidId ? $cookieId : '');
    }
    /**
     * Starts this handler's session on first use. If another handler's session is live, start()
     * refuses, as PHP has only one session.
     */
    protected function ensureStarted(): void
    {
        if (!$this->started && !$this->start()) {
            throw new RuntimeException(message: 'Failed to start the session');
        }
    }
}
