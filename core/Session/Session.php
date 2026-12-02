<?php

declare(strict_types=1);

namespace Core\Session;

/**
 * Session (request.session). Uses PHP native sessions in production and a plain
 * array in tests (Session::array()).
 */
class Session
{
    private array $data = [];
    private bool $native;
    private bool $started = false;

    private function __construct(bool $native)
    {
        $this->native = $native;
    }

    public static function native(array $config): self
    {
        $s = new self(true);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $dir = $config['path'] ?? null;
            if ($dir) {
                if (!is_dir($dir)) {
                    mkdir($dir, 0770, true);
                }
                session_save_path($dir);
            }
            session_name($config['cookie_name'] ?? 'tl_session');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.gc_maxlifetime', (string) ($config['lifetime'] ?? 1209600));
            session_set_cookie_params([
                'lifetime' => (int) ($config['lifetime'] ?? 1209600),
                'path' => $config['cookie_path'] ?? '/',
                'secure' => (bool) ($config['secure'] ?? false),
                'httponly' => true,
                'samesite' => $config['samesite'] ?? 'Lax',
            ]);
            session_start();
        }
        $s->data = &$_SESSION;
        $s->started = true;
        return $s;
    }

    public static function array(array $initial = []): self
    {
        $s = new self(false);
        $s->data = $initial;
        $s->started = true;
        return $s;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function forget(string $key): void
    {
        unset($this->data[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);
        return $value;
    }

    public function all(): array
    {
        return $this->data;
    }

    /** New session id, same data (call on login to stop session fixation: cycle_key). */
    public function regenerate(): void
    {
        if ($this->native && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** Drop all data and issue a new id (logout: session.flush). */
    public function flush(): void
    {
        foreach (array_keys($this->data) as $key) {
            unset($this->data[$key]);
        }
        $this->regenerate();
    }

    public function id(): string
    {
        return $this->native ? (string) session_id() : 'array-session';
    }

    public function save(): void
    {
        if ($this->native && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function isStarted(): bool
    {
        return $this->started;
    }
}
