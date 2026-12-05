<?php

namespace App\Http;

/**
 * A requisição que chegou: método, caminho, query string, corpo e os
 * parâmetros extraídos da URL pela rota (ex.: {id} em /quadros/{id}).
 * Os middlewares podem anexar o usuário autenticado.
 */
class Request
{
    /** Parâmetros da URL definidos pela rota que casou */
    private array $params = [];

    /** Usuário autenticado (preenchido pelo middleware 'auth') */
    private ?array $user = null;

    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $files = [],
    ) {
        $this->method = strtoupper($method);
        $this->path   = self::normalizarCaminho($path);
    }

    /**
     * Monta a requisição a partir das superglobais do PHP.
     * $basePath é a pasta onde a API está publicada (ex.: /api), que não faz
     * parte do caminho da rota. Se não vier, é deduzida do index.php.
     */
    public static function fromGlobals(?string $basePath = null): self
    {
        $basePath ??= rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rawurldecode($path);
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }

        // JSON no corpo (padrão da API); formulários multipart caem no $_POST
        $body = $_POST;
        $tipo = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (stripos($tipo, 'application/json') !== false) {
            $json = json_decode((string) file_get_contents('php://input'), true);
            $body = is_array($json) ? $json : [];
        }

        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_GET, $body, $_FILES);
    }

    private static function normalizarCaminho(string $path): string
    {
        $path = '/' . trim($path, '/');
        return preg_replace('#/+#', '/', $path);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Valor da query string (?chave=valor) */
    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** Valor do corpo da requisição */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body);
    }

    /** Corpo inteiro */
    public function all(): array
    {
        return $this->body;
    }

    /** Lista de ids do corpo: só inteiros positivos (o resto é descartado) */
    public function ids(string $key): array
    {
        $valor = $this->body[$key] ?? [];
        if (!is_array($valor)) return [];
        return array_values(array_filter(array_map('intval', $valor), fn ($i) => $i > 0));
    }

    public function file(string $key): ?array
    {
        return $this->files[$key] ?? null;
    }

    /** Parâmetro da URL, ex.: param('id') em /quadros/{id} */
    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function user(): ?array
    {
        return $this->user;
    }

    /** Id do usuário autenticado. Só use em rotas protegidas pelo middleware 'auth'. */
    public function userId(): int
    {
        return (int) ($this->user['id'] ?? 0);
    }

    public function setUser(?array $user): void
    {
        $this->user = $user;
    }
}
