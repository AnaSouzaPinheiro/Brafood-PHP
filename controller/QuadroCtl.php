<?php

/**
 * Controla os quadros de receitas salvas do usuário.
 * O quadro "Favoritos" é virtual: é a própria tabela `favoritos`.
 * Salvar num quadro também favorita a receita (mantém qtd_fav correto).
 *
 * As rotas ficam em routes/api.php. O usuário vem sempre do token
 * (middleware 'auth'), nunca do corpo da requisição.
 */

namespace App\Controller;

use App\Config\Logger;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Model\FavoritoModel;
use App\Model\PerfilPublicoModel;
use App\Model\QuadroModel;
use Exception;

class QuadroCtl
{
    public const NOME_MAX = 60;
    public const DESCRICAO_MAX = 255;

    private QuadroModel $model;
    private FavoritoModel $favoritoModel;
    private ?PerfilPublicoModel $perfilModel;

    public function __construct(
        ?QuadroModel $model = null,
        ?FavoritoModel $favoritoModel = null,
        ?PerfilPublicoModel $perfilModel = null,
    ) {
        $this->model         = $model ?? new QuadroModel();
        $this->favoritoModel = $favoritoModel ?? new FavoritoModel();
        $this->perfilModel   = $perfilModel;
    }

    // ---- Leitura -------------------------------------------------------------

    /** GET /quadros — Favoritos (virtual) + quadros do usuário */
    public function index(Request $req): array
    {
        return [
            'favoritos' => $this->model->resumoFavoritos($req->userId()),
            'quadros'   => $this->model->listByUser($req->userId()),
        ];
    }

    /** GET /quadros/{id} */
    public function show(Request $req): array
    {
        $idQuadro = (int) $req->param('id');
        $quadro   = $this->buscarOuFalhar($req->userId(), $idQuadro);

        return ['quadro' => $quadro, 'receitas' => $this->model->listReceitas($req->userId(), $idQuadro)];
    }

    /** GET /quadros/{id}/compras?ids=1,2,3 — ingredientes agrupados por receita */
    public function compras(Request $req): array
    {
        $idQuadro = (int) $req->param('id');
        $this->buscarOuFalhar($req->userId(), $idQuadro);

        $ids = explode(',', (string) $req->query('ids', ''));
        return $this->model->ingredientes($idQuadro, $this->normalizarIds($ids));
    }

    /** GET /receitas/{id}/quadros — se é favorita, status, nota e em quais quadros está */
    public function estadoDaReceita(Request $req): array
    {
        $idUser    = $req->userId();
        $idReceita = (int) $req->param('id');
        $extras    = $this->favoritoModel->getExtras($idUser, $idReceita);

        return [
            'favorito' => $extras !== null,
            'status'   => $extras['status'] ?? null,
            'nota'     => $extras['nota'] ?? null,
            'quadros'  => $this->model->quadrosDaReceita($idUser, $idReceita),
        ];
    }

    // ---- Visão pública (sem login) ------------------------------------------
    // Status e nota pessoal nunca saem por aqui.

    /** GET /quadros/publico/{token} */
    public function publico(Request $req): array
    {
        $token = (string) $req->param('token');
        $q = preg_match('/^[a-f0-9]{16}$/', $token) ? $this->model->findPublico($token) : null;

        if (!$q) {
            throw new HttpException(404, 'Quadro não encontrado ou privado');
        }

        return [
            'quadro' => ['nome' => $q['nome'], 'descricao' => $q['descricao']],
            'autor'  => [
                'nome'    => $q['autor_nome'],
                'apelido' => $q['autor_apelido'],
                'foto'    => $q['autor_foto'],
            ],
            'receitas' => $this->model->listReceitasPublicas($q['id']),
        ];
    }

    /** GET /usuarios/{apelido}/quadros — quadros públicos de um usuário */
    public function publicosDoUsuario(Request $req): array
    {
        $apelido = trim((string) $req->param('apelido'));
        $idUser  = ($this->perfilModel ??= new PerfilPublicoModel())->buscarIdPorApelido($apelido);

        return $idUser ? $this->model->listPublicosDoUsuario($idUser) : [];
    }

    // ---- Escrita -------------------------------------------------------------

    /**
     * POST /quadros { nome, descricao?, idsReceitas? }
     * idsReceitas permite já começar com receitas (ex.: as salvas de uma
     * categoria, escolhidas no seletor).
     */
    public function store(Request $req): Response
    {
        $idUser = $req->userId();
        [$nome, $descricao] = $this->validar($req->input('nome'), $req->input('descricao'));

        try {
            $id = $this->model->create($idUser, $nome, $descricao);
            foreach ($this->normalizarIds($req->ids('idsReceitas')) as $idReceita) {
                $this->adicionarReceita($idUser, $id, $idReceita);
            }
        } catch (Exception $e) {
            Logger::error('quadro', 'Erro ao criar quadro', ['usuario_id' => $idUser, 'error' => $e->getMessage()]);
            throw new HttpException(500, 'Erro ao criar quadro');
        }

        Logger::info('quadro', 'Quadro criado', ['usuario_id' => $idUser, 'quadro_id' => $id]);
        return Response::created(['success' => true, 'id' => $id]);
    }

    /** PUT /quadros/{id} { nome, descricao? } */
    public function update(Request $req): array
    {
        $idQuadro = (int) $req->param('id');
        [$nome, $descricao] = $this->validar($req->input('nome'), $req->input('descricao'));
        $this->buscarOuFalhar($req->userId(), $idQuadro);

        $this->model->update($req->userId(), $idQuadro, $nome, $descricao);
        return ['success' => true];
    }

    /** DELETE /quadros/{id} */
    public function destroy(Request $req): array
    {
        try {
            $ok = $this->model->delete($req->userId(), (int) $req->param('id'));
        } catch (Exception $e) {
            Logger::error('quadro', 'Erro ao excluir quadro', ['usuario_id' => $req->userId(), 'error' => $e->getMessage()]);
            throw new HttpException(500, 'Erro ao excluir quadro');
        }

        if (!$ok) {
            throw new HttpException(404, 'Quadro não encontrado');
        }
        return ['success' => true];
    }

    /** PUT /quadros/ordem { ordem: [ids] } — ordem dos quadros na tela */
    public function reordenar(Request $req): array
    {
        $this->model->reordenarQuadros($req->userId(), $this->normalizarIds($req->ids('ordem')));
        return ['success' => true];
    }

    /** PUT /quadros/{id}/publico { publico: bool } — liga/desliga o link de compartilhamento */
    public function publicar(Request $req): array
    {
        $idUser   = $req->userId();
        $idQuadro = (int) $req->param('id');
        $publico  = (bool) $req->input('publico');

        $token = $this->model->setPublico($idUser, $idQuadro, $publico);
        if ($token === null) {
            throw new HttpException(404, 'Quadro não encontrado');
        }

        Logger::info('quadro', $publico ? 'Quadro publicado' : 'Quadro tornado privado', [
            'usuario_id' => $idUser, 'quadro_id' => $idQuadro,
        ]);
        return ['success' => true, 'publico' => $publico, 'token' => $token];
    }

    /** PUT /quadros/{id}/receitas/ordem { ordem: [ids] } */
    public function reordenarReceitas(Request $req): array
    {
        $idQuadro = (int) $req->param('id');
        $this->buscarOuFalhar($req->userId(), $idQuadro);

        $this->model->reordenarReceitas($idQuadro, $this->normalizarIds($req->ids('ordem')));
        return ['success' => true];
    }

    /** POST /quadros/{id}/receitas { idsReceitas: [ids] } */
    public function adicionarReceitas(Request $req): array
    {
        $idQuadro = (int) $req->param('id');
        $ids      = $this->normalizarIds($req->ids('idsReceitas'));

        if (!$ids) {
            throw new HttpException(422, 'Nenhuma receita informada');
        }
        $this->buscarOuFalhar($req->userId(), $idQuadro);

        foreach ($ids as $idReceita) {
            $this->adicionarReceita($req->userId(), $idQuadro, $idReceita);
        }
        return ['success' => true];
    }

    /** DELETE /quadros/{id}/receitas { idsReceitas: [ids] } — seleção em massa / mover */
    public function removerReceitas(Request $req): array
    {
        $idQuadro = (int) $req->param('id');

        foreach ($this->normalizarIds($req->ids('idsReceitas')) as $idReceita) {
            $this->model->removeReceita($req->userId(), $idQuadro, $idReceita);
        }
        return ['success' => true];
    }

    /** DELETE /quadros/{id}/receitas/{idReceita} */
    public function removerReceita(Request $req): array
    {
        $this->model->removeReceita($req->userId(), (int) $req->param('id'), (int) $req->param('idReceita'));
        return ['success' => true];
    }

    // ---- Auxiliares ------------------------------------------------------------

    private function buscarOuFalhar(int $idUser, int $idQuadro): array
    {
        $quadro = $this->model->find($idUser, $idQuadro);
        if (!$quadro) {
            throw new HttpException(404, 'Quadro não encontrado');
        }
        return $quadro;
    }

    /** Salvar num quadro também favorita (incrementa qtd_fav uma vez só) */
    private function adicionarReceita(int $idUser, int $idQuadro, int $idReceita): void
    {
        try {
            if (!$this->favoritoModel->isFavorite($idUser, $idReceita)) {
                $this->favoritoModel->addWithIncrement($idUser, $idReceita);
            }
            $this->model->addReceita($idQuadro, $idReceita);
        } catch (Exception $e) {
            Logger::error('quadro', 'Erro ao adicionar receita ao quadro', [
                'usuario_id' => $idUser, 'quadro_id' => $idQuadro, 'receita_id' => $idReceita, 'error' => $e->getMessage(),
            ]);
            throw new HttpException(500, 'Erro ao salvar no quadro');
        }
    }

    /** Valida nome/descrição; devolve [nome, descricao] ou responde 422. */
    private function validar($nome, $descricao): array
    {
        $nome      = trim((string) $nome);
        $descricao = trim((string) ($descricao ?? ''));

        if ($nome === '') {
            throw new HttpException(422, 'Dê um nome ao quadro');
        }
        if (mb_strlen($nome) > self::NOME_MAX) {
            throw new HttpException(422, 'Nome muito longo (máx. ' . self::NOME_MAX . ' caracteres)');
        }
        if (mb_strlen($descricao) > self::DESCRICAO_MAX) {
            throw new HttpException(422, 'Descrição muito longa');
        }

        return [$nome, $descricao === '' ? null : $descricao];
    }

    /** Inteiros positivos, sem repetição, no máximo 200 por vez. */
    private function normalizarIds(array $ids): array
    {
        $ids = array_filter(array_map('intval', $ids), fn ($i) => $i > 0);
        return array_slice(array_values(array_unique($ids)), 0, 200);
    }
}
