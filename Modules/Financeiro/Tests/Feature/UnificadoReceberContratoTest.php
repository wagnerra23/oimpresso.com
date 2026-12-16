<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * UC-FUNI-09..10 — o que a Contas a Receber tinha e a aba "A receber" da Visão unificada passa a ter,
 * antes do redirect (pedido [W] 2026-12-10). Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * @covers-us US-FIN-071
 * @covers-us US-FIN-072
 *
 * Tenant 98 (ADR 0358), adversário 99, nunca o 4. Tudo em transação desfeita no fim (`fin_titulos`
 * não aceita delete). Os valores são constantes de fixture; nenhum valor é gravado pela tela.
 * ⚠️ Skip em SQLite: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Visão Unificada usa o schema MySQL do Financeiro.');
    }
    foreach (['fin_titulos', 'fin_titulo_lembretes'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode migrate.");
        }
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    $this->sufixo = substr(uniqid(), -7);
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function furcTitulo(int $biz, string $numero, ?array $metadata = null): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');

    return DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => $numero, 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => 'PEST FURC', 'valor_total' => 1000, 'valor_aberto' => 1000,
        'moeda' => 'BRL', 'emissao' => '2031-07-14', 'vencimento' => '2031-07-14', 'competencia_mes' => '2031-07',
        'parcela_numero' => 1, 'parcela_total' => 1, 'origem' => 'manual',
        'metadata' => $metadata === null ? null : json_encode($metadata),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Abre a Unificada como Inertia (ou recarrega só `$parcial`) e devolve as props. */
function furcAbrir($test, $user, ?string $parcial = null): array
{
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'];
    if ($parcial !== null) {
        $headers += ['X-Inertia-Partial-Component' => 'Financeiro/Unificado/Index', 'X-Inertia-Partial-Data' => $parcial];
    }
    $resp = $test->actingAs($user)
        ->withSession(['user.business_id' => $test->biz, 'user.id' => $user->id, 'business.id' => $test->biz, 'business.name' => 'Teste 98'])
        ->withHeaders($headers)
        ->get('/financeiro/unificado?'.http_build_query([
            'lente' => 'receber', 'busca' => $test->sufixo, 'data_inicio' => '2031-07-14', 'data_fim' => '2031-07-14',
        ]));
    $resp->assertOk();

    return $resp->json('props') ?? [];
}

it('UC-FUNI-09 · título a receber com retenção da NFS-e mostra bruto, retido e líquido', function () {
    // Fixture: bruto 1.000,00, retido 150,00 (ISS + PIS/COFINS/CSLL) → líquido 850,00 (1000 − 150).
    $com = furcTitulo($this->biz, 'FRC'.$this->sufixo, ['retencao_nfse' => ['estado' => 'lancado', 'retido_total' => 150, 'nfse_id' => 1]]);
    $sem = furcTitulo($this->biz, 'FRS'.$this->sufixo);
    // Retenção estornada (nota cancelada) não conta: a tela mostra como título sem retenção.
    $estornada = furcTitulo($this->biz, 'FRE'.$this->sufixo, ['retencao_nfse' => ['estado' => 'estornado', 'retido_total' => 150, 'nfse_id' => 2]]);
    $user = $this->usuarioComPermissoes(['financeiro.contas_receber.view'], \App\Business::findOrFail($this->biz));

    $linhas = collect(furcAbrir($this, $user)['lancamentos'] ?? [])->keyBy('id');

    expect($linhas->keys()->sort()->values()->all())->toBe(collect([$com, $sem, $estornada])->sort()->values()->all());
    // toEqual: o JSON pode trazer 1000 ou 1000.0.
    expect($linhas[$com]['retencao'])->toEqual(['bruto' => 1000, 'retido' => 150, 'liquido' => 850]);
    expect($linhas[$sem]['retencao'])->toBeNull();
    expect($linhas[$estornada]['retencao'])->toBeNull();
    // Só exibição: o título não muda.
    expect((float) DB::table('fin_titulos')->where('id', $com)->value('valor_aberto'))->toBe(1000.0);
});

it('UC-FUNI-10 · lembretes de cobrança: só no recarregar, só da empresa, só pra quem vê a receber [T0]', function () {
    $meu = furcTitulo($this->biz, 'FRL'.$this->sufixo);
    $alheio = furcTitulo($this->outro, 'FRX'.$this->sufixo);
    foreach ([[$this->biz, $meu], [$this->outro, $alheio]] as [$biz, $titulo]) {
        DB::table('fin_titulo_lembretes')->insert([
            'business_id' => $biz, 'titulo_id' => $titulo, 'etapa_dias' => 1, 'canal' => 'email',
            'status' => 'enviado', 'enviado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $receber = $this->usuarioComPermissoes(['financeiro.contas_receber.view'], \App\Business::findOrFail($this->biz));

    // Carga normal: o painel não é calculado.
    expect(furcAbrir($this, $receber))->not->toHaveKey('lembretes');

    $lembretes = furcAbrir($this, $receber, 'lembretes')['lembretes'] ?? null;
    $titulos = collect($lembretes['itens'] ?? [])->pluck('titulo_id')->map(fn ($v) => (int) $v)->all();
    expect($lembretes)->toHaveKey('regua');
    expect($titulos)->toContain($meu);
    // Pré-condição anti-vácuo: o lembrete da outra empresa existe; a ausência é o isolamento.
    expect(DB::table('fin_titulo_lembretes')->where('titulo_id', $alheio)->exists())->toBeTrue();
    expect($titulos)->not->toContain($alheio);

    $pagar = $this->usuarioComPermissoes(['financeiro.contas_pagar.view'], \App\Business::findOrFail($this->biz));
    // Nulo ou ausente, o que importa é não vir nenhum lembrete (`??` já trata null como ausente).
    $soPagar = furcAbrir($this, $pagar, 'lembretes');
    expect($soPagar['lembretes'] ?? null)->toBeNull();
    expect(data_get($soPagar, 'lembretes.itens'))->toBeNull();
});
