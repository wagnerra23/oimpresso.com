<?php

declare(strict_types=1);

// Os casos de uso do Financeiro que estavam no casos.md como [BACKLOG], sem teste citando o id:
// UC-ADVD-02, UC-ADVD-05, UC-CTB-03, UC-DRE-02, UC-EXT-02, UC-FLX-05 e UC-REL-04.
// A parte de tela de UC-ADVD-02, UC-DRE-02, UC-EXT-02 e o UC-EXT-03 inteiro ficam em
// tests/js/financeiro-casos-de-uso-sem-prova.test.tsx.

use App\Tenancy\ContextoEmpresa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Advisor;
use Modules\Financeiro\Models\AdvisorBusinessAccess;
use Modules\Financeiro\Services\DreService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tenant 98 contra o 99 (ADR 0358), tudo em transação desfeita.
 * ⚠️ Skip fora do MySQL: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('fin_titulo_baixas')) {
        $this->markTestSkipped('Schema real do Financeiro (MySQL).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->eu = $this->usuarioComPermissoes(['financeiro.contas_bancarias.manage', 'financeiro.extrato.view',
        'financeiro.dashboard.view', 'financeiro.relatorios.view', 'access_all_locations'], $this->seededTenant());
});

function cspTitulo(object $t, int $biz, string $tipo, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $biz, 'numero' => 'CSP-'.substr(uniqid(), -9),
        'tipo' => $tipo, 'status' => 'aberto', 'cliente_descricao' => 'Pessoa CSP', 'valor_total' => $valor, 'valor_aberto' => $valor,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function cspAccount(object $t): int
{
    return (int) DB::table('accounts')->insertGetId(['business_id' => $t->biz, 'name' => 'CSP-'.uniqid(), 'account_number' => '998',
        'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function cspConta(object $t, array $extra = []): int
{
    return (int) DB::table('fin_contas_bancarias')->insertGetId($extra + ['business_id' => $t->biz, 'account_id' => cspAccount($t),
        'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => 'CSP',
        'beneficiario_razao_social' => 'Teste CSP', 'created_at' => now(), 'updated_at' => now()]);
}

/** Pedido parcial do navegador: resolve as props pedidas, inclusive as adiadas. */
function cspProps(object $t, string $url, string $componente, string $props): array
{
    $manifesto = public_path('build-inertia/manifest.json');

    return $t->actingAs($t->eu)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $props])->get($url)->assertOk()->json('props');
}

/** Contador com acesso às duas empresas: com consentimento na 98, sem consentimento na 99. */
function cspContador(object $t): Advisor
{
    if (! Schema::hasTable('advisors') || ! Schema::hasTable('advisor_business_access')) {
        $t->markTestSkipped('Tabelas do portal do contador ausentes.');
    }
    $contador = Advisor::create(['cnpj_contador' => (string) random_int(10000000000000, 99999999999999), 'nome' => 'Contador CSP',
        'email' => 'csp.'.uniqid().'@teste.local', 'password_hash' => Hash::make('senha-csp-1'),
        'referral_code' => Advisor::generateReferralCode(), 'ativo' => true]);
    foreach ([[$t->biz, ['consented_at' => now()->toIso8601String()]], [$t->outra, []]] as [$biz, $consentimento]) {
        AdvisorBusinessAccess::create(['advisor_id' => $contador->id, 'business_id' => $biz, 'granted_at' => now(), 'granted_by' => $t->eu->id,
            'scope_json' => ['can_view_unificado' => true, 'can_view_reports' => true] + $consentimento]);
    }

    return $contador;
}

it('UC-ADVD-02 · o portal diz de cada cliente se há consentimento, e o que falta chega como falta', function () {
    $contador = cspContador($this);

    $clientes = collect($this->actingAs($contador, 'web-advisor')->get('/advisor')->assertOk()->viewData('page')['props']['clientes'])
        ->pluck('has_consent', 'business_id')->all();

    expect($clientes)->toHaveCount(2)
        ->and($clientes[$this->biz])->toBeTrue()
        ->and($clientes[$this->outra])->toBeFalse();
});

it('UC-ADVD-05 · o portal não leva valor de nenhum cliente, nem a soma deles', function () {
    $contador = cspContador($this);
    cspTitulo($this, $this->biz, 'receber', 7310451.37);
    cspTitulo($this, $this->outra, 'receber', 8420562.48);

    $props = $this->actingAs($contador, 'web-advisor')->get('/advisor')->assertOk()->viewData('page')['props'];

    // Um campo novo aqui (faturamento, saldo, total) faz este caso falhar de propósito: é a hora de rever a regra.
    expect($props['clientes'])->toHaveCount(2)
        ->and($props['total_clientes'])->toBe(2);
    foreach ($props['clientes'] as $cliente) {
        expect(array_keys((array) $cliente))->toEqualCanonicalizing(['access_id', 'business_id', 'business_name', 'granted_at_label',
            'can_view_unificado', 'can_view_reports', 'has_consent', 'url_unificado', 'url_cliente', 'url_relatorios']);
    }
    // Os dois valores e a soma, em qualquer formatação: comparados só pelos dígitos.
    $digitos = preg_replace('/(?<=\d)[.,](?=\d)/', '', (string) json_encode($props));
    foreach (['7310451', '8420562', '15731013'] as $valor) {
        expect(str_contains((string) $digitos, $valor))->toBeFalse();
    }
});

it('UC-CTB-03 · o POST com campos de credencial salva os dados do banco e descarta a credencial', function () {
    $conta = cspAccount($this);
    $segredo = 'segredo-csp-'.Str::random(12);
    $cofre = DB::table('payment_gateway_credentials')->count();

    $this->actingAs($this->eu)->post("/financeiro/contas-bancarias/{$conta}", [
        'banco_codigo' => '077', 'agencia' => '0042', 'carteira' => '112', 'convenio' => '998877',
        'beneficiario_documento' => 'CSP', 'beneficiario_razao_social' => 'Beneficiário CSP', 'ativo_para_boleto' => true,
        // `certificado_*` está no fillable do model: só a validação do pedido segura.
        'certificado_path' => $segredo, 'certificado_password_encrypted' => $segredo,
        'gateway_client_id' => $segredo, 'gateway_client_secret' => $segredo, 'gateway_api_key' => $segredo, 'config_json' => ['client_secret' => $segredo],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $gravada = DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->where('account_id', $conta)->first();

    expect($gravada)->not->toBeNull()
        ->and($gravada->agencia)->toBe('0042')
        ->and($gravada->convenio)->toBe('998877')
        ->and($gravada->beneficiario_razao_social)->toBe('Beneficiário CSP')
        ->and(str_contains((string) json_encode($gravada), $segredo))->toBeFalse()
        ->and(DB::table('payment_gateway_credentials')->count())->toBe($cofre);
});

it('UC-DRE-02 · dedução, custo e despesa saem com % RL negativo', function () {
    $mes = '2099-06';
    // À mão: 1.093 de receita − 93 de dedução = 1.000 de receita líquida (a base do %).
    foreach ([['receita', 'receita_bruta', 'receber', 1093], ['receita', 'deducoes', 'pagar', 93],
        ['custo', 'custos', 'pagar', 400], ['despesa', 'despesas', 'pagar', 250]] as [$tipo, $linha, $lado, $valor]) {
        $plano = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => '9.'.substr(uniqid(), -8),
            'nome' => "CSP {$linha}", 'tipo' => $tipo, 'nivel' => 4, 'natureza' => 'debito', 'aceita_lancamento' => true, 'protegido' => false,
            'ativo' => true, 'dre_linha' => $linha, 'created_at' => now(), 'updated_at' => now()]);
        cspTitulo($this, $this->biz, $lado, $valor, ['plano_conta_id' => $plano, 'competencia_mes' => $mes, 'emissao' => "{$mes}-10", 'vencimento' => "{$mes}-10"]);
    }

    $dre = app(ContextoEmpresa::class)->comEmpresa($this->biz, fn () => app(DreService::class)->montar($this->biz, 'mes', $mes));
    $pct = collect($dre['linhas'])->where('type', 'i')->pluck('pct_rl', 'label')->all();

    expect((float) $dre['meta']['base_rl'])->toBe(1000.0)
        ->and($pct['CSP receita_bruta'])->toBe(109.3)
        ->and($pct['CSP deducoes'])->toBe(-9.3)
        ->and($pct['CSP custos'])->toBe(-40.0)
        ->and($pct['CSP despesas'])->toBe(-25.0);
});

it('UC-EXT-02 · conta que nunca sincronizou chega à tela com saldo vazio, não zero', function () {
    $conta = cspConta($this);

    $props = cspProps($this, "/financeiro/extrato/{$conta}", 'Financeiro/Extrato/Index', 'conta');

    expect($props['conta']['id'])->toBe($conta)
        ->and($props['conta']['saldo_cached'])->toBeNull()
        ->and($props['conta']['saldo_atualizado_em'])->toBeNull();
});

it('UC-FLX-05 · baixa estornada e o seu estorno ficam fora do Realizado; a baixa que vale fica', function () {
    $totais = fn () => cspProps($this, '/financeiro/fluxo?tab=realizado', 'Financeiro/Fluxo/Index', 'tab,realizado')['realizado']['totais'];
    $conta = cspConta($this);
    $titulo = cspTitulo($this, $this->biz, 'receber', 500);
    $baixar = fn (float $valor, ?int $estornoDe = null): int => (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $this->biz,
        'titulo_id' => $titulo, 'conta_bancaria_id' => $conta, 'valor_baixa' => $valor, 'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) Str::uuid(), 'estorno_de_id' => $estornoDe, 'created_by' => $this->eu->id, 'created_at' => now()]);
    // A base do CT 100 não é limpa entre execuções: mede a diferença, não o total.
    $antes = $totais();

    $baixar(100);
    $desfeita = $baixar(40);
    $baixar(-40, $desfeita);
    $depois = $totais();

    // Se só o estorno saísse, daria 140; se só a estornada saísse, 60; se os dois entrassem, 100 com 3 baixas.
    expect(round($depois['entradas'] - $antes['entradas'], 2))->toBe(100.0)
        ->and(round($depois['saidas'] - $antes['saidas'], 2))->toBe(0.0)
        ->and($depois['qtd_baixas'] - $antes['qtd_baixas'])->toBe(1);
});

it('UC-REL-04 · o CSV abre em colunas no Excel em português, com acento e vírgula decimal', function (string $tipo, string $titulo, int $colunas) {
    $csv = $this->actingAs($this->eu)
        ->get("/financeiro/relatorios/export-csv?tipo={$tipo}&data_de=2099-06-01&data_ate=2099-06-30")->assertOk()->streamedContent();

    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and(substr_count($csv, "\xEF\xBB\xBF"))->toBe(1)
        ->and(mb_check_encoding($csv, 'UTF-8'))->toBeTrue()
        ->and(str_contains($csv, $titulo))->toBeTrue();

    $linhas = array_values(array_filter(explode("\n", trim(substr($csv, 3))), fn (string $l) => trim($l) !== ''));
    $ultima = str_getcsv(end($linhas), ';', '"', '\\');
    expect(str_getcsv($linhas[1], ';', '"', '\\'))->toHaveCount($colunas)
        ->and($ultima)->toHaveCount($colunas)
        ->and((bool) preg_match('/^-?\d+,\d{2}$/', trim((string) end($ultima))))->toBeTrue();
})->with([
    'fluxo' => ['fluxo', 'Fluxo de Caixa —', 5],
    'resumo' => ['resumo', 'Resumo do Período —', 3],
]);
