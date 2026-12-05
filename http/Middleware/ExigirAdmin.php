<?php

namespace App\Http\Middleware;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use Closure;

/** 'admin': exige perfil de administrador. Use depois de 'auth'. */
class ExigirAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) {
            throw new HttpException(401, 'Não autenticado.');
        }

        if ((int) ($request->user()['is_admin'] ?? 0) !== 1) {
            throw new HttpException(403, 'Acesso negado.');
        }

        return $next($request);
    }
}
