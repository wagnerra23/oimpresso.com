<?php

declare(strict_types=1);

// US-FIN-111 · a empresa tem os dados que a DRE do ramo dela precisa? Só leitura.

use App\Domain\Fsm\Modelos\CatalogoModelos;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\DadosParaAnalisarDre;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * @covers-us US-FIN-111
 *
 * Mês 2099-04, tenant 98 contra o 99 (ADR 0358).
 */
const DAD_MES = '2099-04';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('fsm_modelos_empresa')) {
        $this->markTestSkipped('Usa o schema MySQL do Financeiro.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->uid = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');

    $this->atividade = fn (?string $a) => DB::table('fsm_modelos_empresa')->updateOrInsert(['business_id' => $this->biz], ['atividade' => $a, 'updated_at' => now()]);
    $this->conta = function (string $nome, string $tipo, string $linha, string $origem = 'manual'): void {
        $plano = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => '9.'.substr(uniqid(), -8), 'nome' => $nome,
            'tipo' => $tipo, 'nivel' => 4, 'natureza' => 'debito', 'aceita_lancamento' => true, 'protegido' => false, 'ativo' => true, 'dre_linha' => $linha,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_titulos')->insert(['business_id' => $this->biz, 'numero' => 'DAD-'.uniqid(), 'tipo' => $tipo === 'receita' && $linha === 'receita_bruta' ? 'receber' : 'pagar',
            'status' => 'aberto', 'cliente_descricao' => 'DAD', 'valor_total' => 10, 'valor_aberto' => 10, 'moeda' => 'BRL', 'emissao' => DAD_MES.'-10',
            'vencimento' => DAD_MES.'-10', 'competencia_mes' => DAD_MES, 'origem' => $origem, 'plano_conta_id' => $plano, 'created_by' => $this->uid,
            'created_at' => now(), 'updated_at' => now()]);
    };
    /** Venda de 1 item no mês; com custo, liga a uma compra de custo 10. */
    $this->venda = function (bool $comCusto, bool $estoque = true): void {
        $loja = EstoqueFixture::locationId($this->biz);
        $p = EstoqueFixture::singleProduct($this->biz, $estoque);
        $v = EstoqueFixture::saleWithLine($p, 0, $loja, 2);
        DB::table('transactions')->where('id', $v['transaction_id'])->update(['transaction_date' => DAD_MES.'-10 10:00:00']);
        if (! $comCusto) {
            return;
        }
        $compra = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $loja, 'type' => 'purchase', 'status' => 'received',
            'payment_status' => 'paid', 'transaction_date' => '2099-03-10 10:00:00', 'final_total' => 20, 'total_before_tax' => 20, 'ref_no' => 'DAD-'.uniqid(),
            'created_by' => $this->uid, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $linha = (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $compra, 'product_id' => $p->productId,
            'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 2, 'quantity_sold' => 2, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
            'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $v['sell_line_id'], 'purchase_line_id' => $linha, 'quantity' => 2,
            'created_at' => now(), 'updated_at' => now()]);
    };
    $this->medir = fn (?int $biz = null) => app(ContextoEmpresa::class)->comEmpresa($biz ?? $this->biz,
        fn () => app(DadosParaAnalisarDre::class)->medir($biz ?? $this->biz, DAD_MES));
});

it('US-FIN-111 · todo ramo do catálogo tem a sua lista, e sem atividade mede tudo', function () {
    foreach (array_keys(CatalogoModelos::ATIVIDADES) as $a) {
        expect(DadosParaAnalisarDre::itensDe($a))->toContain('atividade', 'custo_da_venda', 'folha', 'impostos');
    }
    expect(DadosParaAnalisarDre::itensDe('roupa'))->toBe(['atividade', 'custo_da_venda', 'folha', 'impostos'])
        ->and(DadosParaAnalisarDre::itensDe('oficina'))->toBe(['atividade', 'custo_da_venda', 'os_vira_venda', 'produto_e_servico', 'folha', 'impostos'])
        ->and(DadosParaAnalisarDre::itensDe(null))->toBe(array_keys(DadosParaAnalisarDre::ITENS));
});

it('US-FIN-111 · conta o item vendido com custo; produto sem controle de estoque não entra', function () {
    ($this->atividade)('roupa');
    ($this->venda)(true);
    ($this->venda)(false);
    ($this->venda)(false, false);
    $m = ($this->medir)();

    expect($m['atividade'])->toBe('roupa')
        ->and($m['itens']['custo_da_venda'])->toBe(['situacao' => 'parcial', 'tem' => 1, 'de' => 2])
        ->and($m['itens']['folha']['situacao'])->toBe('falta')->and($m['itens']['impostos']['situacao'])->toBe('falta');
});

it('US-FIN-111 · salário e imposto lançados aparecem, e "Despesas das lojas" não é imposto', function () {
    ($this->atividade)('roupa');
    ($this->conta)('Despesas das lojas', 'despesa', 'despesas');
    expect(($this->medir)()['itens']['impostos']['situacao'])->toBe('falta');

    ($this->conta)('Simples Nacional / DAS', 'receita', 'deducoes');
    ($this->conta)('Salários e ordenados', 'despesa', 'despesas');
    $itens = ($this->medir)()['itens'];

    expect([$itens['impostos']['situacao'], $itens['folha']['situacao']])->toBe(['pronto', 'pronto']);
});

it('US-FIN-111 · produto e serviço em contas diferentes; mês vazio não vira falta', function () {
    ($this->atividade)('oficina');
    $vazio = ($this->medir)()['itens'];
    expect([$vazio['produto_e_servico']['situacao'], $vazio['custo_da_venda']['situacao'], $vazio['os_vira_venda']['situacao']])
        ->toBe(['sem_dado', 'sem_dado', 'sem_dado']);

    ($this->conta)('Venda de peças', 'receita', 'receita_bruta');
    expect(($this->medir)()['itens']['produto_e_servico']['situacao'])->toBe('falta');
    ($this->conta)('Serviços', 'receita', 'receita_bruta');
    expect(($this->medir)()['itens']['produto_e_servico']['situacao'])->toBe('pronto');
});

it('US-FIN-111 · OS concluída sem venda é acusada', function () {
    if (! Schema::hasColumn('comvis_os', 'transaction_id')) {
        $this->markTestSkipped('Módulo Comunicação visual ausente.');
    }
    ($this->atividade)('cv');
    $venda = EstoqueFixture::saleWithLine(EstoqueFixture::singleProduct($this->biz), 0, EstoqueFixture::locationId($this->biz), 1)['transaction_id'];
    foreach ([[$venda, 'concluida'], [null, 'concluida'], [null, 'cancelada']] as [$tx, $etapa]) {
        DB::table('comvis_os')->insert(['business_id' => $this->biz, 'numero' => 'DAD'.substr(uniqid(), -9), 'status_etapa' => $etapa,
            'data_conclusao' => DAD_MES.'-30', 'valor_total' => 100, 'transaction_id' => $tx, 'created_at' => now(), 'updated_at' => now()]);
    }

    expect(($this->medir)()['itens']['os_vira_venda'])->toBe(['situacao' => 'parcial', 'tem' => 1, 'de' => 2]);
});

it('US-FIN-111 · OS de produção pronta sem custo é acusada, só a do mês e da empresa', function () {
    if (! Schema::hasTable('pcp_ordens')) {
        $this->markTestSkipped('Módulo Produção ausente.');
    }
    ($this->atividade)('offset');
    $linha = 990000000;
    foreach ([[$this->biz, '-10', 50], [$this->biz, '-30', null], [$this->biz, '-30', 0], [$this->biz, null, 50], [$this->outra, '-10', 50]] as [$biz, $dia, $custo]) {
        DB::table('pcp_ordens')->insert(['business_id' => $biz, 'transaction_id' => 1, 'transaction_sell_line_id' => $linha++, 'product_id' => 1,
            'quantidade' => 1, 'pronta_em' => $dia === null ? '2099-05-01 00:00:00' : DAD_MES.$dia.' 10:00:00', 'custo_real' => $custo,
            'created_at' => now(), 'updated_at' => now()]);
    }

    expect(($this->medir)()['itens']['custo_da_os'])->toBe(['situacao' => 'parcial', 'tem' => 1, 'de' => 3]);
});

it('US-FIN-111 · Tier 0: a empresa 99 não vê nada da 98', function () {
    ($this->atividade)('roupa');
    ($this->venda)(true);
    ($this->conta)('Salários', 'despesa', 'despesas');
    $itens = ($this->medir)($this->outra)['itens'];

    expect([$itens['custo_da_venda']['situacao'], $itens['folha']['situacao']])->toBe(['sem_dado', 'falta']);
});

it('US-FIN-111 · só leitura, e o comando diz o que fazer', function () {
    ($this->atividade)('roupa');
    ($this->venda)(false);
    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });
    $codigo = Artisan::call('financeiro:conferir-dre', ['--business' => $this->biz, '--de' => DAD_MES, '--dados' => true]);
    $saida = Artisan::output();

    expect($escritas)->toBe([])->and($codigo)->toBe(0);
    foreach (['Loja de roupa', 'Itens vendidos com custo', '0 de 1', 'Lançar a folha'] as $trecho) {
        $this->assertStringContainsString($trecho, $saida, "a saída não mostra {$trecho}");
    }
});
