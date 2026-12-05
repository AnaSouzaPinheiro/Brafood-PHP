<?php

namespace App\Http;

use RuntimeException;

/**
 * Interrompe a ação e responde com um status de erro. O roteador captura e
 * transforma em JSON: { success: false, error, mensagem }.
 *
 *   throw new HttpException(404, 'Quadro não encontrado');
 */
class HttpException extends RuntimeException
{
    public function __construct(
        private int $status,
        string $mensagem,
        private array $headers = [],
    ) {
        parent::__construct($mensagem);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function toResponse(): Response
    {
        $msg = $this->getMessage();

        // "error" e "mensagem" juntos: o front lê um ou outro conforme a tela
        return Response::json(
            ['success' => false, 'error' => $msg, 'mensagem' => $msg],
            $this->status,
            $this->headers
        );
    }
}
