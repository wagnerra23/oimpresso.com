<?php
// @covers-us US-FIN-089

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\PagamentosSemDestinoAbertos;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-089 PR 2 — a tela de Cobrança lê as pendências de boleto pago sem título aberto
 * (UC-COB-08 do Cobranca/Index.casos.md). Só leitura: GET não resolve nem baixa nada.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 *
 * Números à mão: pendências de 150,00 e 33,35 na 98 → qtd 2, total 183,35. Uma resolvida
 * (99,90) e uma da 99 (500,00) não entram. Segundo caminho: a soma dos itens devolvidos.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_pagamentos_sem_destino', 'fin_titulos', 'cobrancas'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outro = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());

    $this->cobranca = fn (int $biz, string $pagador) => (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'gateway_external_id' => 'ext-' . uniqid(), 'tipo' => 'boleto', 'status' => 'paga',
        'valor_centavos' => 15000, 'valor_pago_centavos' => 15000, 'vencimento' => now()->toDateString(),
        'paga_em' => now(), 'payer_name' => $pagador, 'origem_type' => 'fin_titulo', 'origem_id' => 0,
        'idempotency_key' => 'idem-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->pendencia = fn (int $biz, float $valor, string $motivo = 'titulo_quitado', string $status = 'pendente', string $pagador = 'Pagador teste', ?int $tituloId = null)
        => DB::table('fin_pagamentos_sem_destino')->insertGetId([
            'business_id' => $biz, 'cobranca_id' => ($this->cobranca)($biz, $pagador), 'titulo_id' => $tituloId,
            'motivo' => $motivo, 'valor_pago' => $valor, 'paga_em' => now()->toDateString(), 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    // As pendências que já existam no tenant (base persistente do CT 100) entram como linha de base.
    $this->base = app(PagamentosSemDestinoAbertos::class)->listar($this->biz);
});

it('UC-COB-08 [T0] a Cobrança lista só as pendências abertas da própria empresa, com o total', function () {
    ($this->pendencia)($this->biz, 150.00, 'titulo_quitado');
    ($this->pendencia)($this->biz, 33.35, 'sem_conta', 'pendente', 'Pagador sem conta');
    ($this->pendencia)($this->biz, 99.90, 'titulo_cancelado', 'resolvido');
    ($this->pendencia)($this->outro, 500.00, 'titulo_cancelado', 'pendente', 'Pagador da 99');

    $r = app(PagamentosSemDestinoAbertos::class)->listar($this->biz);

    $somaItens = array_sum(array_map(fn ($i) => (int) round($i['valor_pago'] * 100), $r['itens']))
        - array_sum(array_map(fn ($i) => (int) round($i['valor_pago'] * 100), $this->base['itens']));
    expect($r['qtd'] - $this->base['qtd'])->toBe(2)
        ->and(number_format($r['total'] - $this->base['total'], 2, '.', ''))->toBe('183.35')
        ->and($somaItens)->toBe(18335)
        ->and(collect($r['itens'])->pluck('cliente')->all())->not->toContain('Pagador da 99')
        ->and(collect($r['itens'])->pluck('motivo')->all())->toContain('sem_conta', 'titulo_quitado');
});

it('UC-COB-08 · GET /financeiro/cobranca entrega pagamentosSemDestino no partial reload, sem mutar nada', function () {
    ($this->pendencia)($this->biz, 150.00);
    $antes = DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('status', 'pendente')->count();
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $resp = $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz, 'business.id' => $this->biz])
        ->get('/financeiro/cobranca', [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $versao,
            'X-Inertia-Partial-Component' => 'Financeiro/Cobranca/Index', 'X-Inertia-Partial-Data' => 'pagamentosSemDestino',
        ]);

    $resp->assertOk();
    $resp->assertJsonStructure(['props' => ['pagamentosSemDestino' => ['qtd', 'total', 'itens']]]);
    expect($resp->json('props.pagamentosSemDestino.qtd'))->toBe($antes)
        ->and(DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('status', 'pendente')->count())->toBe($antes);
});

it('UC-COB-08 · o número do título abre o título na Visão Unificada; sem título, sem link', function () {
    $titulo = fn (string $status) => Titulo::create([
        'business_id' => $this->biz, 'numero' => 'PSD-' . bin2hex(random_bytes(3)), 'tipo' => 'receber', 'status' => $status,
        'cliente_descricao' => 'Cliente link', 'valor_total' => 150.0, 'valor_aberto' => 0.0, 'moeda' => 'BRL',
        'emissao' => '2026-11-02', 'vencimento' => '2026-11-10', 'competencia_mes' => '2026-11', 'origem' => 'manual',
        'created_by' => $this->user->id,
    ]);
    $quitado = $titulo('quitado');
    $cancelado = $titulo('cancelado');
    $idQuitado = ($this->pendencia)($this->biz, 150.00, 'titulo_quitado', 'pendente', 'Pagador link', (int) $quitado->id);
    $idCancelado = ($this->pendencia)($this->biz, 150.00, 'titulo_cancelado', 'pendente', 'Pagador link', (int) $cancelado->id);
    $idSem = ($this->pendencia)($this->biz, 150.00, 'titulo_nao_encontrado');

    $itens = collect(app(PagamentosSemDestinoAbertos::class)->listar($this->biz)['itens'])->keyBy('id');

    expect($itens[$idQuitado]['titulo_href'])
        ->toBe('/financeiro/unificado?busca=' . $quitado->numero . '&data_campo=vencimento&data_inicio=2026-11-10&data_fim=2026-11-10')
        ->and($itens[$idCancelado]['titulo_href'])
        ->toBe('/financeiro/unificado?busca=' . $cancelado->numero . '&data_campo=vencimento&data_inicio=2026-11-10&data_fim=2026-11-10&arquivados=1')
        ->and($itens[$idSem]['titulo_href'])->toBeNull();
});
