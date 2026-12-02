<?php

declare(strict_types=1);

namespace Core\Routing;

/** One URL pattern (django.urls.path). */
final class Route
{
    private const CONVERTERS = [
        'int' => '[0-9]+',
        'str' => '[^/]+',
        'slug' => '[-a-zA-Z0-9_]+',
        'uuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
        'path' => '.+',
    ];

    public readonly string $regex;
    /** @var array<string, string> name => converter */
    public readonly array $converters;

    /**
     * @param string        $pattern    e.g. "bookings/<int:pk>/check-in" (no leading slash)
     * @param mixed         $handler    [ControllerClass, 'method'] or a callable
     * @param list<string>  $methods    allowed HTTP methods, empty = any
     * @param list<string>  $middleware route middleware aliases, e.g. ['auth', 'role:admin']
     */
    public function __construct(
        public readonly string $pattern,
        public readonly mixed $handler,
        public readonly ?string $name = null,
        public readonly array $methods = [],
        public readonly array $middleware = [],
    ) {
        $converters = [];
        $regex = preg_replace_callback(
            '/<(?:(\w+):)?(\w+)>/',
            function (array $m) use (&$converters): string {
                $type = $m[1] !== '' ? $m[1] : 'str';
                $converters[$m[2]] = $type;
                $re = self::CONVERTERS[$type] ?? throw new \InvalidArgumentException("Unknown path converter {$type}");
                return "(?P<{$m[2]}>{$re})";
            },
            self::quoteStatic($pattern),
        );
        $this->regex = '#^/' . $regex . '$#u';
        $this->converters = $converters;
    }

    /** Quote everything except the <conv:name> placeholders. */
    private static function quoteStatic(string $pattern): string
    {
        $parts = preg_split('/(<(?:\w+:)?\w+>)/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $out = '';
        foreach ($parts as $part) {
            $out .= preg_match('/^<(?:\w+:)?\w+>$/', $part) ? $part : preg_quote($part, '#');
        }
        return $out;
    }

    /** @return array<string, int|string>|null */
    public function match(string $path): ?array
    {
        if (!preg_match($this->regex, $path, $m)) {
            return null;
        }
        $params = [];
        foreach ($this->converters as $name => $type) {
            $params[$name] = $type === 'int' ? (int) $m[$name] : $m[$name];
        }
        return $params;
    }

    public function allows(string $method): bool
    {
        if ($this->methods === []) {
            return true;
        }
        return in_array($method, $this->methods, true) || ($method === 'HEAD' && in_array('GET', $this->methods, true));
    }

    public function build(array $params): string
    {
        $path = preg_replace_callback('/<(?:(\w+):)?(\w+)>/', function (array $m) use ($params): string {
            if (!array_key_exists($m[2], $params)) {
                throw new \InvalidArgumentException("Missing URL parameter '{$m[2]}' for route '{$this->name}'");
            }
            $value = (string) $params[$m[2]];
            return ($m[1] ?? '') === 'path' ? implode('/', array_map('rawurlencode', explode('/', $value))) : rawurlencode($value);
        }, $this->pattern);
        return '/' . $path;
    }
}
