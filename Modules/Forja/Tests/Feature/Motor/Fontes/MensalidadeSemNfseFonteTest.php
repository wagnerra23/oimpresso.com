<?php

declare(strict_types=1);

// @covers-uc UC-MOTOR-499 — mensalidade paga há mais de 24 h sem NFS-e vira cartão fiscal, pelo sinal do RecurringBilling.

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\MensalidadeSemNfseFonte;
use Modules\Forja\Services\Motor\Fontes\NfeRejeitadaFonte;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Modules\RecurringBilling\Services\Motor\MensalidadePagaSemNotaSinal;

uses(Tests\TestCase::class);

/**
 * Empresas fictícias 98 e 99 (ADR 0358). Ciclo de 14/12/2026 (00:00). Conta à mão, empresa 98:
 *  - F1 (assinatura 1, com nota) paga em 12/12 08:00, sem marca → entra, 40 horas sem nota, R$ 100,00.
 *  - F2 paga em 13/12 12:00 → menos de 24 h, fora. F3 tem a marca → fora. F4 é da assinatura 2, sem nota
 *    configurada → fora. F5 paga em 01/11 → mais de 30 dias, fora. F7 está em aberto → fora.
 * Empresa 99: F6 (assinatura 3, com nota) paga em 12/12, sem marca → só no ciclo da 99.
 */
const MSN_TABELAS = [
    'contacts' => ['business_id', 'name', 'type'],
    'rb_plans' => ['business_id', 'fiscal_type'],
    'rb_subscriptions' => ['business_id', 'contact_id', 'plan_id', 'status', 'metadata', 'deleted_at'],
    'rb_invoices' => ['business_id', 'subscription_id', 'contact_id', 'numero_documento', 'valor', 'status', 'vencimento', 'pago_em', 'metadata', 'deleted_at'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    foreach (MSN_TABELAS as $tabela => $colunas) {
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
    $nota = json_encode(['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Mensalidade']]);
    DB::table('contacts')->insert([
        ['id' => 1, 'business_id' => 98, 'name' => 'Cliente Alfa', 'type' => 'customer'],
        ['id' => 2, 'business_id' => 98, 'name' => 'Cliente Beta', 'type' => 'customer'],
        ['id' => 3, 'business_id' => 99, 'name' => 'Cliente Gama', 'type' => 'customer'],
    ]);
    DB::table('rb_subscriptions')->insert([
        ['id' => 1, 'business_id' => 98, 'contact_id' => 1, 'status' => 'active', 'metadata' => $nota],
        ['id' => 2, 'business_id' => 98, 'contact_id' => 2, 'status' => 'active', 'metadata' => null],
        ['id' => 3, 'business_id' => 99, 'contact_id' => 3, 'status' => 'active', 'metadata' => $nota],
    ]);
    $marca = json_encode(['nfse_despachada_em' => '2026-12-11T11:00:00-03:00']);
    foreach ([
        [1, 98, 1, 1, 'RB-1', 100, 'paid', '2026-12-12 08:00:00', null],
        [2, 98, 1, 1, 'RB-2', 100, 'paid', '2026-12-13 12:00:00', null],
        [3, 98, 1, 1, 'RB-3', 100, 'paid', '2026-12-11 08:00:00', $marca],
        [4, 98, 2, 2, 'RB-4', 80, 'paid', '2026-12-12 08:00:00', null],
        [5, 98, 1, 1, 'RB-5', 100, 'paid', '2026-11-01 08:00:00', null],
        [6, 99, 3, 3, 'RB-6', 999, 'paid', '2026-12-12 08:00:00', null],
        [7, 98, 1, 1, 'RB-7', 100, 'open', null, null],
    ] as [$id, $biz, $sub, $cid, $num, $valor, $status, $pago, $meta]) {
        DB::table('rb_invoices')->insert(['id' => $id, 'business_id' => $biz, 'subscription_id' => $sub, 'contact_id' => $cid,
            'numero_documento' => $num, 'valor' => $valor, 'status' => $status, 'vencimento' => '2026-12-10', 'pago_em' => $pago, 'metadata' => $meta]);
    }
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(MSN_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

function msnCtx(int $biz): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-14'), (array) config('projectmgmt.motor', []), null, 50000.0);
}

it('UC-MOTOR-499 [T0]: só a RB-1 vira cartão na 98, com os números da conta à mão', function () {
    $c = app(MensalidadeSemNfseFonte::class)->candidatas(msnCtx(98));

    expect($c)->toHaveCount(1);
    /** @var Candidata $um */
    $um = $c[0];
    expect($um->objetivo)->toBe('fiscal')
        ->and($um->acaoTipo)->toBe('emitir_nfse_mensalidade')
        ->and($um->chave)->toBe('fatura:1')
        ->and($um->titulo)->toBe('Emitir a NFS-e da mensalidade de Cliente Alfa: fatura RB-1, R$ 100,00, paga há 40 horas')
        ->and($um->rsEmJogo)->toBe(100.0)
        ->and($um->riscoFiscal)->toBeTrue()
        ->and($um->prazoCurto)->toBeTrue()
        ->and($um->explicacao['assinatura_id'])->toBe(1)
        ->and($um->explicacao['horas_sem_nota'])->toBe(40);
});

it('UC-MOTOR-499 [T0]: a 99 só vê a RB-6 dela, e a 98 nunca vê a RB-6', function () {
    $da99 = app(MensalidadeSemNfseFonte::class)->candidatas(msnCtx(99));
    $da98 = app(MensalidadeSemNfseFonte::class)->candidatas(msnCtx(98));

    expect(array_map(fn (Candidata $c) => $c->chave, $da99))->toBe(['fatura:6'])
        ->and(array_map(fn (Candidata $c) => $c->chave, $da98))->not->toContain('fatura:6');
});

it('UC-MOTOR-499 [T0]: a nota que vale é a da assinatura, senão a do plano da própria empresa', function () {
    DB::table('rb_plans')->insert([
        ['id' => 1, 'business_id' => 98, 'fiscal_type' => 'nfse'],
        ['id' => 2, 'business_id' => 99, 'fiscal_type' => 'nfse'],
    ]);
    $semNota = json_encode(['nota' => ['tipo' => 'none', 'servico' => null, 'descricao' => null]]);
    DB::table('rb_subscriptions')->where('id', 2)->update(['plan_id' => 2]);
    DB::table('rb_subscriptions')->insert([
        ['id' => 4, 'business_id' => 98, 'contact_id' => 1, 'plan_id' => 1, 'status' => 'active', 'metadata' => null],
        ['id' => 5, 'business_id' => 98, 'contact_id' => 2, 'plan_id' => 1, 'status' => 'active', 'metadata' => $semNota],
    ]);
    foreach ([[8, 4, 1, 'RB-8'], [9, 5, 2, 'RB-9']] as [$id, $sub, $cid, $num]) {
        DB::table('rb_invoices')->insert(['id' => $id, 'business_id' => 98, 'subscription_id' => $sub, 'contact_id' => $cid,
            'numero_documento' => $num, 'valor' => 60, 'status' => 'paid', 'vencimento' => '2026-12-10', 'pago_em' => '2026-12-12 08:00:00']);
    }

    $chaves = array_map(fn (Candidata $c) => $c->chave, app(MensalidadeSemNfseFonte::class)->candidatas(msnCtx(98)));

    // RB-8 herda a NFS-e do plano 1. RB-9 escolheu "sem nota" na assinatura. RB-4 aponta para o
    // plano 2, que é da 99, e por isso não herda nada.
    expect($chaves)->toBe(['fatura:1', 'fatura:8']);
});

it('UC-MOTOR-499: rende quando a fatura ganha a marca de nota despachada; fatura de outra empresa não mede', function () {
    $fonte = app(MensalidadeSemNfseFonte::class);
    $tarefa = new Tarefa(['business_id' => 98, 'ciclo_data' => '2026-12-14', 'acao_tipo' => 'emitir_nfse_mensalidade', 'explicacao' => ['referencia' => 'fatura:1'], 'rs_em_jogo' => 100.0]);
    $hoje = CarbonImmutable::parse('2026-12-16');

    expect($fonte->medir(98, $tarefa, $hoje)['sucesso'])->toBeFalse();

    DB::table('rb_invoices')->where('id', 1)->update(['metadata' => json_encode(['nfse_despachada_em' => '2026-12-15T09:00:00-03:00'])]);
    $m = $fonte->medir(98, $tarefa, $hoje);
    expect($m['sucesso'])->toBeTrue()->and($m['rs_recuperado'])->toBe(100.0);

    $alheia = new Tarefa(['business_id' => 98, 'ciclo_data' => '2026-12-14', 'acao_tipo' => 'emitir_nfse_mensalidade', 'explicacao' => ['referencia' => 'fatura:6'], 'rs_em_jogo' => 999.0]);
    expect($fonte->medir(98, $alheia, $hoje))->toBeNull();
});

it('UC-MOTOR-499: está no catálogo, só revisa, não duplica a NF-e rejeitada e não lê o RecurringBilling', function () {
    $fonte = app(MensalidadeSemNfseFonte::class);
    $src = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Fontes/MensalidadeSemNfseFonte.php'));

    expect((array) config('projectmgmt.motor.fontes'))->toContain(MensalidadeSemNfseFonte::class)
        ->and(RelatorioMensal::ROTULOS)->toHaveKey('emitir_nfse_mensalidade')
        ->and(ExecutorDeAcoes::ACOES)->not->toHaveKey('emitir_nfse_mensalidade')
        ->and($fonte->acaoTipo())->not->toBe(NfeRejeitadaFonte::ACAO)
        ->and(app(LeitorDeSinais::class)->porNome('mensalidade_paga_sem_nota'))->toBeInstanceOf(MensalidadePagaSemNotaSinal::class)
        ->and(preg_match("/DB::table\\('rb_/", $src))->toBe(0)
        ->and(preg_match('/use Modules\\\\RecurringBilling\\\\/', $src))->toBe(0);
});
