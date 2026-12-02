<?php

declare(strict_types=1);

namespace Core\Http;

/**
 * HTTP request (django.http.HttpRequest).
 * GET -> $request->query, POST/JSON body -> $request->data, files -> $request->files.
 */
class Request
{
    /** Values attached by middleware (user, session, csrf token, matched route ...). */
    public array $attributes = [];
    public ?object $user = null;
    /** Route parameters, e.g. ['pk' => 12]. */
    public array $params = [];

    private ?array $jsonCache = null;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $files = [],
        public readonly array $cookies = [],
        public readonly array $server = [],
        public readonly string $body = '',
        public readonly string $basePath = '',
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = rawurldecode(parse_url($uri, PHP_URL_PATH) ?: '/');

        // When served from a sub folder (e.g. http://localhost/trustlab/), strip that prefix.
        $basePath = '';
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $scriptDir = rtrim(dirname($script), '/');
        if (PHP_SAPI !== 'cli-server' && $scriptDir !== '' && $scriptDir !== '.') {
            foreach ([$scriptDir, preg_replace('#/public$#', '', $scriptDir)] as $candidate) {
                if ($candidate !== '' && (str_starts_with($path, $candidate . '/') || $path === $candidate)) {
                    $basePath = $candidate;
                    break;
                }
            }
        }
        if ($basePath !== '') {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        $body = (string) file_get_contents('php://input');

        return new self(
            method: $method,
            path: '/' . ltrim($path, '/'),
            query: $_GET,
            post: $_POST,
            files: UploadedFile::normalize($_FILES),
            cookies: $_COOKIE,
            server: $_SERVER,
            body: $body,
            basePath: $basePath,
        );
    }

    /** Build a request by hand (tests, CLI). */
    public static function create(
        string $method,
        string $path,
        array $data = [],
        array $headers = [],
        array $files = [],
        ?string $json = null,
    ): self {
        $method = strtoupper($method);
        $server = ['REQUEST_METHOD' => $method, 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '127.0.0.1'];
        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            if (!in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $key = 'HTTP_' . $key;
            }
            $server[$key] = $value;
        }
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'GET') {
            $query = array_merge($query, $data);
            $data = [];
        }
        if ($json !== null) {
            $server['CONTENT_TYPE'] = 'application/json';
        }
        return new self($method, $path, $query, $json === null ? $data : [], $files, [], $server, $json ?? '');
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $key = strtoupper(str_replace('-', '_', $name));
        return $this->server['HTTP_' . $key] ?? $this->server[$key] ?? $default;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower((string) $this->header('Content-Type', '')), 'application/json');
    }

    /** True when the client prefers a JSON answer (fetch/XHR or Accept: application/json). */
    public function wantsJson(): bool
    {
        return $this->isJson()
            || str_contains((string) $this->header('Accept', ''), 'application/json')
            || strtolower((string) $this->header('X-Requested-With', '')) === 'xmlhttprequest'
            || str_starts_with($this->path, '/api/');
    }

    public function json(): array
    {
        if ($this->jsonCache === null) {
            $decoded = $this->body !== '' ? json_decode($this->body, true) : [];
            $this->jsonCache = is_array($decoded) ? $decoded : [];
        }
        return $this->jsonCache;
    }

    /** Request body as an array: JSON body or form fields (DRF's request.data). */
    public function data(): array
    {
        return $this->isJson() ? $this->json() : $this->post;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $data = $this->data();
        return $data[$key] ?? $this->query[$key] ?? $default;
    }

    public function file(string $key): UploadedFile|array|null
    {
        return $this->files[$key] ?? null;
    }

    public function isSecure(): bool
    {
        return (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off')
            || strtolower((string) $this->header('X-Forwarded-Proto', '')) === 'https';
    }

    public function host(): string
    {
        return strtolower((string) ($this->header('Host') ?? $this->server['SERVER_NAME'] ?? 'localhost'));
    }

    public function scheme(): string
    {
        return $this->isSecure() ? 'https' : 'http';
    }

    /** Absolute URL for a path on this site (request.build_absolute_uri). */
    public function absoluteUrl(string $path = ''): string
    {
        return $this->scheme() . '://' . $this->host() . $this->basePath . '/' . ltrim($path, '/');
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '');
    }

    public function isMethodSafe(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS', 'TRACE'], true);
    }
}
