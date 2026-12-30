<?php

declare(strict_types=1);
// @covers-us US-FISIO-023
// Cobre UC-FFI-01..06 (Fisio/Fiscal/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\ReciboSaude;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Documentos fiscais do dia (US-FISIO-023). A fila lê pagamentos do núcleo e não copia valor;
 * o Fisio grava só a marca do Receita Saúde. Vendas e pagamentos entram por DB::table (sem
 * observer do Financeiro). Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_health_receipts', 'transactions', 'transaction_payments'])) {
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

/** Venda paga hoje ao contato, gravada direto no núcleo. @return int id do pagamento */
function fffPagamento(int $biz, int $contato, int $user, string $valor): int
{
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'contact_id' => $contato, 'created_by' => $user, 'essentials_duration' => 0,
        'transaction_date' => now(), 'final_total' => $valor, 'total_before_tax' => $valor,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $biz, 'transaction_id' => $venda, 'amount' => $valor, 'method' => 'cash',
        'is_return' => 0, 'paid_on' => now(), 'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function fffRecibos($t, $user): array
{
    return F::props($t, $user, '/fisio/fiscal', 'Fisio/Fiscal/Index', 'recibos');
}

it('UC-FFI-01 · a fila traz o pagamento do dia de paciente, e não o de cliente que não é paciente', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    DB::table('contacts')->where('id', $pac->contact_id)->update(['cpf_cnpj' => str_pad('9', 11, '1', STR_PAD_LEFT)]);
    $doPaciente = fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '150.00');
    fffPagamento($this->b98, F::contato($this->b98, $this->u98->id, 'Cliente da loja'), $this->u98->id, '80.00');

    $fila = fffRecibos($this, $this->u98);

    expect(array_column($fila, 'payment_id'))->toBe([$doPaciente])
        ->and($fila[0]['status'])->toBe('pendente')
        ->and($fila[0]['cpf_ok'])->toBeTrue()
        ->and($fila[0]['cpf_fim'])->toBe('19')
        ->and($fila[0]['valor'])->toBe('150.0000');
});

it('UC-FFI-02 · sem CPF do pagador o recibo aparece "falta CPF" e o CPF nunca vai inteiro para a tela', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '90.00');

    $fila = fffRecibos($this, $this->u98);

    expect($fila[0]['cpf_ok'])->toBeFalse()->and($fila[0]['cpf_fim'])->toBeNull()
        ->and(array_key_exists('cpf_cnpj', $fila[0]))->toBeFalse();
});

it('UC-FFI-03 · marcar enviado é idempotente e não copia valor', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    $pg = fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '120.00');
    F::como($this, $this->u98);

    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['receipt_number' => 'RS-1'])->assertRedirect();
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['receipt_number' => 'RS-2'])->assertRedirect();

    $marcas = ReciboSaude::query()->where('payment_id', $pg)->get();
    expect($marcas)->toHaveCount(1)->and($marcas[0]->receipt_number)->toBe('RS-2')
        ->and(collect(DB::getSchemaBuilder()->getColumnListing('fisio_health_receipts'))->intersect(['amount', 'valor', 'paid_on'])->all())->toBe([])
        ->and(fffRecibos($this, $this->u98)[0]['status'])->toBe('enviado');
});

it('UC-FFI-04 · sem fisio.editar: vê a fila, não marca (403)', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    $pg = fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '60.00');
    F::como($this, $this->leitor98);

    $this->get('/fisio/fiscal')->assertOk();
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado")->assertForbidden();
    expect(ReciboSaude::query()->where('payment_id', $pg)->count())->toBe(0);
});

it('UC-FFI-05 · 98 contra 99: pagamento da 99 não entra na fila da 98 nem aceita marca dela', function () {
    $pac99 = F::paciente($this->b99, $this->u99->id);
    $pg99 = fffPagamento($this->b99, $pac99->contact_id, $this->u99->id, '200.00');
    $pac98 = F::paciente($this->b98, $this->u98->id);
    $pg98 = fffPagamento($this->b98, $pac98->contact_id, $this->u98->id, '70.00');

    // A 99 marca o próprio recibo (âncora: a marca da 99 existe quando a 98 lê e tenta marcar).
    F::como($this, $this->u99);
    $this->post("/fisio/fiscal/recibos/{$pg99}/enviado", ['receipt_number' => 'RS-99'])->assertRedirect();

    // Marca com a empresa ERRADA (99) no pagamento da 98: o status da 98 não a enxerga.
    DB::table('fisio_health_receipts')->insert([
        'business_id' => $this->b99, 'payment_id' => $pg98, 'marca' => 'enviado', 'receipt_number' => 'RS-FORJADO',
        'marked_by' => $this->u99->id, 'marked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $fila98 = fffRecibos($this, $this->u98);
    expect(array_column($fila98, 'payment_id'))->toBe([$pg98])
        ->and($fila98[0]['status'])->toBe('pendente');

    F::como($this, $this->u98);
    $this->post("/fisio/fiscal/recibos/{$pg99}/enviado", ['receipt_number' => 'RS-98'])->assertNotFound();

    // Para a 99 o pagamento dela está na fila, marcado; a marca dela não mudou com a tentativa da 98.
    $fila99 = collect(fffRecibos($this, $this->u99))->keyBy('payment_id');
    expect($fila99->keys()->all())->toContain($pg99)->not->toContain($pg98)
        ->and($fila99[$pg99]['status'])->toBe('enviado');
    // SUPERADMIN: confere as duas empresas no banco, por fora do escopo.
    expect(ReciboSaude::withoutGlobalScopes()->where('payment_id', $pg99)->get(['business_id', 'receipt_number'])->map(fn ($r) => [(int) $r->business_id, $r->receipt_number])->all())
        ->toBe([[$this->b99, 'RS-99']]);
});

it('UC-FFI-06 · marcar "retificar" num recibo enviado: uma marca só, mantém o número, sem copiar valor', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    $pg = fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '130.00');
    F::como($this, $this->u98);
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['receipt_number' => 'RS-7'])->assertRedirect();

    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['marca' => 'retificar'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['marca' => 'retificar'])->assertRedirect()->assertSessionHasNoErrors();

    $marcas = ReciboSaude::query()->where('payment_id', $pg)->get();
    expect($marcas)->toHaveCount(1)
        ->and($marcas[0]->marca)->toBe(ReciboSaude::RETIFICAR)
        ->and($marcas[0]->receipt_number)->toBe('RS-7');
    $linha = fffRecibos($this, $this->u98)[0];
    expect($linha['status'])->toBe('retificar')->and($linha['numero'])->toBe('RS-7');

    // Retificado no Receita Saúde: marcar enviado de novo volta a "enviado" com o número novo.
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['receipt_number' => 'RS-8'])->assertRedirect();
    expect(ReciboSaude::query()->where('payment_id', $pg)->value('marca'))->toBe(ReciboSaude::ENVIADO);
});

it('UC-FFI-06 · recibo pendente não vira "retificar", e marca desconhecida é recusada', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    $pg = fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '45.00');
    F::como($this, $this->u98);

    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['marca' => 'retificar'])->assertSessionHasErrors('marca');
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['marca' => 'cancelado'])->assertSessionHasErrors('marca');
    expect(ReciboSaude::query()->where('payment_id', $pg)->count())->toBe(0);
});

it('UC-FFI-06 · sem fisio.editar não marca "retificar" (403) e a marca não muda', function () {
    $pac = F::paciente($this->b98, $this->u98->id);
    $pg = fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '55.00');
    F::como($this, $this->u98);
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['receipt_number' => 'RS-1'])->assertRedirect();

    F::como($this, $this->leitor98);
    $this->post("/fisio/fiscal/recibos/{$pg}/enviado", ['marca' => 'retificar'])->assertForbidden();
    expect(ReciboSaude::query()->where('payment_id', $pg)->value('marca'))->toBe(ReciboSaude::ENVIADO);
});

it('UC-FFI-06 · 98 contra 99: a 98 não marca "retificar" no recibo da 99 (404) e a marca da 99 não muda', function () {
    $pac99 = F::paciente($this->b99, $this->u99->id);
    $pg99 = fffPagamento($this->b99, $pac99->contact_id, $this->u99->id, '210.00');
    F::como($this, $this->u99);
    $this->post("/fisio/fiscal/recibos/{$pg99}/enviado", ['receipt_number' => 'RS-99'])->assertRedirect();

    F::como($this, $this->u98);
    $this->post("/fisio/fiscal/recibos/{$pg99}/enviado", ['marca' => 'retificar'])->assertNotFound();

    // SUPERADMIN: confere a marca da 99 no banco, por fora do escopo.
    expect(ReciboSaude::withoutGlobalScopes()->where('payment_id', $pg99)->get(['business_id', 'marca'])->map(fn ($r) => [(int) $r->business_id, $r->marca])->all())
        ->toBe([[$this->b99, ReciboSaude::ENVIADO]]);
});

/** Baixa feita na tela do Financeiro: título da venda, sem pagamento lançado na venda. @return array{venda: int, titulo: int, baixa: int} */
function fffBaixa(int $biz, int $contato, int $user, string $valor, array $doTitulo = [], array $daBaixa = []): array
{
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $contato, 'created_by' => $user, 'essentials_duration' => 0, 'transaction_date' => now(), 'final_total' => $valor, 'total_before_tax' => $valor, 'created_at' => now(), 'updated_at' => now()]);
    $titulo = (int) DB::table('fin_titulos')->insertGetId($doTitulo + ['business_id' => $biz, 'numero' => 'FX-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => $contato, 'valor_total' => $valor, 'valor_aberto' => 0, 'moeda' => 'BRL', 'emissao' => today(), 'vencimento' => today(), 'competencia_mes' => now()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $venda, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $baixa = (int) DB::table('fin_titulo_baixas')->insertGetId($daBaixa + ['business_id' => $biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => today(), 'meio_pagamento' => 'pix', 'idempotency_key' => (string) Illuminate\Support\Str::uuid(), 'created_by' => $user, 'created_at' => now()]);

    return ['venda' => $venda, 'titulo' => $titulo, 'baixa' => $baixa];
}

it('UC-FFI-09 · o recebido na tela do Financeiro entra na fila uma vez, em partes também, e aceita as marcas', function () {
    if (! Illuminate\Support\Facades\Schema::hasTable('fisio_health_receipts_baixas')) {
        $this->markTestSkipped('Exige as migrations do Fisio (ADR 0358).');
    }
    $pac = F::paciente($this->b98, $this->u98->id);
    DB::table('contacts')->where('id', $pac->contact_id)->update(['cpf_cnpj' => str_pad('9', 11, '1', STR_PAD_LEFT)]);
    [$c, $u] = [$pac->contact_id, $this->u98->id];
    $a = fffBaixa($this->b98, $c, $u, '200.00');
    // Em partes: a baixa fica num título filho, e a origem está no pai.
    $filho = fffBaixa($this->b98, $c, $u, '50.00', ['origem' => 'manual', 'origem_id' => null, 'titulo_pai_id' => $a['titulo']]);
    // Não entram: espelho do pagamento da venda, desconto, estornada, título que não é de venda e quem não é paciente.
    fffBaixa($this->b98, $c, $u, '11.00', [], ['transaction_payment_id' => fffPagamento($this->b98, $c, $u, '11.00')]);
    fffBaixa($this->b98, $c, $u, '12.00', [], ['meio_pagamento' => 'desconto']);
    $e = fffBaixa($this->b98, $c, $u, '13.00');
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->b98, 'titulo_id' => $e['titulo'], 'valor_baixa' => '-13.00', 'data_baixa' => today(), 'meio_pagamento' => 'pix', 'idempotency_key' => (string) Illuminate\Support\Str::uuid(), 'estorno_de_id' => $e['baixa'], 'created_by' => $u, 'created_at' => now()]);
    fffBaixa($this->b98, $c, $u, '14.00', ['origem' => 'manual', 'origem_id' => null]);
    fffBaixa($this->b98, F::contato($this->b98, $u, 'Cliente da loja'), $u, '15.00');
    $antigo = fffBaixa($this->b98, $c, $u, '16.00');
    DB::table('transaction_payments')->insert(['business_id' => $this->b98, 'transaction_id' => $antigo['venda'], 'amount' => '16.00', 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(), 'created_by' => $u, 'created_at' => now(), 'updated_at' => now()]);

    $fila = collect(fffRecibos($this, $this->u98));
    expect($fila->whereNotNull('baixa_id')->pluck('valor', 'baixa_id')->all())->toBe([$a['baixa'] => '200.0000', $filho['baixa'] => '50.0000'])
        ->and($fila->whereNotNull('payment_id')->pluck('valor')->all())->toBe(['11.0000', '16.0000']);

    F::como($this, $this->u98);
    $url = '/fisio/fiscal/recibos/baixa/'.$a['baixa'].'/enviado';
    $this->post($url, ['marca' => 'retificar'])->assertSessionHasErrors('marca');
    $this->post($url, ['receipt_number' => 'RS-1'])->assertSessionHasNoErrors();
    $this->post($url, ['receipt_number' => 'RS-2'])->assertSessionHasNoErrors();
    expect(DB::table('fisio_health_receipts_baixas')->where('titulo_baixa_id', $a['baixa'])->pluck('receipt_number')->all())->toBe(['RS-2']);
    // O lote do dia leva só o que falta: a parte de 50 e os dois pagamentos da venda.
    $lote = app(Modules\Fisio\Services\Fiscal\LoteReceitaSaude::class)->pagamentos($this->b98, today()->toDateString());
    expect(collect($lote)->pluck('valor')->sort()->values()->all())->toBe(['11.0000', '16.0000', '50.0000']);
    $this->post($url, ['marca' => 'retificar'])->assertSessionHasNoErrors();
    expect(collect(fffRecibos($this, $this->u98))->firstWhere('baixa_id', $a['baixa'])['status'])->toBe('retificar');

    F::como($this, $this->leitor98);
    $this->post($url)->assertForbidden();
    F::como($this, $this->u99);
    $this->post($url)->assertNotFound();
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    if (! Illuminate\Support\Facades\Schema::hasTable('fisio_health_receipts_baixas')) {
        $this->markTestSkipped('Exige as migrations do Fisio (ADR 0358).');
    }
    $pac = F::paciente($this->b98, $this->u98->id);
    DB::table('contacts')->where('id', $pac->contact_id)->update(['cpf_cnpj' => str_pad('9', 11, '1', STR_PAD_LEFT)]);
    $this->u98->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('access_all_locations', 'web'));
    $da = Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant()), $tipo);
    $loja = $tipo === 'loja' ? (int) $da->permitted_locations($this->b98)[0] : Tests\Support\EstoqueFixture::locationId($this->b98, '-FFI-');
    $outra = Tests\Support\EstoqueFixture::locationId($this->b98, '-FFO-'.uniqid());
    $baixas = [fffBaixa($this->b98, $pac->contact_id, $this->u98->id, '200.00'), fffBaixa($this->b98, $pac->contact_id, $this->u98->id, '777.00')];
    $pagos = [fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '20.00'), fffPagamento($this->b98, $pac->contact_id, $this->u98->id, '77.00')];
    $vendaDo = fn (int $pago) => (int) DB::table('transaction_payments')->where('id', $pago)->value('transaction_id');
    DB::table('transactions')->whereIn('id', [$baixas[0]['venda'], $vendaDo($pagos[0])])->update(['location_id' => $loja] + ($tipo === 'centro' ? ['created_by' => $da->id] : []));
    DB::table('transactions')->whereIn('id', [$baixas[1]['venda'], $vendaDo($pagos[1])])->update(['location_id' => $outra]);
    $tipo === 'centro' && DB::table('fin_titulos')->where('id', $baixas[0]['titulo'])->update(['created_by' => $da->id]);

    $valores = fn ($quem) => collect(fffRecibos($this, $quem))->pluck('valor')->map(fn ($v) => (float) $v)->sort()->values()->all();
    $lote = fn () => collect(app(Modules\Fisio\Services\Fiscal\LoteReceitaSaude::class)->pagamentos($this->b98, today()->toDateString()))->pluck('valor')->map(fn ($v) => (float) $v)->sort()->values()->all();
    expect($valores($this->u98))->toBe([20.0, 77.0, 200.0, 777.0])->and($lote())->toBe([20.0, 77.0, 200.0, 777.0])
        ->and($valores($da))->toBe([20.0, 200.0])->and($lote())->toBe([20.0, 200.0]);
    $aviso = fn ($quem) => F::props($this, $quem, '/fisio/fiscal', 'Fisio/Fiscal/Index', 'so_parte');
    expect([$aviso($this->u98), $aviso($da)])->toBe([[false], [true]]);
    $marcar = fn (string $url) => $this->post("/fisio/fiscal/recibos/{$url}/enviado", ['receipt_number' => 'RS-9'])->status();
    expect([$marcar('baixa/'.$baixas[1]['baixa']), $marcar((string) $pagos[1])])->toBe([404, 404])->and([$marcar('baixa/'.$baixas[0]['baixa']), $marcar((string) $pagos[0])])->toBe([302, 302]);
})->with(Tests\Support\PessoaLimitada::TIPOS);
