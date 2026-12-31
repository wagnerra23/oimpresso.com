<?php
// @covers-us US-COMVIS-081

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\MudancasDaFicha;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Tests\Support\EstoqueFixture;

/**
 * Sinal recebido e saldo a cobrar da OS. Contrato: `resources/js/Pages/ComunicacaoVisual/Ordem.casos.md` UC-CVSDO-01..05, 09 a 15, UC-CVFIC-04, 06 a 09.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_recebimentos', ['saldo_da_os']);
    $this->os = $this->novaOs('instalacao', $this->cli = $this->cliente(null, 'Loja T')); // valor da OS: 1.000
    $this->pagar = fn (float $valor, array $x = [], ?int $os = null) => $this->api('POST', 'os/'.($os ?? $this->os).'/recebimentos', $x + ['valor' => $valor, 'forma' => 'cash']);
    // Teste de outro módulo no mesmo banco pode deixar título gravado: aqui só conta o que nasce neste teste.
    [$this->titulosAntes, $this->baixasAntes] = [(int) DB::table('fin_titulos')->max('id'), (int) DB::table('fin_titulo_baixas')->max('id')];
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
    expect([$s['faturada'], $s['saldo'], $s['recebimentos'][0]['na_venda']])->toBe([true, '500.20', '500.20']);
    app(OsViraVenda::class)->faturar($this->biz->id, (int) $os->id); // de novo: a mesma venda e o mesmo pagamento
    expect(DB::table('transaction_payments')->where('transaction_id', $venda)->count())->toBe(1);
    ($this->pagar)(10, [], (int) $os->id)->assertStatus(422);
    $this->api('POST', "recebimentos/{$s['recebimentos'][0]['id']}/desfazer")->assertStatus(422);
});

it('UC-CVSDO-09 [V0] cancelar a OS com sinal pago mostra o que sobra para devolver, e avisa até devolver', function () {
    $this->ligar('cancelar_os');
    $avisos = fn () => collect(app(AtencaoDoDia::class)->canceladas($this->biz->id))->filter(fn ($a) => str_ends_with((string) $a['link'], "/{$this->os}"))->pluck('tipo')->all();
    $devolver = fn (float $v) => $this->api('POST', "os/{$this->os}/devolucoes", ['valor' => $v, 'forma' => 'cash']);
    $sinal = ($this->pagar)(500)->json('id');
    $devolver(10)->assertStatus(422); // OS viva, nada sobrando
    $this->por('comvis_os_mudancas', ['os_id' => $this->os, 'tipo' => 'extra_no_local', 'motivo' => 'Trocar disjuntor', 'responsavel' => 'cliente', 'valor_cobrar' => 60]); // não chegou a ser feito
    expect($this->api('GET', "os/{$this->os}/cancelamento")->assertOk()->json('recebido'))->toBe('500.00');
    $this->api('POST', "os/{$this->os}/cancelar", ['motivo' => 'Cliente desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 120])->assertSuccessful();
    $s = ($this->saldo)(); // Conta à mão: 500 − 120 = 380 a devolver.
    expect([$s['cancelada'], $s['total'], $s['recebido'], $s['saldo'], $s['devolver']])->toBe([true, '120.00', '500.00', '-380.00', '380.00'])->and($avisos())->toBe(['a_devolver']);
    $devolver(380.01)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '380,00'));
    $volta = $devolver(380)->assertCreated()->json('id');
    expect(($this->saldo)()['devolver'])->toBe('0.00')->and($avisos())->toBe([]);
    $this->api('POST', "recebimentos/{$sinal}/desfazer")->assertStatus(422); // já foi devolvido em parte
    $this->api('POST', "recebimentos/{$volta}/desfazer")->assertOk();
    expect(($this->saldo)()['devolver'])->toBe('380.00');
    $alheia = $this->novaOs('cancelada', null, [], $this->outra->id);
    $this->api('POST', "os/{$alheia}/devolucoes", ['valor' => 1, 'forma' => 'cash'])->assertNotFound();
});

it('UC-CVSDO-10 [V0] cancelada com valor a cobrar maior que o sinal: falta receber só a diferença', function () {
    $this->ligar('cancelar_os');
    ($this->pagar)(100)->assertCreated();
    $this->api('POST', "os/{$this->os}/cancelar", ['motivo' => 'Cliente desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 250.4])->assertSuccessful();
    expect(($this->saldo)()['saldo'])->toBe('150.40')->and(collect(app(AtencaoDoDia::class)->canceladas($this->biz->id))->firstWhere('link', "/comunicacao-visual/ordens/{$this->os}")['tipo'])->toBe('saldo_a_cobrar');
    ($this->pagar)(150.41)->assertStatus(422);
    ($this->pagar)(150.4)->assertCreated();
    expect(array_filter(app(AtencaoDoDia::class)->canceladas($this->biz->id), fn ($a) => str_ends_with((string) $a['link'], "/{$this->os}")))->toBe([]);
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

it('UC-CVSDO-11 as formas de receber começam pelo Pix e só trazem as que a empresa nomeou', function () {
    DB::table('business')->where('id', $this->biz->id)->update(['custom_labels' => null]);
    $formas = ($this->saldo)()['formas'];
    expect(array_key_first($formas))->toBe('custom_pay_1')->and($formas['custom_pay_1'])->toBe('Pix')
        ->and(array_filter(array_keys($formas), fn ($c) => str_starts_with($c, 'custom_pay_')))->toBe(['custom_pay_1'])
        ->and(implode(' ', $formas))->not->toContain('personalizado');
    DB::table('business')->where('id', $this->biz->id)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_1' => 'Pix da loja', 'custom_pay_3' => 'Permuta']])]);
    expect(($this->saldo)()['formas'])->toMatchArray(['custom_pay_1' => 'Pix da loja', 'custom_pay_3' => 'Permuta'])->not->toHaveKey('custom_pay_2');
    ($this->pagar)(10, ['forma' => 'custom_pay_1'])->assertCreated();
    ($this->pagar)(10, ['forma' => 'custom_pay_2'])->assertStatus(422);
});

it('UC-CVSDO-12 [V0] [T0] só a empresa que ligou "OS concluída vira venda" fatura, com os dois produtos já criados', function () {
    EstoqueFixture::locationId($this->biz->id, '-CV');
    foreach (['sku_material' => 'CVM-', 'sku_servico' => 'CVS-'] as $chave => $prefixo) {
        config(["comunicacao-visual.faturamento.{$chave}" => $prefixo.strtoupper(bin2hex(random_bytes(4)))]);
    }
    $novaOsAprovada = function () {
        $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-10', 'contato_id' => $this->cli, 'custo_instalacao' => 350,
            'itens' => [['descricao' => 'Painel', 'largura_m' => 4, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 300]]]), 'enviado');

        return app(OrcamentoViraOs::class)->aprovar($this->biz->id, $orc->id)[0]; // 4 m² × 300 + 350 = 1.550
    };
    $antes = $novaOsAprovada();
    $antes->update(['status_etapa' => 'concluida']);
    expect($antes->fresh()->transaction_id)->toBeNull(); // sem a função ligada na empresa, a OS entregue não vira venda

    app(RecursosDaGrafica::class)->definir($this->biz->id, 'faturar_os', true, null);
    expect(OsViraVenda::ligado($this->biz->id))->toBeTrue()->and(OsViraVenda::ligado($this->outra->id))->toBeFalse();
    $os = $novaOsAprovada();
    ($this->pagar)(1550, ['forma' => 'custom_pay_1'], (int) $os->id)->assertCreated();
    session(['business' => App\Business::findOrFail($this->biz->id)]); // como no login de verdade: a empresa inteira na sessão
    $os->update(['status_etapa' => 'concluida']);
    $venda = DB::table('transactions')->where('id', $os->fresh()->transaction_id)->first();
    expect([(int) $venda->business_id, (float) $venda->final_total, $venda->payment_status])->toBe([$this->biz->id, 1550.0, 'paid']);
});

it('UC-CVFIC-04 [V0] entregar com saldo pergunta quanto falta, não barra, e a escolha fica guardada sem o valor para quem não vê preço', function () {
    $os = $this->novaOs('entrega', $this->cli);
    ($this->pagar)(834.5, [], $os)->assertCreated();
    $entregar = fn (array $x = [], $quem = null) => $this->como($quem ?? $this->user, 'POST', "api/os/{$os}/etapa", $x + ['etapa' => 'concluida']);
    // Conta à mão: 1000 − 834,50 = 165,50.
    $entregar()->assertStatus(422)->assertJsonPath('confirmar', true)->assertJsonPath('message', 'Faltam R$ '.'165,50 desta OS. Entregar assim mesmo?');
    $entregar([], $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz))->assertStatus(422)->assertJsonPath('message', fn ($m) => ! str_contains($m, '165'));
    expect(DB::table('comvis_os')->where('id', $os)->value('status_etapa'))->toBe('entrega');
    $entregar(['mesmo_assim' => true])->assertOk();
    $linha = fn (bool $ve) => collect(app(MudancasDaFicha::class)->montar($this->biz->id, $os, $ve, false)['historico'])->firstWhere('tipo', 'seguiu_com_aviso');
    expect($linha(true)['detalhe'])->toBe('faltavam R$ '.'165,50')
        ->and(json_encode(['id' => 0, 'quando' => null] + $linha(false)))->not->toContain('165'); // o número da linha e a hora podem ter 165 por acaso

    $paga = $this->novaOs('entrega', $this->cli);
    ($this->pagar)(1000, [], $paga)->assertCreated();
    $this->api('POST', "os/{$paga}/etapa", ['etapa' => 'concluida'])->assertOk();
    expect(DB::table('comvis_os_mudancas')->where('os_id', $paga)->where('tipo', 'seguiu_com_aviso')->exists())->toBeFalse();
});

it('UC-CVFIC-06 [V0] "Foi engano" deixa rastro; o cartão sugere o sinal e depois o saldo, e diz se a venda leva o dinheiro', function () {
    $id = ($this->pagar)(300, ['dia' => '2026-10-12'])->json('id');
    $this->api('POST', "recebimentos/{$id}/desfazer")->assertOk();
    $h = fn (bool $ve) => collect(app(MudancasDaFicha::class)->montar($this->biz->id, $this->os, $ve, false)['historico'])->firstWhere('tipo', 'recebimento_desfeito');
    expect($h(true)['motivo'])->toContain('12/10/2026')->and($h(true)['detalhe'])->toStartWith('R$ '.'300,00 em ')->and($h(true)['quem'])->toBe($this->user->first_name)->and($h(false)['detalhe'])->toBeNull();

    $this->ligar('liberar_producao');
    app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'liberar_producao', ['sinal_pct' => 40]);
    $os = $this->novaOs('arte', $this->cli);
    // Conta à mão: 40% de 1000 = 400; pagos 150, o sinal pede 250; pagos os 400, faltam 600 do total.
    expect(($this->saldo)($os)['sugerido'])->toBe('400.00');
    ($this->pagar)(150, [], $os);
    expect(($this->saldo)($os)['sugerido'])->toBe('250.00');
    ($this->pagar)(250, [], $os);
    expect([($this->saldo)($os)['sugerido'], ($this->saldo)($os)['vira_venda']])->toBe(['600.00', false]);
    config(['comunicacao-visual.faturamento.ligado' => true]);
    expect(($this->saldo)($os)['vira_venda'])->toBeTrue();
});

it('UC-CVFIC-07 [V0] entregue com saldo entra na atenção do dia; o valor só para quem vê orçamento', function () {
    $this->ligar('cancelar_os');
    $entregue = $this->novaOs('concluida', $this->cli, ['data_conclusao' => '2026-10-19']);
    $antiga = $this->novaOs('concluida', $this->cli, ['data_conclusao' => '2026-08-01']); // mais de 60 dias: é cobrança
    ($this->pagar)(924.75, [], $entregue)->assertCreated();
    $da = fn (int $os, bool $ve) => collect(app(AtencaoDoDia::class)->montar($this->biz->id, null, $ve)['avisos'])->firstWhere('link', "/comunicacao-visual/ordens/{$os}");
    // Conta à mão: 1000 − 924,75 = 75,25.
    expect($da($entregue, true)['titulo'])->toContain('já foi entregue e ainda tem R$ '.'75,25 a receber')->and($da($entregue, false)['titulo'])->toContain('ainda tem saldo')->not->toContain('75,25')->and($da($antiga, true))->toBeNull();
    ($this->pagar)(500)->assertCreated();
    $this->api('POST', "os/{$this->os}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 120])->assertSuccessful();
    // Conta à mão: 500 − 120 = 380.
    expect($da($this->os, true)['titulo'])->toContain('há R$ '.'380,00 do cliente para devolver')->and($da($this->os, false)['titulo'])->not->toContain('380,00');
});

it('UC-CVFIC-08 a atenção do dia mostra o chamado que vence amanhã, o serviço a mais sem resposta e o dano sem acerto', function () {
    $this->ligar('equipe_de_rua', 'extras_no_local', 'manutencao');
    $chamado = fn (string $prazo, string $o) => $this->por('comvis_chamados', ['contato_id' => $this->cli, 'origem' => 'equipe', 'descricao' => $o, 'prazo_em' => $prazo, 'situacao' => 'aberto']);
    $chamado('2026-10-21 18:00:00', 'Vence amanhã');
    $chamado('2026-10-22 09:00:00', 'Tem folga');
    $extra = fn (int $os, ?int $biz = null) => $this->por('comvis_extras', ['business_id' => $biz ?? $this->biz->id, 'os_id' => $os, 'descricao' => 'Trocar disjuntor '.$os, 'valor' => 120.5, 'token_hash' => hash('sha256', uniqid('', true)), 'expira_em' => '2026-10-21 08:00:00', 'situacao' => 'esperando']);
    $extra($this->os);
    $alheia = $this->novaOs('instalacao', null, [], $this->outra->id);
    $extra($alheia, $this->outra->id);
    $this->por('comvis_ocorrencias', ['os_id' => $this->os, 'tipo' => 'dano', 'descricao' => 'Vidro trincado', 'responsavel' => 'grafica', 'custo' => 35.9]);
    $this->por('comvis_ocorrencias', ['os_id' => $this->os, 'tipo' => 'dano', 'descricao' => 'Já acertado', 'responsavel' => 'grafica', 'custo' => 10, 'resolvida_em' => now()]);
    $t = implode(' | ', array_column(app(AtencaoDoDia::class)->montar($this->biz->id)['avisos'], 'titulo'));
    expect($t)->toContain('Vence amanhã')->toContain('vence em 21/10 18:00')->not->toContain('Tem folga')->toContain("Trocar disjuntor {$this->os}")->not->toContain("Trocar disjuntor {$alheia}")->toContain('Vidro trincado')->not->toContain('Já acertado')->not->toContain('120,5');
});

it('UC-CVFIC-09 [V0] cancelar conta a ida à obra, o material e o dano, sem cobrar do cliente o dano da gráfica, e lembra do terceirizado', function () {
    $this->ligar('cancelar_os', 'equipe_de_rua');
    $this->por('comvis_regras_preco', ['tipo' => 'custo_hora_campo', 'nome' => 'Hora', 'modo' => 'unidade', 'valor' => 40, 'ativo' => 1]);
    $this->novaInstalacao($this->os, [$this->user->id], ['chegada_em' => '2026-10-20 07:00:00', 'minutos_no_local' => 90, 'status' => 'aguardando_reagendamento']);
    foreach ([['material', 'Parafuso', 12.3], ['dano', 'Vidro', 35.9]] as [$tipo, $o, $custo]) {
        $this->por('comvis_ocorrencias', ['os_id' => $this->os, 'tipo' => $tipo, 'descricao' => $o, 'responsavel' => 'grafica', 'custo' => $custo]);
    }
    $p = $this->por('comvis_parceiros', ['nome' => 'Instala T', 'valor_servico' => 150, 'ativo' => 1]);
    $this->novaInstalacao($this->os, [], ['parceiro_id' => $p, 'parceiro_valor' => 150, 'data_agendada' => '2026-10-26 09:00:00', 'data_fim' => '2026-10-26 11:00:00']);
    $previa = $this->api('GET', "os/{$this->os}/cancelamento")->assertOk()->json();
    // Conta à mão: 1h30 × 1 pessoa × 40 = 60; 60 + 12,30 + 35,90 = 108,20 gastos; a sugestão tira o dano da gráfica: 72,30.
    expect([$previa['gasto'], $previa['sugestao'], $previa['rua'], $previa['avisar']])->toBe(['108.20', '72.30', ['idas' => 1, 'mao_de_obra' => '60.00', 'material' => '12.30', 'danos' => '35.90', 'sem_custo_da_hora' => false], ['Instala T, 26/10 09:00']]);
    $this->api('POST', "os/{$this->os}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 72.3])->assertSuccessful();
    expect(collect(app(MudancasDaFicha::class)->montar($this->biz->id, $this->os, false, false)['historico'])->firstWhere('tipo', 'os_cancelada')['detalhe'])->toBe('avisar Instala T, 26/10 09:00');
});

it('UC-CVSDO-14 [V0] [T0] o sinal aparece no Financeiro no dia em que entrou, e sem contar duas vezes', function () {
    $this->ligar('cancelar_os');
    // O que o Financeiro mostra como dinheiro: baixas vivas (sem estorno e sem as estornadas), com o sinal do tipo do título.
    $dinheiro = fn () => DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $this->biz->id)->where('b.id', '>', $this->baixasAntes)->whereNull('b.estorno_de_id')
        ->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))->orderBy('b.id')->get(['b.valor_baixa', 'b.data_baixa', 'b.meio_pagamento', 't.tipo', 't.status', 't.origem', 't.cliente_id', 't.observacoes', 't.valor_total', 't.valor_aberto']);
    // Venda feita à mão: o pagamento se lança nela, e aqui nada entra no Financeiro.
    $aMao = $this->novaOs('arte', $this->cli);
    ($this->pagar)(200, [], $aMao)->assertCreated();
    expect($dinheiro())->toHaveCount(0)->and(($this->saldo)($aMao)['vira_venda'])->toBeFalse();
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'faturar_os', true, null);

    $id = ($this->pagar)(500, ['forma' => 'custom_pay_1', 'dia' => '2026-10-12'])->assertCreated()->json('id');
    $b = $dinheiro()->sole();
    expect([(float) $b->valor_baixa, $b->data_baixa, $b->meio_pagamento, $b->tipo, $b->status, (int) $b->cliente_id, (float) $b->valor_total, (float) $b->valor_aberto])
        ->toBe([500.0, '2026-10-12', 'pix', 'receber', 'quitado', $this->cli, 500.0, 0.0])->and($b->observacoes)->toContain('Recebido na OS');

    // Engano: some do dinheiro, sem apagar o rastro.
    $this->api('POST', "recebimentos/{$id}/desfazer")->assertOk();
    expect($dinheiro())->toHaveCount(0)->and(DB::table('fin_titulos')->where('business_id', $this->biz->id)->where('origem_chave', "comvis_sinal:{$id}")->value('status'))->toBe('cancelado');

    // Devolução ao cliente sai como pagamento.
    ($this->pagar)(500)->assertCreated();
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'faturar_os', false, null); // desligou no meio: a devolução acompanha o sinal que já está lá
    $this->api('POST', "os/{$this->os}/cancelar", ['motivo' => 'Cliente desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 120])->assertSuccessful();
    $this->api('POST', "os/{$this->os}/devolucoes", ['valor' => 380, 'forma' => 'cash'])->assertCreated();
    expect($dinheiro()->map(fn ($x) => [$x->tipo, (float) $x->valor_baixa])->all())->toBe([['receber', 500.0], ['pagar', 380.0]]);
    expect(DB::table('fin_titulos')->where('business_id', $this->outra->id)->where('id', '>', $this->titulosAntes)->count())->toBe(0);
});

it('UC-CVSDO-16 [V0] [T0] o mesmo envio repetido grava um pagamento só; dois pagamentos iguais de verdade entram os dois', function () {
    [$a, $b] = [(string) Illuminate\Support\Str::uuid(), (string) Illuminate\Support\Str::uuid()];
    $id = ($this->pagar)(300, ['chave' => $a])->assertCreated()->json('id');
    expect(($this->pagar)(300, ['chave' => $a])->assertCreated()->json('id'))->toBe($id)->and(($this->saldo)()['recebido'])->toBe('300.00');
    ($this->pagar)(300, ['chave' => $b])->assertCreated();
    ($this->pagar)(100)->assertCreated(); // sem chave, como o aplicativo antigo manda
    ($this->pagar)(100)->assertCreated();
    expect(($this->saldo)()['recebido'])->toBe('800.00');
    ($this->pagar)(10, ['chave' => 'torta'])->assertStatus(422);

    // A chave é da OS: noutra OS, o mesmo número é outro pagamento.
    $irma = $this->novaOs('instalacao', $this->cli);
    ($this->pagar)(50, ['chave' => $a], $irma)->assertCreated();
    expect(($this->saldo)($irma)['recebido'])->toBe('50.00');

    // Devolver também: OS cancelada, 800 recebidos e nada a cobrar.
    DB::table('comvis_os')->where('id', $this->os)->update(['status_etapa' => 'cancelada']);
    $volta = fn () => $this->api('POST', "os/{$this->os}/devolucoes", ['valor' => 200, 'forma' => 'cash', 'chave' => 'aaaaaaaa-0000-4000-8000-000000000001'])->assertCreated()->json('id');
    expect($volta())->toBe($volta())->and(($this->saldo)()['devolver'])->toBe('600.00');
});

it('UC-CVSDO-15 [V0] venda paga em parte ou inteira pelo sinal: o recebido no Financeiro é sempre o que o cliente pagou', function (float $sinal) {
    EstoqueFixture::locationId($this->biz->id, '-CV');
    foreach (['sku_material' => 'CVM-', 'sku_servico' => 'CVS-'] as $chave => $prefixo) {
        config(["comunicacao-visual.faturamento.{$chave}" => $prefixo.strtoupper(bin2hex(random_bytes(4)))]);
    }
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'faturar_os', true, null);
    $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-10', 'contato_id' => $this->cli, 'custo_instalacao' => 350,
        'itens' => [['descricao' => 'Painel', 'largura_m' => 4, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 300]]]), 'enviado');
    $os = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $orc->id)[0]; // 1.550
    ($this->pagar)($sinal, ['forma' => 'custom_pay_1', 'dia' => '2026-10-12'], (int) $os->id)->assertCreated();
    session(['business' => App\Business::findOrFail($this->biz->id)]);
    $os->update(['status_etapa' => 'concluida']);
    expect($os->fresh()->transaction_id)->not->toBeNull();

    $vivas = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $this->biz->id)->where('b.id', '>', $this->baixasAntes)->whereNull('b.estorno_de_id')
        ->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))->get(['b.valor_baixa', 'b.data_baixa', 'b.meio_pagamento', 't.origem']);
    expect($vivas->map(fn ($v) => [(float) $v->valor_baixa, $v->data_baixa, $v->meio_pagamento, $v->origem])->all())->toBe([[$sinal, '2026-10-12', 'pix', 'venda']]);
    $aberto = (float) DB::table('fin_titulos')->where('business_id', $this->biz->id)->where('id', '>', $this->titulosAntes)->whereNotIn('status', ['cancelado', 'quitado'])->sum('valor_aberto');
    expect(round($aberto, 2))->toBe(round(1550 - $sinal, 2));
})->with([775.0, 1550.0]);

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    ($this->pagar)(300)->assertCreated();
    $u = Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz), $tipo);
    // A OS aberta por outra pessoa: ela vê o saldo desta OS e recebe o que falta.
    expect($this->como($u, 'GET', "api/os/{$this->os}/saldo")->assertOk()->json('data.saldo'))->toBe('700.00');
    $this->como($u, 'POST', "api/os/{$this->os}/recebimentos", ['valor' => 700, 'forma' => 'cash'])->assertCreated();
    expect(($this->saldo)()['saldo'])->toBe('0.00');
})->with(Tests\Support\PessoaLimitada::TIPOS);
