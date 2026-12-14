<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * UC-FUNI-17 — "quem me deve": o atrasado em aberto de meses anteriores não some da Visão
 * unificada só porque o período default é o mês corrente (2026-12-11).
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * Tenant 98 (ADR 0358), adversário 99, nunca o 4. Tudo em transação desfeita no fim (`fin_titulos`
 * não aceita delete). Valores são constantes de fixture; a tela só lê, não grava.
 * ⚠️ Skip em SQLite: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Visão Unificada usa o schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Tabela fin_titulos ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    $this->sufixo = substr(uniqid(), -7);
    // Dois meses atrás: fora do período default (mês corrente) por construção.
    $this->venceuHaDoisMeses = now()->subMonthsNoOverflow(2)->startOfMonth()->addDays(9)->toDateString();
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function fqmdTitulo(int $biz, string $numero, string $vencimento, string $status, float $aberto): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');

    return DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => $numero, 'tipo' => 'receber', 'status' => $status,
        'cliente_descricao' => 'PEST FQMD', 'valor_total' => 700, 'valor_aberto' => $aberto,
        'moeda' => 'BRL', 'emissao' => $vencimento, 'vencimento' => $vencimento,
        'competencia_mes' => substr($vencimento, 0, 7),
        'parcela_numero' => 1, 'parcela_total' => 1, 'origem' => 'manual',
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Abre a Unificada (aba A receber, período default) como Inertia e devolve as props. */
function fqmdAbrir($test, $user, array $query = []): array
{
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $resp = $test->actingAs($user)
        ->withSession(['user.business_id' => $test->biz, 'user.id' => $user->id, 'business.id' => $test->biz, 'business.name' => 'Teste 98'])
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/financeiro/unificado?'.http_build_query(['lente' => 'receber'] + $query));
    $resp->assertOk();

    return $resp->json('props') ?? [];
}

function fqmdIds(array $props): array
{
    return collect($props['lancamentos'] ?? [])->pluck('id')->map(fn ($v) => (int) $v)->all();
}

it('UC-FUNI-17 · atrasado em aberto de 2 meses atrás aparece com "Só atrasados" e com busca; quitado antigo e outra empresa não [T0]', function () {
    $atrasado = fqmdTitulo($this->biz, 'FQA'.$this->sufixo, $this->venceuHaDoisMeses, 'aberto', 700);
    $quitado = fqmdTitulo($this->biz, 'FQQ'.$this->sufixo, $this->venceuHaDoisMeses, 'quitado', 0);
    $alheio = fqmdTitulo($this->outro, 'FQX'.$this->sufixo, $this->venceuHaDoisMeses, 'aberto', 700);
    $user = $this->usuarioComPermissoes(['financeiro.contas_receber.view'], \App\Business::findOrFail($this->biz));

    // Pré-condição anti-vácuo: os três existem e o da outra empresa está mesmo atrasado em aberto.
    expect(DB::table('fin_titulos')->whereIn('id', [$atrasado, $quitado, $alheio])->count())->toBe(3);
    expect(DB::table('fin_titulos')->where('id', $alheio)->value('status'))->toBe('aberto');

    // Sem filtro de atraso nem busca, o período (mês corrente) segue valendo: o de 2 meses atrás fica fora.
    $semFiltro = fqmdIds(fqmdAbrir($this, $user, ['per_page' => 500]));
    expect($semFiltro)->not->toContain($atrasado);

    // (b) Busca por texto, período default.
    $busca = fqmdIds(fqmdAbrir($this, $user, ['busca' => $this->sufixo]));
    expect($busca)->toContain($atrasado);
    expect($busca)->not->toContain($quitado);
    expect($busca)->not->toContain($alheio);

    // (a) "Só atrasados", período default (sem busca, pra provar o toggle sozinho).
    $atrasados = fqmdIds(fqmdAbrir($this, $user, ['overdue' => 1, 'per_page' => 500, 'dir' => 'desc']));
    expect($atrasados)->toContain($atrasado);
    expect($atrasados)->not->toContain($quitado);
    expect($atrasados)->not->toContain($alheio);

    // (a)+(b) juntos: só o atrasado da empresa casa.
    expect(fqmdIds(fqmdAbrir($this, $user, ['overdue' => 1, 'busca' => $this->sufixo])))->toBe([$atrasado]);
});

it('UC-FUNI-17 · cartão A receber segue o período; "em atraso" de todos os períodos soma o atrasado antigo da empresa [T0]', function () {
    $user = $this->usuarioComPermissoes(['financeiro.contas_receber.view'], \App\Business::findOrFail($this->biz));

    $antes = fqmdAbrir($this, $user)['kpis'];

    fqmdTitulo($this->biz, 'FQA'.$this->sufixo, $this->venceuHaDoisMeses, 'aberto', 700);
    fqmdTitulo($this->biz, 'FQQ'.$this->sufixo, $this->venceuHaDoisMeses, 'quitado', 0);
    fqmdTitulo($this->outro, 'FQX'.$this->sufixo, $this->venceuHaDoisMeses, 'aberto', 700);

    $depois = fqmdAbrir($this, $user)['kpis'];

    // Caminho 1: diferença antes→depois pela tela. Só o atrasado em aberto da empresa entra: +1 título, +700.
    expect((int) $depois['receber_em_atraso']['qtd'] - (int) $antes['receber_em_atraso']['qtd'])->toBe(1);
    expect((float) $depois['receber_em_atraso']['valor'] - (float) $antes['receber_em_atraso']['valor'])->toEqualWithDelta(700.0, 0.001);
    // O cartão A receber é do período (mês corrente) e não muda com título de 2 meses atrás.
    expect((int) $depois['a_receber']['qtd'])->toBe((int) $antes['a_receber']['qtd']);
    expect((float) $depois['a_receber']['valor'])->toEqualWithDelta((float) $antes['a_receber']['valor'], 0.001);

    // Caminho 2: recomputo direto no banco, só da empresa 98.
    $base = DB::table('fin_titulos')->where('business_id', $this->biz)->whereNull('deleted_at')
        ->where('tipo', 'receber')->whereIn('status', ['aberto', 'parcial'])
        ->where('vencimento', '<', now()->toDateString());
    expect((int) $depois['receber_em_atraso']['qtd'])->toBe((clone $base)->count());
    expect((float) $depois['receber_em_atraso']['valor'])->toEqualWithDelta((float) (clone $base)->sum('valor_aberto'), 0.001);

    // Quem só vê contas a pagar recebe o número zerado.
    $pagar = $this->usuarioComPermissoes(['financeiro.contas_pagar.view'], \App\Business::findOrFail($this->biz));
    $soPagar = fqmdAbrir($this, $pagar)['kpis'];
    expect((int) $soPagar['receber_em_atraso']['qtd'])->toBe(0);
    expect((float) $soPagar['receber_em_atraso']['valor'])->toBe(0.0);
});
