<?php
// @covers-us US-COMVIS-081

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Tests\Support\EstoqueFixture;

/**
 * Sinal recebido e saldo a cobrar da OS. Contrato: `resources/js/Pages/ComunicacaoVisual/Ordem.casos.md` UC-CVSDO-01..05.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_recebimentos', ['saldo_da_os']);
    $this->os = $this->novaOs('instalacao', $this->cli = $this->cliente(null, 'Loja T')); // valor da OS: 1.000
    $this->pagar = fn (float $valor, array $x = [], ?int $os = null) => $this->api('POST', 'os/'.($os ?? $this->os).'/recebimentos', $x + ['valor' => $valor, 'forma' => 'cash']);
    $this->saldo = fn (?int $os = null) => $this->api('GET', 'os/'.($os ?? $this->os).'/saldo')->assertOk()->json('data');
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVSDO-01 [V0] o sinal sai do total e o que foi combinado depois entra: sobra o saldo certo', function () {
    ($this->pagar)(500, ['dia' => '2026-10-12'])->assertCreated();
    $this->por('comvis_os_mudancas', ['os_id' => $this->os, 'tipo' => 'extra_no_local', 'motivo' => 'Trocar disjuntor', 'responsavel' => 'cliente', 'valor_cobrar' => 120.35]);
    $this->por('comvis_os_mudancas', ['os_id' => $this->os, 'tipo' => 'instalacao_remarcada', 'motivo' => 'Chuva', 'responsavel' => 'clima', 'valor_cobrar' => 0]);
    $s = ($this->saldo)();
    // Conta à mão: 1000 + 120,35 − 500 = 620,35.
    expect([$s['total'], $s['a_mais'], $s['recebido'], $s['saldo']])->toBe(['1120.35', '120.35', '500.00', '620.35'])->and($s['recebimentos'][0]['dia'])->toBe('2026-10-12');
    ($this->pagar)(620.36)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '620,35'));
    ($this->pagar)(620.35)->assertCreated();
    expect(($this->saldo)()['saldo'])->toBe('0.00');
    ($this->pagar)(0.01)->assertStatus(422);
});

it('UC-CVSDO-02 registro por engano se desfaz, e valor, forma e dia são conferidos', function () {
    $id = ($this->pagar)(300)->assertCreated()->json('id');
    $this->api('POST', "recebimentos/{$id}/desfazer")->assertOk();
    $this->api('POST', "recebimentos/{$id}/desfazer")->assertNotFound();
    expect(($this->saldo)()['saldo'])->toBe('1000.00');
    ($this->pagar)(0)->assertStatus(422);
    ($this->pagar)(10, ['forma' => 'fiado'])->assertStatus(422);
    ($this->pagar)(10, ['dia' => '2026-10-21'])->assertStatus(422); // amanhã
    ($this->pagar)(10, ['dia' => 'ontem'])->assertStatus(422);
    ($this->pagar)(10, [], $this->novaOs('cancelada'))->assertStatus(422);
});

it('UC-CVSDO-03 obra instalada com saldo aparece no que precisa de atenção, com o texto pronto e sem o valor', function () {
    $avisos = fn () => collect(app(AtencaoDoDia::class)->comSaldo($this->biz->id))->filter(fn ($a) => str_ends_with((string) $a['link'], "/{$this->os}"))->values();
    $i = $this->novaInstalacao($this->os, [$this->user->id]);
    expect($avisos())->toHaveCount(0); // ainda não instalou
    DB::table('cv_instalacoes')->where('id', $i)->update(['status' => 'concluida', 'data_realizada' => '2026-10-19 11:00:00']);
    $a = $avisos()[0];
    expect($a['titulo'])->toContain('ainda tem saldo')->and($a['texto'])->toContain('acertar o saldo')->and(json_encode($a))->not->toContain('1000')->not->toContain('1.000');
    $volta = $this->novaInstalacao($this->os, [$this->user->id]); // falta a segunda ida: ainda não é hora de cobrar
    expect($avisos())->toHaveCount(0);
    DB::table('cv_instalacoes')->where('id', $volta)->update(['status' => 'cancelada']);
    ($this->pagar)(1000)->assertCreated();
    expect($avisos())->toHaveCount(0);
});

it('UC-CVATE-12 instalada ontem e ainda aberta: avisa para concluir; com outra ida pela frente, não', function () {
    $avisos = fn () => array_values(array_filter(app(AtencaoDoDia::class)->instaladasAbertas($this->biz->id, Carbon::today()), fn ($a) => str_ends_with((string) $a['link'], "/{$this->os}")));
    $i = $this->novaInstalacao($this->os, [$this->user->id], ['status' => 'concluida', 'data_realizada' => '2026-10-20 07:00:00']);
    expect($avisos())->toBe([]); // foi hoje
    DB::table('cv_instalacoes')->where('id', $i)->update(['data_realizada' => '2026-10-19 11:00:00']);
    expect($avisos()[0]['titulo'])->toContain('continua aberta');
    $this->novaInstalacao($this->os, [$this->user->id]);
    expect($avisos())->toBe([]);
});

it('UC-CVSDO-04 [V0] a OS que vira venda leva o sinal como pagamento, e só o saldo fica a receber', function () {
    EstoqueFixture::locationId($this->biz->id, '-CV');
    $p = fn () => EstoqueFixture::singleProduct($this->biz->id, false)->productId;
    foreach (['sku_material' => 'CVM-', 'sku_servico' => 'CVS-'] as $chave => $prefixo) {
        DB::table('products')->where('id', $p())->update(['sku' => $sku = $prefixo.strtoupper(bin2hex(random_bytes(4)))]);
        config(["comunicacao-visual.faturamento.{$chave}" => $sku]);
    }
    $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-10', 'contato_id' => $this->cli, 'custo_instalacao' => 200,
        'itens' => [['descricao' => 'Fachada', 'largura_m' => 4, 'altura_m' => 2, 'quantidade' => 1, 'preco_unitario_m2' => 100.05]]]), 'enviado');
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $orc->id); // 8 m² × 100,05 + 200 = 1.000,40
    ($this->pagar)(500.2, [], (int) $os->id)->assertCreated();
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida']);
    expect(fn () => app(OsViraVenda::class)->faturar($this->biz->id, (int) $os->id))->toThrow(DomainException::class); // a chave de faturamento é outra decisão
    config(['comunicacao-visual.faturamento.ligado' => true]);
    session(['business' => App\Business::findOrFail($this->biz->id)]); // como no login de verdade: a empresa inteira na sessão
    [$venda, $nova] = app(OsViraVenda::class)->faturar($this->biz->id, (int) $os->id);
    $t = DB::table('transactions')->where('id', $venda)->first();
    $pago = (float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount');
    expect([$nova, (float) $t->final_total, $t->payment_status, $pago, round((float) $t->final_total - $pago, 2)])->toBe([true, 1000.4, 'partial', 500.2, 500.2]);
    $s = ($this->saldo)((int) $os->id);
    expect([$s['faturada'], $s['saldo'], $s['recebimentos'][0]['na_venda']])->toBe([true, '500.20', true]);
    app(OsViraVenda::class)->faturar($this->biz->id, (int) $os->id); // de novo: a mesma venda e o mesmo pagamento
    expect(DB::table('transaction_payments')->where('transaction_id', $venda)->count())->toBe(1);
    ($this->pagar)(10, [], (int) $os->id)->assertStatus(422);
    $this->api('POST', "recebimentos/{$s['recebimentos'][0]['id']}/desfazer")->assertStatus(422);
});

it('UC-CVSDO-05 Tier 0, função desligada e quem não vê valor', function () {
    $alheia = $this->novaOs('instalacao', null, [], $this->outra->id);
    $this->api('GET', "os/{$alheia}/saldo")->assertNotFound();
    ($this->pagar)(10, [], $alheia)->assertNotFound();
    $r = $this->por('comvis_recebimentos', ['business_id' => $this->outra->id, 'os_id' => $alheia, 'valor' => 10, 'forma' => 'cash', 'recebido_em' => '2026-10-10']);
    $this->api('POST', "recebimentos/{$r}/desfazer")->assertNotFound();
    $this->como($this->usuarioComPermissoes(['comvis.os.view'], $this->biz), 'GET', "api/os/{$this->os}/saldo")->assertForbidden();
    $this->desligar('saldo_da_os');
    $this->api('GET', "os/{$this->os}/saldo")->assertNotFound();
    ($this->pagar)(10)->assertNotFound();
});
