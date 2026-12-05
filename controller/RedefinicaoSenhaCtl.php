<?php

/**
 * Redefinição de senha pelo link enviado por e-mail.
 *
 * O link vale uma vez só e por 1 hora. Link usado, vencido ou inventado
 * recebem sempre a mesma resposta genérica: quem achar um link antigo não
 * descobre se a senha daquela conta já foi trocada.
 */

namespace App\Controller;

use App\Config\Logger;
use App\Http\HttpException;
use App\Http\Request;
use App\Model\LoginModel;

class RedefinicaoSenhaCtl
{
    public const LINK_INVALIDO = 'Este link de redefinição é inválido ou expirou. Peça um novo.';

    private LoginModel $model;

    public function __construct(?LoginModel $model = null)
    {
        $this->model = $model ?? new LoginModel();
    }

    /** GET /senha/redefinir/{token} — a tela confere o link antes de mostrar o formulário */
    public function verificar(Request $req): array
    {
        $this->exigirTokenValido((string) $req->param('token'));
        return ['success' => true];
    }

    /** POST /senha/redefinir { token, senha, confirmarSenha } */
    public function redefinir(Request $req): array
    {
        $token          = (string) $req->input('token', '');
        $senha          = (string) $req->input('senha', '');
        $confirmarSenha = (string) $req->input('confirmarSenha', '');

        if ($senha === '' || $confirmarSenha === '') {
            throw new HttpException(422, 'Preencha a nova senha e a confirmação.');
        }

        $this->exigirTokenValido($token);

        $res = $this->model->resetarSenha($token, $senha, $confirmarSenha);

        if (!($res['success'] ?? false)) {
            if (!empty($res['errors'])) {
                throw new HttpException(422, 'A senha não atende aos requisitos.');
            }
            if (($res['mensagem'] ?? '') === 'As senhas não coincidem.') {
                throw new HttpException(422, 'As senhas não coincidem.');
            }
            // Token venceu entre a conferência e a troca
            throw new HttpException(404, self::LINK_INVALIDO);
        }

        Logger::info('senha', 'Senha redefinida pelo link de recuperação');
        return ['success' => true, 'mensagem' => 'Senha redefinida com sucesso!'];
    }

    private function exigirTokenValido(string $token): void
    {
        // Formato do token gerado: 40 caracteres hexadecimais
        if (!preg_match('/^[a-f0-9]{40}$/', $token) || !$this->model->tokenRecuperacaoValido($token)) {
            throw new HttpException(404, self::LINK_INVALIDO);
        }
    }
}
