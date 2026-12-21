<?php

declare(strict_types=1);

// @covers-us US-FIN-072 — retenção de NFS-e × fatura recorrente (medição, 2026-12-18).

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\RetencaoNfseTituloService;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NfeBrasil\Services\RetencoesNfseService;

uses(Tests\TestCase::class);

/**
 * Medição do chip "RB + NFS-e: retenções" (session log memory/sessions/2026-12-18-rb-nfse-retencoes.md).
 * Só LÊ o comportamento de hoje; não muda valor nenhum. Quando a retenção por cliente chegar à
 * mensalidade, os casos marcados "hoje" mudam NO MESMO PR que fechar o gap (regra de precedência).
 *
 * Conta à mão (REGRA MESTRE — dois caminhos):
 *   serviço 1.000,00 · PIS 0,65% = 6,50 · COFINS 3% = 30,00 · CSLL 1% = 10,00 → 46,50 (4,65%)
 *   2º caminho: 1.000,00 × 0,0465 = 46,50.
 *
 * Tenant 98 (ADR 0358), nunca o 4. Tudo numa transação desfeita.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Usa o schema MySQL do Financeiro/NFSe.');
    }
    if (! Schema::hasTable('nfse_emissoes') || ! Schema::hasColumn('nfse_emissoes', 'valor_iss_retido')) {
        $this->markTestSkipped('nfse_emissoes.valor_iss_retido ausente — rode migrate (NfeBrasil 2026_10_20_000001).');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->owner = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('(a) a conta federal é por NOTA: PJ + lucro presumido + serviço marcado → 4,65%, e IRRF não existe', function () {
    $r = app(RetencoesNfseService::class)->calcular(100000, true, 'lucro_presumido', true);

    expect($r['retem'])->toBeTrue()
        ->and($r['pis'])->toBe(650)
        ->and($r['cofins'])->toBe(3000)
        ->and($r['csll'])->toBe(1000)
        ->and($r['total'])->toBe(4650)
        ->and($r['total'])->toBe((int) round(1000.00 * 0.0465 * 100)); // 2º caminho

    // IRRF 1,5% não é calculado em lugar nenhum: o resultado não tem a chave.
    expect(array_keys($r))->toBe(['retem', 'pis', 'cofins', 'csll', 'total', 'dispensada', 'aviso']);
});

it('(a) a decisão vem do chamador: sem a marcação na nota, tomador PJ não retém nada', function () {
    $sem = app(RetencoesNfseService::class)->calcular(100000, true, 'lucro_presumido', false);
    $pf = app(RetencoesNfseService::class)->calcular(100000, false, 'lucro_presumido', true);
    $simples = app(RetencoesNfseService::class)->calcular(100000, true, 'simples', true);

    expect($sem['total'])->toBe(0)
        ->and($pf['total'])->toBe(0)
        ->and($simples['retem'])->toBeFalse()
        ->and($simples['aviso'])->toBe(RetencoesNfseService::AVISO_SIMPLES);
});

it('(b) hoje: NFS-e com retenção vinda de fatura recorrente NÃO chega ao título da fatura', function () {
    $bruto = DB::table('business')->where('id', $this->biz)->value('common_settings');
    $s = is_string($bruto) ? (json_decode($bruto, true) ?: []) : [];
    $s[RetencaoNfseTituloService::CHAVE] = ['ativo' => true]; // chave LIGADA: o caso mais favorável
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode($s)]);

    $faturaId = 900000 + random_int(1, 99999);
    $titulo = Titulo::create(['business_id' => $this->biz, 'numero' => 'RBRET-'.bin2hex(random_bytes(3)),
        'tipo' => 'receber', 'status' => 'aberto', 'cliente_descricao' => 'Tomador PJ', 'valor_total' => 1000.0,
        'valor_aberto' => 1000.0, 'moeda' => 'BRL', 'emissao' => '2031-06-01', 'vencimento' => '2031-06-10',
        'competencia_mes' => '2031-06', 'origem' => 'recurring', 'origem_id' => $faturaId,
        'created_by' => $this->owner]);

    // A nota que um listener de InvoicePaid monta hoje: sem transaction_id (a fatura não é venda).
    $nota = NfseEmissao::withoutGlobalScopes()->create([
        'business_id' => $this->biz, 'competencia' => '2031-06-01', 'tomador_nome' => 'Tomador PJ',
        'descricao' => 'Mensalidade — fatura RB', 'lc116_codigo' => '17.14',
        'valor_servicos' => 1000, 'aliquota_iss' => 0.05, 'valor_iss' => 50, 'iss_retido' => false,
        'retencao_federal_sujeito' => true, 'valor_ret_pis' => 6.50, 'valor_ret_cofins' => 30.00, 'valor_ret_csll' => 10.00,
        'status' => 'processando', 'idempotency_key' => hash('sha256', uniqid('rbret', true)), 'transaction_id' => null,
    ]);

    $servico = app(RetencaoNfseTituloService::class);
    expect($servico->retencoes($nota)['total'])->toBe(4650)       // a nota sabe que reteve 46,50
        ->and($servico->simular($nota)['acao'])->toBe('sem_titulo'); // mas não acha título: só procura venda

    $nota->update(['status' => 'emitida']); // observer do Financeiro roda de verdade

    $t = DB::table('fin_titulos')->where('id', $titulo->id)->first();
    $meta = json_decode((string) $t->metadata, true) ?: [];
    expect((float) $t->valor_aberto)->toBe(1000.0)
        ->and($meta)->not->toHaveKey('retencao_nfse')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->where('meio_pagamento', 'retencao')->count())->toBe(0)
        ->and($servico->valoresDoTitulo($t->valor_total, $meta))->toBe(['bruto' => 100000, 'retido' => 0, 'liquido' => 100000]);
});
