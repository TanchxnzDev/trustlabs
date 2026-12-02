<?php

declare(strict_types=1);

namespace Core\Http;

/** HTTP response (django.http.HttpResponse). */
class Response
{
    /** @var array<string, string> */
    public array $headers = [];
    /** @var list<array{name:string,value:string,options:array}> */
    public array $cookies = [];

    public function __construct(
        public string $content = '',
        public int $status = 200,
        array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            $this->setHeader($name, $value);
        }
        if (!$this->hasHeader('Content-Type')) {
            $this->setHeader('Content-Type', 'text/html; charset=utf-8');
        }
    }

    public function setHeader(string $name, string $value): static
    {
        $this->headers[$this->normalize($name)] = $value;
        return $this;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[$this->normalize($name)]);
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[$this->normalize($name)] ?? null;
    }

    public function setCookie(string $name, string $value, array $options = []): static
    {
        $this->cookies[] = ['name' => $name, 'value' => $value, 'options' => $options];
        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}", true);
            }
            foreach ($this->cookies as $cookie) {
                setcookie($cookie['name'], $cookie['value'], $cookie['options'] + ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
            }
        }
        $this->sendBody();
    }

    protected function sendBody(): void
    {
        echo $this->content;
    }

    private function normalize(string $name): string
    {
        return implode('-', array_map('ucfirst', explode('-', strtolower($name))));
    }
}
