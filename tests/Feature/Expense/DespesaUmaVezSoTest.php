<?php

declare(strict_types=1);

use App\Events\ExpenseCreatedOrModified;
use App\Services\Contas\DespesaUmaVezSo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;

/**
 * UC-DESPES-10 `[V0]` — clicar de novo em Salvar devolve a despesa já gravada; duas iguais lançadas de propósito são gravadas.
 * Os cliques no mesmo instante, em processos de verdade, estão em DespesaCliquesJuntosTest. Empresa fictícia 98.
 */
uses(DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    $this->prepararDinheiro();
    $this->corpo = ['location_id' => $this->local, 'contact_id' => $this->contato, 'final_total' => '80,00', 'transaction_date' => '05/03/2026 14:30', 'ref_no' => '', 'expense_for' => '',
        'payment' => [['amount' => '30,00', 'method' => 'cash', 'paid_on' => '05/03/2026 14:30']], 'idempotency_key' => (string) Str::uuid()];
    $this->salvar = fn (array $muda = [], bool $ajax = true) => $this->como()->post('/expenses', $muda + $this->corpo, $ajax ? ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'] : []);
    $despesas = fn () => DB::table('transactions')->where('business_id', 98)->whereIn('type', ['expense', 'expense_refund']);
    $antes = (int) DB::table('transactions')->max('id');
    /** Despesas, pagamentos e contas no Financeiro nascidos neste teste. */
    $this->novos = function () use ($despesas, $antes): array {
        $ids = $despesas()->where('id', '>', $antes)->pluck('id');

        return [$ids->count(), DB::table('transaction_payments')->whereIn('transaction_id', $ids)->count(), DB::table('fin_titulos')->where('business_id', 98)->where('origem', 'despesa')->whereIn('origem_id', $ids)->count()];
    };
});

it('UC-DESPES-10 · o mesmo envio de novo devolve a mesma despesa, sem outro pagamento nem outra conta', function (bool $ajax) {
    $primeira = ($this->salvar)([], $ajax);
    expect(($this->novos)())->toBe([1, 1, 1]);
    $de = fn ($r) => $ajax ? $r->assertOk()->json() : $r->assertRedirect()->getSession()->get('status');
    $um = $de($primeira);
    $this->travel(40)->minutes(); // a rede caiu, a pessoa voltou à mesma tela mais tarde
    $dois = $de(($this->salvar)([], $ajax));

    expect(($this->novos)())->toBe([1, 1, 1])
        ->and($um['success'])->toBe(1)->and($dois['success'])->toBe(1)
        ->and($dois['expense_id'])->toBe($um['expense_id'])
        ->and($dois['msg'])->toContain('já foi gravada')->toContain((string) DB::table('transactions')->where('id', $um['expense_id'])->value('ref_no'));
})->with(['caixa do PDV e tela nova' => [true], 'tela clássica' => [false]]);

it('UC-DESPES-10 · duas iguais de propósito, com a tela aberta de novo, são duas despesas', function () {
    ($this->salvar)()->assertJsonPath('success', 1);
    ($this->salvar)(['idempotency_key' => (string) Str::uuid()])->assertJsonPath('success', 1);

    expect(($this->novos)())->toBe([2, 2, 2]);
});

it('UC-DESPES-10 · voltar à mesma tela e mudar um campo é outra despesa', function (array $muda) {
    ($this->salvar)()->assertJsonPath('success', 1);
    ($this->salvar)($muda)->assertJsonPath('success', 1);

    expect(($this->novos)()[0])->toBe(2);
})->with(['valor' => [['final_total' => '81,00']], 'nota' => [['additional_notes' => 'segunda parte']], 'estorno' => [['is_refund' => '1']]]);

it('UC-DESPES-10 · se o primeiro envio falhou no meio, o mesmo envio de novo grava', function () {
    $falhar = true;
    Event::listen(ExpenseCreatedOrModified::class, function () use (&$falhar) {
        if ($falhar) {
            throw new RuntimeException('caiu no meio');
        }
    });
    ($this->salvar)()->assertJsonPath('success', 0);
    expect(($this->novos)())->toBe([0, 0, 0]);
    $falhar = false;
    ($this->salvar)()->assertJsonPath('success', 1);

    expect(($this->novos)())->toBe([1, 1, 1]);
});

it('UC-DESPES-10 · excluída a despesa, o mesmo envio grava de novo', function () {
    $id = ($this->salvar)(['payment' => []])->json('expense_id');
    DB::table('transactions')->where('id', $id)->delete();
    $outro = ($this->salvar)(['payment' => []])->assertJsonPath('success', 1)->json('expense_id');

    expect($outro)->not->toBe($id)->and(($this->novos)()[0])->toBe(1);
});

it('UC-DESPES-10 · página antiga, sem a chave: repetição só em poucos segundos', function () {
    unset($this->corpo['idempotency_key']);
    ($this->salvar)()->assertJsonPath('success', 1);
    ($this->salvar)()->assertJsonPath('success', 1);
    expect(($this->novos)())->toBe([1, 1, 1]);

    $this->travel(DespesaUmaVezSo::SEGUNDOS_SEM_CHAVE + 5)->seconds();
    ($this->salvar)()->assertJsonPath('success', 1);
    expect(($this->novos)())->toBe([2, 2, 2]);
});

it('UC-DESPES-10 [T0] · o envio de outra pessoa, ou de outra empresa, não devolve a minha despesa', function () {
    $id = ($this->salvar)()->json('expense_id');
    $outra = $this->usuarioComPermissoes(['expense.add', 'all_expense.access', 'access_all_locations'], $this->seededTenant());
    $marca = DB::table('app_idempotencia')->where('rota', 'despesa')->where('transaction_id', $id)->value('chave');
    $servico = app(DespesaUmaVezSo::class);

    expect($servico->jaGravada(98, (int) $this->eu->id, $marca)?->id)->toBe($id)
        ->and($servico->jaGravada(98, (int) $outra->id, $marca))->toBeNull()
        ->and($servico->jaGravada(99, (int) $this->eu->id, $marca))->toBeNull();

    $this->como($outra)->post('/expenses', $this->corpo, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertJsonPath('success', 1);
    expect(($this->novos)()[0])->toBe(2);
});

it('UC-DESPES-10 · cada abertura da tela clássica e da janela do PDV traz uma chave nova', function (array $cabecalhos) {
    $chave = function () use ($cabecalhos): string {
        preg_match('/name="idempotency_key" value="([0-9a-f-]{36})"/', (string) $this->como()->get('/expenses/create', $cabecalhos)->assertOk()->getContent(), $m);

        return $m[1] ?? '';
    };
    [$a, $b] = [$chave(), $chave()];

    expect(Str::isUuid($a))->toBeTrue()->and(Str::isUuid($b))->toBeTrue()->and($a)->not->toBe($b);
})->with(['tela clássica' => [[]], 'janela do PDV' => [['X-Requested-With' => 'XMLHttpRequest']]]);
