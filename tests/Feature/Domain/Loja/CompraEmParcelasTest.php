<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ConferenciaDoDinheiro;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Compra em parcelas (chave `parcelas_na_compra`), pelas rotas das telas de compra e do Financeiro.
 *
 * CONTA À MÃO (peça a 10,00)
 *   UC-145  10 peças = 100,00 em 30/60/90 → 33,33 + 33,33 + 33,34
 *   UC-147  passa a 13 peças = 130,00 sem mexer nas datas → 43,33 + 43,33 + 43,34 = 130,00
 *   UC-148  paga a 2ª (33,33): faltam 33,33 + 33,34 = 66,67, e o plano não muda mais
 *   UC-149  devolve 3 peças (30,00) e agrupa com a 1ª: 33,33 − 30,00 = 3,33; as outras seguem 33,33 e 33,34
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('sell_parcelas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loc = EstoqueFixture::locationId($this->biz, '-VLOJ-PC');
    $this->compradora = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'financeiro.dashboard.view', 'purchase.delete',
        'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.contas_pagar.pagar', 'financeiro.titulo.agrupar'], $empresa);
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->compradora->id, 'supplier');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    Lojas::entrar($this, $this->compradora);
    app(RegrasDaLoja::class)->definir($this->biz, 'parcelas_na_compra', true);

    $this->plano = fn (array $parcelas) => array_map(fn ($dias, $valor) => ['vencimento' => now()->addDays($dias)->toDateString(), 'valor' => $valor, 'forma_pagamento' => 'boleto'],
        array_keys($parcelas), $parcelas);
    $this->comprar = function (float $qtd, array $extra = []): int {
        $antes = (int) DB::table('transactions')->max('id');
        $this->resposta = $this->post('/purchases', Lojas::compra($this->peca, 0, $this->loc, $this->fornecedor, $qtd, $extra));

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->where('id', '>', $antes)->value('id');
    };
    $this->editar = function (int $compra, float $qtd, array $extra = []) {
        $dados = Lojas::compra($this->peca, 0, $this->loc, $this->fornecedor, $qtd, $extra);
        $dados['purchases'][0]['purchase_line_id'] = (int) DB::table('purchase_lines')->where('transaction_id', $compra)->value('id');

        return $this->put("/purchases/{$compra}", $dados);
    };
    /** [número da parcela => em aberto] das contas a pagar vivas da compra. */
    $this->abertos = fn (int $compra) => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'compra')->where('origem_id', $compra)
        ->where('status', '!=', 'cancelado')->orderByRaw('COALESCE(parcela_numero, 1)')->get()
        ->mapWithKeys(fn ($t) => [(int) ($t->parcela_numero ?? 1) => (float) $t->valor_aberto])->all();
    $this->titulo = fn (int $compra, int $n) => (int) DB::table('fin_titulos')->where('origem', 'compra')->where('origem_id', $compra)
        ->whereRaw('COALESCE(parcela_numero, 1) = ?', [$n])->value('id');
    $this->pagar = function (int $titulo, ?float $valor = null) {
        $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta VLOJ PC', 'account_number' => '1', 'created_by' => $this->compradora->id, 'created_at' => now(), 'updated_at' => now()]);
        $banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '1', 'carteira' => '1',
            'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Loja Fictícia', 'created_at' => now(), 'updated_at' => now()]);

        return $this->post("/financeiro/unificado/{$titulo}/baixar", ['valor_baixa' => $valor, 'conta_bancaria_id' => $banco]);
    };
    /** Segundo caminho: a conferência do dinheiro relê títulos, baixas e compras da empresa e não pode achar diferença nova. */
    $this->diferencas = fn () => array_intersect_key(app(ConferenciaDoDinheiro::class)->divergencias($this->biz, null, 0),
        array_flip(['titulo_diferente_da_venda', 'aberto_do_titulo', 'baixa_acima_do_titulo', 'recebido_duas_vezes']));
    $this->antes = ($this->diferencas)();
});

it('UC-VLOJ-145 · 100,00 em 30/60/90 vira três contas a pagar que somam o total; plano que não fecha recusa a compra', function () {
    $compra = ($this->comprar)(10, ['parcelas_compra' => ($this->plano)([30 => '33.33', 60 => '33.33', 90 => '33.34'])]);

    expect(($this->abertos)($compra))->toBe([1 => 33.33, 2 => 33.33, 3 => 33.34])->and(round(array_sum(($this->abertos)($compra)), 2))->toBe(100.0);
    expect(DB::table('fin_titulos')->where('origem', 'compra')->where('origem_id', $compra)->orderBy('vencimento')->get()
        ->map(fn ($t) => [$t->tipo, substr((string) $t->vencimento, 0, 10), (int) $t->cliente_id])->all())
        ->toBe(array_map(fn ($d) => ['pagar', now()->addDays($d)->toDateString(), $this->fornecedor], [30, 60, 90]));

    $saldo = EstoqueFixture::currentStock($this->peca, 0, $this->loc);
    expect(($this->comprar)(10, ['parcelas_compra' => ($this->plano)([30 => '50.00', 60 => '49.99'])]))->toBe(0);
    $this->resposta->assertSessionHasErrors('parcelas_compra');
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loc))->toBe($saldo); // nem estoque entrou
});

it('UC-VLOJ-146 · com a chave desligada a compra segue com uma conta a pagar só e a tela não recebe a seção', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'parcelas_na_compra', null);
    $compra = ($this->comprar)(10, ['parcelas_compra' => ($this->plano)([30 => '50.00', 60 => '50.00'])]);
    expect(($this->abertos)($compra))->toBe([1 => 100.0])->and(DB::table('sell_parcelas')->where('transaction_id', $compra)->count())->toBe(0);
    ($this->editar)($compra, 12, ['parcelas_compra' => ($this->plano)([30 => '60.00', 60 => '60.00'])]);
    expect(($this->abertos)($compra))->toBe([1 => 120.0]);

    $prop = function (string $rota) {
        $v = 'ausente';
        $this->get($rota)->assertOk()->assertInertia(function ($p) use (&$v) { $v = $p->toArray()['props']['parcelas_compra']; });

        return $v;
    };
    expect([$prop('/purchases/create'), $prop("/purchases/{$compra}/edit?v=2")])->toBe([null, null]);
    app(RegrasDaLoja::class)->definir($this->biz, 'parcelas_na_compra', true);
    expect($prop('/purchases/create'))->toBe(['plano' => [], 'tem_paga' => false, 'pago' => 0]);
    expect(app(\App\Services\Loja\ParcelasDaCompra::class)->props((int) $this->seededSupportClientTenant()->id))->toBeNull(); // [T0]
});

it('UC-VLOJ-147 · editar sem parcela paga refaz: total novo nas mesmas datas, plano novo, e sem parcelas', function () {
    $compra = ($this->comprar)(10, ['parcelas_compra' => ($this->plano)([30 => '33.33', 60 => '33.33', 90 => '33.34'])]);

    ($this->editar)($compra, 13)->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 43.33, 2 => 43.33, 3 => 43.34])->and(round(array_sum(($this->abertos)($compra)), 2))->toBe(130.0);

    ($this->editar)($compra, 13, ['parcelas_compra' => ($this->plano)([15 => '30.00', 45 => '100.00'])])->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 30.0, 2 => 100.0]);

    ($this->editar)($compra, 13, ['parcelas_compra' => ''])->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 130.0])->and(($this->diferencas)())->toBe($this->antes);
});

it('UC-VLOJ-148 · com parcela paga o plano e o total não mudam; o resto da compra ainda pode ser corrigido', function () {
    $compra = ($this->comprar)(10, ['parcelas_compra' => $plano = ($this->plano)([30 => '33.33', 60 => '33.33', 90 => '33.34'])]);
    ($this->pagar)(($this->titulo)($compra, 2))->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 33.33, 2 => 0.0, 3 => 33.34]);

    ($this->editar)($compra, 10, ['parcelas_compra' => ($this->plano)([30 => '50.00', 60 => '50.00'])])->assertSessionHasErrors('parcelas_compra');
    ($this->editar)($compra, 13)->assertSessionHasErrors('parcelas_compra');
    ($this->editar)($compra, 10, ['parcelas_compra' => ''])->assertSessionHasErrors('parcelas_compra');
    expect((float) DB::table('transactions')->where('id', $compra)->value('final_total'))->toBe(100.0);

    ($this->editar)($compra, 10, ['parcelas_compra' => $plano, 'additional_notes' => 'nota corrigida'])->assertSessionHasNoErrors();
    expect((string) DB::table('transactions')->where('id', $compra)->value('additional_notes'))->toBe('nota corrigida');
    expect(($this->abertos)($compra))->toBe([1 => 33.33, 2 => 0.0, 3 => 33.34])->and(($this->diferencas)())->toBe($this->antes);
});

it('UC-VLOJ-149 · devolução ao fornecedor agrupada com a 1ª parcela: as outras não mudam e nada é cobrado em dobro', function () {
    $compra = ($this->comprar)(10, ['parcelas_compra' => ($this->plano)([30 => '33.33', 60 => '33.33', 90 => '33.34'])]);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra)->value('id');
    config(['feature-flags.forced_on' => 'useV2ComprasDevolucoes', 'compras.devolucao_expedicao' => true, 'compras.devolucao_expedicao_business_ids' => [], 'fiscal.devolucao_compra' => false]);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/purchase-return/compra/{$compra}/concluir", ['itens' => [['purchase_line_id' => $linha, 'quantidade' => 3]], 'locais' => [(string) $linha => $this->loc], 'financeiro' => ['opcao' => 'abater']])->assertOk();
    $this->flushHeaders();
    $aReceber = DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->fornecedor)->where('tipo', 'receber')->sole();
    expect((float) $aReceber->valor_aberto)->toBe(30.0)->and(($this->abertos)($compra))->toBe([1 => 33.33, 2 => 33.33, 3 => 33.34]);

    $this->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [($this->titulo)($compra, 1), (int) $aReceber->id]])->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 0.0, 2 => 33.33, 3 => 33.34]);
    // Tudo o que a loja ainda deve a este fornecedor: 100 − 30 = 70, lendo todas as contas a pagar dele.
    expect(round((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->fornecedor)->where('tipo', 'pagar')
        ->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'), 2))->toBe(70.0)->and(($this->diferencas)())->toBe($this->antes);
    ($this->editar)($compra, 13)->assertSessionHas('status.success', 0); // com devolução e parcela quitada, o total não muda
});

/** Liga o limite de aprovação e devolve quem aprova, a situação de cada parcela viva e quem ficou anotado nela. */
function cpaLimite(object $t, float $limite = 50): array
{
    app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir($t->biz, 'alcada', true, (int) $t->compradora->id, ['limite' => $limite]);
    $vivas = fn (int $compra) => DB::table('fin_titulos')->where('business_id', $t->biz)->where('origem', 'compra')->where('origem_id', $compra)->where('status', '!=', 'cancelado')->orderByRaw('COALESCE(parcela_numero, 1)')->get();

    return [
        $t->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'financeiro.dashboard.view', 'financeiro.titulo.aprovar', 'financeiro.contas_pagar.view', 'financeiro.contas_pagar.pagar'], $t->seededTenant()),
        fn (int $compra) => $vivas($compra)->pluck('aprovacao_status')->all(),
        fn (int $compra) => $vivas($compra)->map(fn ($x) => array_values(array_diff(json_decode((string) $x->metadata, true)['aprovacao_mudada_por'] ?? [], [(int) $t->compradora->id])))->all(), // quem lançou já não aprova
        fn (int $compra, $quem) => $vivas($compra)->map(fn ($x) => app(\Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo::class)->aprovarComo($t->biz, (int) $x->id, $quem)['aprovado'])->all(),
    ];
}

it('UC-FUNI-45 · compra em parcelas com o limite: vale o total da compra, e salvar sem mudar o valor não anota ninguém nem derruba o sim', function () {
    [$chefe, $situacao, $anotados, $aprovar] = cpaLimite($this);
    $compra = ($this->comprar)(10, ['parcelas_compra' => $plano = ($this->plano)([30 => '33.33', 60 => '33.33', 90 => '33.34'])]);
    expect($situacao($compra))->toBe(['pendente', 'pendente', 'pendente'])->and($anotados($compra))->toBe([[], [], []]);
    foreach ([1, 2, 3] as $n) {
        ($this->pagar)(($this->titulo)($compra, $n));
    }
    expect(($this->abertos)($compra))->toBe([1 => 33.33, 2 => 33.33, 3 => 33.34]);

    // Outra pessoa corrige a nota da compra: valores iguais, ninguém fica anotado, antes e depois do sim.
    Lojas::entrar($this, $chefe);
    ($this->editar)($compra, 10, ['parcelas_compra' => $plano, 'additional_notes' => 'nota 1'])->assertSessionHasNoErrors();
    expect($situacao($compra))->toBe(['pendente', 'pendente', 'pendente'])->and($anotados($compra))->toBe([[], [], []]);
    expect($aprovar($compra, $chefe))->toBe([true, true, true]);
    ($this->editar)($compra, 10, ['parcelas_compra' => $plano, 'additional_notes' => 'nota 2'])->assertSessionHasNoErrors();
    expect((string) DB::table('transactions')->where('id', $compra)->value('additional_notes'))->toBe('nota 2')
        ->and($situacao($compra))->toBe(['aprovado', 'aprovado', 'aprovado'])->and($anotados($compra))->toBe([[], [], []]);

    // Aprovada, paga; e o pedaço de uma parcela aprovada não pede de novo.
    Lojas::entrar($this, $this->compradora);
    ($this->pagar)(($this->titulo)($compra, 2), 10.0)->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 33.33, 2 => 23.33, 3 => 33.34])->and(($this->diferencas)())->toBe($this->antes);
});

it('UC-FUNI-45 · mudou o valor da compra: todas as parcelas esperam outro sim, e quem mudou não aprova', function () {
    [$chefe, $situacao, $anotados, $aprovar] = cpaLimite($this);
    $outro = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar', 'access_all_locations'], $this->seededTenant());
    $compra = ($this->comprar)(10, ['parcelas_compra' => ($this->plano)([30 => '33.33', 60 => '33.33', 90 => '33.34'])]);
    expect($aprovar($compra, $chefe))->toBe([true, true, true]);

    Lojas::entrar($this, $chefe);
    ($this->editar)($compra, 13)->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 43.33, 2 => 43.33, 3 => 43.34])->and($situacao($compra))->toBe(['pendente', 'pendente', 'pendente'])
        ->and($anotados($compra))->toBe(array_fill(0, 3, [(int) $chefe->id]))
        ->and($aprovar($compra, $chefe))->toBe([false, false, false])->and($aprovar($compra, $outro))->toBe([true, true, true]);
});

it('UC-FUNI-45 · a compra que passa do limite pede para todas as parcelas; a que já existia antes do limite não muda ao salvar', function () {
    $plano = ($this->plano)([30 => '30.00', 60 => '30.00', 90 => '30.00']);
    $antiga = ($this->comprar)(9, ['parcelas_compra' => $plano]);
    [$chefe, $situacao, $anotados, $aprovar] = cpaLimite($this, 80);
    ($this->editar)($antiga, 9, ['parcelas_compra' => $plano, 'additional_notes' => 'nota'])->assertSessionHasNoErrors();
    expect($situacao($antiga))->toBe([null, null, null])->and($anotados($antiga))->toBe([[], [], []]);

    [$chefe, $situacao, $anotados, $aprovar] = cpaLimite($this, 100);
    $compra = ($this->comprar)(9, ['parcelas_compra' => $plano]);
    expect($situacao($compra))->toBe([null, null, null]);
    Lojas::entrar($this, $chefe);
    ($this->editar)($compra, 12, ['parcelas_compra' => ($this->plano)([30 => '30.00', 60 => '30.00', 90 => '30.00', 120 => '30.00'])])->assertSessionHasNoErrors();
    expect(($this->abertos)($compra))->toBe([1 => 30.0, 2 => 30.0, 3 => 30.0, 4 => 30.0])->and($situacao($compra))->toBe(array_fill(0, 4, 'pendente'))
        ->and($anotados($compra)[3])->toBe([(int) $chefe->id])->and($aprovar($compra, $chefe)[3])->toBeFalse();
});

it('UC-FUNI-44 · a compra em parcelas com entrada não muda sozinha o mês do que já foi pago', function () {
    $compra = ($this->comprar)(10, ['payment' => [['amount' => '10', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => '']],
        'parcelas_compra' => ($this->plano)([30 => '45.00', 60 => '45.00'])]);
    expect(($this->abertos)($compra))->toBe([1 => 45.0, 2 => 45.0]);
    $titulo = DB::table('fin_titulos')->find(($this->titulo)($compra, 1));
    expect((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->sum('valor_baixa'))->toBe(10.0)
        ->and((string) $titulo->metadata)->toContain('vencimento_do_plano')->not->toContain('recebido_vencia');
});
