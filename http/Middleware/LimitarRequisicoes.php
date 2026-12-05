<?php

namespace App\Http\Middleware;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Service\ClientIp;
use App\Service\RateLimiter;
use App\Service\RequestThrottle;
use Closure;

/**
 * 'throttle:balde,max,janela': no máximo {max} chamadas a cada {janela}
 * segundos. A chave é o usuário logado (se a rota passou por 'auth') ou o
 * IP do visitante. Se o IP não identifica ninguém (ver ClientIp::confiavel),
 * o limite é ignorado em vez de bloquear todo mundo junto.
 */
class LimitarRequisicoes
{
    public function __construct(private ?RateLimiter $limitador = null) {}

    public function handle(Request $request, Closure $next, string $balde, string $max, string $janela): Response
    {
        if ($request->user()) {
            $chave = 'u' . $request->userId();
        } elseif (ClientIp::confiavel()) {
            $chave = ClientIp::obter();
        } else {
            return $next($request);
        }

        $espera = RequestThrottle::verificar(
            $this->limitador ?? new RateLimiter(),
            $balde,
            $chave,
            (int) $max,
            (int) $janela
        );

        if ($espera > 0) {
            $minutos = (int) ceil($espera / 60);
            throw new HttpException(
                429,
                "Muitas solicitações. Tente novamente em $minutos minuto(s).",
                ['Retry-After' => (string) $espera]
            );
        }

        return $next($request);
    }
}
