<?php

/**
 * Ponto de entrada da API. O .htaccess manda para cá toda URL que não é
 * um arquivo existente; o roteador encontra a rota em routes/api.php.
 */

require_once __DIR__ . '/config/core.php';

use App\Http\Request;
use App\Http\Router;

$router = Router::comMiddlewaresPadrao();
(require __DIR__ . '/routes/api.php')($router);

$router->dispatch(Request::fromGlobals())->send();
