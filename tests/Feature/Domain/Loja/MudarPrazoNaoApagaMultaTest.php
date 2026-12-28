<?php

declare(strict_types=1);

use App\Services\Loja\CobrancaDoAtraso;
use App\Services\Loja\RegrasDaLoja;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

require_once __DIR__.'/../../../../Modules/Financeiro/Tests/Support/rotinas.php';

/**
 * Mudar a data, o prazo ou a situação da venda, ou o vencimento da parcela, não apaga a multa e os juros já devidos (chave
 * `juros_no_crediario`), a não ser de quem pode dispensar.
 *
 * CONTA À MÃO (multa 2%, juros 8% ao mês): 100,00 vencida há 40 dias → 2,00 + 10,67 = 12,67 a mais.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $mu = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(\App\Utils\ModuleUtil::class, $mu);
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $permissoes = ['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update', 'sell.payments', 'edit_sell_payment', 'edit_product_price_from_sale_screen',
        'access_all_locations', 'financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.titulo.agrupar', 'financeiro.contas_receber.create'];
    $this->pessoa = $this->usuarioComPermissoes($permissoes, $this->loja->empresa);
    $this->chefe = $this->usuarioComPermissoes([...$permissoes, 'financeiro.juros.dispensar'], $this->loja->empresa);
    $this->loja->como($this->pessoa);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Prazo');
    $this->regra = fn (string $k, mixed $v) => app(RegrasDaLoja::class)->definir($this->biz, $k, $v);
    $this->ligar = function (): void {
        foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $k => $v) {
            ($this->regra)($k, $v);
        }
    };
    /** A edição da tela, só com o que muda. Devolve '' se gravou, ou o motivo. */
    $this->editar = function (int $venda, array $muda): string {
        session()->forget('status');
        $l = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->first();
        $v = DB::table('transactions')->where('id', $venda)->first();
        $pt = fn ($n) => number_format((float) $n, 2, ',', '');
        $marca = 'ed '.uniqid();
        $this->from("/sells/{$venda}/edit")->put("/pos/{$venda}", $muda + [
            'transaction_date' => Carbon::parse($v->transaction_date)->format('d/m/Y H:i'), 'contact_id' => $v->contact_id, 'location_id' => $v->location_id, 'status' => 'final',
            'pay_term_number' => $v->pay_term_number, 'pay_term_type' => $v->pay_term_type, 'final_total' => $pt($v->final_total), 'staff_note' => $marca,
            'discount_type' => 'fixed', 'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'change_return' => $pt(0),
            'products' => [['transaction_sell_lines_id' => $l->id, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => $pt($l->quantity),
                'unit_price' => $pt($l->unit_price), 'unit_price_inc_tax' => $pt($l->unit_price_inc_tax), 'item_tax' => $pt(0), 'tax_id' => null,
                'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => '']],
        ]);

        return DB::table('transactions')->where('id', $venda)->value('staff_note') === $marca ? '' : (string) session('status.msg');
    };
    $this->devido = function (int $venda): float {
        $p = app(CobrancaDoAtraso::class)->parcelas($this->biz, $this->cliente, now()->toDateString(), $venda);

        return (array_sum(array_column($p, 'multa')) + array_sum(array_column($p, 'juros'))) / 100;
    };
    $this->hoje = now()->format('d/m/Y H:i');
});

it('UC-VLOJ-781 · rascunho, data nova ou prazo maior na venda vencida é recusado com a conta; antecipar, mudar o texto e quem pode dispensar seguem', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    $venceu = now()->subDays(40)->format('d/m/Y');
    foreach ([
        'Voltar esta venda a rascunho' => ['status' => 'draft'],
        'Mudar a data ou o prazo desta venda' => ['transaction_date' => $this->hoje],
        'Mudar a data ou o prazo desta venda ' => ['pay_term_number' => 90],
        'Voltar esta venda a rascunho ' => ['status' => 'quotation'],
    ] as $texto => $muda) {
        expect(($this->editar)($venda, $muda))->toBe(trim($texto)." apagaria a multa e os juros da parcela vencida em {$venceu}, hoje R$ 12,67, e seu usuário não pode dispensar multa e juros. "
            .'Receba o que venceu antes, ou peça a quem pode dispensar.')->and(($this->devido)($venda))->toBe(12.67);
    }
    expect(DB::table('transactions')->where('id', $venda)->value('status'))->toBe('final')->and($this->loja->aberto($venda))->toBe(100.0);

    // Só o texto, ou o vencimento para antes (45 dias de atraso: 2,00 + 12,00).
    expect(($this->editar)($venda, []))->toBe('')->and(($this->devido)($venda))->toBe(12.67)
        ->and(($this->editar)($venda, ['pay_term_number' => 25]))->toBe('')->and(($this->devido)($venda))->toBe(14.0);

    // Quem pode dispensar muda; e venda em dia muda à vontade.
    $emDia = $this->loja->vender($this->cliente, 50);
    expect(($this->editar)($emDia, ['pay_term_number' => 60]))->toBe('')->and(($this->editar)($emDia, ['status' => 'draft']))->toBe('');
    $this->loja->como($this->chefe);
    expect(($this->editar)($venda, ['transaction_date' => $this->hoje]))->toBe('')->and(($this->devido)($venda))->toBe(0.0);
});

it('UC-VLOJ-781 · o carnê vencido não se refaz para adiar, nem muda pela data da venda', function () {
    ($this->ligar)();
    ($this->regra)('crediario', true);
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    $this->loja->parcelar($venda, [[-40, 50], [30, 50]]); // 50,00: 1,00 + 5,33
    $antes = ($this->devido)($venda);
    expect($antes)->toBe(6.33)
        ->and(($this->editar)($venda, ['refazer_parcelas' => ['quantidade' => 2, 'primeiro' => now()->addDays(30)->toDateString()]]))->toContain('Refazer as parcelas apagaria')->toContain('R$ 6,33')
        ->and(($this->devido)($venda))->toBe(6.33)
        ->and(($this->editar)($venda, ['transaction_date' => now()->subDays(60)->format('d/m/Y H:i')]))->toContain('Mudar a data ou o prazo')->and(($this->editar)($venda, []))->toBe('')
        ->and(($this->devido)($venda))->toBe(6.33);
});

it('UC-VLOJ-781 · pela integração, a mesma recusa', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    DB::table('business')->where('id', $this->biz)->update(['transaction_edit_days' => 365]);
    $api = function (array $corpo) use ($venda): string {
        session()->flush();
        Passport::actingAs($this->pessoa, [], 'api');
        $r = $this->putJson("/connector/api/sell/{$venda}", $corpo);
        auth()->shouldUse('web');

        return (string) json_encode($r->json(), JSON_UNESCAPED_UNICODE);
    };
    expect($api(['transaction_date' => now()->toDateTimeString()]))->toContain('apagaria a multa e os juros')
        ->and($api(['status' => 'draft']))->toContain('apagaria a multa e os juros')->and(($this->devido)($venda))->toBe(12.67);
    ($this->regra)('juros_no_crediario', false);
    expect($api(['status' => 'draft']))->not->toContain('apagaria')->and(Transaction::findOrFail($venda)->status)->toBe('draft');
});

it('UC-VLOJ-782 · mudar o vencimento da parcela, agrupar, renegociar ou trocar por cheque não apaga o que já é devido', function () {
    ($this->ligar)();
    ($this->regra)('crediario', true);
    foreach (['renegociar', 'cheques'] as $f) {
        DB::table('fin_recursos')->updateOrInsert(['business_id' => $this->biz, 'recurso' => $f], ['ligado' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
    $a = $this->loja->venderVencida($this->cliente, 100, 40);
    $b = $this->loja->venderVencida($this->cliente, 100, 40);
    [$ta, $tb] = [(int) $this->loja->titulo($a)->id, (int) $this->loja->titulo($b)->id];
    $adiante = now()->addDays(30)->toDateString();
    $plano = DB::table('fin_planos_conta')->where('business_id', $this->biz)->where('tipo', 'receita')->where('aceita_lancamento', 1)->orderByDesc('codigo')->value('codigo');
    $acordo = fn (float $acrescimo) => $this->post('/financeiro/unificado/renegociar', ['ids' => [$ta, $tb], 'acrescimo' => $acrescimo, 'desconto' => 0, 'entrada' => 0, 'parcelas' => 2, 'primeiro' => $adiante, 'meio_pagamento' => 'pix']);
    $rotina = fn (string $qual, array $dados) => $this->postJson("/financeiro/rotinas/{$qual}/previa", ['dados' => $dados]);
    $portas = [
        'visão unificada' => fn () => $this->put("/financeiro/unificado/{$ta}", ['vencimento' => $adiante, 'cliente_descricao' => 'x']),
        'agrupar' => fn () => $this->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$ta, $tb], 'payload' => ['vencimento' => $adiante]]),
        'acordo' => fn () => $acordo(25.33),
        'renegociação' => fn () => $rotina('renegociar', ['titulos' => [$ta, $tb], 'acrescimo' => 0, 'parcelas' => 2, 'primeiro' => $adiante]),
        'cheque' => fn () => $rotina('cheque-recebido', ['titulo' => $ta, 'banco' => 'Banco', 'numero' => '1', 'emitente' => 'Fictícia', 'bom_para' => $adiante]),
        'app' => function () use ($ta, $adiante, $plano) {
            Passport::actingAs(auth()->user(), [], 'api');

            return $this->patchJson("/api/app/financeiro/lancamentos/{$ta}", ['descricao' => 'x', 'valor' => 100, 'vencimento' => $adiante, 'emissao' => now()->subDays(70)->toDateString(),
                'competencia' => now()->format('Y-m'), 'plano_codigo' => $plano], ['Idempotency-Key' => (string) Str::uuid()]);
        },
    ];
    $vence = fn (int $t): string => substr((string) DB::table('fin_titulos')->where('id', $t)->value('vencimento'), 0, 10);
    $tentar = function (callable $porta): string {
        session()->forget(['errors', 'status', 'success']);
        $r = $porta();
        auth()->shouldUse('web');

        return html_entity_decode((string) json_encode([$r->headers->get('content-type') === 'application/json' ? $r->json() : null, session('errors')?->all(), $r->status()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    };
    foreach ($portas as $nome => $porta) {
        $this->loja->como($this->pessoa);
        expect($tentar($porta))->toContain('apagaria a multa e os juros')->and($vence($ta))->toBe(now()->subDays(40)->toDateString());
    }
    expect(($this->devido)($a))->toBe(12.67)->and(DB::table('fin_titulos')->where('cliente_id', $this->cliente)->count())->toBe(2);

    // Com os 25,34 dentro (2 × 12,67), o acordo sai; e adiar o que ainda não venceu também.
    $this->loja->como($this->pessoa);
    $c = $this->loja->vender($this->cliente, 40);
    $this->put('/financeiro/unificado/'.$this->loja->titulo($c)->id, ['vencimento' => now()->addDays(60)->toDateString(), 'cliente_descricao' => 'x'])->assertSessionHasNoErrors();
    expect($vence((int) $this->loja->titulo($c)->id))->toBe(now()->addDays(60)->toDateString());
    $acordo(25.34)->assertSessionHasNoErrors();
    expect($this->loja->aberto($a))->toBe(0.0);

    // Quem pode dispensar muda o vencimento; com a chave desligada, qualquer um.
    $d = $this->loja->venderVencida($this->cliente, 100, 40);
    $td = (int) $this->loja->titulo($d)->id;
    $this->loja->como($this->chefe);
    $this->put("/financeiro/unificado/{$td}", ['vencimento' => now()->toDateString(), 'cliente_descricao' => 'x'])->assertSessionHasNoErrors();
    expect($vence($td))->toBe(now()->toDateString());
});

it('UC-VLOJ-781 · UC-VLOJ-782 · com a chave desligada, tudo muda como antes, e a vizinha não muda a parcela da outra', function () {
    $venda = $this->loja->venderVencida($this->cliente, 100, 40);
    $titulo = (int) $this->loja->titulo($venda)->id;
    $this->put("/financeiro/unificado/{$titulo}", ['vencimento' => now()->addDays(5)->toDateString(), 'cliente_descricao' => 'x'])->assertSessionHasNoErrors();
    expect(substr((string) DB::table('fin_titulos')->where('id', $titulo)->value('vencimento'), 0, 10))->toBe(now()->addDays(5)->toDateString())
        ->and(($this->editar)($venda, ['transaction_date' => $this->hoje]))->toBe('')->and(($this->editar)($venda, ['status' => 'draft']))->toBe('');

    // [T0]
    $outra = $this->loja->venderVencida($this->cliente, 100, 40);
    $titulo = (int) $this->loja->titulo($outra)->id;
    $this->loja->como($this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view'], $this->loja->vizinha));
    $this->put("/financeiro/unificado/{$titulo}", ['vencimento' => now()->toDateString()])->assertNotFound();
});
