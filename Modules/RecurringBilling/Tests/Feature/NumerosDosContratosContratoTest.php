<?php

declare(strict_types=1);

// @covers-us US-RB-072

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\RecurringBilling\Models\Cupom;
use Modules\RecurringBilling\Services\IndicesDeReajuste;
use Modules\RecurringBilling\Services\NumerosDosContratos;
use Modules\RecurringBilling\Services\RotinaDosContratos;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-18..30 — cupom, uso, aprovação, fatura única, índices e os números da carteira. */
beforeEach(function () {
    $this->prepararCarteira();
    $this->numeros = app(NumerosDosContratos::class);
    $this->indice = function (string $indice, string $ate, float $percentual, int $meses = 12): void {
        for ($i = 0, $m = Carbon::createFromFormat('!Y-m', $ate); $i < $meses; $i++) {
            DB::table('rb_indices')->updateOrInsert(['indice' => $indice, 'mes' => $m->copy()->subMonths($i)->format('Y-m')], ['percentual' => $percentual, 'fonte' => 'teste']);
        }
    };
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-18 · cupom com prazo, limite de contratos e número de meses', function () {
    $this->ligar(['cupom', 'itens']);
    Cupom::create(['business_id' => $this->biz, 'codigo' => 'VERAO', 'percentual' => 25, 'vezes' => 1, 'valido_ate' => '2031-01-31', 'limite' => 1]);
    Cupom::create(['business_id' => $this->biz, 'codigo' => 'VELHO', 'percentual' => 25, 'valido_ate' => '2030-12-31']);
    [$a, $b] = [$this->contrato(), $this->contrato()];
    $this->contratos()->aplicarCupom($this->biz, $a->id, ' verao ', $this->usuario);
    foreach ([[$a, 'VERAO', 'já usou'], [$b, 'VERAO', 'máximo'], [$b, 'VELHO', 'vencido'], [$b, 'NAOTEM', 'não encontrado']] as [$s, $c, $m]) {
        expect(fn () => $this->contratos()->aplicarCupom($this->biz, $s->id, $c))->toThrow(DomainException::class, $m);
    }
    $this->gerar('2031-01-20');
    $this->gerar('2031-02-20');
    expect(array_column($this->faturas($a), 1))->toBe(['75.00', '100.00'])->and(array_column($this->faturas($b), 1))->toBe(['100.00', '100.00']);
});

it('UC-RBCTR-18 · uso acima da franquia cobra o excedente, uma vez por mês', function () {
    $this->ligar(['itens']);
    $s = $this->contrato(['plan_id' => $this->plano(['metadata' => json_encode(['franquia' => 1000, 'preco_excedente_centavos' => 12])])]);
    expect($this->contratos()->registrarUso($this->biz, $s->id, '2030-12', 1000))->toBeNull();
    $this->contratos()->registrarUso($this->biz, $s->id, '2030-12', 1250);
    $this->contratos()->registrarUso($this->biz, $s->id, '2030-12', 1250);
    $this->gerar('2031-01-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '130.00']]);
});

it('UC-RBCTR-19 · desconto acima do limite só vale depois que outra pessoa aprova', function () {
    $this->ligar(['itens', 'segunda_aprovacao'], ['desconto_sem_aprovacao' => 10]);
    $outra = (int) $this->usuarioComPermissoes(['recurringbilling.access'], $this->seededTenant())->id;
    $s = $this->contrato();
    $l = $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'desconto', 'descricao' => 'Grande', 'valor_centavos' => 3000], $this->usuario);
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'desconto', 'descricao' => 'Pequeno', 'percentual' => 5.0], $this->usuario);
    $this->gerar('2031-01-20');
    expect(fn () => $this->contratos()->aprovar($this->biz, $l->id, $this->usuario))->toThrow(DomainException::class, 'outra pessoa');
    $this->contratos()->aprovar($this->biz, $l->id, $outra);
    $this->gerar('2031-02-20');
    expect(array_column($this->faturas($s), 1))->toBe(['95.00', '65.00']);
});

it('UC-RBCTR-20 · matriz e filiais numa fatura só, com uma linha por contrato; sem a matriz, cada um na sua', function () {
    $this->ligar(['fatura_unica', 'vigencia']);
    $matriz = $this->contrato();
    $filial = $this->contrato(['plan_id' => $this->plano(['valor' => '40.00'])]);
    $outroDia = $this->contrato(['plan_id' => $this->plano(['valor' => '30.00']), 'next_due_date' => '2031-01-15']);
    foreach ([$filial, $outroDia] as $f) { $this->contratos()->combinar($this->biz, $f->id, ['contrato_principal_id' => $matriz->id]); }
    $this->gerar('2031-01-20');
    $this->gerar('2031-01-20');
    expect($this->faturas($matriz))->toBe([['2031-01-20', '140.00']])->and($this->faturas($filial))->toBe([])->and($this->faturas($outroDia))->toBe([['2031-01-15', '30.00']])
        ->and($filial->fresh()->next_due_date->toDateString())->toBe('2031-02-20')
        ->and(fn () => $this->contratos()->combinar($this->biz, $matriz->id, ['contrato_principal_id' => $filial->id]))->toThrow(DomainException::class);
    $matriz->fresh()->update(['status' => 'canceled']);
    $this->gerar('2031-02-20');
    expect($this->faturas($filial))->toBe([['2031-02-20', '40.00']]);
});

it('UC-RBCTR-21 · quem paga pode ser outro CNPJ, e o pedido do cliente vai na fatura', function () {
    $this->ligar(['vigencia']);
    $s = $this->contrato();
    $pagador = $this->cliente();
    $this->contratos()->combinar($this->biz, $s->id, ['pagador_contact_id' => $pagador, 'pedido_do_cliente' => 'PO-2031/7', 'nivel_atendimento' => 'Resposta em 4 horas']);
    $this->gerar('2031-01-20');
    $f = DB::table('rb_invoices')->where('subscription_id', $s->id)->first();
    expect((int) $f->contact_id)->toBe($pagador)->and(json_decode($f->metadata, true)['pedido_do_cliente'])->toBe('PO-2031/7')
        ->and(fn () => $this->contratos()->combinar($this->biz, $s->id, ['pagador_contact_id' => $this->cliente([], $this->vizinho)]))->toThrow(DomainException::class, 'Cliente não encontrado');
});

it('UC-RBCTR-22 · índice do Banco Central, acumulado de 12 meses composto, e nunca com mês faltando', function () {
    Http::fake(['api.bcb.gov.br/*' => Http::response(collect(range(0, 11))->map(fn ($i) => ['data' => Carbon::parse('2030-01-01')->addMonths($i)->format('d/m/Y'), 'valor' => '0.50'])->all())]);
    $i = app(IndicesDeReajuste::class);
    expect($i->atualizar('ipca'))->toBe(12)->and($i->atualizar('ipca'))->toBe(12)
        // 1,005^12 = 1,0616778…
        ->and($i->acumulado('ipca', '2030-12'))->toBe(['percentual' => 6.17, 'de' => '2030-01', 'ate' => '2030-12'])
        ->and($i->acumulado('ipca', '2031-01'))->toBeNull()->and($i->acumulado('igpm', '2030-12'))->toBeNull();
});

it('UC-RBCTR-22 · a agenda mostra reajuste com o valor sugerido, fim de contrato, teste e cancelamento marcado', function () {
    ($this->indice)('ipca', '2030-12', 0.5);
    ($this->indice)('igpm', '2030-12', -0.2);
    $this->ligar(['valor_do_contrato']);
    $this->contrato(['reajuste_indice' => 'ipca', 'reajuste_em' => '2031-02-01']);
    $this->contrato(['reajuste_indice' => 'igpm', 'reajuste_em' => '2031-02-02']);
    $this->contrato(['reajuste_indice' => 'ipca', 'reajuste_em' => '2031-03-01']);
    $this->contrato(['vigencia_fim' => '2031-01-31', 'renovacao' => 'encerra']);
    $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-15']);
    $this->contrato(['cancelar_em' => '2031-01-20', 'churn_reason' => 'preço']);
    $a = $this->numeros->agenda($this->biz, Carbon::today());
    expect(array_map(fn ($r) => [$r['em'], $r['percentual'], $r['sugerido']], $a['reajustes']))->toBe([['2031-02-01', 6.17, 10617], ['2031-02-02', -2.37, 10000]])
        ->and(array_column($a['terminando'], 'em'))->toBe(['2031-01-31'])->and(array_column($a['testes'], 'em'))->toBe(['2031-01-15'])
        ->and(array_column($a['cancelamentos'], 'motivo'))->toBe(['preço'])
        ->and(array_merge(...array_values($this->numeros->agenda($this->vizinho, Carbon::today()))))->toBe([]);
});

it('UC-RBCTR-24 · a foto do mês não muda depois, e o movimento diz o que entrou, cresceu, caiu e saiu', function () {
    $this->ligar(['foto_do_mes']);
    [$igual, $sobe, $desce, $sai] = [$this->contrato(), $this->contrato(), $this->contrato(), $this->contrato()];
    $teste = $this->contrato(['status' => 'trialing']);
    $anual = $this->contrato(['plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly'])]);
    $rotina = app(RotinaDosContratos::class);
    expect($rotina->rodar($this->biz, Carbon::parse('2031-01-01'))['foto'])->toBe(6)->and($rotina->rodar($this->biz, Carbon::parse('2031-01-02'))['foto'])->toBe(0);
    DB::table('rb_plans')->where('id', $sobe->plan_id)->update(['valor' => '130.00']);
    DB::table('rb_plans')->where('id', $desce->plan_id)->update(['valor' => '80.00']);
    $sai->update(['status' => 'canceled', 'canceled_at' => '2031-01-20 10:00:00', 'churn_reason' => 'preço']);
    $this->contrato(['start_date' => '2031-01-12', 'plan_id' => $this->plano(['valor' => '55.00'])]);
    $this->contrato(['start_date' => '2031-02-01']);
    expect($rotina->rodar($this->biz, Carbon::parse('2031-02-01'))['foto'])->toBe(7)
        // Dezembro: 4 × 100 + 100 do anual = 500. Teste não conta.
        ->and($this->numeros->movimento($this->biz, '2031-01'))->toBe(['inicio' => 50000, 'nova' => 5500, 'volta' => 0, 'ampliada' => 3000, 'reduzida' => 2000, 'perdida' => 10000, 'fim' => 46500,
            'clientes_inicio' => 5, 'clientes_sairam' => 1, 'perda_clientes' => 20.0, 'perda_receita' => 20.0])
        ->and($this->numeros->movimento($this->biz, '2031-03'))->toBeNull();
});

it('UC-RBCTR-25 · motivos de cancelamento em números e previsão de 12 meses pelos contratos de hoje', function () {
    $this->contrato(['status' => 'canceled', 'canceled_at' => '2031-01-03 10:00', 'churn_reason' => 'preço']);
    $this->contrato(['status' => 'canceled', 'canceled_at' => '2031-01-04 10:00', 'churn_reason' => 'preço']);
    $this->contrato(['status' => 'canceled', 'canceled_at' => '2031-01-31 20:00', 'churn_reason' => 'outro']);
    $this->contrato(['status' => 'canceled', 'canceled_at' => '2030-12-31 20:00', 'churn_reason' => 'outro']);
    expect($this->numeros->motivos($this->biz, Carbon::parse('2031-01-01'), Carbon::parse('2031-01-31')))
        ->toBe([['motivo' => 'preço', 'quantidade' => 2, 'centavos' => 20000], ['motivo' => 'outro', 'quantidade' => 1, 'centavos' => 10000]]);

    $this->contrato(); // mensal: 12 × 100
    $this->contrato(['plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly']), 'next_due_date' => '2031-03-05']);
    $this->contrato(['plan_id' => $this->plano(['valor' => '300.00', 'ciclo' => 'quarterly']), 'cancelar_em' => '2031-07-20']); // jan e abr
    $p = $this->numeros->previsao($this->biz, Carbon::today());
    expect($p['2031-01'])->toBe(40000)->and($p['2031-03'])->toBe(130000)->and($p['2031-04'])->toBe(40000)->and($p['2031-07'])->toBe(10000)->and(array_sum($p))->toBe(300000);
});

it('UC-RBCTR-26 · receita por cliente e mês de entrada, e o plano anual separado mês a mês', function () {
    $c = $this->cliente();
    $a = $this->contrato(['contact_id' => $c, 'start_date' => '2030-03-10']);
    $b = $this->contrato(['contact_id' => $c, 'start_date' => '2030-09-10', 'status' => 'canceled']);
    $d = $this->contrato(['start_date' => '2030-03-20', 'status' => 'canceled']);
    $this->fatura($a, '2030-04-10', ['status' => 'paid']);
    $this->fatura($b, '2030-10-10', ['status' => 'paid', 'valor' => '50.10']);
    $this->fatura($d, '2030-04-10');
    expect($this->numeros->porEntrada($this->biz))->toBe([['mes' => '2030-03', 'entraram' => 2, 'seguem' => 1, 'recebido' => 15010, 'por_cliente' => 7505]]);

    $this->fatura($a, '2030-11-15', ['status' => 'paid', 'valor' => '1000.00', 'metadata' => json_encode(['plan_ciclo' => 'yearly'])]);
    $r = $this->numeros->porCompetencia($this->biz, '2030-10', '2031-11');
    // 1000,00 ÷ 12 = 83,33, e os 4 centavos no primeiro mês.
    expect($r['2030-10'])->toBe(5010)->and($r['2030-11'])->toBe(8337)->and($r['2030-12'])->toBe(8333)->and($r['2031-10'])->toBe(8333)->and($r['2031-11'])->toBe(0);
});

it('UC-RBCTR-27 · conferência acha o contrato que não faturou, a fatura sem conta e a paga sem nota', function () {
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);
    $ok = $this->contrato();
    $parado = $this->contrato(['next_due_date' => '2030-12-20']);
    $semConta = $this->fatura($ok, '2031-01-20');
    $this->gerar('2031-01-10');
    $parado2 = $this->contrato(['next_due_date' => '2031-01-08']);
    $nfse = $this->contrato(['plan_id' => $this->plano(['fiscal_type' => 'nfse'])]);
    $semNota = $this->fatura($nfse, '2031-01-02', ['status' => 'paid', 'pago_em' => '2031-01-03 10:00:00']);
    $comNota = $this->fatura($nfse, '2031-01-02', ['status' => 'paid', 'pago_em' => '2031-01-03 10:00:00', 'metadata' => json_encode(['nfse_despachada_em' => '2031-01-03'])]);
    $r = $this->numeros->conferencia($this->biz, Carbon::today());
    expect(array_column($r['contrato_sem_fatura'], 'id'))->toBe([$parado2->id])->and(array_column($r['fatura_sem_conta'], 'id'))->toBe([$semConta])
        ->and(array_column($r['paga_sem_nota'], 'id'))->toBe([$semNota])->and(count($this->faturas($parado)))->toBe(1);
});

it('UC-RBCTR-28 · avisa quem usa mais licenças do que contratou', function () {
    config(['officeimpresso.mensalidade_business_id' => $this->biz]);
    DB::table('business')->where('id', $this->vizinho)->update(['cnpj' => '11222333000181']);
    $this->contrato(['contact_id' => $this->cliente(['name' => 'Usa mais ficticio', 'tax_number' => '11.222.333/0001-81']), 'licencas_contratadas' => 1]); // pii-allowlist — fictício
    DB::table('licenca_computador')->where('business_id', $this->vizinho)->delete();
    foreach ([0, 0, 1] as $i => $bloqueado) {
        DB::table('licenca_computador')->insert(['business_id' => $this->vizinho, 'hd' => "HD-{$i}", 'bloqueado' => $bloqueado]);
    }
    expect(array_map(fn ($l) => [$l['cliente'], $l['contratadas'], $l['em_uso']], $this->numeros->licencasAcima($this->biz)))->toBe([['Usa mais ficticio', 1, 2]])
        ->and($this->numeros->licencasAcima($this->vizinho))->toBe([]);
});

it('UC-RBCTR-29 · comissão do vendedor e repasse da revenda sobre o que entrou no mês', function () {
    $revenda = $this->cliente(['name' => 'Revenda ficticia']);
    $s = $this->contrato(['vendedor_id' => $this->usuario, 'comissao_percentual' => '5.00', 'revenda_contact_id' => $revenda, 'repasse_percentual' => '20.00']);
    $this->fatura($s, '2031-01-05', ['status' => 'paid', 'pago_em' => '2031-01-06 10:00:00', 'valor' => '107.50',
        'metadata' => json_encode(['linhas' => [['tipo' => 'mensalidade', 'centavos' => 10000], ['tipo' => 'unico', 'centavos' => 750]]])]);
    $this->fatura($s, '2030-12-05', ['status' => 'paid', 'pago_em' => '2030-12-06 10:00:00']);
    $this->fatura($s, '2031-01-20');
    $r = $this->numeros->comissoes($this->biz, '2031-01');
    expect($r['vendedores'][0])->toMatchArray(['faturas' => 1, 'base' => 10000, 'centavos' => 500])->and($r['revendas'][0])->toMatchArray(['nome' => 'Revenda ficticia', 'centavos' => 2000]);
});

it('UC-RBCTR-30 · lista para protesto diz o que falta no cadastro; risco de sair diz o motivo; oferta fica registrada', function () {
    $this->ligar(['itens', 'vigencia']);
    $s = $this->contrato(['contact_id' => $this->cliente(['name' => 'Devedor ficticio', 'tax_number' => '11222333000181', 'city' => 'Cidade', 'state' => 'SC'])]);
    $this->fatura($s, '2030-10-01');
    $this->fatura($s, '2030-11-01');
    $tranquilo = $this->contrato();
    $p = $this->numeros->paraProtesto($this->biz, Carbon::today());
    expect($p)->toHaveCount(1)->and($p[0]['falta'])->toBe(['endereço', 'CEP'])->and($p[0]['centavos'])->toBe(20000);

    $this->contratos()->ofertaParaFicar($this->biz, $s->id, '20% por 3 meses', false, usuario: $this->usuario);
    $risco = $this->numeros->risco($this->biz, Carbon::today());
    expect(array_column($risco, 'id'))->toBe([$s->id])->and($risco[0]['motivos'])->toBe(['2 faturas vencidas', 'recusou uma oferta para ficar']);

    $this->contratos()->ofertaParaFicar($this->biz, $tranquilo->id, '20% por 1 mês', true, 20.0, 1, $this->usuario);
    $this->gerar('2031-01-20');
    expect($this->faturas($tranquilo))->toBe([['2031-01-20', '80.00']]);
});
