<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * UC-CRBX-01 — o "Receber" de Contas a Receber abre o MESMO título na Visão Unificada.
 * Contrato: resources/js/Pages/Financeiro/ContasReceber/Index.casos.md (UC-CRBX-01).
 *
 * O link é montado no front (`linkReceberNoUnificado`, provado no Vitest
 * tests/js/contas-receber-link-unificado.test.tsx). Aqui se prova a outra ponta: com os filtros
 * que o link leva (lente=receber, busca=número, data_inicio=data_fim=vencimento) o Unificado
 * devolve só aquele título — nem a parcela de outro mês com o mesmo número, nem o título de
 * outra empresa (Tier 0). Tenant 98 e cliente fictício 99 (ADR 0358), nunca o 4. Tudo em
 * transação desfeita no fim (`fin_titulos` não aceita delete). Nenhum valor é gravado ou lido
 * como resultado: os valores são constantes de fixture.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Visão Unificada usa o schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('fin_titulos ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function crbxTitulo(int $biz, string $numero, string $venc, array $over = []): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');

    return DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id' => $biz, 'numero' => $numero, 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => 'Cliente CRBX', 'valor_total' => 100, 'valor_aberto' => 100,
        'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc, 'competencia_mes' => substr($venc, 0, 7),
        'parcela_numero' => 1, 'parcela_total' => 1, 'origem' => 'manual',
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ], $over));
}

it('UC-CRBX-01 · os filtros do link "Receber" trazem só o título clicado, desta empresa', function () {
    $numero = 'CRBX'.substr(uniqid(), -8);
    $alvo = crbxTitulo($this->bizA, $numero, '2031-06-12');
    $outroNumero = crbxTitulo($this->bizA, 'CRBY'.substr(uniqid(), -8), '2031-06-12');
    $parcelaSeguinte = crbxTitulo($this->bizA, $numero, '2031-07-12', ['parcela_numero' => 2, 'parcela_total' => 2]);
    $deB = crbxTitulo($this->bizB, $numero, '2031-06-12');

    $user = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view'], \App\Business::findOrFail($this->bizA));
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $resp = $this->actingAs($user)
        ->withSession(['user.business_id' => $this->bizA, 'user.id' => $user->id, 'business.id' => $this->bizA, 'business.name' => 'Teste 98'])
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/financeiro/unificado?'.http_build_query([
            'lente' => 'receber', 'busca' => $numero, 'data_inicio' => '2031-06-12', 'data_fim' => '2031-06-12',
        ]));

    expect($resp->status())->toBe(200);
    $ids = collect($resp->json('props.lancamentos'))->pluck('id')->map(fn ($v) => (int) $v)->all();
    // Pré-condição anti-vácuo: os três que não devem vir existem, então a ausência é filtro.
    expect(DB::table('fin_titulos')->whereIn('id', [$outroNumero, $parcelaSeguinte, $deB])->count())->toBe(3);
    expect($ids)->toBe([$alvo]);
});
