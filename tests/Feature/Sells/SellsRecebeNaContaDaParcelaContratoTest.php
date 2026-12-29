<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Services\Sells\RecebimentoDaVenda;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Tests\Support\CenarioDoDinheiro;

/**
 * UC-V436 — o recebimento da venda cai na conta combinada na parcela, pelos dois botões da gaveta: "Adicionar"
 * (`POST /sells/{id}/quick-payment`) e "Receber" (`POST /financeiro/unificado/{id}/baixar`). Nenhum dos dois manda a conta.
 *
 * ⚠️ REGRA MESTRE de valor: o quanto não muda, muda ONDE entra. Cada cenário confere por dois caminhos: (a) a conta de cada
 * baixa, (b) o que entrou em cada conta no caixa (`fin_caixa_movimentos`), com o literal escrito à mão.
 * Venda de 80,00 em 26,67 (conta A) · 26,67 (conta B) · 26,66 (conta A); a primeira da empresa é outra, a "padrão".
 * UC-SH-30 e 31 (Sells/Index.casos.md), na mesma venda: quanto o campo Valor do "Receber" propõe. À mão: 26,67, depois
 * 26,67, depois 26,66; a soma do proposto (caminho a) e a das baixas gravadas (caminho b) dão os 80,00 da venda.
 * Tenant 98 (ADR 0358), numa transação desfeita no fim. Não roda local: lane sells-pest.yml (MySQL).
 *
 * @covers-us US-SELL-086
 * @covers-us US-SELL-084
 */
uses(DatabaseTransactions::class, CenarioDoDinheiro::class);

/** Conta bancária da empresa; devolve [id no Financeiro, id no núcleo]. */
function rcpConta(object $t, string $nome, ?int $biz = null, bool $boleto = false): array
{
    $biz ??= $t->biz;
    $nucleo = (int) DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => "RCP {$nome} ".uniqid(), 'account_number' => '1',
        'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);

    return [(int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $biz, 'account_id' => $nucleo, 'banco_codigo' => '001', 'agencia' => '1',
        'carteira' => '1', 'beneficiario_documento' => '0', 'beneficiario_razao_social' => "RCP {$nome}", 'ativo_para_boleto' => $boleto,
        'created_at' => now(), 'updated_at' => now()]), $nucleo];
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Financeiro usa schema MySQL.');
    }
    $this->prepararDinheiro();
    foreach (['sell.view', 'direct_sell.view'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        $this->eu->givePermissionTo($p);
    }
    rcpConta($this, 'padrão', null, true);
    // A primeira ativa para boleto, lida do banco: é onde tudo caía antes.
    $this->padrao = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->where('ativo_para_boleto', 1)
        ->whereNull('deleted_at')->orderBy('id')->value('id');
    [$this->a, $this->aNucleo] = rcpConta($this, 'A');
    [$this->b, $this->bNucleo] = rcpConta($this, 'B');
});

function rcpVenda(object $t, ?array $contas = null): Transaction
{
    $contas ??= [$t->a, $t->b, $t->a];
    $tx = $t->transacao('sell', 80.00);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '26.67', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto', 'conta_bancaria_id' => $contas[0]],
        ['valor' => '26.67', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto', 'conta_bancaria_id' => $contas[1]],
        ['valor' => '26.66', 'vencimento' => '2031-06-10', 'forma_pagamento' => 'boleto', 'conta_bancaria_id' => $contas[2]],
    ]);

    return $tx;
}

/** Todos os títulos da venda, com os pedaços que a baixa em partes separa. */
function rcpTitulos(Transaction $tx): array
{
    $ids = DB::table('fin_titulos')->where('business_id', $tx->business_id)->where('origem', 'venda')->where('origem_id', $tx->id)->pluck('id');

    return $ids->concat(DB::table('fin_titulos')->where('business_id', $tx->business_id)->whereIn('titulo_pai_id', $ids)->pluck('id'))->unique()->values()->all();
}

/** (a) [conta, centavos] de cada baixa da venda, na ordem. */
function rcpBaixas(Transaction $tx): array
{
    return DB::table('fin_titulo_baixas')->whereIn('titulo_id', rcpTitulos($tx))->orderBy('id')->get()
        ->map(fn ($b) => [(int) $b->conta_bancaria_id, (int) round((float) $b->valor_baixa * 100)])->all();
}

/** (b) o que entrou (menos o que saiu) em cada conta, em centavos, pelo caixa. */
function rcpCaixa(Transaction $tx): array
{
    $baixas = DB::table('fin_titulo_baixas')->whereIn('titulo_id', rcpTitulos($tx))->pluck('id');

    return DB::table('fin_caixa_movimentos')->where('origem_tipo', 'titulo_baixa')->whereIn('origem_id', $baixas)->orderBy('id')->get()
        ->groupBy('conta_bancaria_id')
        ->map(fn ($g) => (int) $g->sum(fn ($m) => ($m->tipo === 'saida' ? -1 : 1) * (int) round((float) $m->valor * 100)))->all();
}

function rcpAberto(Transaction $tx): int
{
    return (int) DB::table('fin_titulos')->whereIn('id', rcpTitulos($tx))->where('status', '!=', 'cancelado')->get()
        ->sum(fn ($t) => (int) round((float) $t->valor_aberto * 100));
}

function rcpAdicionar(object $t, Transaction $tx, float $valor, array $extra = []): void
{
    $t->como()->postJson("/sells/{$tx->id}/quick-payment", $extra + ['amount' => $valor, 'method' => 'bank_transfer'])->assertOk();
}

/** O botão "Receber": o título é o que a própria gaveta aponta, e o corpo é o que ela manda. */
function rcpReceber(object $t, Transaction $tx, string $valor, array $extra = [])
{
    $id = app(RecebimentoDaVenda::class)->recebivel((int) $tx->business_id, (int) $tx->id)['titulo_id'];

    return $t->baixarTitulo((int) $id, $extra + ['valor_baixa' => $valor]);
}

/** [centavos que a gaveta põe no campo Valor, parcela que ela mostra], pela mesma escolha do FaturarReceber.tsx. */
function rcpCampo(Transaction $tx): array
{
    $r = app(RecebimentoDaVenda::class)->recebivel((int) $tx->business_id, (int) $tx->id);

    return [(int) round(($r['valor_a_cobrar'] ?? $r['valor_aberto']) * 100),
        isset($r['parcela']) ? "{$r['parcela']['numero']} de {$r['parcela']['total']}" : null];
}

it('UC-V436 "Adicionar" recebe na conta da parcela, e a segunda parcela na conta dela', function () {
    $tx = rcpVenda($this);

    rcpAdicionar($this, $tx, 26.67);
    expect(rcpBaixas($tx))->toBe([[$this->a, 2667]]);

    // A 1ª está quitada: este entra no título da venda, mas quita a 2ª, que é da conta B.
    rcpAdicionar($this, $tx, 26.67);
    expect(rcpBaixas($tx))->toBe([[$this->a, 2667], [$this->b, 2667]])
        ->and(rcpCaixa($tx))->toBe([$this->a => 2667, $this->b => 2667])
        // À mão: 80,00 − 26,67 − 26,67 = 26,66.
        ->and(rcpAberto($tx))->toBe(2666);
});

it('UC-V436 "Receber" recebe na conta da parcela, inteira ou em parte', function () {
    $tx = rcpVenda($this);

    rcpReceber($this, $tx, '26.67')->assertSessionHas('success');
    rcpReceber($this, $tx, '10.00')->assertSessionHas('success'); // parte da 2ª

    expect(rcpBaixas($tx))->toBe([[$this->a, 2667], [$this->b, 1000]])
        // À mão: 80,00 − 26,67 − 10,00 = 43,33.
        ->and(rcpAberto($tx))->toBe(4333);
});

it('UC-V436 a conta escolhida na hora vale mais que a combinada', function () {
    $tx = rcpVenda($this);

    rcpAdicionar($this, $tx, 26.67, ['account_id' => $this->bNucleo]);
    rcpReceber($this, $tx, '26.67', ['conta_bancaria_id' => $this->a])->assertSessionHas('success');

    expect(rcpBaixas($tx))->toBe([[$this->b, 2667], [$this->a, 2667]])->and(rcpAberto($tx))->toBe(2666);
});

it('UC-V436 sem conta combinada, ou com a conta excluída, segue na primeira da empresa', function () {
    $semPlano = $this->transacao('sell', 80.00);
    rcpAdicionar($this, $semPlano, 30.00);
    rcpReceber($this, $semPlano, '20.00')->assertSessionHas('success');

    $semConta = rcpVenda($this, [null, null, null]);
    rcpAdicionar($this, $semConta, 26.67);

    $excluida = rcpVenda($this);
    DB::table('fin_contas_bancarias')->where('id', $this->a)->update(['deleted_at' => now()]);
    rcpAdicionar($this, $excluida, 26.67);

    expect(rcpBaixas($semPlano))->toBe([[$this->padrao, 3000], [$this->padrao, 2000]])->and(rcpAberto($semPlano))->toBe(3000)
        ->and(rcpBaixas($semConta))->toBe([[$this->padrao, 2667]])
        ->and(rcpBaixas($excluida))->toBe([[$this->padrao, 2667]]);
});

it('UC-V436 o que o banco avisou não muda de conta, e o troco sai de onde o pagamento entrou', function () {
    $pagar = fn (Transaction $tx, float $valor, array $extra = []) => TransactionPayment::create($extra + ['transaction_id' => $tx->id,
        'business_id' => $tx->business_id, 'amount' => $valor, 'method' => 'cash', 'paid_on' => now()->toDateTimeString(), 'created_by' => $this->eu->id]);

    $banco = rcpVenda($this);
    $pagar($banco, 26.67, ['method' => 'bank_transfer', 'transaction_no' => 'PG-COB-999999']);
    expect(rcpBaixas($banco))->toBe([[$this->padrao, 2667]]);

    // 30,00 em dinheiro e 3,33 de troco: ficam 26,67, tudo na conta A, mesmo com a 1ª já quitada quando o troco chega.
    $troco = rcpVenda($this);
    $pagar($troco, 30.00);
    $pagar($troco, 3.33, ['is_return' => 1]);
    expect(rcpBaixas($troco))->toBe([[$this->a, 3000], [$this->a, -333]])
        ->and(rcpCaixa($troco))->toBe([$this->a => 2667])
        ->and(rcpAberto($troco))->toBe(5333); // 80,00 − 26,67
});

it('UC-V436 excluir o recebimento devolve o dinheiro à mesma conta e a parcela volta a receber', function () {
    $tx = rcpVenda($this);
    rcpAdicionar($this, $tx, 26.67);
    TransactionPayment::where('transaction_id', $tx->id)->firstOrFail()->delete();

    expect(rcpBaixas($tx))->toBe([[$this->a, 2667], [$this->a, -2667]])->and(rcpAberto($tx))->toBe(8000);
});

it('UC-V436 conta da parcela reservada a outra pessoa: "Receber" recusa, em vez de lançar em outra conta', function () {
    $tx = rcpVenda($this);
    $dona = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'por_conta', true, $this->eu->id, ['contas' => [$this->aNucleo => [$dona->id]]]);

    rcpReceber($this, $tx, '26.67')->assertSessionHas('error');

    expect(rcpBaixas($tx))->toBe([])->and(rcpAberto($tx))->toBe(8000);
});

it('UC-V436 [T0] conta de outra empresa no título não recebe o dinheiro', function () {
    [$alheia] = rcpConta($this, 'vizinha', (int) $this->seededSupportClientTenant()->id);
    $tx = $this->transacao('sell', 80.00);
    DB::table('fin_titulos')->where('id', $this->tituloDe($tx)->id)->update(['conta_bancaria_id' => $alheia]);

    rcpAdicionar($this, $tx, 30.00);
    rcpReceber($this, $tx, '20.00')->assertSessionHas('success');

    expect(rcpBaixas($tx))->toBe([[$this->padrao, 3000], [$this->padrao, 2000]]);
});

it('UC-SH-30 o campo propõe a parcela da vez, e cada "Receber" grava o que estava proposto', function (bool $crediario) {
    app(RegrasDaLoja::class)->definir($this->biz, 'crediario', $crediario ?: null);
    $tx = rcpVenda($this);

    $propostos = [];
    foreach (['1 de 3', '2 de 3', '3 de 3'] as $parcela) {
        [$centavos, $qual] = rcpCampo($tx);
        expect($qual)->toBe($parcela);
        $propostos[] = $centavos;
        rcpReceber($this, $tx, sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100))->assertSessionHas('success');
    }

    expect($propostos)->toBe([2667, 2667, 2666])->and(array_sum($propostos))->toBe(8000)
        // Segundo caminho: as baixas que o Financeiro gravou.
        ->and(array_column(rcpBaixas($tx), 1))->toBe([2667, 2667, 2666])->and(rcpAberto($tx))->toBe(0)
        ->and(app(RecebimentoDaVenda::class)->recebivel($this->biz, (int) $tx->id)['situacao'])->toBe('recebido');
})->with(['sem a chave crediario' => false, 'com a chave crediario' => true]);

it('UC-SH-30 parcela recebida em parte propõe o que falta dela, e venda sem parcelas segue propondo o aberto inteiro', function () {
    $tx = rcpVenda($this);
    rcpReceber($this, $tx, '10.00')->assertSessionHas('success');
    expect(rcpCampo($tx))->toBe([1667, '1 de 3'])->and(rcpAberto($tx))->toBe(7000); // 26,67 − 10,00 e 80,00 − 10,00

    $semParcelas = $this->transacao('sell', 80.00);
    expect(rcpCampo($semParcelas))->toBe([8000, null]);
    rcpReceber($this, $semParcelas, '30.00')->assertSessionHas('success');
    expect(rcpCampo($semParcelas))->toBe([5000, null]);
});

it('UC-SH-30 a parcela vencida leva a multa e os juros da loja, só com a chave deles ligada', function () {
    $tx = rcpVenda($this);
    DB::table('fin_titulos')->where('id', $this->tituloDe($tx)->id)->update(['vencimento' => now()->subDays(30)->toDateString()]);
    expect(rcpCampo($tx))->toBe([2667, '1 de 3']);

    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $regra => $v) {
        app(RegrasDaLoja::class)->definir($this->biz, $regra, $v);
    }
    // À mão: 26,67 × 2% = 0,53 de multa; 26,67 × 8% × 30/30 = 2,13 de juros; 26,67 + 0,53 + 2,13 = 29,33.
    expect(rcpCampo($tx))->toBe([2933, '1 de 3']);
    rcpReceber($this, $tx, '29.33')->assertSessionHas('success');
    $b = DB::table('fin_titulo_baixas')->whereIn('titulo_id', rcpTitulos($tx))->first();
    expect([(float) $b->valor_baixa, (float) $b->multa, (float) $b->juros])->toBe([26.67, 0.53, 2.13])
        ->and(rcpAberto($tx))->toBe(5333)->and(rcpCampo($tx))->toBe([2667, '2 de 3']);
});

it('UC-SH-31 o Financeiro grava só a parcela quando chega valor maior: é por isso que a gaveta trava antes', function () {
    $tx = rcpVenda($this);
    rcpReceber($this, $tx, '80.00')->assertSessionHas('success');

    expect(rcpBaixas($tx))->toBe([[$this->a, 2667]])->and(rcpAberto($tx))->toBe(5333)->and(rcpCampo($tx))->toBe([2667, '2 de 3']);
});
