<?php

namespace App\Http;

/**
 * Resposta JSON. As ações dos controllers podem devolver um array (vira
 * 200 com o array em JSON) ou um Response quando precisam de outro status
 * ou de cabeçalhos.
 */
class Response
{
    public function __construct(
        private mixed $data = null,
        private int $status = 200,
        private array $headers = [],
    ) {}

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self($data, $status, $headers);
    }

    /** Recurso criado (201) */
    public static function created(mixed $data): self
    {
        return new self($data, 201);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function data(): mixed
    {
        return $this->data;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('Content-Type: application/json; charset=UTF-8');
            foreach ($this->headers as $name => $value) {
                header("$name: $value");
            }
        }

        echo json_encode($this->data, JSON_UNESCAPED_UNICODE);
    }
}
