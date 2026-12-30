<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

require_once __DIR__.'/../Support/resultado_por_porte.php';

/**
 * UC-FUNI-43 — trocar o plano em lote, ou na baixa, não muda a conta de lado na DRE.
 *
 * A mordida: sem `PlanoConta::recusaPara()` no lote, o primeiro caso grava a conta de despesa na conta a receber e o
 * resultado cai 2.000,00; sem ela na baixa, o recebimento é registrado e a receita vira gasto.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => rpPreparar($this));
afterEach(fn () => $this->travelBack());

function pcPlanoDe(int $titulo): int
{
    return (int) DB::table('fin_titulos')->where('id', $titulo)->value('plano_conta_id');
}

it('UC-FUNI-43 · um lançamento que não combina recusa o lote inteiro, e a DRE não muda', function () {
    [$vendas, $aluguel, $luz] = [rpPlano($this, 'receita', 'Vendas PC', 'receita_bruta'), rpPlano($this, 'despesa', 'Aluguel PC', 'despesas'), rpPlano($this, 'despesa', 'Luz PC', 'despesas')];
    [$receber, $pagar] = [rpNoMes($this, 'receber', 1000, $vendas), rpNoMes($this, 'pagar', 300, $aluguel)];
    $trocar = fn (array $ids, int $plano) => $this->como()->post('/financeiro/unificado/bulk', ['action' => 'plano_conta', 'ids' => $ids, 'payload' => ['plano_conta_id' => $plano]]);

    $trocar([$pagar, $receber], $luz)->assertSessionHasErrors('payload.plano_conta_id');
    expect(session('errors')->first('payload.plano_conta_id'))->toContain('é de despesa e não serve para lançamento a receber')->toContain('1 de 2 escolhidos')
        ->and([pcPlanoDe($receber), pcPlanoDe($pagar)])->toBe([$vendas, $aluguel])
        // À mão: 1.000 − 300 = 700. Com a troca aceita daria −1.300.
        ->and((float) rpTela($this)['Resultado operacional']['v'])->toBe(700.0);

    // Só a conta a pagar: troca, e o resultado é o mesmo.
    $trocar([$pagar], $luz)->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(pcPlanoDe($pagar))->toBe($luz)->and((float) rpTela($this)['Resultado operacional']['v'])->toBe(700.0);

    // Conta a pagar em conta de receita, conta inativa e conta de grupo: recusadas.
    $trocar([$pagar], $vendas)->assertSessionHasErrors('payload.plano_conta_id');
    foreach (['ativo', 'aceita_lancamento'] as $campo) {
        $fora = rpPlano($this, 'despesa', "Fora {$campo}", 'despesas');
        DB::table('fin_planos_conta')->where('id', $fora)->update([$campo => false]);
        $trocar([$pagar], $fora)->assertSessionHasErrors('payload.plano_conta_id');
    }
    // A conta do plano é da vizinha: recusada, como antes.
    $trocar([$pagar], rpPlano($this, 'despesa', 'Da vizinha', 'despesas', $this->viz))->assertSessionHasErrors('payload.plano_conta_id');
    expect(pcPlanoDe($pagar))->toBe($luz);
});

it('UC-FUNI-43 · receber escolhendo um plano de despesa é recusado, sem registrar o recebimento', function () {
    [$vendas, $servicos, $aluguel] = [rpPlano($this, 'receita', 'Vendas PC', 'receita_bruta'), rpPlano($this, 'receita', 'Serviços PC', 'receita_bruta'), rpPlano($this, 'despesa', 'Aluguel PC', 'despesas')];
    $t = rpNoMes($this, 'receber', 1000, $vendas);
    $baixas = fn (int $id) => DB::table('fin_titulo_baixas')->where('titulo_id', $id)->count();

    $this->baixarTitulo($t, ['conta_bancaria_id' => $this->conta, 'plano_conta_id' => $aluguel])->assertSessionHasErrors('plano_conta_id');
    expect([$baixas($t), pcPlanoDe($t), rfT($t)->status])->toBe([0, $vendas, 'aberto']);

    $this->baixarTitulo($t, ['conta_bancaria_id' => $this->conta, 'plano_conta_id' => $servicos])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect([$baixas($t), pcPlanoDe($t), rfT($t)->status])->toBe([1, $servicos, 'quitado']);
});

it('UC-FUNI-43 · a devolução a pagar, que já está em conta de dedução, continua podendo ser paga', function () {
    $deducao = rpPlano($this, 'receita', 'Devoluções PC', 'deducoes');
    $t = rpNoMes($this, 'pagar', 200, $deducao);
    // A gaveta da baixa devolve o plano que o título já tem.
    $this->baixarTitulo($t, ['conta_bancaria_id' => $this->conta, 'plano_conta_id' => $deducao])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect([rfT($t)->status, pcPlanoDe($t)])->toBe(['quitado', $deducao]);
});
