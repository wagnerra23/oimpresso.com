<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Ponto\Tests\Feature\PontoTestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(PontoTestCase::class);

/**
 * Onda F backend do Ponto (2026-12-14) — busca, filtro e ordem das listas valem para TODAS as páginas
 * (no servidor), a marca de divergência por colaborador no Espelho, o erro do gerador de relatório que a
 * tela mostra, e a escala que trava a chave de banco de horas.
 *
 * Contrato (não o código): pedido do [W] na onda F (#12356, "Não deu — Backend") + charter de cada tela +
 * ADR 0093 (Tier 0). Nada aqui toca regra de marcação, apuração, banco de horas, HE, tolerância ou
 * fechamento: os casos LEEM o que já está gravado (Portaria MTP 671/2021 — `ponto_marcacoes` append-only).
 *
 * Tier 0: tenant fictício 98 × adversário 99 (ADR 0358). Transação revertida por caso — nada sobra no 98
 * (nem a permissão concedida ao usuário semeado, que vazaria para os casos de 403 de outros arquivos).
 *
 * @covers-us US-PONT-007 US-PONT-002 US-PONT-009 US-PONT-001 US-PONT-004 US-PONT-012
 */

const LFS_MARCADOR = 'LFS-ONDAF';
const LFS_ANO = 2019;
const LFS_MES = 4; // abril/2019 — fora de competência real

beforeEach(function () {
    DB::beginTransaction();
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function lfsPrecondicoes(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('Schema UltimatePOS + FK exigem MySQL (ADR 0358).');
    }
    foreach (['ponto_colaborador_config', 'ponto_apuracao_dia', 'ponto_banco_horas_saldo', 'ponto_importacoes', 'ponto_intercorrencias', 'ponto_escalas'] as $t) {
        if (! Schema::hasTable($t)) {
            test()->markTestSkipped("Tabela {$t} ausente — migrations do Ponto não rodaram.");
        }
    }
}

/**
 * Entra no tenant 98 com um usuário SEMEADO e `ponto.access` direto (nunca a role Admin#98, que o
 * Gate::before libera para tudo). Receita do BancoHorasImportacaoContratoTest, que é a que passa na lane.
 */
function lfsEntrar98(): array
{
    lfsPrecondicoes();
    $business = test()->seededTenant();
    if ((int) $business->id !== 98) {
        test()->markTestSkipped('Tenant 98 não seedado nesta lane — não caio em business real (ADR 0358).');
    }
    $user = \App\User::where('business_id', 98)->orderBy('id')->first()
        ?? test()->markTestSkipped('Sem user no tenant 98 — seed mínimo não rodou.');

    Permission::firstOrCreate(['name' => 'ponto.access', 'guard_name' => 'web']);
    $user->givePermissionTo('ponto.access');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => 98, 'business.id' => 98]);
    test()->actingAs($user);

    return [98, (int) $user->id];
}

/** Colaborador com user PRÓPRIO (`ponto_colaborador_config.user_id` é unique). Insert cru: sem Observer. */
function lfsColaborador(int $bizId, string $nome, array $extra = []): int
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => $nome, 'last_name' => 'Ficticio', 'username' => 'lfs_' . uniqid(), 'password' => 'x',
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('ponto_colaborador_config')->insertGetId(array_merge([
        'business_id' => $bizId, 'user_id' => $userId, 'matricula' => LFS_MARCADOR . '-' . uniqid(),
        'controla_ponto' => 1, 'admissao' => '2019-01-01', 'created_at' => now(), 'updated_at' => now(),
    ], $extra));
}

function lfsDia(int $bizId, int $colab, int $dia, string $estado): void
{
    DB::table('ponto_apuracao_dia')->insert([
        'business_id' => $bizId, 'colaborador_config_id' => $colab,
        'data' => sprintf('%04d-%02d-%02d', LFS_ANO, LFS_MES, $dia),
        'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function lfsLista($resp, string $prop): array
{
    return collect($resp->json("props.{$prop}.data") ?? [])->all();
}

// =====================================================================
// 403 — sem `ponto.access`, nenhuma lista responde
// =====================================================================

it('UC-ESPIDX-04 UC-BHIDX-05 UC-IMPIDX-04 UC-INTIDX-05 UC-COLIDX-05 · sem permissão do Ponto, a lista com filtro dá 403', function (string $url) {
    lfsPrecondicoes();
    $business = test()->seededTenant();
    if ((int) $business->id !== 98) {
        test()->markTestSkipped('Tenant 98 não seedado nesta lane (ADR 0358).');
    }
    // Usuário NOVO do 98, sem role e sem `ponto.access` (o semeado pode ter a role Admin#98 de outro caso).
    $semPermissao = \App\User::factory()->create(['business_id' => 98, 'user_type' => 'user', 'username' => 'lfs_403_' . uniqid()]);
    session(['user.business_id' => 98, 'business.id' => 98]);

    $this->actingAs($semPermissao)->get($url)->assertForbidden();
})->with([
    'espelho'         => '/ponto/espelho?q=ana&divergencia=1&ordem=nome',
    'banco de horas'  => '/ponto/banco-horas?q=ana&ordem=nome',
    'importações'     => '/ponto/importacoes?q=afd&estado=erro&ordem=antigas',
    'intercorrências' => '/ponto/intercorrencias?q=ana&ordem=data_asc',
    'colaboradores'   => '/ponto/colaboradores?q=ana&ordem=nome',
]);

// =====================================================================
// Espelho/Index — busca no servidor + marca de divergência
// =====================================================================

it('UC-ESPIDX-04 · a busca do espelho vale para todas as páginas e não traz colaborador de outro empregador', function () {
    [$biz] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();

    $termo = 'Zuleica' . Str::random(5);
    $meu = lfsColaborador($biz, $termo);
    $outroMeu = lfsColaborador($biz, 'Outro' . Str::random(5));
    $doAlheio = lfsColaborador($alheio, $termo);

    $resp = $this->inertiaPartialGet('/ponto/espelho?q=' . urlencode($termo), ['colaboradores', 'filtros'], 'Ponto/Espelho/Index');
    $resp->assertStatus(200);
    $ids = collect(lfsLista($resp, 'colaboradores'))->pluck('id')->all();

    expect($ids)->toContain($meu)                // anti-vácuo: o meu que casa tem de vir
        ->and($ids)->not->toContain($outroMeu)   // a busca filtrou de verdade
        ->and($ids)->not->toContain($doAlheio);  // Tier 0: o mesmo nome no 99 não vaza
    expect($resp->json('props.filtros.q'))->toBe($termo);
    // A paginação leva o filtro adiante (withQueryString): página 2 não perde a busca.
    expect((string) $resp->json('props.colaboradores.first_page_url'))->toContain('q=' . urlencode($termo));
});

it('UC-ESPIDX-06 · cada colaborador traz os dias com divergência do mês, lidos da apuração gravada, e o filtro "só com divergência" vale no servidor', function () {
    [$biz] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();
    $mes = sprintf('%04d-%02d', LFS_ANO, LFS_MES);

    $com = lfsColaborador($biz, 'Diverg' . Str::random(5));
    lfsDia($biz, $com, 2, 'DIVERGENCIA');
    lfsDia($biz, $com, 3, 'DIVERGENCIA');
    lfsDia($biz, $com, 4, 'CALCULADO');
    lfsDia($biz, $com, 5, 'DIVERGENCIA');
    // Fora do mês escolhido: não conta.
    DB::table('ponto_apuracao_dia')->insert([
        'business_id' => $biz, 'colaborador_config_id' => $com, 'data' => '2019-05-02',
        'estado' => 'DIVERGENCIA', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $sem = lfsColaborador($biz, 'Limpo' . Str::random(5));
    lfsDia($biz, $sem, 2, 'CALCULADO');
    // Tier 0: apuração do 99 gravada com o id do MEU colaborador não pode somar na contagem dele.
    lfsDia($alheio, $com, 6, 'DIVERGENCIA');

    $antes = DB::table('ponto_apuracao_dia')->whereIn('colaborador_config_id', [$com, $sem])->count();

    $resp = $this->inertiaPartialGet("/ponto/espelho?mes={$mes}&ordem=divergencias", ['colaboradores'], 'Ponto/Espelho/Index');
    $resp->assertStatus(200);
    $porId = collect(lfsLista($resp, 'colaboradores'))->keyBy('id');

    // 3 dias DIVERGENCIA em abril/2019 no 98 (dias 2, 3 e 5) — o CALCULADO, o de maio e o do 99 ficam fora.
    expect($porId[$com]['divergencias'] ?? null)->toBe(3)
        ->and($porId[$sem]['divergencias'] ?? null)->toBe(0);

    $this->flushHeaders();
    $filtrado = $this->inertiaPartialGet("/ponto/espelho?mes={$mes}&divergencia=1", ['colaboradores', 'filtros'], 'Ponto/Espelho/Index');
    $ids = collect(lfsLista($filtrado, 'colaboradores'))->pluck('id')->all();
    expect($ids)->toContain($com)->and($ids)->not->toContain($sem);
    expect($filtrado->json('props.filtros.divergencia'))->toBeTrue();

    // Só leitura: listar não recalcula nem grava apuração.
    expect(DB::table('ponto_apuracao_dia')->whereIn('colaborador_config_id', [$com, $sem])->count())->toBe($antes);
});

it('UC-ESPIDX-04 · ordem fora da whitelist e mês malformado caem no padrão, sem erro', function () {
    lfsEntrar98();
    $resp = $this->inertiaGet('/ponto/espelho', ['ordem' => 'cpf; drop table', 'mes' => '2019-13']);
    $resp->assertStatus(200);
    expect($resp->json('props.filtros.ordem'))->toBe('matricula')
        ->and($resp->json('props.mes'))->toBe(now()->format('Y-m'));
});

// =====================================================================
// BancoHoras/Index — busca e ordem no servidor; totais da empresa intactos
// =====================================================================

it('UC-BHIDX-05 · busca e ordem do banco de horas valem para todos os saldos; os totais seguem os da empresa', function () {
    [$biz] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();

    $termo = 'Saldina' . Str::random(5);
    $a = lfsColaborador($biz, $termo);
    $b = lfsColaborador($biz, $termo);
    $c = lfsColaborador($biz, 'Outra' . Str::random(5));
    $x = lfsColaborador($alheio, $termo);
    foreach ([[$biz, $a, 30], [$biz, $b, -90], [$biz, $c, 500], [$alheio, $x, 999]] as [$bz, $col, $min]) {
        DB::table('ponto_banco_horas_saldo')->insert([
            'business_id' => $bz, 'colaborador_config_id' => $col, 'saldo_minutos' => $min,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $totaisSemFiltro = $this->inertiaPartialGet('/ponto/banco-horas', ['totais'], 'Ponto/BancoHoras/Index')->json('props.totais');
    $this->flushHeaders();

    $resp = $this->inertiaPartialGet('/ponto/banco-horas?q=' . urlencode($termo) . '&ordem=saldo_asc', ['saldos', 'totais'], 'Ponto/BancoHoras/Index');
    $resp->assertStatus(200);
    $linhas = lfsLista($resp, 'saldos');

    // Só os dois do 98 que casam, do menor para o maior saldo, com o valor gravado (sem conta).
    expect(collect($linhas)->pluck('colaborador_id')->all())->toBe([$b, $a])
        ->and(collect($linhas)->pluck('saldo_minutos')->all())->toBe([-90, 30]);
    // A busca escolhe LINHAS; o agregado da empresa não muda com ela (regra mestre de valor).
    expect($resp->json('props.totais'))->toBe($totaisSemFiltro);
    expect((string) $resp->json('props.saldos.first_page_url'))->toContain('ordem=saldo_asc');
});

// =====================================================================
// Importacoes/Index — busca, estado e ordem no servidor
// =====================================================================

it('UC-IMPIDX-04 · busca do arquivo e estado valem para todas as importações e não atravessam empregador', function () {
    [$biz, $userId] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();
    $termo = LFS_MARCADOR . Str::random(6);

    $mk = fn (int $bz, string $nome, string $estado) => DB::table('ponto_importacoes')->insertGetId([
        'business_id' => $bz, 'tipo' => 'AFD', 'nome_arquivo' => $nome, 'arquivo_path' => 'ponto/importacoes/x.txt',
        'hash_arquivo' => hash('sha256', uniqid('lfs', true)), 'tamanho_bytes' => 10, 'estado' => $estado,
        'usuario_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $falhou = $mk($biz, "{$termo}-a.txt", 'FALHOU');
    $comErros = $mk($biz, "{$termo}-b.txt", 'CONCLUIDA_COM_ERROS');
    $ok = $mk($biz, "{$termo}-c.txt", 'CONCLUIDA');
    $doAlheio = $mk($alheio, "{$termo}-d.txt", 'FALHOU');

    $resp = $this->inertiaGet('/ponto/importacoes', ['q' => $termo, 'estado' => 'erro']);
    $this->assertInertiaComponent($resp, 'Ponto/Importacoes/Index');
    $ids = collect(lfsLista($resp, 'importacoes'))->pluck('id')->all();

    expect($ids)->toContain($falhou)->toContain($comErros)
        ->and($ids)->not->toContain($ok)
        ->and($ids)->not->toContain($doAlheio);
    expect($resp->json('props.filtros'))->toBe(['q' => $termo, 'estado' => 'erro', 'ordem' => 'recentes']);
});

// =====================================================================
// Intercorrencias/Index — busca e ordem no servidor
// =====================================================================

it('UC-INTIDX-05 · busca por código, matrícula ou nome e a ordem valem para todas as páginas, sem atravessar empregador', function () {
    [$biz, $userId] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();
    $termo = 'Intercia' . Str::random(5);

    $colMeu = lfsColaborador($biz, $termo);
    $colOutro = lfsColaborador($biz, 'Fulano' . Str::random(5));
    $colAlheio = lfsColaborador($alheio, $termo);
    $alheioUser = DB::table('users')->insertGetId([
        'first_name' => 'LFS', 'username' => 'lfs_al_' . uniqid(), 'password' => 'x',
        'business_id' => $alheio, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $mk = fn (int $bz, int $col, string $data, int $sol) => tap((string) Str::uuid(), fn ($id) => DB::table('ponto_intercorrencias')->insert([
        'id' => $id, 'business_id' => $bz, 'colaborador_config_id' => $col, 'codigo' => 'LFS-' . Str::random(10),
        'tipo' => 'OUTRO', 'data' => $data, 'justificativa' => 'fixture onda F', 'estado' => 'PENDENTE',
        'solicitante_id' => $sol, 'created_at' => now(), 'updated_at' => now(),
    ]));
    $velha = $mk($biz, $colMeu, '2019-04-01', $userId);
    $nova = $mk($biz, $colMeu, '2019-04-20', $userId);
    $deOutro = $mk($biz, $colOutro, '2019-04-10', $userId);
    $doAlheio = $mk($alheio, $colAlheio, '2019-04-15', $alheioUser);

    $resp = $this->inertiaGet('/ponto/intercorrencias', ['q' => $termo, 'ordem' => 'data_asc']);
    $this->assertInertiaComponent($resp, 'Ponto/Intercorrencias/Index');
    $ids = collect(lfsLista($resp, 'intercorrencias'))->pluck('id')->all();

    expect($ids)->toBe([$velha, $nova]) // só as do meu colaborador que casa, da data mais antiga para a mais nova
        ->and($ids)->not->toContain($deOutro)
        ->and($ids)->not->toContain($doAlheio);
    expect($resp->json('props.filtros.q'))->toBe($termo)
        ->and($resp->json('props.filtros.ordem'))->toBe('data_asc');
});

// =====================================================================
// Colaboradores/Index — ordem no servidor
// =====================================================================

it('UC-COLIDX-05 · a ordem da lista de colaboradores é do servidor (todas as páginas) e cai no padrão fora da whitelist', function () {
    [$biz] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();
    $termo = 'Ordena' . Str::random(5);

    $antiga = lfsColaborador($biz, $termo, ['admissao' => '2019-01-01']);
    $recente = lfsColaborador($biz, $termo, ['admissao' => '2019-03-01']);
    $doAlheio = lfsColaborador($alheio, $termo, ['admissao' => '2019-02-01']);

    $resp = $this->inertiaGet('/ponto/colaboradores', ['q' => $termo, 'ordem' => 'admissao']);
    $this->assertInertiaComponent($resp, 'Ponto/Colaboradores/Index');
    expect(collect(lfsLista($resp, 'colaboradores'))->pluck('id')->all())->toBe([$recente, $antiga])
        ->and($resp->json('props.ordem'))->toBe('admissao');

    $this->flushHeaders();
    $padrao = $this->inertiaGet('/ponto/colaboradores', ['q' => $termo, 'ordem' => 'senha']);
    expect($padrao->json('props.ordem'))->toBe('matricula')
        ->and(collect(lfsLista($padrao, 'colaboradores'))->pluck('id')->all())->not->toContain($doAlheio);
});

// =====================================================================
// Colaboradores/Edit — a escala diz se permite banco de horas
// =====================================================================

it('UC-COLEDT-03 · a configuração recebe permite_banco_horas de cada escala do empregador, e só dele', function () {
    [$biz] = lfsEntrar98();
    $alheio = $this->garantirBizAlheio();

    $mkEscala = fn (int $bz, string $nome, bool $bh) => DB::table('ponto_escalas')->insertGetId([
        'business_id' => $bz, 'nome' => $nome, 'tipo' => 'FIXA', 'carga_diaria_minutos' => 480,
        'carga_semanal_minutos' => 2640, 'permite_banco_horas' => $bh, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $comBh = $mkEscala($biz, LFS_MARCADOR . ' com BH', true);
    $semBh = $mkEscala($biz, LFS_MARCADOR . ' sem BH', false);
    $doAlheio = $mkEscala($alheio, LFS_MARCADOR . ' alheia', true);
    $col = lfsColaborador($biz, 'Escalado' . Str::random(5), ['escala_atual_id' => $semBh]);

    $resp = $this->inertiaGet("/ponto/colaboradores/{$col}/editar");
    $this->assertInertiaComponent($resp, 'Ponto/Colaboradores/Edit');
    $escalas = collect($resp->json('props.escalas'))->keyBy('id');

    expect($escalas[$comBh]['permite_banco_horas'] ?? null)->toBeTrue()
        ->and($escalas[$semBh]['permite_banco_horas'] ?? null)->toBeFalse()
        ->and($escalas->has($doAlheio))->toBeFalse();
});

// =====================================================================
// Relatorios/Index — o erro do gerador chega à tela como JSON legível
// =====================================================================

it('UC-RELIDX-18 · pedido do gerador com Accept JSON devolve o erro legível que a tela mostra (422 · 404 · 501)', function () {
    [$biz, $uid] = lfsEntrar98();
    // Gerar relatório exige `ponto.relatorios.view` na rota; sem ela o pedido para no 403.
    Permission::firstOrCreate(['name' => 'ponto.relatorios.view', 'guard_name' => 'web']);
    \App\User::findOrFail($uid)->givePermissionTo('ponto.relatorios.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    test()->actingAs(\App\User::findOrFail($uid));
    $alheio = $this->garantirBizAlheio();
    $colAlheio = lfsColaborador($alheio, 'Relat' . Str::random(5));

    $json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    // Espelho sem colaborador: validação diz o campo — a tela mostra a frase, não uma página crua.
    $this->withHeaders($json)->get('/ponto/relatorios/espelho?periodo=2019-04')
        ->assertStatus(422)->assertJsonValidationErrors(['colaborador']);

    // Colaborador de outro empregador: 404 (nunca o arquivo dele) — Tier 0.
    $this->withHeaders($json)->get("/ponto/relatorios/afd?colaborador={$colAlheio}&periodo=2019-04")
        ->assertStatus(404);

    // Relatório que o sistema não gera: 501 em JSON, com mensagem.
    $r = $this->withHeaders($json)->get('/ponto/relatorios/esocial');
    $r->assertStatus(501);
    expect($r->headers->get('Content-Type'))->toContain('json');
});
