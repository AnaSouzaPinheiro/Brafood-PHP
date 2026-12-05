<?php

namespace App\Http;

use App\Config\Logger;
use Closure;
use Throwable;

/**
 * Roteador central da API. As rotas ficam declaradas em routes/api.php:
 *
 *   $router->get('/quadros/{id:\d+}', [QuadroCtl::class, 'show']);
 *
 *   $router->group(['prefix' => '/admin', 'middleware' => ['auth', 'admin']], function (Router $r) {
 *       $r->post('/categorias', [AdminCategoriaCtl::class, 'store']);
 *   });
 *
 * A ação recebe o Request e devolve um array (vira JSON com status 200) ou
 * um Response. Para responder com erro, a ação lança HttpException.
 */
class Router
{
    /** @var Route[] */
    private array $routes = [];

    /** Atributos (prefixo e middlewares) dos grupos abertos no momento */
    private array $groupStack = [];

    /** Apelido de middleware => classe (ou closure) */
    private array $aliases = [];

    /** Cria o controller da ação; trocável nos testes */
    private Closure $resolver;

    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver
            ? Closure::fromCallable($resolver)
            : fn (string $class) => new $class();
    }

    /** Roteador com os middlewares padrão da API registrados */
    public static function comMiddlewaresPadrao(): self
    {
        $router = new self();
        $router->alias('auth', Middleware\Autenticar::class);
        $router->alias('admin', Middleware\ExigirAdmin::class);
        $router->alias('throttle', Middleware\LimitarRequisicoes::class);
        return $router;
    }

    // ---- Registro de rotas ------------------------------------------------

    public function get(string $uri, callable|array $action): Route
    {
        return $this->add('GET', $uri, $action);
    }

    public function post(string $uri, callable|array $action): Route
    {
        return $this->add('POST', $uri, $action);
    }

    public function put(string $uri, callable|array $action): Route
    {
        return $this->add('PUT', $uri, $action);
    }

    public function patch(string $uri, callable|array $action): Route
    {
        return $this->add('PATCH', $uri, $action);
    }

    public function delete(string $uri, callable|array $action): Route
    {
        return $this->add('DELETE', $uri, $action);
    }

    /**
     * Agrupa rotas com o mesmo prefixo de URL e/ou os mesmos middlewares.
     * Grupos podem ser aninhados: prefixos se somam e middlewares se acumulam.
     */
    public function group(array $attributes, callable $callback): void
    {
        $this->groupStack[] = [
            'prefix'     => trim($attributes['prefix'] ?? '', '/'),
            'middleware' => (array) ($attributes['middleware'] ?? []),
        ];

        $callback($this);

        array_pop($this->groupStack);
    }

    /** Registra um apelido de middleware (ex.: 'auth' => Autenticar::class) */
    public function alias(string $name, string|callable $middleware): void
    {
        $this->aliases[$name] = $middleware;
    }

    private function add(string $method, string $uri, callable|array $action): Route
    {
        $prefixo     = '';
        $middlewares = [];
        foreach ($this->groupStack as $grupo) {
            if ($grupo['prefix'] !== '') $prefixo .= '/' . $grupo['prefix'];
            $middlewares = array_merge($middlewares, $grupo['middleware']);
        }

        $route = new Route($method, $prefixo . '/' . trim($uri, '/'), $action, $middlewares);
        $this->routes[] = $route;
        return $route;
    }

    /** @return Route[] */
    public function routes(): array
    {
        return $this->routes;
    }

    // ---- Despacho ---------------------------------------------------------

    /** Encontra a rota, passa pelos middlewares e executa a ação */
    public function dispatch(Request $request): Response
    {
        try {
            [$route, $params] = $this->encontrar($request);
            $request->setParams($params);

            $pipeline = array_reduce(
                array_reverse($route->middlewares()),
                fn (Closure $next, string $mw) => fn (Request $req) => $this->executarMiddleware($mw, $req, $next),
                fn (Request $req) => $this->executarAcao($route->action(), $req)
            );

            return $pipeline($request);
        } catch (HttpException $e) {
            return $e->toResponse();
        } catch (Throwable $e) {
            $msg = Logger::falha($request->method() . ' ' . $request->path(), $e);
            return Response::json(['success' => false, 'error' => $msg, 'mensagem' => $msg], 500);
        }
    }

    /** @return array{0: Route, 1: array} */
    private function encontrar(Request $request): array
    {
        $permitidos = [];

        foreach ($this->routes as $route) {
            $params = $route->match($request->path());
            if ($params === null) continue;

            if ($route->method() === $request->method()) {
                return [$route, $params];
            }
            $permitidos[] = $route->method();
        }

        if ($permitidos) {
            // A URL existe, mas não com esse método
            throw new HttpException(405, 'Método não suportado.', [
                'Allow' => implode(', ', array_unique($permitidos)),
            ]);
        }

        throw new HttpException(404, 'Rota não encontrada.');
    }

    /** 'throttle:login,5,900' → middleware 'throttle' com argumentos ['login', '5', '900'] */
    private function executarMiddleware(string $definicao, Request $request, Closure $next): Response
    {
        [$nome, $args] = array_pad(explode(':', $definicao, 2), 2, null);
        $args = $args === null ? [] : explode(',', $args);

        $middleware = $this->aliases[$nome] ?? $nome;
        if (is_string($middleware)) {
            $middleware = [($this->resolver)($middleware), 'handle'];
        }

        return $middleware($request, $next, ...$args);
    }

    private function executarAcao(callable|array $action, Request $request): Response
    {
        if (is_array($action) && is_string($action[0])) {
            $action = [($this->resolver)($action[0]), $action[1]];
        }

        $resultado = $action($request);

        return $resultado instanceof Response ? $resultado : Response::json($resultado);
    }
}
