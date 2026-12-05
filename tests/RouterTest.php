<?php

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    private function req(string $method, string $path, array $body = [], array $query = []): Request
    {
        return new Request($method, $path, $query, $body);
    }

    public function testArrayDaAcaoViraJson200(): void
    {
        $router = new Router();
        $router->get('/ping', fn () => ['ok' => true]);

        $res = $router->dispatch($this->req('GET', '/ping'));

        $this->assertSame(200, $res->status());
        $this->assertSame(['ok' => true], $res->data());
    }

    public function testParametrosDaUrlChegamNaAcao(): void
    {
        $router = new Router();
        $router->get('/quadros/{id:\d+}/receitas/{idReceita}', fn (Request $r) => [
            'id' => $r->param('id'),
            'idReceita' => $r->param('idReceita'),
        ]);

        $res = $router->dispatch($this->req('GET', '/quadros/7/receitas/42'));

        $this->assertSame(['id' => '7', 'idReceita' => '42'], $res->data());
    }

    public function testRestricaoDoParametroEscolheARotaCerta(): void
    {
        $router = new Router();
        $router->put('/quadros/ordem', fn () => ['rota' => 'ordem']);
        $router->put('/quadros/{id:\d+}', fn () => ['rota' => 'editar']);

        $this->assertSame(['rota' => 'ordem'], $router->dispatch($this->req('PUT', '/quadros/ordem'))->data());
        $this->assertSame(['rota' => 'editar'], $router->dispatch($this->req('PUT', '/quadros/3'))->data());
    }

    public function testBarraNoFinalEBarrasRepetidasSaoIgnoradas(): void
    {
        $router = new Router();
        $router->get('/quadros', fn () => ['ok' => true]);

        $this->assertSame(200, $router->dispatch($this->req('GET', '//quadros/'))->status());
    }

    public function testRotaInexistenteResponde404(): void
    {
        $res = (new Router())->dispatch($this->req('GET', '/nada'));

        $this->assertSame(404, $res->status());
        $this->assertFalse($res->data()['success']);
    }

    public function testMetodoErradoResponde405ComAllow(): void
    {
        $router = new Router();
        $router->get('/quadros', fn () => []);
        $router->post('/quadros', fn () => []);

        $res = $router->dispatch($this->req('DELETE', '/quadros'));

        $this->assertSame(405, $res->status());
        $this->assertSame('GET, POST', $res->headers()['Allow']);
    }

    public function testHttpExceptionViraRespostaDeErro(): void
    {
        $router = new Router();
        $router->get('/x', fn () => throw new HttpException(404, 'Quadro não encontrado'));

        $res = $router->dispatch($this->req('GET', '/x'));

        $this->assertSame(404, $res->status());
        $this->assertSame(
            ['success' => false, 'error' => 'Quadro não encontrado', 'mensagem' => 'Quadro não encontrado'],
            $res->data()
        );
    }

    public function testExcecaoInesperadaResponde500SemDetalheTecnico(): void
    {
        $router = new Router();
        $router->get('/x', fn () => throw new RuntimeException('SQLSTATE[42S02] tabela sumiu'));

        $res = $router->dispatch($this->req('GET', '/x'));

        $this->assertSame(500, $res->status());
        $this->assertStringNotContainsString('SQLSTATE', json_encode($res->data()));
    }

    public function testAcaoPodeDevolverResponseComOutroStatus(): void
    {
        $router = new Router();
        $router->post('/quadros', fn () => Response::created(['id' => 1]));

        $this->assertSame(201, $router->dispatch($this->req('POST', '/quadros'))->status());
    }

    public function testAcaoDeControllerUsaOResolver(): void
    {
        $controller = new class {
            public function show(Request $r): array
            {
                return ['id' => (int) $r->param('id')];
            }
        };

        $router = new Router(fn () => $controller);
        $router->get('/itens/{id}', [get_class($controller), 'show']);

        $this->assertSame(['id' => 5], $router->dispatch($this->req('GET', '/itens/5'))->data());
    }

    // ---- Grupos e middlewares ------------------------------------------------

    public function testGrupoSomaPrefixosEAcumulaMiddlewares(): void
    {
        $ordem  = [];
        $router = new Router();
        $router->alias('a', function (Request $r, Closure $next) use (&$ordem) {
            $ordem[] = 'a';
            return $next($r);
        });
        $router->alias('b', function (Request $r, Closure $next) use (&$ordem) {
            $ordem[] = 'b';
            return $next($r);
        });

        $router->group(['prefix' => '/admin', 'middleware' => 'a'], function (Router $r) use (&$ordem) {
            $r->group(['prefix' => 'categorias', 'middleware' => ['b']], function (Router $r) use (&$ordem) {
                $r->get('/{id}', function () use (&$ordem) {
                    $ordem[] = 'acao';
                    return [];
                });
            });
        });

        $res = $router->dispatch($this->req('GET', '/admin/categorias/3'));

        $this->assertSame(200, $res->status());
        $this->assertSame(['a', 'b', 'acao'], $ordem);
    }

    public function testMiddlewareRecebeArgumentosEPodeBarrar(): void
    {
        $recebidos = null;
        $router    = new Router();
        $router->alias('throttle', function (Request $r, Closure $next, ...$args) use (&$recebidos) {
            $recebidos = $args;
            throw new HttpException(429, 'Muitas solicitações.');
        });
        $router->post('/login', fn () => ['ok' => true])->middleware('throttle:login,5,900');

        $res = $router->dispatch($this->req('POST', '/login'));

        $this->assertSame(['login', '5', '900'], $recebidos);
        $this->assertSame(429, $res->status());
    }

    public function testMiddlewareDeLoginAnexaOUsuario(): void
    {
        $router = new Router();
        $router->alias('auth', function (Request $r, Closure $next) {
            $r->setUser(['id' => 9]);
            return $next($r);
        });
        $router->group(['middleware' => 'auth'], function (Router $r) {
            $r->get('/eu', fn (Request $req) => ['id' => $req->userId()]);
        });

        $this->assertSame(['id' => 9], $router->dispatch($this->req('GET', '/eu'))->data());
    }

    public function testExigirAdminBarraQuemNaoEAdmin(): void
    {
        $router = Router::comMiddlewaresPadrao();
        $router->alias('auth', function (Request $r, Closure $next) {
            $r->setUser(['id' => 1, 'is_admin' => 0]);
            return $next($r);
        });
        $router->get('/admin', fn () => ['ok' => true])->middleware(['auth', 'admin']);

        $this->assertSame(403, $router->dispatch($this->req('GET', '/admin'))->status());
    }

    // ---- Request ---------------------------------------------------------------

    public function testIdsDescartaValoresInvalidos(): void
    {
        $req = $this->req('POST', '/x', ['ids' => [3, '4', 'abc', -1, 0]]);

        $this->assertSame([3, 4], $req->ids('ids'));
        $this->assertSame([], $req->ids('naoExiste'));
    }
}
