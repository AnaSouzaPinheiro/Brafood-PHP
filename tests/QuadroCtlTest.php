<?php

use App\Controller\QuadroCtl;
use App\Http\HttpException;
use App\Http\Request;
use App\Model\FavoritoModel;
use App\Model\PerfilPublicoModel;
use App\Model\QuadroModel;
use PHPUnit\Framework\TestCase;

class QuadroCtlTest extends TestCase
{
    private QuadroModel $model;
    private FavoritoModel $favoritos;
    private QuadroCtl $ctl;

    protected function setUp(): void
    {
        $this->model     = $this->createMock(QuadroModel::class);
        $this->favoritos = $this->createMock(FavoritoModel::class);
        $this->ctl       = new QuadroCtl($this->model, $this->favoritos);
    }

    /** Requisição de um usuário logado (id 1) */
    private function req(array $params = [], array $body = [], array $query = []): Request
    {
        $req = new Request('GET', '/', $query, $body);
        $req->setParams($params);
        $req->setUser(['id' => 1]);
        return $req;
    }

    private function esperarErro(int $status, callable $acao): void
    {
        try {
            $acao();
            $this->fail("Esperava HttpException $status");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->status());
        }
    }

    public function testShowDeQuadroDeOutraPessoaResponde404(): void
    {
        $this->model->method('find')->willReturn(null);

        $this->esperarErro(404, fn () => $this->ctl->show($this->req(['id' => '5'])));
    }

    public function testShowUsaOUsuarioDoToken(): void
    {
        $this->model->expects($this->once())->method('find')->with(1, 5)->willReturn(['id' => 5]);
        $this->model->method('listReceitas')->willReturn([]);

        $res = $this->ctl->show($this->req(['id' => '5']));

        $this->assertSame(['id' => 5], $res['quadro']);
    }

    public function testStoreSemNomeResponde422(): void
    {
        $this->model->expects($this->never())->method('create');

        $this->esperarErro(422, fn () => $this->ctl->store($this->req([], ['nome' => '   '])));
    }

    public function testStoreComNomeLongoResponde422(): void
    {
        $nome = str_repeat('a', QuadroCtl::NOME_MAX + 1);

        $this->esperarErro(422, fn () => $this->ctl->store($this->req([], ['nome' => $nome])));
    }

    public function testStoreCriaJaComReceitasEFavorita(): void
    {
        $this->model->method('create')->with(1, 'Doces', null)->willReturn(10);
        $this->favoritos->method('isFavorite')->willReturn(false);
        $this->favoritos->expects($this->exactly(2))->method('addWithIncrement');
        $this->model->expects($this->exactly(2))->method('addReceita');

        $res = $this->ctl->store($this->req([], ['nome' => ' Doces ', 'idsReceitas' => [3, 4, 3]]));

        $this->assertSame(201, $res->status());
        $this->assertSame(['success' => true, 'id' => 10], $res->data());
    }

    public function testAdicionarReceitasSemIdsResponde422(): void
    {
        $this->esperarErro(422, fn () => $this->ctl->adicionarReceitas($this->req(['id' => '2'], ['idsReceitas' => []])));
    }

    public function testAdicionarReceitasEmQuadroAlheioResponde404(): void
    {
        $this->model->method('find')->willReturn(null);
        $this->model->expects($this->never())->method('addReceita');

        $this->esperarErro(404, fn () => $this->ctl->adicionarReceitas($this->req(['id' => '2'], ['idsReceitas' => [1]])));
    }

    public function testAdicionarReceitaJaFavoritaNaoIncrementaDeNovo(): void
    {
        $this->model->method('find')->willReturn(['id' => 2]);
        $this->favoritos->method('isFavorite')->willReturn(true);
        $this->favoritos->expects($this->never())->method('addWithIncrement');
        $this->model->expects($this->once())->method('addReceita')->with(2, 7);

        $this->ctl->adicionarReceitas($this->req(['id' => '2'], ['idsReceitas' => [7]]));
    }

    public function testDestroyDeQuadroInexistenteResponde404(): void
    {
        $this->model->method('delete')->willReturn(false);

        $this->esperarErro(404, fn () => $this->ctl->destroy($this->req(['id' => '9'])));
    }

    public function testComprasFiltraIdsDaQueryString(): void
    {
        $this->model->method('find')->willReturn(['id' => 2]);
        $this->model->expects($this->once())->method('ingredientes')->with(2, [1, 5])->willReturn([]);

        $this->ctl->compras($this->req(['id' => '2'], [], ['ids' => '1,x,5,5,-3']));
    }

    public function testPublicoComTokenMalFormadoNemConsultaOBanco(): void
    {
        $this->model->expects($this->never())->method('findPublico');

        $this->esperarErro(404, fn () => $this->ctl->publico($this->req(['token' => "'; DROP TABLE"])));
    }

    public function testPublicosDoUsuarioInexistenteDevolveListaVazia(): void
    {
        $perfil = $this->createMock(PerfilPublicoModel::class);
        $perfil->method('buscarIdPorApelido')->willReturn(null);
        $ctl = new QuadroCtl($this->model, $this->favoritos, $perfil);

        $this->assertSame([], $ctl->publicosDoUsuario($this->req(['apelido' => 'ninguem'])));
    }
}
