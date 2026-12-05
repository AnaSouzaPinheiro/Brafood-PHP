<?php

/**
 * Rotas da API — todas as requisições passam pelo index.php, que carrega
 * este arquivo e despacha pelo App\Http\Router.
 *
 * Middlewares:
 *   auth                       token Bearer obrigatório (usuário em $request->user())
 *   admin                      perfil de administrador (use depois de 'auth')
 *   throttle:balde,max,janela  limite de chamadas por usuário/IP
 *
 * As rotas antigas (um arquivo .php por rota, nesta mesma pasta) estão
 * sendo migradas para cá aos poucos.
 */

use App\Controller\QuadroCtl;
use App\Controller\ReceitaCtl;
use App\Controller\RedefinicaoSenhaCtl;
use App\Http\Router;

return function (Router $router): void {

    // ---- Redefinição de senha (link do e-mail) --------------------------------
    $router->get('/senha/redefinir/{token}', [RedefinicaoSenhaCtl::class, 'verificar'])
        ->middleware('throttle:senha-verificar,30,900');
    $router->post('/senha/redefinir', [RedefinicaoSenhaCtl::class, 'redefinir'])
        ->middleware('throttle:senha-redefinir,10,900');

    // ---- Receitas ---------------------------------------------------------------
    $router->get('/receitas/populares', [ReceitaCtl::class, 'populares']);

    // ---- Quadros públicos (sem login) ----------------------------------------
    $router->get('/quadros/publico/{token}', [QuadroCtl::class, 'publico']);
    $router->get('/usuarios/{apelido}/quadros', [QuadroCtl::class, 'publicosDoUsuario']);

    // ---- Área logada -----------------------------------------------------------
    $router->group(['middleware' => 'auth'], function (Router $r) {

        // Quadros de receitas salvas
        $r->get('/quadros', [QuadroCtl::class, 'index']);
        $r->post('/quadros', [QuadroCtl::class, 'store']);
        $r->put('/quadros/ordem', [QuadroCtl::class, 'reordenar']);
        $r->get('/quadros/{id:\d+}', [QuadroCtl::class, 'show']);
        $r->put('/quadros/{id:\d+}', [QuadroCtl::class, 'update']);
        $r->delete('/quadros/{id:\d+}', [QuadroCtl::class, 'destroy']);
        $r->put('/quadros/{id:\d+}/publico', [QuadroCtl::class, 'publicar']);
        $r->get('/quadros/{id:\d+}/compras', [QuadroCtl::class, 'compras']);
        $r->post('/quadros/{id:\d+}/receitas', [QuadroCtl::class, 'adicionarReceitas']);
        $r->delete('/quadros/{id:\d+}/receitas', [QuadroCtl::class, 'removerReceitas']);
        $r->put('/quadros/{id:\d+}/receitas/ordem', [QuadroCtl::class, 'reordenarReceitas']);
        $r->delete('/quadros/{id:\d+}/receitas/{idReceita:\d+}', [QuadroCtl::class, 'removerReceita']);
        $r->get('/receitas/{id:\d+}/quadros', [QuadroCtl::class, 'estadoDaReceita']);
    });
};
