<?php

/**
 * Smoke só leitura das telas da onda F (CRM, Ponto, RH, Relatórios) nas empresas de teste 98 e 99.
 *
 * Para cada empresa: escolhe um usuário da própria empresa (de preferência ativo, com login liberado e
 * papel Admin#<empresa>; se não houver, liga o login só na memória, sem gravar), e abre por dentro do Laravel (Kernel HTTP, sem rede) cada rota GET
 * sem parâmetro dos quatro módulos. Para cada tela: status HTTP, componente Inertia e, se a tela
 * tiver props adiadas (Inertia::defer), o pedido parcial delas, como o navegador faria.
 *
 * Só GET. Rotas com cara de ação (exportar, baixar, enviar, gerar, importar, excluir, sair…) ficam
 * de fora. Não imprime nome, e-mail nem telefone: só ids de usuário.
 * Tier 0: as empresas estão escritas aqui (98 e 99), nunca 1 nem 4.
 *
 * Uso: php scripts/deploy/onda-f-smoke.php   → JSON onda-f-smoke/v1
 */

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESAS = [98, 99];
const PREFIXOS = ['crm', 'ponto', 'essentials', 'hrm', 'reports', 'relatorios', 'report'];
const ACAO = '/(export|download|baixar|csv|pdf|print|imprimir|xls|enviar|send|sync|gerar|generate|import|run|executar|processar|delete|destroy|excluir|logout|sair|toggle|approve|aprovar|test|callback|webhook|cron|install|uninstall|update)/i';

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$baseUrl = rtrim((string) config('app.url'), '/');

// Rotas GET sem parâmetro obrigatório nos quatro módulos.
$rotas = [];
foreach (Route::getRoutes() as $r) {
    if (! in_array('GET', $r->methods(), true)) continue;
    $uri = $r->uri();
    $seg = explode('/', $uri)[0];
    if (! in_array($seg, PREFIXOS, true)) continue;
    if (preg_match('/\{[^}?]+\}/', $uri)) continue;
    if (preg_match(ACAO, $uri)) continue;
    if (str_contains($uri, '/api/') || str_starts_with($uri, 'api/')) continue;
    $uri = preg_replace('/\/?\{[^}]+\?\}/', '', $uri);
    $rotas[$uri] = true;
}
$rotas = array_keys($rotas);
sort($rotas);

$lePagina = function (string $html): ?array {
    if (preg_match('#<script[^>]*data-page="app"[^>]*>(.*?)</script>#s', $html, $m)) {
        return json_decode($m[1], true) ?: null;
    }
    if (preg_match('#data-page="([^"]+)"#', $html, $m)) {
        return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true) ?: null;
    }
    return null;
};

$erroCurto = function ($resp): ?string {
    $e = $resp->exception ?? null;
    if ($e === null) return null;
    $msg = preg_replace('/\s+/', ' ', (string) $e->getMessage());
    return class_basename($e) . ': ' . mb_substr($msg, 0, 220) . ' @ ' . basename((string) $e->getFile()) . ':' . $e->getLine();
};

$abre = function (User $u, string $uri, array $headers = []) use ($app, $http, $baseUrl) {
    $app['auth']->forgetGuards();
    Auth::guard('web')->setUser($u);
    $req = Request::create($baseUrl . '/' . ltrim($uri, '/'), 'GET');
    foreach ($headers as $k => $v) $req->headers->set($k, $v);
    try {
        $resp = $http->handle($req);
        $http->terminate($req, $resp);
    } catch (Throwable $e) {
        return [null, class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 220)];
    }
    return [$resp, null];
};

$saida = ['formato' => 'onda-f-smoke/v1', 'rotas_candidatas' => count($rotas), 'empresas' => []];

// Só leitura de verdade: nenhum usuário pode ser gravado, e o que as telas escreverem de passagem
// (sessão, log de acesso) é desfeito no fim.
User::saving(function () { throw new RuntimeException('smoke só leitura: gravação de usuário bloqueada'); });
Illuminate\Support\Facades\DB::beginTransaction();

foreach (EMPRESAS as $biz) {
    // Empresas de teste podem não ter usuário com login liberado. Nesse caso o smoke usa um usuário
    // da própria empresa e liga allow_login/status SÓ NA MEMÓRIA desta execução (o guarda de
    // gravação acima impede que isso chegue ao banco). A saída diz quando isso aconteceu.
    $todos = User::query()->where('business_id', $biz)->get();
    $censo = [
        'total' => $todos->count(),
        'ativos_com_login' => $todos->filter(fn (User $x) => $x->status === 'active' && (int) $x->allow_login === 1 && $x->user_type === 'user')->count(),
        'por_tipo' => $todos->countBy('user_type')->all(),
    ];
    $prontos = $todos->filter(fn (User $x) => $x->status === 'active' && (int) $x->allow_login === 1 && $x->user_type === 'user');
    $admin = fn (User $x) => $x->hasRole('Admin#' . $biz);
    $u = $prontos->first($admin) ?? $prontos->first()
        ?? $todos->where('user_type', 'user')->first($admin) ?? $todos->where('user_type', 'user')->first()
        ?? $todos->first($admin) ?? $todos->first();
    if ($u === null) {
        $saida['empresas'][$biz] = ['usuario' => null, 'censo' => $censo, 'erro' => 'a empresa não tem nenhum usuário'];
        continue;
    }
    $ajuste = [];
    foreach (['status' => 'active', 'allow_login' => 1, 'user_type' => 'user'] as $campo => $valor) {
        if ($u->{$campo} != $valor) { $ajuste[] = $campo; $u->{$campo} = $valor; }
    }

    $telas = [];
    foreach ($rotas as $uri) {
        [$resp, $falha] = $abre($u, $uri);
        if ($resp === null) {
            $telas[] = ['uri' => $uri, 'status' => 'EXC', 'erro' => $falha];
            continue;
        }
        $st = $resp->getStatusCode();
        $linha = ['uri' => $uri, 'status' => $st];
        if ($st >= 300 && $st < 400) $linha['vai_para'] = parse_url((string) $resp->headers->get('Location'), PHP_URL_PATH);
        if ($e = $erroCurto($resp)) $linha['erro'] = $e;

        $ctype = (string) $resp->headers->get('Content-Type');
        if ($st === 200 && str_contains($ctype, 'html')) {
            $page = $lePagina((string) $resp->getContent());
            if ($page) {
                $linha['componente'] = $page['component'] ?? null;
                $adiadas = array_values(array_unique(array_merge([], ...array_values($page['deferredProps'] ?? []))));
                if ($adiadas) {
                    [$r2, $f2] = $abre($u, $uri, [
                        'X-Inertia' => 'true',
                        'X-Inertia-Version' => (string) ($page['version'] ?? ''),
                        'X-Inertia-Partial-Component' => (string) $page['component'],
                        'X-Inertia-Partial-Data' => implode(',', $adiadas),
                        'X-Requested-With' => 'XMLHttpRequest',
                        'Accept' => 'text/html, application/xhtml+xml',
                    ]);
                    if ($r2 === null) {
                        $linha['adiadas'] = ['status' => 'EXC', 'erro' => $f2];
                    } else {
                        $j = json_decode((string) $r2->getContent(), true);
                        $faltando = array_values(array_diff($adiadas, array_keys($j['props'] ?? [])));
                        $linha['adiadas'] = array_filter([
                            'pedidas' => count($adiadas),
                            'status' => $r2->getStatusCode(),
                            'faltando' => $faltando ?: null,
                            'erro' => $erroCurto($r2),
                        ], fn ($v) => $v !== null);
                    }
                }
            } else {
                $linha['componente'] = '(blade)';
            }
        }
        $telas[] = $linha;
    }

    $ruins = array_values(array_filter($telas, fn ($t) => ! in_array($t['status'], [200, 302], true)
        || isset($t['erro']) || (isset($t['adiadas']) && (($t['adiadas']['status'] ?? 200) !== 200 || isset($t['adiadas']['faltando']) || isset($t['adiadas']['erro'])))));

    $saida['empresas'][$biz] = [
        'usuario' => (int) $u->id,
        'admin' => $u->hasRole('Admin#' . $biz),
        'censo' => $censo,
        'login_ligado_so_em_memoria' => $ajuste,
        'abertas_200' => count(array_filter($telas, fn ($t) => $t['status'] === 200)),
        'com_problema' => count($ruins),
        'problemas' => $ruins,
        'telas' => $telas,
    ];
}

Illuminate\Support\Facades\DB::rollBack();

echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
