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
use F4\SessionRuntime;
use F4\Core\SessionHandlerInterface;

use function array_diff_key;
use function array_flip;
use function array_keys;
use function headers_sent;
use function implode;
use function in_array;
use function is_string;
use function preg_match;
use function session_create_id;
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
 * A session handler that registers itself with PHP, applies its own cookie name, cookie
 * parameters and start options, and stores data in $storage.
 *
 * When no storage is given, PHP's native storage (files, redis, ...) is used through a composed
 * \SessionHandler. PHP advises against extending \SessionHandler, so it is wrapped, not extended.
 * To customize storage, either pass a \SessionHandlerInterface as $storage, or extend this class
 * and override the storage methods.
 */
class SessionHandler implements SessionHandlerInterface
{
    protected const array COOKIE_PARAMETER_KEYS = ['lifetime', 'path', 'domain', 'secure', 'httponly', 'samesite'];

    public bool $started {
        get { return session_status() === PHP_SESSION_ACTIVE; }
    }
    protected PhpSessionHandlerInterface $storage;
    protected ?SessionIdInterface $nativeIdGenerator = null;
    protected array $parameters;

    public function __construct(
        ?PhpSessionHandlerInterface $storage = null,
        protected string $name = Config::SESSION_COOKIE_NAME,
        array $parameters = [],
        protected array $options = [],
    ) {
        $this->storage = $storage ?? new \SessionHandler();
        $this->parameters = [
            'lifetime' => Config::SESSION_LIFETIME,
            'path' => Config::SESSION_PATH,
            'domain' => Config::SESSION_DOMAIN ?? '',
            'secure' => Config::SESSION_SECURE_ONLY,
            'httponly' => Config::SESSION_HTTP_ONLY,
            'samesite' => Config::SESSION_SAME_SITE,
        ];
        $this->setParameters($parameters);
    }

    // Session control

    public function start(array $options = []): bool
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
        session_set_cookie_params($this->parameters);
        $this->resetSessionId();
        return session_start([...$this->options, ...$options]);
    }
    public function commit(): bool
    {
        return match (session_status() === PHP_SESSION_ACTIVE) {
            true => session_write_close(),
            default => true,
        };
    }
    public function get(?string $key = null): mixed
    {
        $this->ensureStarted();
        return match ($key === null) {
            true => $_SESSION ?? [],
            default => $_SESSION[$key] ?? null,
        };
    }
    public function set(string $key, mixed $value): mixed
    {
        $this->ensureStarted();
        return $_SESSION[$key] = $value;
    }
    public function regenerate(bool $deleteOldSession = false): bool
    {
        $this->ensureStarted();
        return session_regenerate_id($deleteOldSession);
    }
    public function reset(): bool
    {
        $this->ensureStarted();
        return session_unset();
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
        // Storage without its own id generator falls back to PHP's native one
        $this->nativeIdGenerator ??= new \SessionHandler();
        return $this->nativeIdGenerator->create_sid();
    }
    public function validateId(string $id): bool
    {
        if ($this->storage instanceof SessionUpdateTimestampHandlerInterface) {
            return $this->storage->validateId($id);
        }
        // Storage without validation treats an id as valid when it has data, as PHP does for user handlers
        return !in_array(needle: $this->storage->read($id), haystack: [false, ''], strict: true);
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        if ($this->storage instanceof SessionUpdateTimestampHandlerInterface) {
            return $this->storage->updateTimestamp($id, $data);
        }
        return $this->storage->write($id, $data);
    }

    /**
     * After session_write_close() PHP keeps the previous session's id, and session_start() would
     * reuse it instead of reading this session's own cookie. If an id is left over from an earlier
     * session in this request, replace it with this session's cookie value, or a fresh id.
     * On the first start of a request no id is set, and PHP reads the cookie itself.
     */
    protected function resetSessionId(): void
    {
        if (session_id() === '') {
            return;
        }
        $cookieId = $_COOKIE[$this->name] ?? null;
        session_id(match (is_string($cookieId) && preg_match('/^[a-zA-Z0-9,-]{1,256}$/', $cookieId) === 1) {
            true => $cookieId,
            default => session_create_id() ?: throw new RuntimeException(message: 'Failed to create session id'),
        });
    }
    protected function ensureStarted(): bool
    {
        if ($this->started) {
            return true;
        }
        if (SessionRuntime::current() !== $this) {
            throw new LogicException(message: 'Only the current session handler in SessionRuntime may start a session');
        }
        return match ($this->start()) {
            true => true,
            default => throw new RuntimeException(message: 'Failed to start session'),
        };
    }
}
