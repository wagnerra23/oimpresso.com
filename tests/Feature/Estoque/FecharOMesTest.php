<?php

declare(strict_types=1);

use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\VendaNaoCancelavelException;
use App\Services\Suprimentos\FechamentoMensal;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * A própria empresa fecha o mês do estoque (US-ESTOQUE-080): vê o que falta, fecha uma vez, reabre com motivo.
 *
 * @covers-us US-ESTOQUE-080
 */
uses(DatabaseTransactions::class);

const FM_ONDE = 'custos/fechamento';
const FM_LANCAR = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'purchase.payments', 'sell.create', 'sell.update', 'sell.delete', 'direct_sell.access', 'access_sell_return', 'view_purchase_price', 'superadmin'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->fechamento = app(FechamentoMensal::class);
    $this->inicio = now()->startOfMonth()->subMonth();
    $this->mes = $this->inicio->format('Y-m');
    $this->fim = (int) $this->inicio->copy()->endOfMonth()->format('Ymd');
    $this->dia25 = $this->inicio->copy()->day(25)->setTime(10, 0);
    // Fecha com a lista que a própria tela mostra, como a pessoa faz.
    $this->fechar = function (string $mes, bool $ciente = true) {
        $linha = collect(Painel::pagina($this, FM_ONDE)['linhas'])->firstWhere('id', $mes);

        return Painel::agir($this, FM_ONDE, $mes, 'fechar', ['pendencias' => $linha['valores']['fechar']['pendencias'] ?? [], 'ciente' => $ciente]);
    };
    $this->gravados = fn (int $empresa = S::BIZ) => DB::table('estoque_fechamentos')->where('business_id', $empresa)->count();
});

it('UC-SUPRI-220 · desligado, a tela não existe e nada é recusado; desligar depois solta o que a empresa fechou', function () {
    $quem = S::entrar($this, [...FM_LANCAR, 'estoque.fechar_mes', 'estoque.reabrir_mes']);
    $local = S::local();
    $p = S::produtoComSaldo($local, 10);
    $this->get('/suprimentos/'.FM_ONDE)->assertNotFound();
    Painel::agir($this, FM_ONDE, $this->mes, 'fechar', ['ciente' => true])->assertNotFound();
    expect(($this->gravados)())->toBe(0)->and($this->fechamento->vigente(S::BIZ))->toBeNull();

    Painel::ligar('fechar_o_mes');
    $this->fechamento->fechar(S::BIZ, $this->mes, $quem->id);
    expect($this->fechamento->vigente(S::BIZ))->toBe($this->fim);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'fechar_o_mes', null);
    expect($this->fechamento->vigente(S::BIZ))->toBeNull();
    $this->post('/stock-adjustments', S::ajuste($local, $p, '1', ['transaction_date' => $this->dia25->format('Y-m-d H:i')]))->assertSessionHasNoErrors();
    expect(S::saldo($p, $local))->toBe(9.0);
});

it('UC-SUPRI-220 · sem permissão a rota recusa, quem só fecha não reabre, e quem só vê uma filial não fecha', function () {
    Painel::ligar('fechar_o_mes', 'estoque_na_contabilidade');
    S::entrar($this, FM_LANCAR);
    $this->get('/suprimentos/'.FM_ONDE)->assertNotFound();
    Painel::agir($this, FM_ONDE, $this->mes, 'fechar', ['ciente' => true])->assertNotFound();

    S::entrar($this, ['estoque.reabrir_mes']);
    Painel::agir($this, FM_ONDE, $this->mes, 'fechar', ['ciente' => true])->assertForbidden();
    S::entrar($this, ['estoque.fechar_mes'], [S::local()]);
    Painel::agir($this, FM_ONDE, $this->mes, 'fechar', ['ciente' => true])->assertUnprocessable();
    expect(($this->gravados)())->toBe(0);

    S::entrar($this, ['estoque.fechar_mes']);
    ($this->fechar)($this->mes)->assertOk();
    expect(Painel::linhas($this, FM_ONDE)[$this->mes]['acoes'])->toBe([]);
    Painel::agir($this, FM_ONDE, $this->mes, 'reabrir', ['motivo' => 'Quero mudar'])->assertForbidden();
    expect(($this->gravados)())->toBe(1)->and($this->fechamento->vigente(S::BIZ))->toBe($this->fim);
});

it('UC-SUPRI-220 · o mês fechado por uma empresa não fecha o da outra', function () {
    S::entrar($this, ['estoque.fechar_mes']);
    app(RegrasDeSuprimentos::class)->definir(S::VIZINHA, 'fechar_o_mes', true);
    Painel::ligar('fechar_o_mes');
    $this->fechamento->fechar(S::VIZINHA, $this->mes, EstoqueFixture::userId(S::VIZINHA));
    expect($this->fechamento->vigente(S::BIZ))->toBeNull()->and(Painel::linhas($this, FM_ONDE)[$this->mes])->toMatchArray(['situacao' => ['Aberto', 'neutral'], 'historico' => 'nada registrado']);
    ($this->fechar)($this->mes)->assertOk();
    expect(($this->gravados)(S::VIZINHA))->toBe(1)->and(($this->gravados)())->toBe(1);
});

it('UC-SUPRI-221 · antes de fechar a tela mostra o que falta, e só fecha com pendência se a pessoa confirmar o que viu', function () {
    S::entrar($this, ['estoque.fechar_mes', 'view_purchase_price']);
    Painel::ligar('fechar_o_mes');
    $local = S::local();
    $antes = Painel::linhas($this, FM_ONDE)[$this->mes]['pendente'];
    $n = fn (string $texto, string $padrao) => preg_match($padrao, $texto, $m) === 1 ? (int) $m[1] : 0;
    foreach (['purchase' => 'pending', 'sell' => 'draft'] as $tipo => $situacao) {
        Transaction::create(['business_id' => S::BIZ, 'location_id' => $local, 'type' => $tipo, 'status' => $situacao, 'payment_status' => 'due', 'transaction_date' => $this->dia25, 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId(S::BIZ)]);
    }
    DB::table('estoque_contagens')->insert(['business_id' => S::BIZ, 'location_id' => $local, 'status' => 'aberta', 'aberta_por' => EstoqueFixture::userId(S::BIZ), 'aberta_em' => $this->dia25, 'created_at' => $this->dia25, 'updated_at' => $this->dia25]);
    $depois = Painel::linhas($this, FM_ONDE)[$this->mes]['pendente'];
    foreach (['/(\d+) compras? ainda/', '/(\d+) vendas? em rascunho/', '/(\d+) contage(?:m|ns) de estoque/'] as $padrao) {
        expect($n($depois, $padrao) - $n($antes, $padrao))->toBe(1, $padrao);
    }

    ($this->fechar)($this->mes, false)->assertUnprocessable()->assertJsonPath('message', 'Este mês ainda tem pendência. Resolva, ou marque que quer fechar mesmo assim.');
    // Quem não viu a lista não confirma por ela.
    expect(Painel::agir($this, FM_ONDE, $this->mes, 'fechar', ['pendencias' => [], 'ciente' => true])->assertUnprocessable()->json('message'))->toContain('mudou');
    expect(($this->gravados)())->toBe(0);
    ($this->fechar)($this->mes)->assertOk();
    // O que ficou para trás fica guardado com o fechamento.
    expect(json_decode((string) DB::table('estoque_fechamentos')->where('business_id', S::BIZ)->value('pendencias'), true))->toBe(explode('; ', $depois))
        ->and(Painel::linhas($this, FM_ONDE)[$this->mes])->toMatchArray(['situacao' => ['Fechado', 'success'], 'pendente' => $depois]);
});

it('UC-SUPRI-222 · estoque de 50.000 e contador com 48.500: a tela mostra 1.500 e pede a explicação antes de fechar', function () {
    S::entrar($this, ['estoque.fechar_mes', 'view_purchase_price', 'purchase.update']);
    Painel::ligar('fechar_o_mes', 'estoque_na_contabilidade');
    expect(Painel::linhas($this, FM_ONDE)[$this->mes]['pendente'])->toContain('O saldo do contador não foi informado');
    $local = S::local();
    $antes = (float) app(App\Services\Estoque\ConsultasDeEstoque::class)->naData(S::BIZ, null, $this->inicio->copy()->endOfMonth()->toDateString())->sum('valor');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($p, $local, 500, 100, [], (int) $this->inicio->copy()->addDays(3)->diffInDays(now()));
    EstoqueFixture::setStock($p, 0, $local, 500); // 500 × 100 = 50.000
    Painel::gravar($this, 'custos/contabilidade', ['mes' => $this->mes, 'valor' => round($antes + 48500, 2)])->assertOk();

    // Dois caminhos: a tela do contador e a lista do fechamento.
    $conta = Painel::linhas($this, 'custos/contabilidade');
    expect(array_values($conta)[0]['diferenca'])->toEqual(1500)->and(Painel::linhas($this, FM_ONDE)[$this->mes]['pendente'])->toContain('diferença de ', '1.500,00');
    Painel::agir($this, 'custos/contabilidade', array_key_first($conta), 'explicar', ['explicacao' => 'Nota lançada depois'])->assertOk();
    expect(Painel::linhas($this, FM_ONDE)[$this->mes]['pendente'])->not->toContain('contador');
});

it('UC-SUPRI-223 · com o mês fechado: ajuste do dia 25 recusado, de hoje entra; mudar a compra e cancelar a venda recusados; pagar e devolver hoje entram', function () {
    S::entrar($this, [...FM_LANCAR, 'estoque.fechar_mes']);
    Painel::ligar('fechar_o_mes');
    $local = S::local();
    $forn = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, $forn, [S::item($p, '10')], '100', ['transaction_date' => $this->dia25->format('Y-m-d H:i')]);
    $venda = EstoqueFixture::saleWithLine($p, 0, $local, 2.0);
    DB::table('transactions')->where('id', $venda['transaction_id'])->update(['transaction_date' => $this->dia25]);
    EstoqueFixture::setStock($p, 0, $local, 8);
    ($this->fechar)($this->mes)->assertOk();
    $motivo = 'está fechado';
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    $this->post('/stock-adjustments', S::ajuste($local, $p, '1', ['transaction_date' => $this->dia25->format('Y-m-d H:i')]))->assertSessionHasErrors('transaction_date');
    $this->post('/purchases', S::compra($local, $forn, [S::item($p, '1')], '10', ['transaction_date' => $this->dia25->format('Y-m-d H:i')]))->assertSessionHasErrors('transaction_date');
    $this->put("/purchases/{$compra->id}", S::compra($local, $forn, [S::item($p, '10', '12')], '120'))->assertSessionHasErrors('transaction_date');
    expect($this->delete("/purchases/{$compra->id}", [], $ajax)->json('msg'))->toContain($motivo)
        ->and($this->delete("/pos/{$venda['transaction_id']}", [], $ajax)->json('msg'))->toContain($motivo)
        ->and(fn () => DB::transaction(fn () => app(CancelamentoDaVenda::class)->aplicar(S::BIZ, (int) $venda['transaction_id'], 'desistiu')))->toThrow(VendaNaoCancelavelException::class, 'registre a devolução com a data de hoje');
    expect(S::saldo($p, $local))->toBe(8.0)->and((float) DB::table('transactions')->where('id', $compra->id)->value('final_total'))->toBe(100.0)
        ->and(DB::table('transactions')->where('id', $venda['transaction_id'])->value('status'))->toBe('final');

    $this->post('/stock-adjustments', S::ajuste($local, $p, '1'))->assertSessionHasNoErrors();
    expect(S::saldo($p, $local))->toBe(7.0);
    $this->post('/payments', ['transaction_id' => $compra->id, 'amount' => '100,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    expect(DB::table('transactions')->where('id', $compra->id)->value('payment_status'))->toBe('paid');
    app(App\Utils\TransactionUtil::class)->addSellReturn(['transaction_id' => $venda['transaction_id'], 'discount_type' => 'fixed', 'discount_amount' => 0,
        'products' => [['sell_line_id' => $venda['sell_line_id'], 'quantity' => 2.0, 'unit_price_inc_tax' => 20.0]]], S::BIZ, (int) auth()->id(), false);
    expect(S::saldo($p, $local))->toBe(9.0);
});

it('UC-SUPRI-224 · não fecha o mês corrente nem futuro, e fechar de novo grava uma vez só', function () {
    $quem = S::entrar($this, ['estoque.fechar_mes']);
    Painel::ligar('fechar_o_mes');
    foreach ([now()->format('Y-m'), now()->startOfMonth()->addMonth()->format('Y-m')] as $cedo) {
        expect(Painel::agir($this, FM_ONDE, $cedo, 'fechar', ['ciente' => true])->assertUnprocessable()->json('message'))->toContain('ainda não terminou');
    }
    foreach (['2026-13', 'abc', '1990-01'] as $ruim) {
        Painel::agir($this, FM_ONDE, $ruim, 'fechar', ['ciente' => true])->assertUnprocessable();
    }
    expect(($this->gravados)())->toBe(0);
    ($this->fechar)($this->mes)->assertOk();
    ($this->fechar)($this->mes);
    // A segunda pessoa, que já tinha passado pela tela.
    expect(fn () => $this->fechamento->fechar(S::BIZ, $this->mes, $quem->id))->toThrow(DomainException::class, 'já está fechado');
    // O anterior fechou junto: também não grava de novo.
    expect(fn () => $this->fechamento->fechar(S::BIZ, $this->inicio->copy()->subMonth()->format('Y-m'), $quem->id))->toThrow(DomainException::class, 'já está fechado')
        ->and(($this->gravados)())->toBe(1);
});

it('UC-SUPRI-225 · reabrir pede motivo, solta o mês e os seguintes, guarda quem e por quê, e o histórico não se apaga', function () {
    S::entrar($this, ['estoque.fechar_mes']);
    Painel::ligar('fechar_o_mes');
    ($this->fechar)($this->mes)->assertOk();
    $anterior = $this->inicio->copy()->subMonth()->format('Y-m');

    $quem = S::entrar($this, ['estoque.reabrir_mes']);
    foreach (['', '   ', 'x'] as $vazio) {
        Painel::agir($this, FM_ONDE, $this->mes, 'reabrir', ['motivo' => $vazio])->assertUnprocessable();
    }
    Painel::agir($this, FM_ONDE, $this->mes, 'reabrir', ['motivo' => 'Nota do fornecedor chegou atrasada'])->assertOk();
    Painel::agir($this, FM_ONDE, $this->mes, 'reabrir', ['motivo' => 'Nota do fornecedor de novo'])->assertUnprocessable();

    expect(($this->gravados)())->toBe(2)->and($this->fechamento->vigente(S::BIZ))->toBe(FechamentoMensal::fim($anterior));
    $l = Painel::linhas($this, FM_ONDE);
    expect($l[$this->mes]['situacao'][0])->toBe('Aberto')->and($l[$anterior]['situacao'][0])->toBe('Fechado')
        ->and($l[$this->mes]['historico'])->toContain('fechou')->toContain('reabriu: Nota do fornecedor chegou atrasada');
    $ultima = DB::table('estoque_fechamentos')->where('business_id', S::BIZ)->orderByDesc('id')->first();
    expect((int) $ultima->created_by)->toBe($quem->id)->and($ultima->created_at)->not->toBeNull()->and($ultima->acao)->toBe('reabriu');
    expect(fn () => DB::table('estoque_fechamentos')->where('id', $ultima->id)->update(['motivo' => 'outro']))->toThrow(QueryException::class, 'so cresce')
        ->and(fn () => DB::table('estoque_fechamentos')->where('id', $ultima->id)->delete())->toThrow(QueryException::class, 'so cresce');
});

it('UC-SUPRI-226 · a data da plataforma continua valendo, e a empresa não a afrouxa', function () {
    S::entrar($this, ['estoque.fechar_mes', 'estoque.reabrir_mes']);
    Painel::ligar('fechar_o_mes');
    $regras = app(RegrasDeSuprimentos::class);
    ($this->fechar)($this->mes)->assertOk();
    $regras->definir(S::BIZ, 'periodo_fechado_ate', $this->fim);
    expect(Painel::linhas($this, FM_ONDE)[$this->mes])->toMatchArray(['situacao' => ['Fechado pela plataforma', 'success'], 'acoes' => []]);
    expect(Painel::agir($this, FM_ONDE, $this->mes, 'reabrir', ['motivo' => 'Quero lançar uma nota'])->assertUnprocessable()->json('message'))->toContain('equipe da plataforma');
    expect($this->fechamento->vigente(S::BIZ))->toBe($this->fim)->and($regras->valor(S::BIZ, 'periodo_fechado_ate'))->toBe($this->fim);

    // Data da plataforma menor que a da empresa: vale a da empresa, e reabrir volta só até a da plataforma.
    $meio = (int) $this->inicio->copy()->day(15)->format('Ymd');
    $regras->definir(S::BIZ, 'periodo_fechado_ate', $meio);
    expect($this->fechamento->vigente(S::BIZ))->toBe($this->fim);
    Painel::agir($this, FM_ONDE, $this->mes, 'reabrir', ['motivo' => 'Quero lançar uma nota'])->assertOk();
    expect($this->fechamento->vigente(S::BIZ))->toBe($meio)->and(Painel::linhas($this, FM_ONDE)[$this->mes]['situacao'][1])->toBe('warning');
});
