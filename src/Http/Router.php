<?php

declare(strict_types=1);

namespace MotoGuard\Http;

/**
 * Router sederhana: method + pola path dengan parameter `{nama}` atau `{nama:regex}`.
 * Handler: callable(Request): Response, atau [NamaKelas::class, 'metode'] (dibuat via resolver).
 * Middleware: callable(Request, callable(Request): Response): Response.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: mixed, mw: list<callable>}> */
    private array $routes = [];

    /** @var \Closure(class-string): object */
    private \Closure $resolver;

    /** @param (\Closure(class-string): object)|null $resolver */
    public function __construct(?\Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static fn(string $class): object => new $class();
    }

    /** @param list<callable> $mw */
    public function add(string $method, string $pattern, mixed $handler, array $mw = []): self
    {
        foreach (explode('|', strtoupper($method)) as $m) {
            $this->routes[] = ['method' => $m, 'regex' => self::compile($pattern), 'handler' => $handler, 'mw' => $mw];
        }

        return $this;
    }

    /** @param list<callable> $mw */
    public function get(string $p, mixed $h, array $mw = []): self
    {
        return $this->add('GET', $p, $h, $mw);
    }

    /** @param list<callable> $mw */
    public function post(string $p, mixed $h, array $mw = []): self
    {
        return $this->add('POST', $p, $h, $mw);
    }

    public static function compile(string $pattern): string
    {
        $regex = preg_replace_callback(
            '/\{(\w+)(?::([^}]+))?\}/',
            static fn(array $m): string => '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')',
            $pattern,
        );

        return '#^' . $regex . '$#';
    }

    /**
     * Cari rute. HEAD dilayani rute GET.
     *
     * @return array{handler: mixed, params: array<string, string>, mw: list<callable>}
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $allowed = [];
        foreach ($this->routes as $r) {
            if (preg_match($r['regex'], $path, $m) !== 1) {
                continue;
            }
            if ($r['method'] === $method || ($method === 'HEAD' && $r['method'] === 'GET')) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

                return ['handler' => $r['handler'], 'params' => array_map('urldecode', $params), 'mw' => $r['mw']];
            }
            $allowed[] = $r['method'];
        }
        if ($allowed !== []) {
            throw HttpException::methodNotAllowed(array_values(array_unique($allowed)));
        }
        throw HttpException::notFound();
    }

    public function dispatch(Request $req): Response
    {
        $route = $this->match($req->method, $req->path);
        $req->params = $route['params'];
        $handler = $route['handler'];
        if (is_array($handler) && is_string($handler[0] ?? null)) {
            /** @var class-string $class */
            $class = $handler[0];
            $handler = [($this->resolver)($class), (string) $handler[1]];
        }
        if (!is_callable($handler)) {
            throw new \LogicException('Handler rute tidak valid: ' . $req->path);
        }
        $core = static function (Request $r) use ($handler): Response {
            $res = $handler($r);
            if (!$res instanceof Response) {
                throw new \LogicException('Handler harus mengembalikan Response');
            }

            return $res;
        };
        $pipeline = array_reduce(
            array_reverse($route['mw']),
            static fn(callable $next, callable $mw): callable => static fn(Request $r): Response => $mw($r, $next),
            $core,
        );

        return $pipeline($req);
    }
}
