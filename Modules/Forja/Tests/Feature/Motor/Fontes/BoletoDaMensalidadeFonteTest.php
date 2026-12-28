<?php

declare(strict_types=1);

// @covers-uc UC-MOTOR-509 — mensalidade que ficou sem boleto vira cartão do Financeiro, pelo sinal do RecurringBilling.
// @covers-us US-RECURRINGBILLING-003

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\BoletoDaMensalidadeFonte;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Modules\Forja\Services\Motor\ResponsaveisDoMotor;
use Modules\RecurringBilling\Services\Motor\MensalidadeSemBoletoSinal;

uses(Tests\TestCase::class);

/**
 * Empresas fictícias 98 e 99 (ADR 0358). Ciclo de 14/12/2026. Todas as faturas da 98 vencem em 16/12,
 * assinatura no boleto, criadas em 07/12. Conta à mão, empresa 98:
 *  - F1 recusada duas vezes → `recusado`. F2 pedida em 13/12 e sem resposta → `sem_resposta`.
 *  - F3 pedida HOJE e sem resposta → fora (a rotina pergunta ao banco amanhã). F4 recusada e depois emitida
 *    → fora. F5 recusada e depois cancelada por gente → fora. F6 sem cobrança → só com o automático ligado.
 *  - F7 recusada, mas a assinatura é no Pix → fora.
 * Empresa 99: F8 recusada → só no ciclo da 99.
 */
const BDM_TABELAS = [
    'contacts' => ['business_id', 'name', 'type'],
    'rb_subscriptions' => ['business_id', 'contact_id', 'status', 'payment_method', 'deleted_at'],
    'rb_invoices' => ['business_id', 'subscription_id', 'contact_id', 'numero_documento', 'valor', 'status', 'vencimento', 'created_at', 'deleted_at'],
    'cobrancas' => ['business_id', 'origem_type', 'origem_id', 'tipo', 'status', 'payload_gateway', 'created_at'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    foreach (BDM_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                match (true) {
                    str_ends_with($c, '_id') => $t->unsignedInteger($c)->nullable(),
                    $c === 'valor' => $t->decimal($c, 15, 2)->nullable(),
                    default => $t->text($c)->nullable(),
                };
            }
        });
    }
    config(['recurringbilling.boleto_da_fatura' => false, 'fiscal.boleto_fatura_recorrente_business_ids' => []]);
    DB::table('contacts')->insert([
        ['id' => 1, 'business_id' => 98, 'name' => 'Cliente Alfa', 'type' => 'customer'],
        ['id' => 3, 'business_id' => 99, 'name' => 'Cliente Gama', 'type' => 'customer'],
    ]);
    DB::table('rb_subscriptions')->insert([
        ['id' => 1, 'business_id' => 98, 'contact_id' => 1, 'status' => 'active', 'payment_method' => 'boleto'],
        ['id' => 2, 'business_id' => 98, 'contact_id' => 1, 'status' => 'active', 'payment_method' => 'pix'],
        ['id' => 3, 'business_id' => 99, 'contact_id' => 3, 'status' => 'active', 'payment_method' => 'boleto'],
    ]);
    foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $id) {
        DB::table('rb_invoices')->insert(['id' => $id, 'business_id' => $id === 8 ? 99 : 98, 'subscription_id' => [7 => 2, 8 => 3][$id] ?? 1,
            'contact_id' => $id === 8 ? 3 : 1, 'numero_documento' => 'RB-'.$id, 'valor' => 149.90, 'status' => 'open',
            'vencimento' => '2026-12-16', 'created_at' => '2026-12-07 03:00:00']);
    }
    $motivo = json_encode(['recusa' => ['http' => 400, 'motivo' => 'pagador.cep: CEP inexistente']]);
    foreach ([[1, 'erro', '12'], [1, 'erro', '13'], [2, 'pending', '13'], [3, 'pending', '14'], [4, 'erro', '12'], [4, 'emitida', '13'],
        [5, 'erro', '12'], [5, 'cancelada', '13'], [7, 'erro', '13'], [8, 'erro', '13']] as [$fatura, $status, $dia]) {
        DB::table('cobrancas')->insert(['business_id' => $fatura === 8 ? 99 : 98, 'origem_type' => 'invoice', 'origem_id' => $fatura, 'tipo' => 'boleto',
            'status' => $status, 'payload_gateway' => $status === 'erro' ? $motivo : null, 'created_at' => "2026-12-{$dia} 05:00:00"]);
    }
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(BDM_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** @return list<Candidata> */
function bdmCartoes(int $biz): array
{
    return app(BoletoDaMensalidadeFonte::class)->candidatas(
        new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-14'), (array) config('projectmgmt.motor', []), null, 50000.0)
    );
}

it('UC-MOTOR-509 [T0]: recusada e sem resposta viram cartão, com o motivo do banco; emitida, cancelada, de hoje ou de outra empresa, não', function () {
    $c = bdmCartoes(98);

    expect(array_map(fn (Candidata $x) => [$x->chave, $x->explicacao['situacao']], $c))->toBe([['fatura:1', 'recusado'], ['fatura:2', 'sem_resposta']])
        ->and($c[0]->titulo)->toBe('Resolver o boleto da mensalidade de Cliente Alfa: o banco recusou o boleto (pagador.cep: CEP inexistente). Fatura RB-1, R$ '.number_format(149.90, 2, ',', '.').', vence 16/12')
        ->and($c[0]->objetivo)->toBe('caixa')
        ->and($c[0]->rsEmJogo)->toBe(149.90)
        ->and($c[0]->explicacao['tentativas'])->toBe(2)
        ->and($c[1]->titulo)->toContain('o banco não confirmou o boleto. Fatura RB-2')
        ->and(array_map(fn (Candidata $x) => $x->chave, bdmCartoes(99)))->toBe(['fatura:8']);
});

it('UC-MOTOR-509: fatura sem cobrança nenhuma só vira cartão na empresa com o boleto automático ligado', function () {
    config(['recurringbilling.boleto_da_fatura' => true, 'fiscal.boleto_fatura_recorrente_business_ids' => [98]]);
    DB::table('rb_invoices')->insert(['id' => 9, 'business_id' => 98, 'subscription_id' => 1, 'contact_id' => 1, 'numero_documento' => 'RB-9',
        'valor' => 10, 'status' => 'open', 'vencimento' => '2026-12-20', 'created_at' => '2026-12-14 03:00:00']); // de hoje: a rotina ainda vai passar

    expect(array_map(fn (Candidata $x) => [$x->chave, $x->explicacao['situacao']], bdmCartoes(98)))
        ->toBe([['fatura:1', 'recusado'], ['fatura:2', 'sem_resposta'], ['fatura:6', 'sem_boleto']]);
});

it('UC-MOTOR-509: rende quando a fatura ganha boleto; só conta dinheiro quando paga; fatura de outra empresa não mede', function () {
    $fonte = app(BoletoDaMensalidadeFonte::class);
    $tarefa = fn (int $f) => new Tarefa(['business_id' => 98, 'ciclo_data' => '2026-12-14', 'acao_tipo' => BoletoDaMensalidadeFonte::ACAO, 'explicacao' => ['referencia' => 'fatura:'.$f], 'rs_em_jogo' => 149.90]);
    $medir = fn (int $f) => $fonte->medir(98, $tarefa($f), CarbonImmutable::parse('2026-12-16'));

    expect($medir(1)['sucesso'])->toBeFalse()
        ->and($medir(4)['sucesso'])->toBeTrue()
        ->and($medir(4)['rs_recuperado'])->toBe(0.0)
        ->and($medir(8))->toBeNull();

    DB::table('rb_invoices')->where('id', 1)->update(['status' => 'paid']);
    expect($medir(1)['sucesso'])->toBeTrue()->and($medir(1)['rs_recuperado'])->toBe(149.90);
});

it('UC-MOTOR-509: está no catálogo, é do Financeiro, só revisa e não lê as tabelas do RecurringBilling', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Fontes/BoletoDaMensalidadeFonte.php'));

    expect((array) config('projectmgmt.motor.fontes'))->toContain(BoletoDaMensalidadeFonte::class)
        ->and(RelatorioMensal::ROTULOS)->toHaveKey(BoletoDaMensalidadeFonte::ACAO)
        ->and(ResponsaveisDoMotor::area(BoletoDaMensalidadeFonte::ACAO))->toBe('financeiro')
        ->and(ExecutorDeAcoes::ACOES)->not->toHaveKey(BoletoDaMensalidadeFonte::ACAO)
        ->and(app(LeitorDeSinais::class)->porNome('mensalidade_sem_boleto'))->toBeInstanceOf(MensalidadeSemBoletoSinal::class)
        ->and(preg_match("/DB::table\\(/", $src))->toBe(0)
        ->and(preg_match('/use Modules\\\\RecurringBilling\\\\/', $src))->toBe(0);
});
