<?php

declare(strict_types=1);
// @covers-us US-FISIO-022
// Cobre UC-FPK-07..09 (Fisio/Pacientes/Pacote.casos.md).

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\PacoteLancamento;
use Modules\Fisio\Observers\VendaDoPacoteObserver;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Venda do pacote pela venda do núcleo (US-FISIO-022). O Fisio liga a venda pelo id e nunca
 * grava valor; venda cancelada tira do saldo as sessões que sobraram. Tenant 98 contra 99
 * (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_packages', 'fisio_package_ledger', 'transactions', 'fin_titulos'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    F::pacote([$this->b98, $this->b99]);
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    $this->pac = F::paciente($this->b98, $this->u98->id);
    $this->saldo = app(SaldoDoPacote::class);
});

/** Venda finalizada gravada direto no núcleo (sem observer). */
function fpvVenda(int $biz, int $contato, int $user, string $status = 'final'): int
{
    return (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => $status, 'payment_status' => 'paid',
        'contact_id' => $contato, 'created_by' => $user, 'essentials_duration' => 0,
        'transaction_date' => now(), 'final_total' => '500.00', 'total_before_tax' => '500.00',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('UC-FPK-07 · liga a venda finalizada do paciente ao pacote e não grava título', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '10 sessões', 10, null, null, $this->u98->id);
    $venda = fpvVenda($this->b98, $this->pac->contact_id, $this->u98->id);
    $antes = DB::table('fin_titulos')->count();

    $opcoes = F::props($this, $this->u98, "/fisio/pacientes/{$this->pac->id}/pacote", 'Fisio/Pacientes/Pacote', 'vendas');
    expect(array_column($opcoes, 'id'))->toContain($venda);

    $this->post("/fisio/pacotes/{$pacote->id}/venda", ['transaction_id' => $venda])->assertRedirect()->assertSessionHasNoErrors();

    expect(Pacote::query()->findOrFail($pacote->id)->transaction_id)->toBe($venda)
        ->and(DB::table('fin_titulos')->count())->toBe($antes)
        ->and(array_column(F::props($this, $this->u98, "/fisio/pacientes/{$this->pac->id}/pacote", 'Fisio/Pacientes/Pacote', 'vendas'), 'id'))->not->toContain($venda);
});

it('UC-FPK-07 · a cobrança do pacote sai com o número da venda, e não com o do título', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '10 sessões', 10, null, null, $this->u98->id);
    $venda = fpvVenda($this->b98, $this->pac->contact_id, $this->u98->id);
    DB::table('transactions')->where('id', $venda)->update(['invoice_no' => 'FPK-0003']);
    $this->post("/fisio/pacotes/{$pacote->id}/venda", ['transaction_id' => $venda])->assertSessionHasNoErrors();
    DB::table('fin_titulos')->insert(['business_id' => $this->b98, 'numero' => 'FPK-R3', 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 500, 'valor_aberto' => 500,
        'emissao' => '2031-03-01', 'vencimento' => '2031-03-10', 'competencia_mes' => '2031-03', 'origem' => 'venda', 'origem_id' => $venda, 'created_by' => $this->u98->id]);

    expect(array_column(F::props($this, $this->u98, "/fisio/pacientes/{$this->pac->id}/pacote", 'Fisio/Pacientes/Pacote', 'cobranca'), 'numero'))->toBe(['Venda FPK-0003']);
});

it('UC-FPK-08 · recusa venda de outro paciente, de outra empresa, não finalizada ou já ligada', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, 'P', 4, null, null, $this->u98->id);
    $outroPaciente = F::paciente($this->b98, $this->u98->id);
    $daOutroPaciente = fpvVenda($this->b98, $outroPaciente->contact_id, $this->u98->id);
    $rascunho = fpvVenda($this->b98, $this->pac->contact_id, $this->u98->id, 'draft');
    $da99 = fpvVenda($this->b99, F::paciente($this->b99, $this->u99->id)->contact_id, $this->u99->id);

    foreach ([$daOutroPaciente, $rascunho, $da99] as $v) {
        $this->post("/fisio/pacotes/{$pacote->id}/venda", ['transaction_id' => $v])->assertSessionHasErrors('transaction_id');
    }
    expect(Pacote::query()->findOrFail($pacote->id)->transaction_id)->toBeNull();

    $boa = fpvVenda($this->b98, $this->pac->contact_id, $this->u98->id);
    $this->post("/fisio/pacotes/{$pacote->id}/venda", ['transaction_id' => $boa])->assertSessionHasNoErrors();
    $segundo = $this->saldo->abrir($this->pac, 'Q', 4, null, null, $this->u98->id);
    $this->post("/fisio/pacotes/{$segundo->id}/venda", ['transaction_id' => $boa])->assertSessionHasErrors('transaction_id');
    expect(Pacote::query()->findOrFail($segundo->id)->transaction_id)->toBeNull();
});

it('UC-FPK-09 · venda cancelada: sobra sai do saldo por estorno, pacote encerra, sessões usadas ficam', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '10 sessões', 10, null, null, $this->u98->id);
    foreach (range(1, 3) as $n) {
        $this->saldo->consumir($pacote, $this->u98->id, "agendamento:{$n}");
    }
    $venda = fpvVenda($this->b98, $this->pac->contact_id, $this->u98->id);
    $this->saldo->ligarVenda($pacote, $venda);

    // Pelo evento real do model, como o cancelamento do núcleo faz (forceFill + save).
    Transaction::query()->findOrFail($venda)->forceFill(['status' => 'cancelled'])->save();

    $p = Pacote::query()->findOrFail($pacote->id);
    expect($p->status)->toBe(Pacote::STATUS_ENCERRADO)
        ->and($this->saldo->saldo($p))->toBe(0)
        ->and(PacoteLancamento::where('package_id', $p->id)->where('kind', 'debito')->count())->toBe(3)
        ->and((int) PacoteLancamento::where('package_id', $p->id)->where('ref', 'venda_cancelada:'.$venda)->value('sessions'))->toBe(-7);

    // Idempotente: o mesmo aviso de novo não lança outro estorno.
    app(VendaDoPacoteObserver::class)->deleted(Transaction::query()->findOrFail($venda));
    expect(PacoteLancamento::where('package_id', $p->id)->where('ref', 'venda_cancelada:'.$venda)->count())->toBe(1);
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    $da = Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant()), $tipo);
    $this->u98->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('access_all_locations', 'web'));
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '10 sessões', 10, null, null, $this->u98->id);
    $venda = fpvVenda($this->b98, $this->pac->contact_id, $this->u98->id);
    $this->post("/fisio/pacotes/{$pacote->id}/venda", ['transaction_id' => $venda])->assertSessionHasNoErrors();
    $titulo = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $this->b98, 'numero' => 'FPK-PL', 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 500, 'valor_aberto' => 500, 'moeda' => 'BRL',
        'emissao' => '2031-03-01', 'vencimento' => '2031-03-10', 'competencia_mes' => '2031-03', 'origem' => 'venda', 'origem_id' => $venda, 'created_by' => $this->u98->id]);
    $ve = fn ($quem) => array_column(F::props($this, $quem, "/fisio/pacientes/{$this->pac->id}/pacote", 'Fisio/Pacientes/Pacote', 'cobranca'), 'id');
    expect($ve($this->u98))->toBe([$titulo])->and($ve($da))->toBe([]);
    // Quem recebe na recepção recebe a venda do pacote pela tela dela, mesmo marcada por outra pessoa na mesma loja.
    $da->givePermissionTo(collect(['sell.payments', 'direct_sell.view'])->map(fn ($p) => Spatie\Permission\Models\Permission::findOrCreate($p, 'web')));
    $da = App\User::findOrFail($da->id);
    DB::table('transactions')->where('id', $venda)->update(['payment_status' => 'due'] + ($tipo === 'loja' ? ['location_id' => $da->permitted_locations($this->b98)[0]] : []));
    session()->flush();
    $this->actingAs($da)->post('/payments', ['transaction_id' => $venda, 'amount' => '200,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertSessionHasNoErrors();
    expect((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(200.0);
    DB::table('transactions')->where('id', $venda)->update(['location_id' => null]);
    DB::table('fin_titulos')->where('id', $titulo)->update(['created_by' => $da->id]);
    $tipo === 'loja' && DB::table('transactions')->where('id', $venda)->update(['location_id' => $da->permitted_locations($this->b98)[0]]);
    expect($ve($da))->toBe([$titulo]);
})->with(Tests\Support\PessoaLimitada::TIPOS);
