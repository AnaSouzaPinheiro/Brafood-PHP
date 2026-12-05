# BraFood — API (Brafood-PHP)

API REST em PHP e MySQL/MariaDB do BraFood, uma aplicação web de receitas. Atende o front-end Angular com cadastro e login, receitas, categorias, favoritos, avaliações, comentários, quadros de receitas salvas, home administrável e painel administrativo.

- **Front-end:** [Brafood-Angular](https://github.com/AnaSouzaPinheiro/Brafood-Angular)
- **Licença:** MIT

## Tecnologias

| Item | Detalhe (fonte) |
| --- | --- |
| Linguagem | PHP 8.2 ou superior (`composer.lock`; testado localmente com 8.2.12) |
| Banco de dados | MySQL/MariaDB via PDO (dump de referência gerado em MariaDB 10.4.32) |
| Gerenciador de dependências | Composer, autoload PSR-4 (`App\Config`, `App\Controller`, `App\Model`, `App\Service`) |
| Bibliotecas | `phpmailer/phpmailer` 7.0, `vlucas/phpdotenv` 5.6 |
| Testes | `phpunit/phpunit` 11.5 (dev) |
| Serviços externos | OpenRouter (geração de receita por IA e sugestão de ícones), Pollinations (imagens das seções), SMTP do Gmail (e-mails) |
| Autenticação | Token de sessão opaco enviado como `Authorization: Bearer` (não é JWT) |

## Funcionalidades

**Autenticação e conta**
- Cadastro com validação de senha e de apelido (identificador público, único), com sugestão automática de apelido.
- Login por e-mail e senha, com limite de tentativas; cada login cria uma sessão própria do aparelho, e sair de um aparelho não derruba os outros.
- Recuperação de senha: gera token com validade de 1 hora e envia o link por e-mail; a resposta é a mesma exista o e-mail ou não, e há limite de pedidos por e-mail. A redefinição valida o token e a nova senha.
- Perfil: leitura e edição dos dados e da foto; perfil público por apelido.

**Receitas**
- Listagem e busca por texto; listagem por categoria com ordenação (`nome`, `mais_novos`, `mais_antigos`, `mais_favoritos`) e filtros por subcategoria, dificuldade, tipo de porção e tempo máximo.
- Criação, edição e exclusão (somente o dono ou um administrador), com imagem de capa e galeria. As imagens são redimensionadas e recomprimidas no envio; há geração de miniaturas sob demanda (`thumb.php`).
- Ingredientes agrupados e etapas de preparo; a edição aplica apenas as diferenças (`ReceitaDiffService`).
- Geração de receita estruturada a partir de texto livre, via OpenRouter, com fallback entre até 3 modelos.
- Link de compartilhamento de ingredientes pelo WhatsApp.

**Categorias, favoritos, avaliações e comentários**
- Categorias e subcategorias (leitura pública; escrita pelo painel administrativo).
- Favoritos com contador na receita, remoção em massa, status (`quero_fazer`, `ja_fiz`) e nota pessoal.
- Avaliação de 1 a 5 por usuário e receita, com média e total.
- Comentários com respostas aninhadas; um comentário raiz por usuário e receita; edição pelo autor; exclusão pelo autor ou administrador.

**Quadros**
- Quadros de receitas salvas por usuário: criar, editar, reordenar, adicionar e remover receitas, lista de compras a partir das receitas do quadro e compartilhamento público por link (token) ou na página pública do autor.

**Home e painel administrativo**
- Slide da home e seções de carrossel (modo aleatório ou manual, período ativo por data, filtro por categoria/subcategoria), com cache em arquivo de 6 horas.
- Receita em destaque da semana (automática, com histórico, ou fixada manualmente).
- Painel: CRUD de categorias, subcategorias e seções; vínculo de receitas às seções; upload de imagens; geração de imagens das seções por IA.

**Outros**
- Newsletter (inscrição e cancelamento) e formulário de contato por e-mail, ambos com limite por IP.
- `sitemap.xml` gerado a partir das receitas e categorias, com cache de 1 hora.
- Logs por dia e por assunto em `logs/`, com retenção automática.

## Endpoints

Corpo em JSON, exceto onde indicado. "Bearer" significa o header `Authorization: Bearer <token>`.

### Roteador central (`routes/api.php`)

Rotas REST declaradas em um único arquivo e despachadas pelo `index.php` (`App\Http\Router`), com parâmetros na URL (`/quadros/{id}`), grupos com prefixo e middlewares: `auth` (token Bearer), `admin` e `throttle` (limite de chamadas por usuário/IP). Erros saem sempre no formato `{ success: false, error, mensagem }`, com o status HTTP correspondente (401, 403, 404, 405, 422, 429).

| Método | Rota | Autenticação | Descrição |
| --- | --- | --- | --- |
| GET, POST | `/quadros` | Bearer | Lista (com o quadro virtual Favoritos) e cria quadros (`nome`, `descricao`, `idsReceitas`) |
| PUT | `/quadros/ordem` | Bearer | Ordem dos quadros (`ordem: [ids]`) |
| GET, PUT, DELETE | `/quadros/{id}` | Bearer | Detalhe com receitas, edição e exclusão |
| PUT | `/quadros/{id}/publico` | Bearer | Liga/desliga o link público (`publico`) |
| GET | `/quadros/{id}/compras?ids=` | Bearer | Lista de compras com os ingredientes das receitas escolhidas |
| POST, DELETE | `/quadros/{id}/receitas` | Bearer | Adiciona ou remove receitas em massa (`idsReceitas`) |
| PUT | `/quadros/{id}/receitas/ordem` | Bearer | Ordem das receitas no quadro |
| DELETE | `/quadros/{id}/receitas/{idReceita}` | Bearer | Remove uma receita do quadro |
| GET | `/receitas/{id}/quadros` | Bearer | Se a receita é favorita, status, nota e em quais quadros está |
| GET | `/receitas/populares?limite=` | Não | As receitas mais salvas (até 12), no formato da listagem |
| GET | `/senha/redefinir/{token}` | Não | Confere se o link de redefinição ainda vale (uso único, 1 hora) |
| POST | `/senha/redefinir` | Não | Redefine a senha (`token`, `senha`, `confirmarSenha`) e encerra as sessões abertas da conta |
| GET | `/quadros/publico/{token}` | Não | Quadro compartilhado por link |
| GET | `/usuarios/{apelido}/quadros` | Não | Quadros públicos de um autor |

### Endpoints em arquivo (`/routes/<arquivo>.php`)


| Método | Rota | Autenticação | Descrição |
| --- | --- | --- | --- |
| POST | `login.php` | Não | Login (`email`, `senha`), com limite de tentativas. Se o corpo trouxer `confirmarSenha`, executa o cadastro |
| POST | `cadastro.php` | Não | Alias do cadastro (`nome`, `apelido`, `email`, `senha`, `confirmarSenha`) |
| POST | `logout.php` | Bearer (opcional) | Encerra a sessão do aparelho atual |
| POST | `solicitar_recuperacao.php` | Não | Pede o e-mail de recuperação (`email`); a resposta é a mesma para qualquer e-mail |
| GET | `apelido.php?verificar=` / `?sugerir=` | Não | Valida/disponibilidade de apelido ou sugere um |
| GET | `user.php[?id=]` | Bearer (dono ou admin) | Dados privados do usuário |
| POST | `updateUser.php` | Bearer | Edita o perfil (multipart: `dados` + foto) |
| GET | `perfil_publico.php?apelido=` ou `?id=` | Não | Perfil público |
| GET | `receitas.php?pesquisa=` | Não | Lista/busca receitas |
| GET | `receitas_categoria.php?id=&ordenar=&subcategorias=&dificuldades=&tipos_porcao=&tempo_max=` | Não | Receitas de uma categoria com filtros |
| GET | `receitas/buscar.php?id=` | Não | Detalhe de uma receita |
| POST | `receitas/add.php` | Bearer | Cria receita (multipart: `dados`, `imagem1`, `galeria[]`) |
| POST | `receitas/update.php` | Bearer (dono ou admin) | Edita receita (multipart) |
| DELETE | `receitas/excluir.php?id=` | Bearer (dono ou admin) | Exclui receita |
| GET | `minhas_receitas.php` | Bearer | Receitas do usuário |
| POST | `ai/gerar-receita.php` | Bearer | Gera receita estruturada a partir de `texto` |
| GET | `categorias.php[?id=]` | Não | Categorias |
| GET, POST, PUT, DELETE | `favorito.php` | Bearer | Verificar, listar, adicionar, atualizar status/nota e remover favoritos |
| GET | `avaliacao.php?id_receita=` | Não | Média e total; com `id_usuario`, inclui a nota do usuário |
| POST, DELETE | `avaliacao.php` | Bearer | Salva ou remove a nota do usuário logado |
| GET | `comentarios.php?receita=` | Não | Comentários da receita |
| POST, PUT, DELETE | `comentarios.php` | Bearer | Cria, edita (autor) ou exclui (autor ou admin) |
| GET | `compartilha_ingredientes.php` | Não | Link de WhatsApp com os ingredientes |
| GET | `slide_home.php?limit=` | Não | Slide da home |
| GET | `secoes_carrossel.php` | Não | Seções da home (cache de 6 h) |
| GET | `secoes_carrossel.php?purge` | Bearer + admin | Limpa o cache das seções |
| GET | `sitemap.php` | Não | `sitemap.xml` com as páginas públicas, receitas e categorias (o front o serve em `/sitemap.xml`) |
| GET | `receita_destaque.php` | Não | Receita da semana |
| GET (`?busca=`), POST, DELETE | `receita_destaque.php` | Bearer + admin | Buscar candidatas, fixar e remover o destaque manual |
| POST, DELETE | `newsletter.php` | Não | Inscrever e cancelar inscrição |
| POST | `envia_email.php` | Não | Formulário de contato |
| GET | `admin/categorias.php`, `admin/subcategorias.php`, `admin/secoes.php`, `admin/secoes_receitas.php` | Não | Leitura |
| POST, PUT, DELETE | `admin/categorias.php`, `admin/subcategorias.php`, `admin/secoes.php`, `admin/secoes_receitas.php` | Bearer + admin | Escrita |
| POST | `admin/upload_imagem.php?contexto=` | Bearer + admin | Upload (`categorias`, `icone`, `secoes`) |
| POST | `admin/gerar_imagem.php` | Bearer + admin | Sugestão de ícones e geração de imagens por IA |

### Exemplos

Login:

```http
POST /routes/login.php
Content-Type: application/json

{ "email": "usuario@example.com", "senha": "Senha@123" }
```

```json
{
  "success": true,
  "mensagem": "Login realizado com sucesso.",
  "user": {
    "id": 1, "nome": "Nome", "apelido": "nome", "email": "usuario@example.com",
    "genero": null, "bio": "…", "foto_perfil": "…", "is_admin": 0
  },
  "token": "<64 caracteres hexadecimais>"
}
```

Falha de login: HTTP 401 com `{ "success": false, "mensagem": "Email ou senha incorretos" }`. Depois de várias falhas seguidas, HTTP 429 com o header `Retry-After` (segundos) e `{ "success": false, "bloqueado": true, "retry_after": 900, "message": "Muitas tentativas de login. Tente novamente em 15 minuto(s)." }`.

Avaliar uma receita (o usuário vem do token; o `id_usuario` do corpo é ignorado):

```http
POST /routes/avaliacao.php
Authorization: Bearer <token>
Content-Type: application/json

{ "id_receita": 10, "nota": 5 }
```

Consultar a média:

```http
GET /routes/avaliacao.php?id_receita=10
```

```json
{ "nota": null, "media": 4.5, "total": 2 }
```

Receitas de uma categoria com filtros:

```http
GET /routes/receitas_categoria.php?id=3&ordenar=mais_novos&dificuldades=1,2&tempo_max=60
```

## Autenticação e segurança

- **Sessões por aparelho:** o login gera um token aleatório de 64 caracteres (`random_bytes`), guardado na tabela `sessoes`, e o front o envia em `Authorization: Bearer`. Cada aparelho tem a sua sessão, e sair de um não derruba os outros. Sessões inativas expiram.
- **Perfis de acesso:** `Auth::requireAuth()` exige sessão válida, `Auth::requireAdmin()` exige também perfil de administrador, e `Auth::requireOwnership()` limita a ação ao dono do recurso (ou a um administrador). Todas as rotas administrativas usam o mesmo mecanismo.
- **Autoria confiável:** em receitas, comentários e avaliações, o autor vem sempre do token, nunca do corpo da requisição.
- **Senhas:** `password_hash` / `password_verify`, com política de complexidade (tamanho mínimo, dígito, maiúscula, minúscula e caractere especial).
- **Recuperação de senha:** token temporário, de uso único, enviado por e-mail. A resposta é a mesma exista a conta ou não, e o e-mail é enviado depois de a resposta ser entregue.
- **Proteção contra abuso:** limite de tentativas no login e na recuperação de senha, e limite de requisições por visitante no cadastro, na newsletter, no contato e na geração de receita por IA. Ao exceder, a API responde `429` com `Retry-After`. O IP do visitante só considera cabeçalhos de proxy quando a conexão vem de um endereço interno.
- **Banco de dados:** consultas com prepared statements (PDO).
- **Erros e logs:** o detalhe técnico das falhas vai para logs por dia e por assunto, com retenção automática; o cliente recebe só uma mensagem genérica.
- **Upload de imagens:** valida o arquivo como imagem, redimensiona, recomprime e grava com nome único; scripts na pasta de uploads não são servidos nem executados.
- **HTTP:** CORS restrito às origens do app, cabeçalhos de segurança (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`) e bloqueio do acesso público a `.env`, `composer.*`, logs, `vendor`, `tests` e `cache`.

## Arquitetura e estrutura de pastas

O `index.php` recebe as requisições e o roteador (`http/`) encontra a rota em `routes/api.php`, passa pelos middlewares e chama a ação do Controller, que usa Models (PDO) e Services e devolve o JSON. Os endpoints em arquivo seguem o mesmo fluxo a partir do próprio arquivo em `routes/`.

```text
BraFood-PHP/
├── .github/workflows/deploy.yml   # Deploy por FTP a cada push na main
├── .htaccess                      # CORS, bloqueio de arquivos sensíveis, reescrita de miniaturas
├── .env.example                   # Modelo das variáveis de ambiente
├── composer.json
├── phpunit.xml
├── index.php                      # Ponto de entrada do roteador central
├── thumb.php                      # Gera e serve miniaturas de receitas
├── config/                        # Auth, Database (PDO singleton), Logger, CORS, leitura do .env
├── http/                          # Router, Request, Response, HttpException e middlewares
├── routes/                        # api.php (tabela de rotas) e endpoints em arquivo
├── controller/                    # Regras de negócio e validações
├── model/                         # Acesso ao banco
├── service/                       # AiService, UploadService, ApelidoService, ReceitaDiffService,
│                                  # HomeRotacaoService, ImageCleanupService, RateLimiter,
│                                  # RequestThrottle, ClientIp
├── database/schema.sql            # Schema completo (somente estrutura)
├── migrations/                    # Histórico das alterações de schema (SQL), em ordem de data
├── tests/                         # PHPUnit (bootstrap em tests/bootstrap.php)
├── uploads/                       # Imagens enviadas (não versionado)
├── cache/                         # Cache das seções da home e contadores do limite de tentativas (não versionado)
└── logs/                          # Logs por dia (não versionado)
```

## Banco de dados

O banco é composto por 20 tabelas InnoDB (`utf8mb4`) e 18 chaves estrangeiras. O schema completo está em [`database/schema.sql`](database/schema.sql) (só a estrutura, sem dados), que já inclui o resultado de todas as migrations. A pasta `migrations/` guarda o histórico das alterações incrementais (a mais antiga é de 2026-11-05) e serve para atualizar um banco antigo; um banco novo usa só o `schema.sql`.

```mermaid
erDiagram
    usuarios ||--o{ sessoes : "token por aparelho"
    usuarios ||--o{ receitas : publica
    usuarios ||--o{ favoritos : salva
    usuarios ||--o{ comentarios : escreve
    usuarios ||--o{ avaliacoes : avalia
    usuarios ||--o{ quadros : organiza
    receitas ||--o{ receita_imagens : galeria
    receitas ||--o{ itens_ingredientes : "grupos de ingredientes"
    itens_ingredientes ||--o{ ingredientes : itens
    receitas ||--o{ etapas_preparo : etapas
    etapas_preparo ||--o{ descricoes_preparo : passos
    receitas ||--o{ favoritos : ""
    receitas ||--o{ comentarios : ""
    receitas ||--o{ avaliacoes : ""
    comentarios ||--o{ comentarios : "respostas"
    categorias ||--o{ subcategorias : possui
    receitas }o--o{ subcategorias : receita_subcategoria
    quadros }o--o{ receitas : quadro_receitas
    secoes_carrossel }o--o{ receitas : receitas_secoes_carrossel
    categorias ||--o{ secoes_carrossel : filtra
    receitas ||--o{ destaque_historico : "semana"
```

Tabela auxiliar: `newsletter_inscritos`. As relações principais usam chaves estrangeiras com `ON DELETE CASCADE` (sessões, receitas e seus ingredientes, etapas e imagens, comentários, favoritos, subcategorias e vínculos com as seções da home).

## Variáveis de ambiente

A configuração vem somente do arquivo `.env` na raiz (não versionado). Copie `.env.example` e ajuste. Os valores abaixo são fictícios.

```dotenv
APP_ENV=development                  # development | production
APP_URL=http://localhost:4200        # URL do front (usada no link de recuperação de senha)

DB_HOST=localhost                    # Servidor MySQL/MariaDB
DB_NAME=brafood_php                  # Nome do banco
DB_USER=root                         # Usuário do banco
DB_PASSWORD=                         # Senha do banco
DB_PORT=3306                         # Porta

ALLOWED_ORIGIN=http://localhost:4200 # Origem permitida no CORS (o .htaccess também restringe)

MAIL_USER=seuemail@example.com       # Conta SMTP (Gmail) usada nos e-mails
MAIL_PASS=sua_senha_de_app           # Senha de app da conta SMTP

OPENROUTER_API_KEY=sua_chave_aqui    # Geração de receita por IA e sugestão de ícones
# OPENROUTER_MODELS=modelo1,modelo2  # Opcional: até 3 modelos, em ordem de preferência
POLLINATIONS_KEY=sua_chave_aqui      # Geração de imagens das seções no painel admin
```

## Como rodar localmente

Requisitos: PHP 8.2+ (com PDO MySQL, `mbstring` e GD), MySQL/MariaDB, Composer e um servidor web com `mod_rewrite` (por exemplo, XAMPP).

1. Clone o repositório dentro da pasta servida pelo Apache (no XAMPP, `htdocs`):
   ```bash
   git clone https://github.com/AnaSouzaPinheiro/Brafood-PHP.git
   cd Brafood-PHP
   ```
2. Instale as dependências:
   ```bash
   composer install
   ```
3. Crie o banco e carregue o schema (não rode as migrations num banco novo):
   ```bash
   mysql -u root -p -e "CREATE DATABASE brafood_php CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
   mysql -u root -p brafood_php < database/schema.sql
   ```
   O banco nasce vazio (sem categorias, receitas ou usuários). Para ter um administrador, cadastre uma conta pelo app e marque-a: `UPDATE usuarios SET is_admin = 1 WHERE email = 'seu-email@example.com';`. As categorias e subcategorias são criadas depois, pelo painel administrativo.
4. Configure o ambiente: `cp .env.example .env` e preencha as variáveis.
5. Garanta permissão de escrita nas pastas `uploads/`, `logs/` e `cache/`.
6. Suba o Apache e o MySQL. A URL base da API usada pelo front em desenvolvimento é a pasta do projeto no servidor local (ver `environment.development.ts` do front).

### Testes

```bash
vendor/bin/phpunit
```

A suíte tem 127 testes e **não usa o banco real**: `tests/bootstrap.php` aponta a conexão para um destino inexistente e os controllers recebem models simulados (mocks).

## Deploy

O workflow `.github/workflows/deploy.yml` roda a cada push na branch `main` (ou manualmente, via `workflow_dispatch`):

1. Verifica se os Secrets obrigatórios existem (FTP e as variáveis de ambiente listadas acima).
2. Roda `composer install --no-dev --optimize-autoloader`.
3. Gera o `.env` de produção a partir dos Secrets (`APP_ENV=production`, `DB_PORT=3306`).
4. Envia os arquivos por FTP para o servidor, excluindo `.github`, `tests`, `uploads`, `logs`, `.env.example`, `phpunit.xml` e `README.md`.

## Minha parte

Projeto pessoal, projetado e desenvolvido integralmente por mim, Ana Letícia de Souza Pinheiro: modelagem, API, interface e deploy.

## Licença

Distribuído sob a licença MIT. Veja o arquivo [LICENSE](https://github.com/AnaSouzaPinheiro/Brafood-PHP/blob/main/LICENSE).

Copyright (c) 2026 Ana Letícia de Souza Pinheiro
