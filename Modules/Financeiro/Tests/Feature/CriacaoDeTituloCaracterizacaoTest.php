<?php

declare(strict_types=1);

// @covers-us US-FIN-085

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Dto\BoletoDdaRecebido;
use Modules\Financeiro\Events\TituloCriado;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\DdaService;

uses(Tests\TestCase::class);

/**
 * US-FIN-085 — CARACTERIZAÇÃO dos criadores de título que repetiam a mesma receita.
 *
 * Escrito ANTES de migrar os criadores para o LancamentoDeTitulo e mantido depois: fixa,
 * campo a campo, o que cada um grava hoje, para a migração não mudar comportamento.
 *
 *  - Visão Unificada (POST /financeiro/unificado): R-/P- sequencial por empresa, aberto,
 *    valor_aberto = valor_total, BRL, emissão e competência de hoje, origem manual, TituloCriado.
 *  - Impostos (POST /financeiro/impostos/lancar): P- sequencial, guia DAS, competência da guia.
 *  - DDA (DdaService::aceitar): P- sequencial, competência do vencimento, forma boleto.
 *  - Cobrança paga e fechamento de caixa: caracterizados por OnCobrancaPagaCreateFinanceiroTituloTest,
 *    CobrancaPagaBusinessDoEventoContratoTest e CashRegisterBridgeFinanceiroTest (números
 *    fixos PG-/CX-, sem sequência), que seguem rodando sem mudança.
 *
 * Tenant 98 (ADR 0358) e 99 como vizinho: a sequência de um não conta a do outro.
 * Tudo em transação desfeita no fim (`fin_titulos` não aceita delete).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Caracterização usa o schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('fin_titulos ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view']);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function carSessao(\App\User $user, int $biz): void
{
    session([
        'user.business_id' => $biz,
        'user.id' => $user->id,
        'business.id' => $biz,
        'business.name' => 'Empresa teste',
        'business' => ['id' => $biz, 'name' => 'Empresa teste', 'currency_symbol' => 'R$'],
        'is_admin' => true,
    ]);
}

/** Planta um título com número alto na empresa, para provar a sequência MAX+1. */
function carSemente(int $biz, string $numero, string $tipo): void
{
    DB::table('fin_titulos')->insert([
        'business_id' => $biz, 'numero' => $numero, 'tipo' => $tipo, 'status' => 'aberto',
        'valor_total' => 1, 'valor_aberto' => 1, 'moeda' => 'BRL', 'emissao' => '2026-01-01',
        'vencimento' => '2026-01-01', 'competencia_mes' => '2026-01', 'origem' => 'manual',
        'created_by' => (int) DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id'),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function carUltimo(int $biz): Titulo
{
    return Titulo::withoutGlobalScopes()->where('business_id', $biz)->orderByDesc('id')->firstOrFail();
}

it('Visão Unificada: receber nasce R- sequencial da empresa, aberto, com os padrões de sempre', function () {
    Event::fake([TituloCriado::class]);
    carSemente($this->biz, 'R-941000', 'receber');
    carSemente($this->vizinho, 'R-977000', 'receber');
    carSessao($this->user, $this->biz);

    $resp = $this->actingAs($this->user)->post('/financeiro/unificado', [
        'tipo' => 'receber', 'valor_total' => 250.5, 'vencimento' => '2031-03-15',
        'cliente_descricao' => 'Caracterização receber', 'observacoes' => 'obs',
    ]);
    if (in_array($resp->status(), [403, 404], true)) {
        $this->markTestSkipped('Module gate bloqueia neste env.');
    }
    $resp->assertRedirect();

    $t = carUltimo($this->biz);
    expect($t->numero)->toBe('R-941001')
        ->and($t->tipo)->toBe('receber')
        ->and($t->status)->toBe('aberto')
        ->and((float) $t->valor_total)->toBe(250.5)
        ->and((float) $t->valor_aberto)->toBe(250.5)
        ->and($t->moeda)->toBe('BRL')
        ->and($t->emissao->toDateString())->toBe(now()->toDateString())
        ->and($t->vencimento->toDateString())->toBe('2031-03-15')
        ->and($t->competencia_mes)->toBe(now()->format('Y-m'))
        ->and($t->origem)->toBe('manual')
        ->and($t->origem_id)->toBeNull()
        ->and($t->cliente_descricao)->toBe('Caracterização receber')
        ->and($t->observacoes)->toBe('obs')
        ->and((int) $t->created_by)->toBe((int) $this->user->id)
        ->and((int) $t->updated_by)->toBe((int) $this->user->id);
    Event::assertDispatchedTimes(TituloCriado::class, 1);
});

it('Visão Unificada: pagar nasce P- e a sequência do pagar não anda com a do receber', function () {
    Event::fake([TituloCriado::class]);
    carSemente($this->biz, 'R-952000', 'receber');
    carSemente($this->biz, 'P-953000', 'pagar');
    carSessao($this->user, $this->biz);

    $resp = $this->actingAs($this->user)->post('/financeiro/unificado', [
        'tipo' => 'pagar', 'valor_total' => 99.9, 'vencimento' => '2031-03-20',
        'forma_pagamento' => 'pix',
    ]);
    if (in_array($resp->status(), [403, 404], true)) {
        $this->markTestSkipped('Module gate bloqueia neste env.');
    }
    $resp->assertRedirect();

    $t = carUltimo($this->biz);
    expect($t->numero)->toBe('P-953001')
        ->and($t->tipo)->toBe('pagar')
        ->and($t->forma_pagamento)->toBe('pix')
        ->and((float) $t->valor_aberto)->toBe(99.9);
});

it('Impostos: a guia DAS vira P- sequencial, aberta, na competência da guia', function () {
    Event::fake([TituloCriado::class]);
    $comp = now()->subMonthNoOverflow()->format('Y-m');
    carSemente($this->biz, 'P-963000', 'pagar');

    // Receita recebida na competência: um receber quitado com baixa no dia 5.
    $autor = (int) $this->user->id;
    $recebido = DB::table('fin_titulos')->insertGetId([
        'business_id' => $this->biz, 'numero' => 'CAR-'.uniqid(), 'tipo' => 'receber', 'status' => 'quitado',
        'valor_total' => 1000, 'valor_aberto' => 0, 'moeda' => 'BRL', 'emissao' => $comp.'-05',
        'vencimento' => $comp.'-05', 'competencia_mes' => $comp, 'origem' => 'manual',
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_titulo_baixas')->insert([
        'business_id' => $this->biz, 'titulo_id' => $recebido, 'valor_baixa' => 1000, 'juros' => 0,
        'multa' => 0, 'desconto' => 0, 'data_baixa' => $comp.'-05', 'meio_pagamento' => 'pix',
        'idempotency_key' => 'car_'.uniqid(), 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
    carSessao($this->user, $this->biz);

    $resp = $this->actingAs($this->user)->post('/financeiro/impostos/lancar', ['competencia' => $comp]);
    if (in_array($resp->status(), [403, 404], true)) {
        $this->markTestSkipped('Module gate bloqueia neste env.');
    }
    $resp->assertRedirect();

    $t = carUltimo($this->biz);
    $venc = Carbon::createFromFormat('Y-m-d', $comp.'-01')->addMonthNoOverflow()->setDay(20)->toDateString();
    expect($t->numero)->toBe('P-963001')
        ->and($t->tipo)->toBe('pagar')
        ->and($t->status)->toBe('aberto')
        ->and((float) $t->valor_total)->toBe((float) $t->valor_aberto)
        ->and((float) $t->valor_total)->toBeGreaterThan(0.0)
        ->and($t->moeda)->toBe('BRL')
        ->and($t->emissao->toDateString())->toBe(now()->toDateString())
        ->and($t->vencimento->toDateString())->toBe($venc)
        ->and($t->competencia_mes)->toBe($comp)
        ->and($t->origem)->toBe('manual')
        ->and($t->cliente_descricao)->toBe('DAS · Simples Nacional')
        ->and($t->metadata['guia'] ?? null)->toBe("das-{$comp}");
    Event::assertDispatchedTimes(TituloCriado::class, 1);
});

it('DDA: aceitar a sugestão cria P- sequencial com forma boleto e competência do vencimento', function () {
    if (! Schema::hasTable('fin_dda_boletos')) {
        $this->markTestSkipped('fin_dda_boletos ausente — rode migrate.');
    }
    Event::fake([TituloCriado::class]);
    carSemente($this->biz, 'P-974000', 'pagar');
    carSemente($this->vizinho, 'P-988000', 'pagar');

    $dda = app(DdaService::class);
    $codigo = '0339'.str_pad((string) random_int(0, PHP_INT_MAX), 40, '0', STR_PAD_LEFT);
    $s = $dda->registrar($this->biz, 'teste', new BoletoDdaRecebido($codigo, '11222333000181', 'Papelaria Exemplo', '321.09', Carbon::parse('2031-04-10')));

    $t = $dda->aceitar($this->biz, (int) $s->id, (int) $this->user->id);

    expect($t->numero)->toBe('P-974001')
        ->and((int) $t->business_id)->toBe($this->biz)
        ->and($t->tipo)->toBe('pagar')
        ->and($t->status)->toBe('aberto')
        ->and((float) $t->valor_total)->toBe(321.09)
        ->and((float) $t->valor_aberto)->toBe(321.09)
        ->and($t->moeda)->toBe('BRL')
        ->and($t->emissao->toDateString())->toBe(now()->toDateString())
        ->and($t->vencimento->toDateString())->toBe('2031-04-10')
        ->and($t->competencia_mes)->toBe('2031-04')
        ->and($t->origem)->toBe('manual')
        ->and($t->forma_pagamento)->toBe('boleto')
        ->and($t->cliente_descricao)->toBe('Papelaria Exemplo')
        ->and((int) ($t->metadata['dda_boleto_id'] ?? 0))->toBe((int) $s->id);
    Event::assertDispatchedTimes(TituloCriado::class, 1);
});
