<?php

declare(strict_types=1);
// @covers-us US-FIN-031
// Cobre UC-FCAN-01..04 e UC-FCAN-06 (resources/js/Pages/Financeiro/Unificado/Index.casos.md).
// UC-FCAN-05 (botão desabilitado com a explicação) é o vitest tests/js/financeiro-cancelar-com-pagamento.test.tsx.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Não se cancela título com pagamento (decisão [W] 2026-12-10).
 *
 * Antes, o cancelar em lote da Visão Unificada cancelava título `parcial` com a baixa valendo:
 * o dinheiro que entrou ficava num título cancelado e os totais de recebido/pago divergiam
 * entre telas (a Unificada tira do KPI a baixa de título cancelado). Agora a baixa ATIVA —
 * não é estorno e nenhum estorno aponta para ela — trava o cancelamento; estornada, libera.
 *
 * Pela rota real (POST /financeiro/unificado/bulk action=cancelar), tenant 98 contra o 99
 * (ADR 0358), nunca biz=4 nem biz=1. Cada caso roda numa transação desfeita no fim.
 * ⚠️ Skip fora do MySQL: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do Financeiro (MySQL).');
    }

    $business = $this->seededTenant();
    $this->biz = (int) $business->id;
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $business);
    session([
        'user.business_id' => $this->biz,
        'user.id'          => $this->user->id,
        'business.id'      => $this->biz,
        'business.name'    => $business->name,
        'business'         => ['id' => $this->biz, 'name' => $business->name, 'currency_symbol' => 'R$'],
        'is_admin'         => true,
    ]);
});

function fcanTitulo(int $biz, int $userId, float $valor, float $aberto, string $status): int
{
    $hoje = now();

    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => 'FCAN-'.bin2hex(random_bytes(4)), 'status' => $status,
        'tipo' => 'receber', 'cliente_descricao' => 'Cancelar com baixa', 'valor_total' => $valor,
        'valor_aberto' => $aberto, 'moeda' => 'BRL', 'emissao' => $hoje->toDateString(),
        'vencimento' => $hoje->toDateString(), 'competencia_mes' => $hoje->format('Y-m'),
        'origem' => 'manual', 'created_by' => $userId, 'created_at' => $hoje, 'updated_at' => $hoje,
    ]);
}

function fcanBaixa(int $biz, int $tituloId, int $userId, float $valor, ?int $estornoDe = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $biz, 'titulo_id' => $tituloId, 'valor_baixa' => $valor,
        'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'pix',
        'idempotency_key' => 'fcan-'.bin2hex(random_bytes(6)), 'estorno_de_id' => $estornoDe,
        'created_by' => $userId, 'created_at' => now(),
    ]);
}

function fcanStatus(int $id): string
{
    return (string) DB::table('fin_titulos')->where('id', $id)->value('status');
}

/** A linha do título no payload Inertia real de /financeiro/unificado (busca pelo número). */
function fcanShape(int $id): array
{
    $numero = (string) DB::table('fin_titulos')->where('id', $id)->value('numero');
    $resp = test()->actingAs(test()->user)->get('/financeiro/unificado?busca='.$numero);
    $linha = null;
    $resp->assertInertia(function ($page) use ($id, &$linha) {
        $linha = collect($page->toArray()['props']['lancamentos'] ?? [])->firstWhere('id', $id);
    });
    expect($linha)->toBeArray("Título {$id} não veio na lista da Visão Unificada");

    return $linha;
}

function fcanCancelar(array $ids)
{
    $resp = test()->actingAs(test()->user)->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => $ids]);
    if (in_array($resp->status(), [403, 404], true)) {
        test()->markTestSkipped('Gate do módulo Financeiro bloqueia neste ambiente ('.$resp->status().').');
    }

    return $resp;
}

it('UC-FCAN-01 · título sem pagamento cancela', function () {
    $t = fcanTitulo($this->biz, $this->user->id, 100, 100, 'aberto');

    fcanCancelar([$t])->assertSessionHasNoErrors()->assertRedirect();

    expect(fcanStatus($t))->toBe('cancelado');
});

it('UC-FCAN-02 · título com pagamento ativo não cancela e o status não muda', function () {
    $t = fcanTitulo($this->biz, $this->user->id, 100, 60, 'parcial');
    fcanBaixa($this->biz, $t, $this->user->id, 40);

    $resp = fcanCancelar([$t]);

    $resp->assertSessionHasErrors(['ids' => Titulo::MSG_CANCELAR_COM_BAIXA]);
    expect(fcanStatus($t))->toBe('parcial');
    expect((float) DB::table('fin_titulos')->where('id', $t)->value('valor_aberto'))->toBe(60.0);
    expect(Titulo::MSG_CANCELAR_COM_BAIXA)->toBe('Este título tem pagamento registrado. Estorne o pagamento antes de cancelar.');
});

it('UC-FCAN-03 · pagamento estornado libera o cancelamento', function () {
    $t = fcanTitulo($this->biz, $this->user->id, 100, 100, 'aberto');
    $b = fcanBaixa($this->biz, $t, $this->user->id, 40);
    fcanBaixa($this->biz, $t, $this->user->id, -40, $b);
    expect(Titulo::idsComBaixaAtiva($this->biz, [$t]))->toBe([]);

    fcanCancelar([$t])->assertSessionHasNoErrors();

    expect(fcanStatus($t))->toBe('cancelado');
});

it('UC-FCAN-04 · lote misto cancela só os livres e informa os pulados e o motivo', function () {
    $livre = fcanTitulo($this->biz, $this->user->id, 80, 80, 'aberto');
    $pago = fcanTitulo($this->biz, $this->user->id, 100, 70, 'parcial');
    fcanBaixa($this->biz, $pago, $this->user->id, 30);
    $quitado = fcanTitulo($this->biz, $this->user->id, 50, 0, 'quitado');
    fcanBaixa($this->biz, $quitado, $this->user->id, 50);

    $resp = fcanCancelar([$livre, $pago, $quitado]);

    $resp->assertSessionHasNoErrors();
    $flash = (string) session('success');
    expect($flash)->toContain('1 títulos cancelados em lote');
    expect($flash)->toContain('1 pulado por ter pagamento registrado (estorne o pagamento antes de cancelar)');
    expect($flash)->toContain('1 pulados (já quitados/cancelados)');
    expect(fcanStatus($livre))->toBe('cancelado');
    expect(fcanStatus($pago))->toBe('parcial');
    expect(fcanStatus($quitado))->toBe('quitado');

    // A tela recebe o mesmo sinal que o servidor usa para pular (o botão desabilitado lê dele).
    expect(fcanShape($pago)['tem_baixa_ativa'] ?? null)->toBeTrue();
});

it('UC-FCAN-06 · a trava lê só a empresa do usuário e o lote com título do 99 é recusado inteiro', function () {
    $b99 = (int) $this->seededSupportClientTenant()->id;
    expect($b99)->not->toBe($this->biz);

    $meu = fcanTitulo($this->biz, $this->user->id, 100, 100, 'aberto');
    $alheio = fcanTitulo($b99, $this->user->id, 100, 60, 'parcial');
    fcanBaixa($b99, $alheio, $this->user->id, 40);

    // O helper não enxerga baixa de outra empresa, nem com o id do título dela.
    expect(Titulo::idsComBaixaAtiva($this->biz, [$alheio]))->toBe([]);
    expect(Titulo::idsComBaixaAtiva($b99, [$alheio]))->toBe([$alheio]);

    fcanCancelar([$meu, $alheio])->assertSessionHasErrors('ids');

    expect(fcanStatus($meu))->toBe('aberto');
    expect(fcanStatus($alheio))->toBe('parcial');
});
