<?php

namespace App\Http\Middleware;

use App\Config\Auth;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use Closure;

/** 'auth': exige token Bearer válido e anexa o usuário ao Request. */
class Autenticar
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::usuarioAutenticado();

        if (!$user) {
            throw new HttpException(401, 'Não autenticado.');
        }

        $request->setUser($user);
        return $next($request);
    }
}
