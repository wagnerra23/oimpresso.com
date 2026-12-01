<?php

declare(strict_types=1);
// @covers-us US-FISIO-024
// Cobre UC-FFI-08 (Fisio/Fiscal/Index.casos.md): o lote do dia sai da fila, só na empresa da sessão.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Services\ConfiguracaoClinica;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * POST /fisio/fiscal/lote-receita-saude (US-FISIO-024). Pagamentos gravados direto no núcleo, como
 * no FisioFiscalFilaTest. Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 * CPFs sintéticos (repetição de dígito).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_health_receipts', 'fisio_settings', 'transactions', 'transaction_payments'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    F::pacote([$this->b98, $this->b99]);
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->leitor98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
});

/** Paciente com CPF e um pagamento hoje. @return int id do pagamento */
function flrPagamento(int $biz, int $user, string $valor, ?string $cpf): int
{
    $pac = F::paciente($biz, $user);
    if ($cpf !== null) {
        DB::table('contacts')->where('id', $pac->contact_id)->update(['cpf_cnpj' => $cpf]);
    }
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'contact_id' => $pac->contact_id, 'created_by' => $user, 'essentials_duration' => 0,
        'transaction_date' => now(), 'final_total' => $valor, 'total_before_tax' => $valor,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $biz, 'transaction_id' => $venda, 'amount' => $valor, 'method' => 'cash',
        'is_return' => 0, 'paid_on' => now(), 'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function flrPost($t, array $extra = [])
{
    return $t->post('/fisio/fiscal/lote-receita-saude', array_merge([
        'dia' => now()->toDateString(), 'ocupacao' => '231', 'cpf_profissional' => str_repeat('3', 11), 'registro' => 'CREFITO 1',
    ], $extra));
}

it('UC-FFI-08 · o lote traz só os pendentes com CPF da empresa, no CSV do manual v2.1', function () {
    $pendente = flrPagamento($this->b98, $this->u98->id, '150.00', vsprintf('%s.%s.%s-%s', ['444', '444', '444', '44']));
    $enviado = flrPagamento($this->b98, $this->u98->id, '120.00', str_repeat('5', 11));
    flrPagamento($this->b98, $this->u98->id, '90.00', null);
    flrPagamento($this->b99, $this->u99->id, '70.00', str_repeat('6', 11));
    F::como($this, $this->u98);
    $this->post("/fisio/fiscal/recibos/{$enviado}/enviado", ['receipt_number' => 'RS-1'])->assertRedirect();

    $resp = flrPost($this)->assertOk();

    expect($resp->headers->get('Content-Disposition'))->toContain('receita-saude-'.now()->toDateString().'.csv');
    $linhas = explode("\r\n", rtrim((string) $resp->getContent(), "\r\n"));
    expect($linhas)->toHaveCount(1);
    $c = explode(';', $linhas[0]);
    expect($c)->toHaveCount(16)
        ->and($c[1])->toBe('R01.001.001')->and($c[2])->toBe('231')->and($c[3])->toBe('150,00')
        ->and($c[7])->toBe(str_repeat('4', 11))->and($c[8])->toBe(str_repeat('4', 11))
        ->and($c[14])->toBe(str_repeat('3', 11))->and($c[15])->toBe('CREFITO 1');
    expect($pendente)->toBeInt();
    // O lote não grava marca: o recibo segue pendente até o profissional marcar.
    expect(DB::table('fisio_health_receipts')->where('payment_id', $pendente)->exists())->toBeFalse();
});

it('UC-FFI-08 · o CPF do profissional fica salvo para o próximo lote e só os 2 últimos vão à tela', function () {
    flrPagamento($this->b98, $this->u98->id, '150.00', str_repeat('4', 11));
    F::como($this, $this->u98);

    flrPost($this, ['cpf_profissional' => vsprintf('%s.%s.%s-%s', ['333', '333', '333', '33'])])->assertOk();
    expect(app(ConfiguracaoClinica::class)->ler($this->b98, 'perfil.cpf', null, $this->u98->id))->toBe(str_repeat('3', 11));

    flrPost($this, ['cpf_profissional' => ''])->assertOk();
    $lote = F::props($this, $this->u98, '/fisio/fiscal', 'Fisio/Fiscal/Index', 'lote');
    expect($lote['tem_cpf'])->toBeTrue()->and($lote['cpf_fim'])->toBe('33')
        ->and(json_encode($lote))->not->toContain(str_repeat('3', 11));
});

it('UC-FFI-08 · sem CPF do profissional, sem recibo pendente ou sem fisio.editar não sai arquivo', function () {
    F::como($this, $this->u98);
    flrPost($this, ['cpf_profissional' => ''])->assertSessionHasErrors('cpf_profissional');
    flrPost($this)->assertSessionHasErrors('lote');
    flrPost($this, ['ocupacao' => '225'])->assertSessionHasErrors('ocupacao');

    flrPagamento($this->b98, $this->u98->id, '150.00', str_repeat('4', 11));
    F::como($this, $this->leitor98);
    flrPost($this)->assertForbidden();
});

it('UC-FFI-08 · a outra empresa não leva os recibos da 98', function () {
    flrPagamento($this->b98, $this->u98->id, '150.00', str_repeat('4', 11));
    F::como($this, $this->u99);

    flrPost($this)->assertSessionHasErrors('lote');
});
