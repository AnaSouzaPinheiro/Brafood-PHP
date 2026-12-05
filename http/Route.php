<?php

namespace App\Http;

/**
 * Uma rota: método + padrão de URL + ação + middlewares.
 *
 * Padrões aceitos na URL:
 *   {id}         qualquer trecho sem barra
 *   {id:\d+}     com expressão regular própria (ex.: só números)
 */
class Route
{
    private string $regex;

    /** @param callable|array{0: class-string, 1: string} $action */
    public function __construct(
        private string $method,
        private string $uri,
        private $action,
        private array $middleware = [],
    ) {
        $this->uri   = '/' . trim($uri, '/');
        $this->regex = self::compilar($this->uri);
    }

    private static function compilar(string $uri): string
    {
        $regex = preg_replace_callback(
            '#\{(\w+)(?::([^}]+))?\}#',
            fn ($m) => '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')',
            $uri
        );

        return '#^' . $regex . '$#';
    }

    /** Adiciona middlewares só a esta rota (ex.: ->middleware('throttle:ia,20,3600')) */
    public function middleware(string|array $middleware): self
    {
        $this->middleware = array_merge($this->middleware, (array) $middleware);
        return $this;
    }

    /** Parâmetros da URL se o caminho casa com a rota; null se não casa */
    public function match(string $path): ?array
    {
        if (!preg_match($this->regex, $path, $m)) {
            return null;
        }

        return array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    public function action(): callable|array
    {
        return $this->action;
    }

    public function middlewares(): array
    {
        return $this->middleware;
    }
}
