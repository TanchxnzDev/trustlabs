<?php

declare(strict_types=1);

namespace Core\Http;

use Core\Db\DatabaseError;
use Core\Forms\ValidationError;
use Core\Middleware\Middleware;
use Core\Routing\Route;
use Core\Routing\Router;
use Core\Template\View;

/**
 * Request handler (django.core.handlers): resolve URL -> run middleware -> call view ->
 * turn exceptions into 400/401/403/404/405/500 responses.
 */
final class Kernel
{
    /**
     * @param list<class-string<Middleware>> $middleware global middleware, outermost first
     * @param array<string, class-string<Middleware>> $aliases route middleware ("auth", "role")
     */
    public function __construct(
        private readonly Router $router,
        private readonly array $middleware,
        private readonly array $aliases = [],
    ) {
    }

    public function handle(Request $request): Response
    {
        $this->router->setBasePath($request->basePath);
        View::setRequest($request);
        try {
            try {
                [$route, $params] = $this->router->resolve($request->method, $request->path);
                $request->attributes['route'] = $route;
                $request->params = $params;
            } catch (HttpException $e) {
                // Still run global middleware (session, user) so error pages can render the layout.
                $route = null;
                $routeError = $e;
            }
            $stack = $this->middleware;
            $core = function (Request $req) use ($route, &$routeError): Response {
                if ($route === null) {
                    throw $routeError;
                }
                return $this->runRoute($req, $route);
            };
            return $this->pipeline($stack, $core, $request);
        } catch (\Throwable $e) {
            return $this->renderException($request, $e);
        }
    }

    private function runRoute(Request $request, Route $route): Response
    {
        $middleware = [];
        foreach ($route->middleware as $spec) {
            [$alias, $args] = array_pad(explode(':', $spec, 2), 2, '');
            if ($alias === 'csrf_exempt') {
                continue;
            }
            $class = $this->aliases[$alias] ?? throw new \LogicException("Unknown route middleware '{$alias}'");
            $middleware[] = new $class(...($args === '' ? [] : explode(',', $args)));
        }
        return $this->pipeline($middleware, fn (Request $r) => $this->callHandler($r, $route), $request);
    }

    /**
     * @param list<class-string<Middleware>|Middleware> $stack
     */
    private function pipeline(array $stack, callable $core, Request $request): Response
    {
        $next = $core;
        foreach (array_reverse($stack) as $mw) {
            $instance = $mw instanceof Middleware ? $mw : new $mw();
            $next = fn (Request $r) => $instance->handle($r, $next);
        }
        return $next($request);
    }

    private function callHandler(Request $request, Route $route): Response
    {
        $handler = $route->handler;
        if (is_array($handler) && is_string($handler[0])) {
            $handler = [new $handler[0](), $handler[1]];
        }
        $result = $handler($request, ...array_values($request->params));
        return match (true) {
            $result instanceof Response => $result,
            is_array($result) || $result instanceof \JsonSerializable => new JsonResponse($result),
            is_string($result) => new Response($result),
            default => throw new \LogicException('View must return a Response, array or string'),
        };
    }

    private function renderException(Request $request, \Throwable $e): Response
    {
        if ($e instanceof ValidationError) {
            if ($request->wantsJson()) {
                return new JsonResponse($e->toArray(), $e->status);
            }
            return $this->errorPage($request, $e->status, $e->getMessage());
        }
        if ($e instanceof HttpException) {
            $headers = $e->status === 405 && isset($e->payload['allowed']) ? ['Allow' => implode(', ', $e->payload['allowed'])] : [];
            if ($request->wantsJson()) {
                return new JsonResponse(['detail' => $e->getMessage()] + array_diff_key($e->payload, ['allowed' => 1]), $e->status, $headers);
            }
            $r = $this->errorPage($request, $e->status, $e->getMessage());
            foreach ($headers as $k => $v) {
                $r->setHeader($k, $v);
            }
            return $r;
        }

        self::log($e, $request);
        $debug = (bool) settings('DEBUG', false);
        $message = $debug ? get_class($e) . ': ' . $e->getMessage() : HttpException::defaultMessage(500);
        if ($request->wantsJson()) {
            $payload = ['detail' => $message];
            if ($debug) {
                $payload['trace'] = explode("\n", $e->getTraceAsString());
                if ($e instanceof DatabaseError) {
                    $payload['sql'] = $e->sql;
                }
            }
            return new JsonResponse($payload, 500);
        }
        if ($debug) {
            $html = '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:monospace;padding:24px">'
                . '<h2>' . e(get_class($e)) . '</h2><p>' . e($e->getMessage()) . '</p>'
                . ($e instanceof DatabaseError ? '<pre>' . e((string) $e->sql) . '</pre>' : '')
                . '<p>' . e($e->getFile()) . ':' . $e->getLine() . '</p><pre>' . e($e->getTraceAsString()) . '</pre></body>';
            return new Response($html, 500);
        }
        return $this->errorPage($request, 500, $message);
    }

    private function errorPage(Request $request, int $status, string $message): Response
    {
        try {
            return View::render('errors/error.html.twig', ['status' => $status, 'message' => $message], $status);
        } catch (\Throwable) {
            return new Response('<!doctype html><meta charset="utf-8"><h1>' . $status . '</h1><p>' . e($message) . '</p>', $status);
        }
    }

    public static function log(\Throwable $e, ?Request $request = null): void
    {
        $dir = (string) settings('LOG_DIR', base_path('storage/logs'));
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf(
            "[%s] %s %s: %s in %s:%d\n%s\n\n",
            now()->format('Y-m-d H:i:s'),
            $request ? $request->method . ' ' . $request->path : 'cli',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString(),
        );
        @file_put_contents($dir . '/app-' . now()->format('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
