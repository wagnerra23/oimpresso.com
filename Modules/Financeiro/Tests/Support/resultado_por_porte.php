<?php

declare(strict_types=1);

require_once __DIR__.'/rotinas.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Financeiro\Services\DreService;

/**
 * Apoio dos testes "DRE por porte de empresa". Os valores esperados saem do documento, calculados à mão; nada aqui repete
 * a conta do sistema. Empresa 98, fictícia; a vizinha é a 99. Mês de 2031, sem mais nada gravado.
 */
function rpPreparar(object $t, string $hoje = '2031-04-15 10:00:00'): void
{
    if (DB::getDriverName() !== 'mysql') {
        $t->markTestSkipped('Precisa do MySQL da lane do Financeiro.');
    }
    $t->travelTo($hoje);
    $t->prepararDinheiro();
    $t->eu = $t->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.relatorios.view', 'business_settings.access', 'access_all_locations',
        'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.view', 'financeiro.contas_pagar.pagar',
        'financeiro.lancamentos.create', 'sell.create', 'expense.add'], $t->seededTenant());
    $t->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $t->biz)->orderByDesc('id')->value('id');
    $t->viz = (int) $t->seededSupportClientTenant()->id;
    // O que a base já tiver sai da frente: as somas são só as do teste (a transação desfaz).
    foreach ([$t->biz, $t->viz] as $b) {
        DB::table('fin_titulos')->where('business_id', $b)->update(['status' => 'cancelado']);
        DB::table('fin_bank_statement_lines')->where('business_id', $b)->update(['status' => 'ignorado']);
    }
    $t->como();
}

/** Conta do plano já posta numa linha da DRE. */
function rpPlano(object $t, string $tipo, string $nome, string $linha, ?int $biz = null): int
{
    $id = rfPlano($t, $tipo, $nome, $biz);
    DB::table('fin_planos_conta')->where('id', $id)->update(['dre_linha' => $linha]);

    return $id;
}

/** Título com data e competência no mês dado. */
function rpNoMes(object $t, string $tipo, float $valor, int $plano, string $mes = '2031-04', array $extra = []): int
{
    return rfTitulo($t, $tipo, $valor, $extra + ['plano_conta_id' => $plano, 'competencia_mes' => $mes, 'emissao' => "{$mes}-05", 'vencimento' => "{$mes}-10"]);
}

/** Dinheiro que entrou ou saiu por um título. */
function rpBaixa(object $t, int $titulo, float $valor, string $dia): void
{
    DB::table('fin_titulo_baixas')->insert(['business_id' => $t->biz, 'titulo_id' => $titulo, 'conta_bancaria_id' => $t->conta, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
        'data_baixa' => $dia, 'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $t->eu->id, 'created_at' => now()]);
}

/** @return array<string, array<string, mixed>> as linhas que a tela da DRE recebe, por rótulo */
function rpTela(object $t, string $mes = '2031-04'): array
{
    app()->forgetInstance(DreService::class);
    $linhas = [];
    // `function` e não `fn` por fora: a arrow function copia `$linhas`, e a lista voltaria vazia.
    $t->como()->get("/financeiro/dre?anchor={$mes}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$linhas): void {
        $p->loadDeferredProps(function (AssertableInertia $r) use (&$linhas): void {
            $linhas = $r->toArray()['props']['linhas'];
        });
    });
    expect($linhas)->not->toBeEmpty();

    return array_column($linhas, null, 'label');
}

/** @param list<string> $rotulos @return array<string, float> rótulo => valor do mês na tela */
function rpValores(array $tela, array $rotulos): array
{
    return array_combine($rotulos, array_map(fn (string $r) => (float) $tela[$r]['v'], $rotulos));
}

/** Prévia de uma rotina: [linhas por nome, sem o código do plano; resumo por nome; avisos]. */
function rpQuadro(object $t, string $rotina, array $dados): array
{
    $p = rfPrevia($t, $rotina, $dados)->assertOk();
    $linhas = [];
    foreach ($p->json('linhas') as $l) {
        $linhas[trim((string) preg_replace('/^[\d.]+ /', '', $l[0]))] = array_slice($l, 1);
    }

    return [$linhas, array_column($p->json('resumo'), 1, 0), $p->json('avisos')];
}
