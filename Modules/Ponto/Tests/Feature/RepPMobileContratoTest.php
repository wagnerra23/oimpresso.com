<?php

declare(strict_types=1);

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Tests\Feature\PontoTestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(PontoTestCase::class);

/**
 * Contrato da tela REP-P no celular (`/ponto/mobile` · Ponto/Mobile/Index) — thread 06.
 *
 * UCs de `resources/js/Pages/Ponto/Mobile/Index.casos.md`, derivados da tabela EARS §C da
 * thread + ADR 0383 (sem biometria) + W5 (GPS fraco é recusa). NÃO do `.tsx`.
 * A API por trás (`/ponto/api`, Passport) tem os seus casos no Wave28MobileMarcacaoTest;
 * aqui é a MESMA lógica servida sob sessão web, que é o caminho da tela.
 *
 * @covers-us US-PONTO-001
 *
 * Tier 0: tenant fictício 98 (ADR 0358). Transação revertida por caso — `ponto_marcacoes`
 * recusa DELETE por trigger (Portaria MTP 671/2021).
 */

const RPM_BIZ = 98;

function rpmUsuario(bool $comColaborador = true, bool $comAcessoModulo = true): User
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'RPM teste', 'username' => 'rpm_' . uniqid(), 'password' => 'x',
        'business_id' => RPM_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    if ($comColaborador) {
        DB::table('ponto_colaborador_config')->insert([
            'business_id' => RPM_BIZ, 'user_id' => $userId, 'matricula' => 'RPM-' . uniqid(),
            'controla_ponto' => true, 'admissao' => '2020-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $u = User::findOrFail($userId);
    if ($comAcessoModulo) {
        Permission::firstOrCreate(['name' => 'ponto.access', 'guard_name' => 'web']);
        $u->givePermissionTo('ponto.access');
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => RPM_BIZ, 'business.id' => RPM_BIZ]);

    return $u;
}

function rpmPayload(array $extra = []): array
{
    return array_merge([
        'tipo' => Marcacao::TIPO_ENTRADA, 'lat' => -28.336, 'lng' => -48.926, 'accuracy' => 15,
        'device_uuid' => 'rpm-device', 'timestamp_device' => now()->toIso8601String(),
    ], $extra);
}

function rpmMarcacoesDo(User $u): int
{
    $colab = DB::table('ponto_colaborador_config')->where('user_id', $u->id)->value('id');

    return DB::table('ponto_marcacoes')->where('colaborador_config_id', $colab)->count();
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + FK + triggers exigem MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('ponto_marcacoes') || ! DB::table('business')->where('id', RPM_BIZ)->exists()) {
        $this->markTestSkipped('Schema do Ponto ou tenant fictício 98 ausente nesta lane.');
    }
    DB::beginTransaction();
    config()->set('pontowr2.geofence.business_' . RPM_BIZ, null);
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('UC-REPP-00: a aba "REP-P (celular)" é a 10ª do header, aponta pra /ponto/mobile, e a tela abre', function () {
    $fonte = file_get_contents(base_path('Modules/Ponto/Http/Controllers/DataController.php'));
    $iColab = strpos($fonte, "'key' => 'colaboradores'");
    $iMobile = strpos($fonte, "'key' => 'mobile'");
    $iImp = strpos($fonte, "'key' => 'importacoes'", (int) $iColab);
    expect($iMobile)->not->toBeFalse();
    expect($iColab < $iMobile && $iMobile < $iImp)->toBeTrue();
    expect($fonte)->toContain("'href' => '/ponto/mobile'");

    $this->actingAs(rpmUsuario());
    $r = $this->inertiaGet('/ponto/mobile');
    $this->assertInertiaComponent($r, 'Ponto/Mobile/Index');
    $r->assertJsonPath('props.pode_ver_modulo', true);
});

it('UC-REPP-01: bater ponto grava REP_P no meu cadastro com NSR do servidor, e aparece em Hoje ao recarregar', function () {
    $u = rpmUsuario();
    $this->actingAs($u);

    $r = $this->postJson('/ponto/mobile/marcar', rpmPayload())->assertStatus(201);
    expect((int) $r->json('marcacao.nsr'))->toBeGreaterThan(0);

    $m = DB::table('ponto_marcacoes')->where('id', $r->json('marcacao.id'))->first();
    expect((int) $m->business_id)->toBe(RPM_BIZ);
    expect($m->dispositivo_id)->toBe('mobile:rpm-device');
    expect(rpmMarcacoesDo($u))->toBe(1);

    $this->inertiaGet('/ponto/mobile')->assertJsonCount(1, 'props.marcacoes_hoje')
        ->assertJsonPath('props.marcacoes_hoje.0.tipo', Marcacao::TIPO_ENTRADA)
        ->assertJsonPath('props.marcacoes_hoje.0.nsr', (int) $m->nsr);
});

it('UC-REPP-02: GPS acima de 500 m → 422 com a mensagem do serviço e nada gravado', function () {
    $u = rpmUsuario();
    $this->actingAs($u);

    $this->postJson('/ponto/mobile/marcar', rpmPayload(['accuracy' => 900]))
        ->assertStatus(422)->assertJsonPath('erro', 'validacao_falhou');
    expect(rpmMarcacoesDo($u))->toBe(0);
});

it('UC-REPP-03: fora do geofence grava e volta revisar=true', function () {
    config()->set('pontowr2.geofence.business_' . RPM_BIZ, ['lat' => -27.595, 'lng' => -48.548, 'raio_metros' => 500.0]);
    $u = rpmUsuario();
    $this->actingAs($u);

    $this->postJson('/ponto/mobile/marcar', rpmPayload())->assertStatus(201)->assertJsonPath('marcacao.revisar', true);
    expect(rpmMarcacoesDo($u))->toBe(1);
});

it('UC-REPP-04: sem cadastro de ponto a tela vem com colaborador nulo e marcar → 403', function () {
    $this->actingAs(rpmUsuario(false));

    $this->inertiaGet('/ponto/mobile')->assertJsonPath('props.colaborador', null)->assertJsonCount(0, 'props.marcacoes_hoje');
    $this->postJson('/ponto/mobile/marcar', rpmPayload())->assertStatus(403)->assertJsonPath('erro', 'sem_colaborador');
});

it('UC-REPP-05: GUARD ADR 0383 — o fonte da tela não usa câmera, não captura imagem e não oferece "mesmo assim"', function () {
    // A tela INTEIRA: Index.tsx + _components/ (a câmera caberia em qualquer sub-tela).
    $arquivos = array_merge(
        glob(base_path('resources/js/Pages/Ponto/Mobile/*.tsx')),
        glob(base_path('resources/js/Pages/Ponto/Mobile/_components/*.tsx')),
    );
    expect(count($arquivos))->toBeGreaterThanOrEqual(3);
    $fonte = implode(PHP_EOL, array_map('file_get_contents', $arquivos));
    expect($fonte)->not->toContain('getUserMedia');
    expect($fonte)->not->toContain('capture=');
    expect(strtolower($fonte))->not->toContain('selfie');
    expect(strtolower($fonte))->not->toContain('mesmo assim');
    // Controle positivo: a leitura achou a tela certa (senão os `not` passam vazios).
    expect($fonte)->toContain('/ponto/mobile/marcar');
});

it('UC-REPP-06: Meu espelho traz os totais e os dias do MEU mês — não os de um colega', function () {
    $u = rpmUsuario();
    $colega = rpmUsuario();
    $this->actingAs($u);
    foreach ([[$u, 480, 30], [$colega, 300, 90]] as [$quem, $trab, $atraso]) {
        DB::table('ponto_apuracao_dia')->insert([
            'business_id' => RPM_BIZ, 'data' => now()->toDateString(), 'estado' => 'CALCULADO',
            'colaborador_config_id' => DB::table('ponto_colaborador_config')->where('user_id', $quem->id)->value('id'),
            'realizada_trabalhada_minutos' => $trab, 'atraso_minutos' => $atraso, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $p = $this->inertiaPartialGet('/ponto/mobile', ['totais', 'linhas'], 'Ponto/Mobile/Index')->assertOk();
    $p->assertJsonPath('props.totais.trabalhado', 480)->assertJsonPath('props.totais.atraso', 30);
    $hoje = collect($p->json('props.linhas'))->firstWhere('data', now()->toDateString());
    expect($hoje['trabalhado'])->toBe(480);
});

it('UC-REPP-07: Justificar pela tela cria intercorrência PENDENTE no meu cadastro', function () {
    $u = rpmUsuario();
    $this->actingAs($u);
    $this->inertiaGet('/ponto/mobile')->assertJsonCount(8, 'props.tipos');

    $r = $this->postJson('/ponto/mobile/intercorrencias', [
        'tipo' => 'ESQUECIMENTO_MARCACAO', 'data' => now()->toDateString(), 'dia_todo' => true,
        'justificativa' => 'Texto neutro de teste com mais de dez caracteres.',
    ])->assertStatus(201)->assertJsonPath('intercorrencia.estado', 'PENDENTE');

    $i = DB::table('ponto_intercorrencias')->where('id', $r->json('intercorrencia.id'))->first();
    expect((int) $i->business_id)->toBe(RPM_BIZ);
    expect((int) $i->colaborador_config_id)->toBe((int) DB::table('ponto_colaborador_config')->where('user_id', $u->id)->value('id'));
});

it('UC-REPP-08: colaborador SEM ponto.access abre a tela e bate o ponto, sem o cabeçalho do módulo ([W] 2026-09-29)', function () {
    $u = rpmUsuario(true, false);
    $this->actingAs($u);
    expect($u->can('ponto.access'))->toBeFalse();

    $r = $this->inertiaGet('/ponto/mobile');
    $this->assertInertiaComponent($r, 'Ponto/Mobile/Index');
    $r->assertJsonPath('props.pode_ver_modulo', false);
    expect($r->json('props.colaborador'))->not->toBeNull();

    $this->postJson('/ponto/mobile/marcar', rpmPayload())->assertStatus(201);
    expect(rpmMarcacoesDo($u))->toBe(1);

    // O resto do módulo segue fechado pra ele.
    $this->get('/ponto/espelho')->assertForbidden();
});

it('UC-REPP-10: gestor recebe as contagens e o contexto do header, diferidos como nas outras telas do Ponto', function () {
    // Gestor: igual a toda tela do Ponto — as duas props chegam diferidas.
    $this->actingAs(rpmUsuario());
    $r = $this->inertiaGet('/ponto/mobile');
    $this->assertInertiaComponent($r, 'Ponto/Mobile/Index');
    $diferidas = $r->json('deferredProps.default') ?? [];
    expect($diferidas)->toContain('ponto_abas');
    expect($diferidas)->toContain('ponto_contexto');

    // E o request diferido devolve as contagens de verdade.
    $p = $this->inertiaPartialGet('/ponto/mobile', ['ponto_abas', 'ponto_contexto'], 'Ponto/Mobile/Index');
    $p->assertStatus(200);
    $this->assertArrayHasKey('aprovacoes', $p->json('props.ponto_abas'), 'ponto_abas sem a contagem de aprovações');
    $this->assertArrayHasKey('competencia', $p->json('props.ponto_contexto'), 'ponto_contexto sem a competência');
});

it('UC-REPP-10: colaborador sem o módulo não recebe as contagens nem o contexto — nem diferidos', function () {
    // Caso separado de propósito: os shares do Inertia vivem num singleton, e um 2º request no
    // MESMO caso herdaria o que o 1º compartilhou — o teste passaria a medir o harness.
    $this->actingAs(rpmUsuario(true, false));
    $r2 = $this->inertiaGet('/ponto/mobile');
    $this->assertInertiaComponent($r2, 'Ponto/Mobile/Index');
    $diferidas2 = $r2->json('deferredProps.default') ?? [];
    expect(in_array('ponto_abas', $diferidas2, true))->toBeFalse();
    expect(in_array('ponto_contexto', $diferidas2, true))->toBeFalse();
    expect(array_key_exists('ponto_abas', $r2->json('props')))->toBeFalse();
});

/** Itens do menu que chegam ao browser — pelo consumidor real (LegacyMenuAdapter), como o MenuGhostsContratoTest. */
function rpmRotulosDoMenu(User $u): array
{
    Menu::make('admin-sidebar-menu', function ($m) {});
    test()->actingAs($u);
    session(['user.business_id' => RPM_BIZ, 'business.id' => RPM_BIZ]);
    (new Modules\Ponto\Http\Controllers\DataController())->modifyAdminMenu();

    return collect((new LegacyMenuAdapter())->build())->pluck('label')->map(fn ($l) => (string) $l)->all();
}

it('UC-REPP-09: o menu mostra "Bater ponto" (→ /ponto/mobile) a quem tem cadastro de ponto — e não a quem não tem ([W] 2026-09-29)', function () {
    // superadmin passa o gate de assinatura do módulo (ModuleUtil) sem depender do pacote do
    // tenant 98 — o mesmo caminho do MenuGhostsContratoTest. O que se mede é a condição nova.
    Permission::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
    $colab = rpmUsuario(true, false);
    $colab->givePermissionTo('superadmin');
    $semCadastro = rpmUsuario(false, false);
    $semCadastro->givePermissionTo('superadmin');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    // O superadmin passa pelo `isModuleInstalled('Ponto')`, que exige `system.ponto_version` —
    // ausente no banco da CI (medido: o item não vinha, e o `modifyAdminMenu` saía antes dele).
    // Mesmo caminho do DashboardTest; a transação do caso reverte a linha.
    if (empty(App\System::getProperty('ponto_version'))) {
        DB::table('system')->insert(['key' => 'ponto_version', 'value' => 'teste']);
    }

    $rotulos = rpmRotulosDoMenu($colab->fresh());
    expect($rotulos)->toContain(__('pontowr2::ponto.module_label')); // controle positivo: o gate do módulo passou
    expect($rotulos)->toContain('Bater ponto');
    $item = collect((new LegacyMenuAdapter())->build())->firstWhere('label', 'Bater ponto');
    expect((string) ($item['href'] ?? $item['url'] ?? ''))->toContain('/ponto/mobile');

    $rotulosSem = rpmRotulosDoMenu($semCadastro->fresh());
    expect($rotulosSem)->toContain(__('pontowr2::ponto.module_label')); // sem isto o `not` abaixo passaria no vazio
    expect($rotulosSem)->not->toContain('Bater ponto');
});

it('UC-REPP-26: duplo toque ou retry do mesmo tipo em segundos devolve a marcação já gravada, sem gravar outra', function () {
    $u = rpmUsuario();
    $this->actingAs($u);

    $primeira = $this->postJson('/ponto/mobile/marcar', rpmPayload())->assertStatus(201);
    expect($primeira->json('marcacao.repetida'))->toBeFalse();

    // Retry de rede: mesmo tipo, segundos depois. Append-only (Portaria MTP 671/2021): uma
    // segunda gravação seria registro legal duplicado, que só sai por anulação.
    $retry = $this->postJson('/ponto/mobile/marcar', rpmPayload())->assertStatus(201);
    expect($retry->json('marcacao.id'))->toBe($primeira->json('marcacao.id'));
    expect((int) $retry->json('marcacao.nsr'))->toBe((int) $primeira->json('marcacao.nsr'));
    expect($retry->json('marcacao.repetida'))->toBeTrue();
    expect(rpmMarcacoesDo($u))->toBe(1);

    // Controle: tipo diferente dentro da janela grava — a janela não é um bloqueio geral.
    $this->postJson('/ponto/mobile/marcar', rpmPayload(['tipo' => Marcacao::TIPO_ALMOCO_INICIO]))
        ->assertStatus(201)->assertJsonPath('marcacao.repetida', false);
    expect(rpmMarcacoesDo($u))->toBe(2);

    // Controle: passada a janela, o mesmo tipo grava de novo.
    $this->travel(\Modules\Ponto\Services\MobileMarcacaoService::REPETIDA_ATE_SEG + 5)->seconds();
    $this->postJson('/ponto/mobile/marcar', rpmPayload())
        ->assertStatus(201)->assertJsonPath('marcacao.repetida', false);
    expect(rpmMarcacoesDo($u))->toBe(3);
});

it('UC-REPP-27: as rotas do celular e da API do app têm limite de taxa', function () {
    $u = rpmUsuario();
    $this->actingAs($u);

    // 60 por minuto passam; a 61ª é recusada com 429.
    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/ponto/mobile/marcacoes/hoje')->assertStatus(200);
    }
    $this->getJson('/ponto/mobile/marcacoes/hoje')->assertStatus(429);

    // A API do app (auth:api) usa o mesmo limite. Sem token Passport nesta lane, confiro a
    // pilha de middleware das rotas pelo nome.
    foreach (['ponto.api.marcar', 'ponto.api.marcacoes.hoje', 'ponto.mobile.marcar'] as $nome) {
        $mw = \Illuminate\Support\Facades\Route::getRoutes()->getByName($nome)->gatherMiddleware();
        expect($mw)->toContain('throttle:60,1');
    }
});

it('UC-REPP-25: sem internet, a batida guardada sobe com a hora do aparelho, uma vez só, e vai para o gestor conferir', function () {
    $u = rpmUsuario();
    $this->actingAs($u);
    $quando = now()->subHours(5)->startOfSecond();
    $corpo = rpmPayload(['offline' => true, 'timestamp_device' => $quando->toIso8601String()]);

    // Desligado (padrão): recusa, como hoje.
    $this->postJson('/ponto/mobile/marcar', $corpo)->assertStatus(422);
    expect(rpmMarcacoesDo($u))->toBe(0);

    app(Modules\Ponto\Services\ParametrosDaEmpresa::class)->salvar(RPM_BIZ, ['marcacao.aceita_offline' => true], $u->id);
    $r = $this->postJson('/ponto/mobile/marcar', $corpo)->assertStatus(201);
    $this->postJson('/ponto/mobile/marcar', $corpo)->assertStatus(201); // o aparelho reenviou
    expect(rpmMarcacoesDo($u))->toBe(1);
    $m = Marcacao::withoutGlobalScopes()->find($r->json('marcacao.id'));
    expect($m->momento->equalTo($quando))->toBeTrue();
    $fila = app(Modules\Ponto\Services\FilaGestorRepPService::class)->fila(RPM_BIZ);
    expect(collect($fila)->flatten()->contains($m->id) || str_contains(json_encode($fila), $m->id))->toBeTrue();

    // Hora no futuro ou velha demais não entra; quem tem internet não escolhe a hora.
    $this->postJson('/ponto/mobile/marcar', rpmPayload(['offline' => true, 'timestamp_device' => now()->addHour()->toIso8601String()]))->assertStatus(422);
    $this->postJson('/ponto/mobile/marcar', rpmPayload(['offline' => true, 'timestamp_device' => now()->subHours(80)->toIso8601String()]))->assertStatus(422);
    $this->postJson('/ponto/mobile/marcar', rpmPayload(['timestamp_device' => now()->subHours(5)->toIso8601String()]))->assertStatus(422);
    expect(rpmMarcacoesDo($u))->toBe(1);
});
