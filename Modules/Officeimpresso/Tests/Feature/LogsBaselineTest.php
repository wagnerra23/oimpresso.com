<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Officeimpresso\Entities\LicencaLog;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * BASELINE do comportamento ATUAL das telas `licenca_log` (index + timeline).
 *
 * Por que existe: é a F2 do MWART (ADR 0104) pra Onda 1 da migração React do
 * módulo — o plano está em memory/requisitos/Officeimpresso/RUNBOOK-logs.md.
 * A regra é travar o que a tela faz HOJE, servindo Blade, ANTES de encostar
 * nela. Quando a F3 trocar o `view()` por `Inertia::render`, estes testes
 * continuam válidos: eles asseguram o CONTRATO DE DADOS (quais linhas o filtro
 * devolve, quais KPIs existem, quem toma 403/404) — não o HTML.
 *
 * Isso é o que impede a migração de perder regra em silêncio, que é a pior
 * falha da classe (Onda 0d — paridade).
 *
 * ⚠️ Asserções são sobre AS LINHAS QUE ESTE TESTE CRIA, nunca sobre totais.
 * No CI o banco nasce fresco, mas no CT 100 ele PERSISTE entre runs
 * (proibicoes.md §Ambiente) — teste que conta o mundo inteiro passa num lugar
 * e falha no outro. Por isso cada caso carimba um marcador único e procura só
 * por ele.
 *
 * NÃO usa RefreshDatabase — UltimatePOS legacy (100+ migrations/triggers não
 * rodam em sqlite). Tenant canônico de teste = 98 (ADR 0358), NUNCA biz=4.
 *
 * @covers-us US-OI-001
 * @covers-us US-OI-002
 * @covers-us US-OI-003
 * @covers-us US-OI-004
 * @covers-us US-OI-005
 * @covers-us US-OI-006
 * @see Modules\Officeimpresso\Http\Controllers\LicencaLogController
 * @see memory/requisitos/Officeimpresso/RUNBOOK-logs.md
 * @see memory/requisitos/Officeimpresso/SPEC.md (US-OI-001)
 */

defined('PERM_OI_ACCESS_BASE') || define('PERM_OI_ACCESS_BASE', 'officeimpresso.access');
defined('LICENCA_INEXISTENTE_BASE') || define('LICENCA_INEXISTENTE_BASE', 999999999);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL UltimatePOS necessário (ADR 0358).');
    }

    // ENUMERADOS, não descobertos um por rodada de CI: destes dois o caminho de
    // render depende, e nenhum tem default no código.
    //   REMOTE_ADDR      layouts/app.blade.php:56  ·  Util.php:1267 (último else)
    //   HTTP_USER_AGENT  helpers.php:72 `isMobile()`, chamada na app.blade.php:72
    // Os vizinhos HTTP_X_FORWARDED_FOR e HTTP_CLIENT_IP (Util.php:1260-65) já são
    // guardados por `! empty()`; HTTP_HOST só aparece no middleware Csv, fora daqui.
    //
    // `withServerVariables()` NÃO serve: ele alimenta o server bag do Request do
    // Symfony, e este código lê o SUPERGLOBAL direto.
    //
    // Toda requisição HTTP real traz os dois — o teste só fornece o que o ambiente
    // sempre forneceria. O `??=` preserva valor existente.
    $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] ??= 'Pest/CI (X11; Linux x86_64) HeadlessChrome';

    // O tenant de teste (biz=98) faz o papel da empresa OPERADORA: `officeimpresso.access`
    // só vale para usuário dela (AcessoOperador). Os casos de cliente usam o biz=99.
    if ($operador = static::resolveSeededTenant()) {
        config(['constants.operator_business_id' => (int) $operador->id]);
    }

    $this->oiMarcador = 'BASE' . strtoupper(substr(uniqid(), -8));
    $this->oiLicencaIds = [];

    // A Blade saiu na F5 (2026-12-17): as duas telas são só React. Os casos de baseline
    // leem as props adiadas por partial reload (oiLogsProps), como o navegador faz.
});

afterEach(function () {
    // Limpa só o que este teste criou — o marcador é a garantia de não encostar
    // em dado de ninguém. `licenca_log` é append-only por regra de negócio, mas
    // a regra protege o log de PRODUÇÃO; fixture de teste que criamos, apagamos.
    if (! empty($this->oiLicencaIds)) {
        LicencaLog::whereIn('licenca_id', $this->oiLicencaIds)->delete();
        DB::table('licenca_computador')->whereIn('id', $this->oiLicencaIds)->delete();
    }
});

// ─────────────────────────────────────────────────────────────────────────────
// Guarda de acesso
// ─────────────────────────────────────────────────────────────────────────────

it('UC-TL-05 · nega a timeline pra autenticado sem permissão do módulo', function () {
    $business = $this->seededTenant();

    // O irmão LicencasAcessoPermissionTest cobre /licenca_log (a lista). A
    // TIMELINE não estava coberta por ninguém — e é a segunda tela desta onda.
    $user = makeOiLogsTestUser($business->id);
    $this->actingAs($user);

    $this->get('/officeimpresso/licenca_log/timeline/' . LICENCA_INEXISTENTE_BASE)
        ->assertForbidden();

    $user->forceDelete();
});

it('UC-TL-06 · devolve 404 na timeline de máquina inexistente pra quem TEM permissão', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    // A ordem importa: a guarda roda ANTES do lookup. Quem tem permissão
    // atravessa e morre no abort(404) — é assim que se distingue "não pode ver"
    // de "não existe". A F3 tem que preservar os dois códigos.
    $this->get('/officeimpresso/licenca_log/timeline/' . LICENCA_INEXISTENTE_BASE)
        ->assertNotFound();

    $user->forceDelete();
});

// ─────────────────────────────────────────────────────────────────────────────
// KPIs
// ─────────────────────────────────────────────────────────────────────────────

it('UC-LOGS-02 · publica os 4 KPIs da tela como inteiros', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $kpis = oiLogsProps($this, '/officeimpresso/licenca_log', 'Officeimpresso/Logs/Index', 'kpis');

    // Valor exato é do mundo (muda a cada run); o CONTRATO é quais chaves
    // existem e que são numéricas — é isso que a Page React vai consumir.
    expect($kpis)->toHaveKeys([
        'total_maquinas', 'maquinas_bloqueadas', 'empresas_bloqueadas', 'chamadas_24h',
    ]);
    foreach ($kpis as $nome => $valor) {
        expect($valor)->toBeInt("KPI {$nome} deveria ser inteiro");
    }

    $user->forceDelete();
});

// ─────────────────────────────────────────────────────────────────────────────
// Filtros — o coração do que a migração pode perder em silêncio
// ─────────────────────────────────────────────────────────────────────────────

it('UC-LOGS-03 · filtra por hd exato e ignora as outras máquinas', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $alvo  = criaMaquinaOi($this, $business->id, ['hd' => $this->oiMarcador . '-HD-ALVO']);
    $outra = criaMaquinaOi($this, $business->id, ['hd' => $this->oiMarcador . '-HD-OUTRA']);

    $ids = idsDasMaquinas($this, '/officeimpresso/licenca_log?hd=' . $this->oiMarcador . '-HD-ALVO');

    expect($ids)->toContain($alvo)->and($ids)->not->toContain($outra);

    $user->forceDelete();
});

it('UC-LOGS-04 · filtra por licenca_id e devolve só aquele equipamento', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $alvo  = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-A']);
    $outra = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-B']);

    $ids = idsDasMaquinas($this, '/officeimpresso/licenca_log?licenca_id=' . $alvo);

    expect($ids)->toContain($alvo)->and($ids)->not->toContain($outra);

    $user->forceDelete();
});

it('UC-LOGS-05 · busca livre q acha por hostname e não traz quem não casa', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $alvo  = criaMaquinaOi($this, $business->id, ['hostname' => $this->oiMarcador . 'ACHAVEL']);
    $outra = criaMaquinaOi($this, $business->id, ['hostname' => $this->oiMarcador . 'ESCONDIDA']);

    // A busca do controller varre nome/CNPJ/razão da empresa E hd/user_win/
    // hostname/ip_interno da máquina. Este caso trava o ramo da máquina.
    $ids = idsDasMaquinas($this, '/officeimpresso/licenca_log?q=' . $this->oiMarcador . 'ACHAVEL');

    expect($ids)->toContain($alvo)->and($ids)->not->toContain($outra);

    $user->forceDelete();
});

it('UC-LOGS-06 · estado_atual separa máquina bloqueada de ativa', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $bloqueada = criaMaquinaOi($this, $business->id, ['bloqueado' => 1, 'user_win' => $this->oiMarcador . '-BLOQ']);
    $ativa     = criaMaquinaOi($this, $business->id, ['bloqueado' => 0, 'user_win' => $this->oiMarcador . '-ATIVA']);

    $bloqueadas = idsDasMaquinas($this, '/officeimpresso/licenca_log?estado_atual=bloqueada');
    expect($bloqueadas)->toContain($bloqueada)->and($bloqueadas)->not->toContain($ativa);

    // Os dois lados: um filtro que só acerta metade é filtro quebrado, e sem o
    // caso oposto o teste passaria com um WHERE que devolve tudo.
    $ativas = idsDasMaquinas($this, '/officeimpresso/licenca_log?estado_atual=ativa');
    expect($ativas)->toContain($ativa)->and($ativas)->not->toContain($bloqueada);

    $user->forceDelete();
});

it('UC-LOGS-07 · não quebra com business_id não-numérico na query string', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    // Regressão da extração de `buildMaquinasPayload()` (F2): o valor vem de
    // `$request->query('business_id')`, que é STRING. Tipar o parâmetro como
    // `?int` transformaria isto num TypeError 500. O comportamento correto —
    // e o de antes da extração — é devolver lista vazia.
    $this->get('/officeimpresso/licenca_log?business_id=abc')->assertOk();

    $user->forceDelete();
});

// ─────────────────────────────────────────────────────────────────────────────
// Timeline — payload
// ─────────────────────────────────────────────────────────────────────────────

it('UC-TL-08 · timeline devolve a máquina e só os acessos dela', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $alvo  = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-TL']);
    $outra = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-TL-OUTRA']);

    criaLogOi($alvo, $business->id, ['http_status' => 200, 'metadata' => ['was_blocked' => false]]);
    criaLogOi($alvo, $business->id, ['http_status' => 403, 'metadata' => ['was_blocked' => true]]);
    criaLogOi($outra, $business->id, ['http_status' => 200]);

    $url = '/officeimpresso/licenca_log/timeline/' . $alvo;

    $this->get($url)->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
        ->component('Officeimpresso/Logs/Timeline')
        ->where('maquina.id', $alvo));

    $logs = collect(oiLogsProps($this, $url, 'Officeimpresso/Logs/Timeline', 'logs'));
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('licenca_id')->unique()->values()->all())->toBe([$alvo]);

    $user->forceDelete();
});

it('UC-TL-09 · timeline preserva o was_blocked do metadata (tri-estado da coluna Estado no Login)', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $alvo = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-META']);
    criaLogOi($alvo, $business->id, ['http_status' => 403, 'metadata' => ['was_blocked' => true]]);

    // Pegadinha 5 e 7 do RUNBOOK: `was_blocked` é tri-estado e `metadata` chega
    // como string OU array conforme o caminho de leitura. Se a F3 ler errado, a
    // coluna mente sobre o estado da licença no momento do acesso.
    $log  = oiLogsProps($this, '/officeimpresso/licenca_log/timeline/' . $alvo, 'Officeimpresso/Logs/Timeline', 'logs')[0];
    $meta = is_string($log['metadata']) ? json_decode($log['metadata'], true) : $log['metadata'];

    expect($meta['was_blocked'])->toBeTrue();

    $user->forceDelete();
});

it('UC-LOGS-17 · a lista mostra Bloqueada no último login quando o acesso foi recusado', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    $recusada = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-RECUSADA']);
    $liberada = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-LIBERADA']);
    $semLog   = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-SEMLOG']);
    criaLogOi($recusada, $business->id, ['metadata' => ['was_blocked' => true, 'licenca_blocked' => true]]);
    criaLogOi($liberada, $business->id, ['metadata' => ['was_blocked' => false]]);

    $porId = collect(oiLogsProps($this, '/officeimpresso/licenca_log?q=' . $this->oiMarcador, 'Officeimpresso/Logs/Index', 'maquinas'))
        ->keyBy('licenca_id');

    // Antes do conserto a lista só lia `metadata` se viesse string; pelo cast `array`
    // do LicencaLog ela vem array, e a máquina recusada aparecia como liberada.
    expect($porId[$recusada]['was_blocked_last'])->toBeTrue()
        ->and($porId[$liberada]['was_blocked_last'])->toBeFalse()
        ->and($porId[$semLog]['was_blocked_last'])->toBeNull();

    $user->forceDelete();
});

// ─────────────────────────────────────────────────────────────────────────────
// Caminho dual da LISTA (F3) — @covers-us US-OI-002
//
// Os casos da TIMELINE moram no PR dela: teste de render só entra junto da page
// que ele renderiza, mesma razão pela qual o `Inertia::render` saiu da F2
// (OrphanRenderGateTest — render órfão é 500 esperando a flag ligar).
// ─────────────────────────────────────────────────────────────────────────────

it('UC-LOGS-08 · a Blade saiu: mesmo com a chave desligada, lista e timeline são React', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);
    $alvo = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-F5']);

    // F5 do MWART (2026-12-17): a chave não decide mais nada. Se alguém religar um ramo
    // Blade atrás dela, a resposta deixa de ser Inertia e o teste quebra aqui.
    forcaFlagV2($this, false);

    $this->get('/officeimpresso/licenca_log')
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->component('Officeimpresso/Logs/Index'));
    $this->get('/officeimpresso/licenca_log/timeline/' . $alvo)
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->component('Officeimpresso/Logs/Timeline'));

    $user->forceDelete();
});

it('UC-LOGS-09 · com a flag ON a lista responde Inertia com filters e permissions', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    forcaFlagV2($this, true);

    $this->get('/officeimpresso/licenca_log?q=' . $this->oiMarcador)
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Officeimpresso/Logs/Index')
            // `maquinas` e `kpis` NÃO entram aqui de propósito — são
            // `Inertia::defer`, então não vêm no payload inicial.
            ->has('filters')
            ->where('filters.q', $this->oiMarcador)
            ->has('permissions.pode_ver_todas_empresas')
        );

    $user->forceDelete();
});

it('UC-LOGS-10 · a flag ON NÃO afrouxa a guarda de acesso', function () {
    $business = $this->seededTenant();

    // O caminho novo não pode virar porta dos fundos: quem não podia ver a tela
    // no Blade continua tomando 403 no Inertia. A guarda roda antes do render.
    $user = makeOiLogsTestUser($business->id);
    $this->actingAs($user);
    forcaFlagV2($this, true);

    $this->get('/officeimpresso/licenca_log')->assertForbidden();

    $user->forceDelete();
});

/*
| Cutover (playbook Officeimpresso A3/07, decisão [W] 2026-10-14). Os casos acima trocam o
| FeatureFlagService por um dublê; estes dois usam o serviço REAL, com o GrowthBook simulado por
| Http::fake, porque o que se prova é o estado de produção: sem regra no GrowthBook quem decide é
| o `fallbackDefaults`, e a rota de fuga é uma regra OFF lá, sem deploy. Mesmo desenho do
| UC-OILIC-02/03 (LicencasIndexContratoTest).
*/

it('UC-LOGS-15 · cutover: sem regra no GrowthBook, o serviço real serve a tela React', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);

    oiLogsGrowthbook([]); // GrowthBook responde, mas não conhece a flag

    // O serviço REAL (parent::isOn), só anotando quais flags foram perguntadas.
    // Por que não mais `Http::assertSent` logo depois do GET: desde a F5 (2026-12-17) o
    // `LicencaLogController::index` não consulta a flag. A única chamada ao GrowthBook
    // falso durante o GET vinha do MENU (AdminSidebarMenu e os DataController dos
    // módulos perguntam outras flags), e se o menu pergunta depende de permissão e de
    // módulo ligado no tenant naquele momento: com `executionOrder="random"` a asserção
    // passava ou falhava conforme a ordem (main 2026-12-17, PR 12865 2026-12-21).
    $espiao = new class extends \App\Services\FeatureFlagService
    {
        /** @var list<string> */
        public array $perguntadas = [];

        public function isOn(string $flag, array $attrs = []): bool
        {
            $this->perguntadas[] = $flag;

            return parent::isOn($flag, $attrs);
        }
    };
    app()->instance(\App\Services\FeatureFlagService::class, $espiao);

    try {
        $this->get('/officeimpresso/licenca_log')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Officeimpresso/Logs/Index'));

        // A tela não depende mais da flag: o GET não a pergunta, seja qual for o menu.
        expect($espiao->perguntadas)->not->toContain('useV2OfficeimpressoLogs');

        // Controle positivo (sem ele o `not->toContain` passaria com um espião que nem
        // foi resolvido): a mesma instância, perguntada direto, consulta o GrowthBook
        // falso, que não conhece a flag, e cai no `fallbackDefaults` (true).
        expect($espiao->isOn('useV2OfficeimpressoLogs'))->toBeTrue()
            ->and($espiao->perguntadas)->toContain('useV2OfficeimpressoLogs');
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => str_contains($req->url(), 'growthbook-oilogs-'));
    } finally {
        oiLogsGrowthbook(null);
        $user->forceDelete();
    }
});

it('UC-LOGS-16 · sem rota de fuga: flag OFF no GrowthBook não volta mais o Blade', function () {
    $casa = $this->seededTenant();
    $outro = $this->seededSupportClientTenant();
    $user = actingAsOiLeitor($this, $casa->id);

    // ⚠️ Quem tem officeimpresso.access vê todas as empresas, e aí o index passa
    // `business_id` NULO à flag (é o filtro da query, não a sessão). Uma regra OFF
    // por negócio, portanto, não alcança o suporte: o desligamento desta tela é
    // pelo `defaultValue` da flag. Diferente da Licenças (UC-OILIC-02).
    try {
        // Regra OFF para um negócio qualquer: o suporte segue na tela React (controle).
        oiLogsGrowthbook(['defaultValue' => true, 'rules' => [
            ['condition' => ['business_id' => (int) $outro->id], 'force' => false],
        ]]);
        $this->get('/officeimpresso/licenca_log')
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Officeimpresso/Logs/Index'));

        // Flag desligada: até a F5 (2026-12-17) voltava o Blade; a Blade saiu, então segue React.
        oiLogsGrowthbook(['defaultValue' => false]);
        $this->get('/officeimpresso/licenca_log')
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Officeimpresso/Logs/Index'));
    } finally {
        oiLogsGrowthbook(null);
        $user->forceDelete();
    }
});

it('UC-LOGS-14 · no partial reload do navegador a lista adiada chega — não o JSON do DataTables', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);
    $alvo = criaMaquinaOi($this, $business->id, ['hostname' => $this->oiMarcador . 'PARCIAL']);

    forcaFlagV2($this, true);

    // Os headers que o NAVEGADOR manda (@inertiajs/core 3.x, getHeaders): `X-Requested-With`
    // vai em TODA visita Inertia, e é o header que `request()->ajax()` lê. Sem a guarda
    // `! $request->inertia()` no controller, este pedido caía no ramo DataTables e a tela
    // ficava no skeleton para sempre (medido no staging em 2026-09-23).
    $r = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
        'Accept' => 'text/html, application/xhtml+xml',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Officeimpresso/Logs/Index',
        'X-Inertia-Partial-Data' => 'maquinas',
    ])->get('/officeimpresso/licenca_log?q=' . $this->oiMarcador . 'PARCIAL');

    $r->assertOk();
    expect($r->json('component'))->toBe('Officeimpresso/Logs/Index');
    expect(collect($r->json('props.maquinas'))->pluck('licenca_id')->all())->toContain($alvo);

    $user->forceDelete();
});

it('UC-TL-07 · com a flag ON a timeline responde Inertia com a máquina', function () {
    $business = $this->seededTenant();
    $user = actingAsOiLeitor($this, $business->id);
    $alvo = criaMaquinaOi($this, $business->id, ['user_win' => $this->oiMarcador . '-ON']);

    forcaFlagV2($this, true);

    $this->get('/officeimpresso/licenca_log/timeline/' . $alvo)
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Officeimpresso/Logs/Timeline')
            ->where('maquina.id', $alvo)
        );

    $user->forceDelete();
});

it('UC-TL-10 · a flag ON NÃO afrouxa a guarda da timeline', function () {
    $business = $this->seededTenant();

    // Contraparte do UC-LOGS-10 pro caminho da timeline: o render novo não pode
    // virar porta dos fundos. A guarda roda antes.
    $user = makeOiLogsTestUser($business->id);
    $this->actingAs($user);
    forcaFlagV2($this, true);

    $this->get('/officeimpresso/licenca_log/timeline/' . LICENCA_INEXISTENTE_BASE)->assertForbidden();

    $user->forceDelete();
});

// ─────────────────────────────────────────────────────────────────────────────
// F4 — os itens `alta` do logs-parity.md que ainda não tinham teste de comportamento.
// Cada um cita o id do UC no título (G-2) e QUEBRA se o campo/regra sumir.
// ─────────────────────────────────────────────────────────────────────────────

it('UC-LOGS-11 · quem tem officeimpresso.access enxerga máquina de OUTRA empresa (cross-empresa é POR DESIGN)', function () {
    $casa = $this->seededTenant();
    $cliente = $this->seededSupportClientTenant();
    $user = actingAsOiLeitor($this, $casa->id);

    $minha = criaMaquinaOi($this, $casa->id, ['user_win' => $this->oiMarcador . '-CASA']);
    $doCliente = criaMaquinaOi($this, $cliente->id, ['user_win' => $this->oiMarcador . '-CLIENTE']);

    // Tier 0, e o sentido aqui é o INVERSO do usual: a WR2 é a FORNECEDORA do desktop
    // e os licenciados são outros businesses, então o suporte PRECISA ver a máquina do
    // cliente (docblock de `podeVerTodasEmpresas()`, relato do Luiz em 29/07). Este teste
    // existe pra que estreitar isso seja uma decisão DELIBERADA, não um efeito colateral:
    // a consulta é `DB::table` cru (sem global scope), logo nada além deste teste avisa.
    $ids = idsDasMaquinas($this, '/officeimpresso/licenca_log');
    expect($ids)->toContain($minha)->and($ids)->toContain($doCliente);

    $user->forceDelete();
});

it('UC-LOGS-12 · filtro business_id devolve só as máquinas daquela empresa', function () {
    $casa = $this->seededTenant();
    $cliente = $this->seededSupportClientTenant();
    $user = actingAsOiLeitor($this, $casa->id);

    $minha = criaMaquinaOi($this, $casa->id, ['user_win' => $this->oiMarcador . '-F-CASA']);
    $doCliente = criaMaquinaOi($this, $cliente->id, ['user_win' => $this->oiMarcador . '-F-CLI']);

    // O contraponto do UC-LOGS-11: a visão é ampla por default, e o filtro é o que
    // estreita. Os dois sentidos, senão um WHERE que devolve tudo passaria.
    $ids = idsDasMaquinas($this, '/officeimpresso/licenca_log?business_id=' . $cliente->id);
    expect($ids)->toContain($doCliente)->and($ids)->not->toContain($minha);

    $user->forceDelete();
});

it('UC-LOGS-13 · os filtros compõem: business_id + hd juntos estreitam, e sozinho o hd não', function () {
    $casa = $this->seededTenant();
    $cliente = $this->seededSupportClientTenant();
    $user = actingAsOiLeitor($this, $casa->id);

    $hd = $this->oiMarcador . '-HD-COMPOE';
    $mesmaHdCasa    = criaMaquinaOi($this, $casa->id,    ['hd' => $hd]);
    $mesmaHdCliente = criaMaquinaOi($this, $cliente->id, ['hd' => $hd]);
    $outraHdCasa    = criaMaquinaOi($this, $casa->id,    ['hd' => $hd . '-X']);

    // Composição de verdade: os dois filtros ao mesmo tempo têm que ser MAIS estreitos
    // que cada um sozinho. Sem o caso "hd sozinho traz os dois", um AND quebrado que
    // ignorasse o business_id passaria despercebido.
    $juntos = idsDasMaquinas($this, '/officeimpresso/licenca_log?business_id=' . $casa->id . '&hd=' . $hd);
    expect($juntos)->toContain($mesmaHdCasa)
        ->and($juntos)->not->toContain($mesmaHdCliente)
        ->and($juntos)->not->toContain($outraHdCasa);

    $soHd = idsDasMaquinas($this, '/officeimpresso/licenca_log?hd=' . $hd);
    expect($soHd)->toContain($mesmaHdCasa)->and($soHd)->toContain($mesmaHdCliente);

    $user->forceDelete();
});

it('UC-TL-02 · a timeline entrega business_blocked e machine_blocked separados, nos três estados', function () {
    $casa = $this->seededTenant();
    $user = actingAsOiLeitor($this, $casa->id);
    forcaFlagV2($this, true);

    // A PRECEDÊNCIA (empresa > máquina > ativa) é expressão do Timeline.tsx:81-85. O que o
    // backend controla — e o que o Blade computava no servidor antes da migração — são as
    // DUAS flags chegarem SEPARADAS. Se alguém tirar `business_blocked` do select, a tela
    // passa a chamar de "máquina bloqueada" um cliente inteiro bloqueado. É esse o dano que
    // este teste pega; a expressão em si só um teste de browser alcança (não existe hoje).
    $ativa = criaMaquinaOi($this, $casa->id, ['bloqueado' => 0]);
    $this->get('/officeimpresso/licenca_log/timeline/' . $ativa)
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('maquina.business_blocked', false)
            ->where('maquina.machine_blocked', false));

    $bloqueada = criaMaquinaOi($this, $casa->id, ['bloqueado' => 1]);
    $this->get('/officeimpresso/licenca_log/timeline/' . $bloqueada)
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('maquina.business_blocked', false)
            ->where('maquina.machine_blocked', true));

    \DB::table('business')->where('id', $casa->id)->update(['officeimpresso_bloqueado' => 1]);
    try {
        $this->get('/officeimpresso/licenca_log/timeline/' . $bloqueada)
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('maquina.business_blocked', true)
                ->where('maquina.machine_blocked', true));
    } finally {
        \DB::table('business')->where('id', $casa->id)->update(['officeimpresso_bloqueado' => 0]);
    }

    $user->forceDelete();
});

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeOiLogsTestUser(int $businessId): User
{
    // Sem role nenhuma — com role o Gate::before faz bypass e o teste de guarda
    // passaria por motivo errado.
    return User::create([
        'business_id' => $businessId,
        'first_name'  => 'OI',
        'surname'     => 'Logs',
        'username'    => 'oi_logs_' . $businessId . '_' . uniqid(),
        'email'       => 'oi_logs_' . $businessId . '_' . uniqid() . '@test.local',
        'password'    => bcrypt('test12345'),
        'language'    => 'pt_BR',
    ]);
}

/** Usuário com `officeimpresso.access` já logado e com sessão montada. */
function actingAsOiLeitor($test, int $businessId): User
{
    Permission::firstOrCreate(['name' => PERM_OI_ACCESS_BASE, 'guard_name' => 'web']);

    $user = makeOiLogsTestUser($businessId);
    $user->givePermissionTo(PERM_OI_ACCESS_BASE);
    $test->actingAs($user);

    // NÃO semear `session(['user.business_id' => ...])` aqui.
    // O `SetSessionData` só monta a sessão quando ela ainda NÃO tem `user`
    // (SetSessionData.php:29). Semear na mão faz ele RETORNAR CEDO — e aí
    // `currency`, `business` e `financial_year` nunca entram na sessão, e a
    // `layouts/app.blade.php:61` (`session('currency')['code']`) estoura
    // "Trying to access array offset on null". Deixar o middleware montar é o
    // que a requisição real faz; ele preenche `user.business_id` a partir do
    // `Auth::user()`, com o MESMO valor que eu estava semeando.

    return $user;
}

/** Cria uma máquina de fixture e registra o id pra limpeza no afterEach. */
function criaMaquinaOi($test, int $businessId, array $attrs = []): int
{
    $id = DB::table('licenca_computador')->insertGetId(array_merge([
        'business_id' => $businessId,
        'hd'          => $test->oiMarcador . '-' . uniqid(),
        'user_win'    => $test->oiMarcador,
        'hostname'    => $test->oiMarcador,
        'ip_interno'  => '10.0.0.1',
        'bloqueado'   => 0,
    ], $attrs));

    $test->oiLicencaIds[] = $id;

    return $id;
}

function criaLogOi(int $licencaId, int $businessId, array $attrs = []): void
{
    LicencaLog::create(array_merge([
        'licenca_id'  => $licencaId,
        'business_id' => $businessId,
        'event'       => 'login_success',
        // O controller filtra a timeline por ESTES dois campos — fixture que
        // erra qualquer um deles some da tela e o teste vira falso-negativo.
        'source'      => 'delphi_middleware',
        'endpoint'    => '/connector/api/processa-dados-cliente',
        'http_status' => 200,
        'created_at'  => now(),
    ], $attrs));
}

/** Extrai os ids das máquinas que a lista devolveu na prop adiada `maquinas`. */
function idsDasMaquinas($test, string $url): array
{
    return collect(oiLogsProps($test, $url, 'Officeimpresso/Logs/Index', 'maquinas'))->pluck('licenca_id')->all();
}

/**
 * Lê uma prop adiada do jeito que o navegador lê: partial reload com os headers do
 * @inertiajs/core 3.x (os mesmos do UC-LOGS-14). Substitui o `viewData` da Blade, que saiu na F5.
 */
function oiLogsProps($test, string $url, string $component, string $prop): array
{
    $r = $test->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
        'Accept' => 'text/html, application/xhtml+xml',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    // `withHeaders` fica no TestCase até o fim do caso; sem limpar, o próximo GET do mesmo
    // caso sairia como partial reload.
    $test->flushHeaders();

    $r->assertOk();
    expect($r->json('component'))->toBe($component);

    return (array) $r->json('props.' . $prop);
}

/**
 * Força o veredito da feature flag sem depender do GrowthBook do CT 100 —
 * teste que sai na rede não é teste, é sorte.
 *
 * Fica no FIM do arquivo DE PROPÓSITO. Quando ele morava no começo da seção de
 * helpers, uma remoção por intervalo "deste docblock até o idsDasMaquinas"
 * engoliu os quatro helpers que estavam no meio (§5 2026-08-02). No fim, um
 * intervalo assim não tem vizinho pra comer.
 */
function forcaFlagV2($test, bool $ligada): void
{
    // `app()->instance()`, NÃO `$test->instance()`: o `instance()` do
    // Illuminate\Foundation\Testing\TestCase é PROTECTED, e daqui — função no
    // escopo global — a chamada estoura
    // "Call to protected method ... ::instance() from global scope".
    // Medido no CT 100 em 2026-08-19: 5 dos 5 casos de flag morriam nisso.
    // O container é o mesmo, então o efeito é idêntico.
    unset($test);

    app()->instance(\App\Services\FeatureFlagService::class, new class($ligada) extends \App\Services\FeatureFlagService
    {
        public function __construct(private bool $ligada) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $this->ligada;
        }
    });
}

/**
 * Põe o GrowthBook (falso, via Http::fake) no caminho do serviço REAL. `null` desfaz.
 *
 * Escreve nas TRÊS fontes que o `env()` do Laravel lê ($_SERVER antes de $_ENV antes de getenv):
 * só `putenv` não basta onde o `.env` já traz GROWTHBOOK_* (no CT 100 traz — o teste batia no
 * GrowthBook de verdade). O valor original é guardado e devolvido no `null`.
 *
 * @param  array<string, mixed>|null  $flag  definição da flag no GrowthBook; `[]` = GrowthBook sem ela
 */
function oiLogsGrowthbook(?array $flag): void
{
    static $original = null;
    $chaves = ['GROWTHBOOK_SDK_KEY', 'GROWTHBOOK_API_HOST'];
    $original ??= array_map(fn ($c) => [$_SERVER[$c] ?? null, $_ENV[$c] ?? null, getenv($c)], array_combine($chaves, $chaves));

    $grava = function (string $c, $server, $env, $put): void {
        if ($server === null) { unset($_SERVER[$c]); } else { $_SERVER[$c] = $server; }
        if ($env === null) { unset($_ENV[$c]); } else { $_ENV[$c] = $env; }
        putenv($put === false || $put === null ? $c : "{$c}={$put}");
    };

    app()->forgetInstance(\App\Services\FeatureFlagService::class);
    \Illuminate\Support\Facades\Cache::forget('growthbook.features');

    if ($flag === null) {
        foreach ($original as $c => [$server, $env, $put]) {
            $grava($c, $server, $env, $put);
        }
        $original = null;

        return;
    }

    // Host único por chamada: o Http::fake ACUMULA stubs e o primeiro que casa vence, então
    // reusar o host faria a 2ª definição da flag nunca ser lida.
    $host = 'growthbook-oilogs-' . uniqid() . '.test.local';
    $grava('GROWTHBOOK_SDK_KEY', 'sdk-oilogs-fake', 'sdk-oilogs-fake', 'sdk-oilogs-fake');
    $grava('GROWTHBOOK_API_HOST', 'https://' . $host, 'https://' . $host, 'https://' . $host);
    \Illuminate\Support\Facades\Http::fake([
        $host . '/*' => \Illuminate\Support\Facades\Http::response([
            'status' => 200,
            'features' => $flag === [] ? ['outraFlag' => ['defaultValue' => true]] : ['useV2OfficeimpressoLogs' => $flag],
        ], 200),
    ]);
}
