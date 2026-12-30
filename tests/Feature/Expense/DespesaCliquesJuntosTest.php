<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\CorridaDeCaixas;
use Tests\Support\EstoqueFixture;

/**
 * UC-DESPES-10 `[V0]` — quatro cliques em Salvar no mesmo instante, em quatro processos e no MySQL de verdade, e o mesmo
 * envio mais uma vez depois: uma despesa e uma conta. Com quatro telas abertas, são quatro.
 *
 * Sem DatabaseTransactions: os outros processos só veem o que foi gravado. Empresa 98; CorridaDeCaixas::limpar() apaga tudo.
 */
uses(CenarioDoDinheiro::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    $this->corrida = new CorridaDeCaixas;
    $this->moeda = DB::table('currencies')->where('id', DB::table('business')->where('id', 98)->value('currency_id'))->first();
    $this->prepararDinheiro();
});

afterEach(function () {
    if (isset($this->corrida)) {
        $this->corrida->limpar();
        DB::table('currencies')->where('id', $this->moeda->id)->update((array) $this->moeda); // o cenário troca os separadores
    }
});

it('UC-DESPES-10 · quatro cliques juntos e mais um depois', function (string $telas, int $despesas) {
    $this->transacao('expense', 10); // a primeira conta da empresa cria o plano de contas; aqui ele já existe
    $antes = (int) DB::table('transactions')->max('id');
    $chave = (string) Str::uuid();
    $corpo = fn (): array => ['location_id' => $this->local, 'contact_id' => $this->contato, 'final_total' => '80,00', 'transaction_date' => '05/03/2026 14:30', 'ref_no' => '', 'expense_for' => '']
        + match ($telas) {
            'uma' => ['idempotency_key' => $chave], 'antiga' => [], default => ['idempotency_key' => (string) Str::uuid()],
        };
    $daTela = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

    $juntos = $this->corrida->juntos((int) $this->eu->id, array_map(fn () => ['/expenses', $corpo(), $daTela], range(1, 4)), 'SELECT id FROM reference_counts WHERE business_id = 98');
    $depois = $this->corrida->juntos((int) $this->eu->id, [['/expenses', $corpo(), $daTela]], null);

    $novas = DB::table('transactions')->where('business_id', 98)->where('type', 'expense')->where('id', '>', $antes)->pluck('id');
    $r = implode(' | ', $this->corrida->respostas);
    expect($novas)->toHaveCount($despesas, $r)
        ->and(DB::table('fin_titulos')->where('origem', 'despesa')->whereIn('origem_id', $novas)->count())->toBe($despesas, $r)
        ->and(collect([...$juntos, ...$depois])->pluck('corpo.success')->unique()->all())->toBe([1], $r)
        ->and(collect([...$juntos, ...$depois])->pluck('corpo.expense_id')->unique())->toHaveCount($despesas, $r);
})->with(['a mesma tela' => ['uma', 1], 'página antiga, sem a chave' => ['antiga', 1], 'cinco telas abertas, de propósito' => ['cinco', 5]]);
