<?php

/**
 * Conferência só leitura das telas do Ponto em produção, depois do deploy de US-PONTO-021 (turnos
 * editáveis, #12460) e US-PONTO-022 (parâmetros por empresa, #12462).
 *
 * 1. Tabela `ponto_configuracoes` existe e quantas linhas tem (esperado 0: ninguém ajustou ainda).
 * 2. Sem ajuste, cada parâmetro editável que a apuração lê (ParametrosDaEmpresa) é igual ao config.
 * 3. O bundle compilado das telas tem o editor de turnos e o diálogo de edição.
 * 4. Abre por dentro do Laravel (Kernel HTTP, sem rede, só GET) cada tela do Ponto sem parâmetro,
 *    como um usuário da empresa de teste 98 que existe SÓ NA MEMÓRIA (a empresa não tem usuário em
 *    produção e não se cria um). Para esse usuário, e só neste processo, as permissões `ponto.*`
 *    respondem sim (Gate::before), para a tela abrir até o fim.
 *
 * Só leitura: gravação de usuário é bloqueada e tudo roda dentro de uma transação desfeita no fim.
 * Não imprime nome, e-mail nem telefone. Tier 0: empresa 98 escrita aqui, nunca 1 nem 4.
 *
 * Uso: php scripts/deploy/ponto-prod-check.php   → JSON ponto-prod-check/v1
 */

use App\Business;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESA = 98;
const ACAO = '/(export|download|baixar|csv|pdf|print|imprimir|xls|enviar|send|sync|gerar|generate|import|run|executar|processar|delete|destroy|excluir|logout|sair|toggle|approve|aprovar|test|callback|webhook|cron|install|uninstall)/i';

$saida = ['formato' => 'ponto-prod-check/v1'];

// 1 e 2 — tabela e padrão.
$temTabela = Schema::hasTable('ponto_configuracoes');
$saida['tabela_ponto_configuracoes'] = $temTabela ? ['existe' => true, 'linhas' => DB::table('ponto_configuracoes')->count()] : ['existe' => false];
$cls = 'Modules\\Ponto\\Services\\ParametrosDaEmpresa';
if (class_exists($cls)) {
    $p = app($cls);
    $dif = [];
    foreach (array_keys($cls::EDITAVEIS) as $chave) {
        $v = $p->valor(EMPRESA, $chave);
        if ($v != config('pontowr2.' . $chave)) $dif[] = $chave;
    }
    $saida['padrao_sem_ajuste'] = ['chaves' => count($cls::EDITAVEIS), 'diferentes_do_config' => $dif];
} else {
    $saida['padrao_sem_ajuste'] = ['erro' => 'ParametrosDaEmpresa não existe no servidor'];
}

// 3 — bundle compilado.
$achados = [];
$procura = ['Salvar turnos' => 'editor de turnos (TurnosEditor)', 'ajustado pela empresa' => 'selo de ajuste (Configurações)', 'Parâmetros CLT' => 'tela de Configurações'];
foreach (['public/build-inertia/assets', 'public/build/assets'] as $dir) {
    foreach (glob($base . '/' . $dir . '/*.js') ?: [] as $f) {
        $c = (string) file_get_contents($f);
        foreach ($procura as $txt => $o) {
            if (str_contains($c, $txt)) $achados[$o][] = $dir . '/' . basename($f);
        }
    }
}
foreach ($procura as $o) $saida['bundle'][$o] = isset($achados[$o]) ? count($achados[$o]) . ' arquivo(s)' : 'NÃO ACHEI';

// 4 — telas.
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$baseUrl = rtrim((string) config('app.url'), '/');
$biz = Business::query()->find(EMPRESA);
if (! $biz) {
    $saida['telas'] = ['erro' => 'empresa 98 não existe em produção'];
    echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

User::saving(function () { throw new RuntimeException('conferência só leitura: gravação de usuário bloqueada'); });
DB::beginTransaction();

$u = new User();
$u->forceFill(['business_id' => EMPRESA, 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1, 'username' => 'ponto-prod-check', 'first_name' => 'Conferência']);
$u->exists = false;
Gate::before(function ($quem, string $habilidade) use ($u) {
    return $quem === $u && str_starts_with($habilidade, 'ponto.') ? true : null;
});

$lePagina = function (string $html): ?array {
    if (preg_match('#<script[^>]*data-page="app"[^>]*>(.*?)</script>#s', $html, $m)) return json_decode($m[1], true) ?: null;
    if (preg_match('#data-page="([^"]+)"#', $html, $m)) return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), true) ?: null;
    return null;
};
$erroCurto = function ($resp): ?string {
    $e = $resp->exception ?? null;
    if ($e === null) return null;
    return class_basename($e) . ': ' . mb_substr(preg_replace('/\s+/', ' ', (string) $e->getMessage()), 0, 220) . ' @ ' . basename((string) $e->getFile()) . ':' . $e->getLine();
};
$abre = function (string $uri, array $headers = []) use ($app, $http, $baseUrl, $u, $biz) {
    $app['auth']->forgetGuards();
    Auth::guard('web')->setUser($u);
    $req = Request::create($baseUrl . '/' . ltrim($uri, '/'), 'GET');
    $req->setLaravelSession($app['session']->driver());
    $req->session()->put(['user.business_id' => EMPRESA, 'user.id' => null, 'business.id' => EMPRESA, 'business' => $biz]);
    foreach ($headers as $k => $v) $req->headers->set($k, $v);
    try {
        $resp = $http->handle($req);
        $http->terminate($req, $resp);
    } catch (Throwable $e) {
        return [null, class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 220)];
    }
    return [$resp, null];
};

$rotas = [];
foreach (Route::getRoutes() as $r) {
    if (! in_array('GET', $r->methods(), true)) continue;
    $uri = $r->uri();
    if (! str_starts_with($uri, 'ponto')) continue;
    if (preg_match('/\{[^}?]+\}/', $uri) || preg_match(ACAO, $uri) || str_contains($uri, '/api/') || str_contains($uri, 'mobile')) continue;
    $rotas[preg_replace('/\/?\{[^}]+\?\}/', '', $uri)] = true;
}
$rotas = array_keys($rotas);
sort($rotas);

$telas = [];
foreach ($rotas as $uri) {
    [$resp, $falha] = $abre($uri);
    if ($resp === null) { $telas[] = ['uri' => $uri, 'status' => 'EXC', 'erro' => $falha]; continue; }
    $st = $resp->getStatusCode();
    $linha = ['uri' => $uri, 'status' => $st];
    if ($st >= 300 && $st < 400) $linha['vai_para'] = parse_url((string) $resp->headers->get('Location'), PHP_URL_PATH);
    if ($e = $erroCurto($resp)) $linha['erro'] = $e;
    if ($st === 200 && str_contains((string) $resp->headers->get('Content-Type'), 'html')) {
        $page = $lePagina((string) $resp->getContent());
        $linha['componente'] = $page['component'] ?? '(blade)';
        if ($uri === 'ponto/configuracoes' && $page) {
            $ed = $page['props']['editavel'] ?? null;
            $linha['editavel'] = $ed === null ? 'AUSENTE' : ['pode_editar' => $ed['pode_editar'] ?? null, 'ajustadas' => count($ed['ajustadas'] ?? [])];
        }
        $adiadas = $page ? array_values(array_unique(array_merge([], ...array_values($page['deferredProps'] ?? [])))) : [];
        if ($adiadas) {
            [$r2, $f2] = $abre($uri, [
                'X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($page['version'] ?? ''),
                'X-Inertia-Partial-Component' => (string) $page['component'],
                'X-Inertia-Partial-Data' => implode(',', $adiadas), 'X-Requested-With' => 'XMLHttpRequest',
            ]);
            if ($r2 === null) {
                $linha['adiadas'] = ['status' => 'EXC', 'erro' => $f2];
            } else {
                $j = json_decode((string) $r2->getContent(), true);
                $falta = array_values(array_diff($adiadas, array_keys($j['props'] ?? [])));
                $linha['adiadas'] = array_filter(['pedidas' => count($adiadas), 'status' => $r2->getStatusCode(), 'faltando' => $falta ?: null, 'erro' => $erroCurto($r2)], fn ($v) => $v !== null);
            }
        }
    }
    $telas[] = $linha;
}

// A tela de edição de uma escala (rota com {id}): abre a primeira escala da empresa 98, se houver.
$escala = DB::table('ponto_escalas')->where('business_id', EMPRESA)->value('id');
if ($escala) {
    [$resp, $falha] = $abre("ponto/escalas/{$escala}/edit");
    $page = $resp ? $lePagina((string) $resp->getContent()) : null;
    $telas[] = array_filter(['uri' => 'ponto/escalas/{id}/edit', 'status' => $resp ? $resp->getStatusCode() : 'EXC', 'componente' => $page['component'] ?? null, 'turnos' => isset($page['props']['escala']['turnos']) ? count($page['props']['escala']['turnos']) : null, 'erro' => $falha ?? ($resp ? $erroCurto($resp) : null)], fn ($v) => $v !== null);
} else {
    $saida['escala_edit'] = 'empresa 98 sem escala em produção: tela de edição não aberta';
}

DB::rollBack();

$ruins = array_values(array_filter($telas, fn ($t) => ! in_array($t['status'], [200, 302], true) || isset($t['erro'])
    || (isset($t['adiadas']) && (($t['adiadas']['status'] ?? 200) !== 200 || isset($t['adiadas']['faltando']) || isset($t['adiadas']['erro'])))));
$saida['telas'] = ['abertas' => count($telas), 'abertas_200' => count(array_filter($telas, fn ($t) => $t['status'] === 200)), 'com_problema' => count($ruins), 'problemas' => $ruins, 'lista' => $telas];

echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
