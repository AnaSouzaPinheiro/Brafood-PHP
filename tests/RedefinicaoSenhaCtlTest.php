<?php

use App\Controller\RedefinicaoSenhaCtl;
use App\Http\HttpException;
use App\Http\Request;
use App\Model\LoginModel;
use PHPUnit\Framework\TestCase;

class RedefinicaoSenhaCtlTest extends TestCase
{
    private const TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';

    private function esperarErro(int $status, callable $acao): HttpException
    {
        try {
            $acao();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->status());
            return $e;
        }
        $this->fail("Esperava HttpException $status");
    }

    private function reqToken(string $token): Request
    {
        $req = new Request('GET', '/');
        $req->setParams(['token' => $token]);
        return $req;
    }

    private function reqRedefinir(array $body): Request
    {
        return new Request('POST', '/', [], $body);
    }

    public function testLinkValidoPodeSerUsado(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->method('tokenRecuperacaoValido')->with(self::TOKEN)->willReturn(true);

        $res = (new RedefinicaoSenhaCtl($model))->verificar($this->reqToken(self::TOKEN));

        $this->assertTrue($res['success']);
    }

    public function testLinkJaUsadoOuVencidoResponde404Generico(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->method('tokenRecuperacaoValido')->willReturn(false);

        $e = $this->esperarErro(404, fn () => (new RedefinicaoSenhaCtl($model))->verificar($this->reqToken(self::TOKEN)));

        // Mesma mensagem para usado, vencido ou inventado: não revela nada
        $this->assertSame(RedefinicaoSenhaCtl::LINK_INVALIDO, $e->getMessage());
    }

    public function testTokenMalFormadoNemConsultaOBanco(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->expects($this->never())->method('tokenRecuperacaoValido');

        $this->esperarErro(404, fn () => (new RedefinicaoSenhaCtl($model))->verificar($this->reqToken("x' OR 1=1")));
    }

    public function testRedefinirComLinkUsadoNaoTrocaASenha(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->method('tokenRecuperacaoValido')->willReturn(false);
        $model->expects($this->never())->method('resetarSenha');

        $this->esperarErro(404, fn () => (new RedefinicaoSenhaCtl($model))->redefinir($this->reqRedefinir([
            'token' => self::TOKEN, 'senha' => 'Nova@Senha1', 'confirmarSenha' => 'Nova@Senha1',
        ])));
    }

    public function testRedefinirSemSenhaResponde422(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->expects($this->never())->method('resetarSenha');

        $this->esperarErro(422, fn () => (new RedefinicaoSenhaCtl($model))->redefinir($this->reqRedefinir([
            'token' => self::TOKEN,
        ])));
    }

    public function testSenhaFracaResponde422(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->method('tokenRecuperacaoValido')->willReturn(true);
        $model->method('resetarSenha')->willReturn(['success' => false, 'errors' => ['curta']]);

        $this->esperarErro(422, fn () => (new RedefinicaoSenhaCtl($model))->redefinir($this->reqRedefinir([
            'token' => self::TOKEN, 'senha' => 'abc', 'confirmarSenha' => 'abc',
        ])));
    }

    public function testRedefinirComSucesso(): void
    {
        $model = $this->createMock(LoginModel::class);
        $model->method('tokenRecuperacaoValido')->willReturn(true);
        $model->expects($this->once())->method('resetarSenha')
            ->with(self::TOKEN, 'Nova@Senha1', 'Nova@Senha1')
            ->willReturn(['success' => true]);

        $res = (new RedefinicaoSenhaCtl($model))->redefinir($this->reqRedefinir([
            'token' => self::TOKEN, 'senha' => 'Nova@Senha1', 'confirmarSenha' => 'Nova@Senha1',
        ]));

        $this->assertTrue($res['success']);
    }
}
