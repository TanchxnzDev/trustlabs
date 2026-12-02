<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Http\HttpException;

/**
 * URL configuration (django.urls). Patterns are matched in the order they are added.
 *
 *   $r->path('bookings/<int:pk>/check-in', [BookingController::class, 'checkIn'], 'booking-check-in', methods: ['POST']);
 *   $r->group('api/', function (Router $r) { ... }, middleware: ['auth']);
 */
final class Router
{
    private static ?Router $instance = null;

    /** @var list<Route> */
    private array $routes = [];
    /** @var array<string, Route> */
    private array $named = [];
    private string $prefix = '';
    /** @var list<string> */
    private array $groupMiddleware = [];
    private string $basePath = '';

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public static function setInstance(?self $router): void
    {
        self::$instance = $router;
    }

    public function setBasePath(string $basePath): void
    {
        $this->basePath = rtrim($basePath, '/');
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    public function path(string $pattern, mixed $handler, ?string $name = null, array $methods = [], array $middleware = []): Route
    {
        $full = ltrim($this->prefix . ltrim($pattern, '/'), '/');
        $route = new Route($full, $handler, $name, array_map('strtoupper', $methods), [...$this->groupMiddleware, ...$middleware]);
        $this->routes[] = $route;
        if ($name !== null) {
            if (isset($this->named[$name])) {
                throw new \LogicException("Duplicate route name: {$name}");
            }
            $this->named[$name] = $route;
        }
        return $route;
    }

    public function group(string $prefix, callable $define, array $middleware = []): void
    {
        [$oldPrefix, $oldMw] = [$this->prefix, $this->groupMiddleware];
        $this->prefix = $oldPrefix . ltrim($prefix, '/');
        $this->groupMiddleware = [...$oldMw, ...$middleware];
        try {
            $define($this);
        } finally {
            [$this->prefix, $this->groupMiddleware] = [$oldPrefix, $oldMw];
        }
    }

    /** Load a urls.php file that receives $router (django.urls.include). */
    public function include(string $prefix, string $file, array $middleware = []): void
    {
        $this->group($prefix, function (Router $router) use ($file): void {
            (static function (Router $router, string $file): void {
                require $file;
            })($router, $file);
        }, $middleware);
    }

    /**
     * @return array{0: Route, 1: array<string, int|string>}
     */
    public function resolve(string $method, string $path): array
    {
        $allowed = [];
        foreach ($this->candidates($path) as $candidate) {
            foreach ($this->routes as $route) {
                $params = $route->match($candidate);
                if ($params === null) {
                    continue;
                }
                if ($route->allows($method)) {
                    return [$route, $params];
                }
                $allowed = [...$allowed, ...$route->methods];
            }
            if ($allowed !== []) {
                throw new HttpException(405, '', ['allowed' => array_values(array_unique($allowed))]);
            }
        }
        throw HttpException::notFound();
    }

    /**
     * The old Django API answered both "jobs/1" and "jobs/1/"; accept either form.
     * @return list<string>
     */
    private function candidates(string $path): array
    {
        $path = '/' . ltrim($path, '/');
        if ($path === '/') {
            return ['/'];
        }
        $trimmed = rtrim($path, '/');
        return $trimmed === $path ? [$path] : [$trimmed, $path];
    }

    public function reverse(string $name, array $params = [], array $query = []): string
    {
        $route = $this->named[$name] ?? throw new \InvalidArgumentException("No route named '{$name}'");
        $url = $this->basePath . $route->build($params);
        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    public function has(string $name): bool
    {
        return isset($this->named[$name]);
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }
}
