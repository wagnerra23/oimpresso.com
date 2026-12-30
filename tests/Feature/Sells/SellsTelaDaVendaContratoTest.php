<?php
// @covers-us US-SELL-084

declare(strict_types=1);
// Cobre UC-SH-25, UC-SH-26, UC-SH-28 (Index.casos.md) e UC-VSHOW-34 a UC-VSHOW-38 (Show.casos.md), UC-S16 e UC-S19 (Create.casos.md).

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Services\Sells\SellsCockpitAggregator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\WithSeededTenant;

/**
 * O que a venda diz de si na tela e no PDF: a forma de pagamento (também a recebida pelo Financeiro), quem vendeu, o que
 * é serviço e o que se repete no histórico.
 *
 * ⚠️ Eixo VALOR: nada é gravado por estas telas; a soma do PIX de hoje é conferida à mão em cada caso.
 * Tenants: 98 (canônico) × 99 (vizinha), as duas fictícias (ADR 0358). Lane: sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulo_baixas')) {
        $this->markTestSkipped('Requer MySQL com o schema do núcleo e do Financeiro.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    expect([$this->biz, $this->vizinha])->toBe([98, 99]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-FLH');
    $this->quem = $this->usuarioComPermissoes(['direct_sell.view', 'sell.view', 'sale.history.view', 'access_all_locations'], $this->seededTenant());
    DB::table('users')->where('id', $this->quem->id)->update(['first_name' => 'Ana', 'last_name' => 'Lima']);

    $this->venda = fn (float $total = 60.0, array $mais = []): int => (int) DB::table('transactions')->insertGetId($mais + [
        'business_id' => $this->biz, 'location_id' => $this->loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'is_direct_sale' => 1,
        'invoice_no' => 'FLH-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total,
        'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->titulo = fn (int $venda, float $total = 60.0, array $mais = []): int => (int) DB::table('fin_titulos')->insertGetId($mais + [
        'business_id' => $this->biz, 'numero' => 'FLH-'.uniqid(), 'tipo' => 'receber', 'status' => 'quitado', 'valor_total' => $total, 'valor_aberto' => 0,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'venda', 'origem_id' => $venda, 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->baixa = fn (int $titulo, float $valor, array $mais = []): int => (int) DB::table('fin_titulo_baixas')->insertGetId($mais + [
        'business_id' => $this->biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->quem->id,
    ]);
    $this->pagamento = fn (int $venda, float $valor, string $forma, array $mais = []): int => (int) DB::table('transaction_payments')->insertGetId($mais + [
        'business_id' => $this->biz, 'transaction_id' => $venda, 'amount' => $valor, 'method' => $forma, 'is_return' => 0, 'paid_on' => now(),
        'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->linha = function (int $venda, EstoqueProduto $p, float $valor = 60.0): void {
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
            'quantity' => 1, 'quantity_returned' => 0, 'unit_price' => $valor, 'unit_price_inc_tax' => $valor, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    };
    $this->entrar = fn () => $this->actingAs($this->quem)
        ->withSession(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => $this->quem->id]);
    $this->pagina = function (int $venda, string $parte = 'detail'): array {
        $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return ($this->entrar)()->get("/sells/{$venda}", ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao,
            'X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => $parte])->assertOk()->json("props.{$parte}");
    };
    $this->gaveta = fn (int $venda): array => ($this->entrar)()->getJson("/sells/{$venda}/sheet-data")->assertOk()->json();
    $this->naLista = function (int $venda): array {
        $numero = DB::table('transactions')->where('id', $venda)->value('invoice_no');

        return collect(($this->entrar)()->getJson('/sells-list-json?q='.$numero)->assertOk()->json('data'))->firstWhere('invoice_no', $numero);
    };
    $this->pix = fn (): float => (float) app(SellsCockpitAggregator::class)->buildCoworkAggregates($this->biz)['pixHojeTotal'];
});

// ── UC-SH-25 · PIX hoje e coluna Pagamento ───────────────────────────────────

it('UC-SH-25 · o PIX recebido pelo Financeiro entra no "PIX hoje" e na coluna Pagamento, uma vez só', function () {
    $antes = ($this->pix)();
    $soFinanceiro = ($this->venda)();
    ($this->baixa)(($this->titulo)($soFinanceiro), 60);
    $osDois = ($this->venda)();
    ($this->pagamento)($osDois, 20, 'cash');
    ($this->baixa)(($this->titulo)($osDois), 40);
    // Pago na venda: o Financeiro espelha o pagamento numa baixa com o id dele. Conta uma vez.
    $naVenda = ($this->venda)(30);
    ($this->baixa)(($this->titulo)($naVenda, 30), 30, ['transaction_payment_id' => ($this->pagamento)($naVenda, 30, 'custom_pay_1')]);
    // 60 (só no Financeiro) + 40 (resto no Financeiro) + 30 (na venda) = 130; os 20 em dinheiro ficam fora.
    expect(round(($this->pix)() - $antes, 2))->toBe(130.0);

    expect(($this->naLista)($soFinanceiro))->toMatchArray(['payment_method_label' => 'PIX', 'formas_diferentes' => false, 'installments' => 1])
        ->and(($this->naLista)($osDois))->toMatchArray(['payment_method_label' => 'Dinheiro + PIX', 'formas_diferentes' => true, 'installments' => 2])
        ->and(($this->naLista)($naVenda))->toMatchArray(['payment_method_label' => 'PIX', 'installments' => 1]);
});

it('UC-SH-25 · boleto que já lançou o pagamento na venda, baixa desfeita, perda e venda de ontem não somam', function () {
    $antes = ($this->pix)();
    $boleto = ($this->venda)();
    ($this->pagamento)($boleto, 60, 'custom_pay_1', ['transaction_no' => 'PG-TIT-987654']);
    ($this->baixa)(($this->titulo)($boleto), 60, ['cobranca_id' => 987654]);
    $desfeita = ($this->venda)(60, ['payment_status' => 'partial']);
    $t = ($this->titulo)($desfeita);
    ($this->baixa)($t, -25, ['estorno_de_id' => ($this->baixa)($t, 25)]);
    ($this->baixa)($t, 10, ['meio_pagamento' => 'perda']);
    ($this->baixa)(($this->titulo)(($this->venda)(60, ['transaction_date' => now()->subDay()])), 60);
    $vizinha = ($this->venda)(60, ['business_id' => $this->vizinha, 'location_id' => null]);
    ($this->baixa)(($this->titulo)($vizinha, 60, ['business_id' => $this->vizinha]), 60, ['business_id' => $this->vizinha]);

    expect(round(($this->pix)() - $antes, 2))->toBe(60.0)
        ->and(($this->naLista)($boleto))->toMatchArray(['payment_method_label' => 'PIX', 'installments' => 1])
        ->and(app(PagamentoDaVendaPeloFinanceiro::class)->recebimentosForaDaVenda($this->biz, [$boleto, $desfeita, $vizinha]))->toBe([]);
});

it('UC-SH-25 · a lista lê as formas da página inteira de uma vez, sem consulta por linha', function () {
    $vendas = [];
    for ($i = 0; $i < 6; $i++) {
        $vendas[] = $v = ($this->venda)();
        ($this->baixa)(($this->titulo)($v), 60);
    }
    $consultas = function (array $ids): int {
        $n = 0;
        $conta = true;
        DB::listen(function () use (&$n, &$conta) {
            $n += (int) $conta;
        });
        expect(app(PagamentoDaVendaPeloFinanceiro::class)->recebimentosForaDaVenda($this->biz, $ids))->toHaveCount(count($ids));
        $conta = false;

        return $n;
    };
    $consultas([$vendas[0]]); // aquece o que se lê uma vez só

    expect($consultas($vendas))->toBe($consultas([$vendas[0]]));
});

// ── UC-VSHOW-34 e UC-SH-26 · recebimentos, vendedor e formas ─────────────────

it('UC-VSHOW-34 · a página lista a baixa do Financeiro à parte, também a parcial, e não a mistura com os pagamentos', function () {
    $venda = ($this->venda)();
    ($this->pagamento)($venda, 15, 'custom_pay_2');
    $titulo = ($this->titulo)($venda, 20, ['status' => 'aberto', 'valor_aberto' => 20]);
    // A baixa parcial separa um título novo, quitado, ligado ao original.
    ($this->baixa)(($this->titulo)($venda, 25, ['origem' => 'manual', 'origem_id' => null, 'titulo_pai_id' => $titulo]), 25, ['meio_pagamento' => 'boleto', 'data_baixa' => '2026-12-20']);
    ($this->baixa)($titulo, -5, ['estorno_de_id' => ($this->baixa)($titulo, 5)]);
    DB::table('business')->where('id', $this->biz)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_2' => 'Vale da casa']])]);

    foreach ([($this->pagina)($venda), ($this->gaveta)($venda)] as $tela) {
        expect(collect($tela['recebimentos_financeiro'])->map(fn ($r) => [$r['data'], $r['forma'], (float) $r['valor']])->all())->toBe([['2026-12-20', 'Boleto', 25.0]])
            ->and($tela['payments'])->toHaveCount(1)
            ->and($tela['payments'][0]['forma'])->toBe('Vale da casa')
            ->and($tela['recebimentos_financeiro'][0]['forma_de_pagar'])->toBeTrue();
    }
    expect(($this->gaveta)($venda)['forma_pagamento'])->toBe('Vale da casa + Boleto');

    // O desconto dado na baixa fica na lista, mas não é forma de pagar.
    ($this->baixa)($titulo, 2, ['meio_pagamento' => 'desconto']);
    $gaveta = ($this->gaveta)($venda);
    expect(array_column($gaveta['recebimentos_financeiro'], 'forma_de_pagar', 'forma'))->toBe(['Boleto' => true, 'Desconto' => false])
        ->and($gaveta['forma_pagamento'])->toBe('Vale da casa + Boleto');
});

it('UC-SH-26 · o PDF do resumo leva o pago de verdade, o vendedor, a empresa e a forma pelo nome', function () {
    $venda = ($this->venda)();
    ($this->pagamento)($venda, 30, 'custom_pay_1');
    ($this->pagamento)($venda, 10, 'cash', ['is_return' => 1]);
    ($this->baixa)(($this->titulo)($venda), 60, ['meio_pagamento' => 'cartao_credito']);
    DB::table('business')->where('id', $this->biz)->update(['name' => 'Gráfica Fictícia']);
    $montar = new ReflectionMethod(\App\Http\Controllers\SellTranscriptPdfController::class, 'buildPayload');
    $dados = $montar->invoke(app(\App\Http\Controllers\SellTranscriptPdfController::class), \App\Transaction::findOrFail($venda));

    expect($dados['total_paid'])->toBe(60.0)
        ->and($dados['seller_name'])->toBe('Ana Lima')
        ->and($dados['business_name'])->toBe('Gráfica Fictícia')
        ->and($dados['forma_pagamento'])->toBe('PIX + Cartão de crédito')
        ->and($dados['payments'][0]['paid_on'])->toBe(now()->toDateString());
    expect(view('sells.transcript', ['venda' => $dados])->render())->toContain('Gráfica Fictícia')->toContain('Ana Lima')->toContain('PIX + Cartão de crédito')
        ->not->toContain('custom_pay_1');
});

// ── UC-VSHOW-35 · serviço ────────────────────────────────────────────────────

it('UC-VSHOW-35 · venda só de serviço esconde a NF-e e a unidade; com mercadoria nada muda', function () {
    $peca = EstoqueFixture::singleProduct($this->biz);
    $servico = EstoqueFixture::singleProduct($this->biz);
    DB::table('products')->where('id', $servico->productId)->update(['tipo_item' => 'servico']);
    $unidade = (string) DB::table('units')->where('id', $peca->unitId)->value('short_name');
    expect($unidade)->not->toBe('');
    $com = function (EstoqueProduto ...$itens): array {
        $v = ($this->venda)(60 * count($itens));
        foreach ($itens as $p) {
            ($this->linha)($v, $p);
        }

        return [($this->pagina)($v, 'headline')['so_servico'], array_column(($this->pagina)($v)['lines'], 'unit')];
    };

    expect($com($servico))->toBe([true, ['']])
        ->and($com($peca))->toBe([false, [$unidade]])
        ->and($com($servico, $peca))->toBe([false, ['', $unidade]]);

    // O contador manda no cadastro: se ele disse mercadoria, é mercadoria; se disse serviço, é serviço.
    DB::table('nfe_naturezas_produto')->insert([
        ['business_id' => $this->biz, 'product_id' => $servico->productId, 'natureza' => 'mercadoria', 'created_at' => now(), 'updated_at' => now()],
        ['business_id' => $this->biz, 'product_id' => $peca->productId, 'natureza' => 'servico', 'created_at' => now(), 'updated_at' => now()],
    ]);
    expect($com($servico))->toBe([false, [$unidade]])->and($com($peca))->toBe([true, ['']]);

    // Sem item nenhum não há o que concluir.
    expect($com())->toBe([false, []]);
});

it('UC-VSHOW-35 · a gaveta sabe que a venda é só de serviço e se a nota já saiu, sem contar a de outra empresa', function () {
    $peca = EstoqueFixture::singleProduct($this->biz);
    $servico = EstoqueFixture::singleProduct($this->biz);
    DB::table('products')->where('id', $servico->productId)->update(['tipo_item' => 'servico']);
    $venda = ($this->venda)();
    ($this->linha)($venda, $servico);
    $mista = ($this->venda)(120);
    ($this->linha)($mista, $servico);
    ($this->linha)($mista, $peca);
    $gaveta = fn (int $v): array => array_intersect_key(($this->gaveta)($v), ['so_servico' => 1, 'nota_emitida' => 1]);
    $nota = fn (int $empresa, string $status): int => (int) DB::table('nfse_emissoes')->insertGetId([
        'business_id' => $empresa, 'transaction_id' => $venda, 'competencia' => '2037-01-01', 'tomador_nome' => 'Tomador fictício', 'descricao' => 'Serviço fictício',
        'valor_servicos' => 60, 'status' => $status, 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);

    $nota($this->vizinha, 'emitida');
    $nota($this->biz, 'cancelada');
    expect($gaveta($venda))->toBe(['so_servico' => true, 'nota_emitida' => false])
        ->and($gaveta($mista))->toBe(['so_servico' => false, 'nota_emitida' => false]);
    $nota($this->biz, 'emitida');
    expect($gaveta($venda))->toBe(['so_servico' => true, 'nota_emitida' => true]);
});

// ── UC-SH-28 · Criar OS ──────────────────────────────────────────────────────

it('UC-SH-28 · "Criar OS" segue o plano da empresa e, na dúvida, aparece', function () {
    $venda = ($this->venda)();
    DB::table('subscriptions')->where('business_id', $this->biz)->delete();
    DB::table('service_orders')->where('business_id', $this->biz)->update(['transaction_id' => null]);
    $com = function (array $pacote) use ($venda): bool {
        DB::table('subscriptions')->where('business_id', $this->biz)->delete();
        DB::table('subscriptions')->insert(['business_id' => $this->biz, 'package_id' => 0, 'package_price' => 0, 'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(), 'package_details' => json_encode($pacote), 'created_id' => $this->quem->id, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);

        return ($this->gaveta)($venda)['os_liberada'];
    };

    expect(($this->gaveta)($venda)['os_liberada'])->toBeTrue(); // sem licença para ler: como era
    foreach (['oficina_auto_module', 'producao_module', 'comunicacao_visual_module', 'repair_module', 'manufacturing_module'] as $pacote) {
        expect($com(['name' => 'Plano', $pacote => 1]))->toBeTrue($pacote);
    }
    expect($com(['name' => 'Plano', 'vestuario_module' => 1, 'producao_module' => 0]))->toBeFalse();
    // Já criou OS por uma venda: continua vendo, mesmo que o plano tenha mudado.
    $veiculo = DB::table('vehicles')->insertGetId(['business_id' => $this->biz, 'plate' => 'FLH'.random_int(1000, 9999), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('service_orders')->insert(['business_id' => $this->biz, 'vehicle_id' => $veiculo, 'transaction_id' => $venda, 'status' => 'aberta', 'created_at' => now(), 'updated_at' => now()]);
    expect($com(['name' => 'Plano', 'vestuario_module' => 1]))->toBeTrue();
});

// ── UC-VSHOW-36 · histórico ──────────────────────────────────────────────────

it('UC-VSHOW-36 · registros iguais da mesma gravação viram uma linha, e nada some do banco', function () {
    $venda = ($this->venda)();
    $outra = $this->usuarioComPermissoes(['sale.history.view'], $this->seededTenant());
    DB::table('activity_log')->where('subject_id', $venda)->delete();
    $hora = now()->startOfHour()->subHour();
    foreach ([['updated', 0, $this->quem->id], ['updated', 1, $this->quem->id], ['updated', 3, $this->quem->id], ['updated', 3, $outra->id], ['updated', 60, $this->quem->id], ['payment_edited', 60, $this->quem->id]] as [$o, $s, $q]) {
        DB::table('activity_log')->insert(['log_name' => 'sales.transaction', 'description' => $o, 'subject_id' => $venda, 'subject_type' => \App\Transaction::class, 'causer_id' => $q,
            'causer_type' => \App\User::class, 'business_id' => $this->biz, 'properties' => '[]', 'created_at' => $hora->copy()->addSeconds($s), 'updated_at' => now()]);
    }
    // Dois pagamentos iguais no mesmo instante são dois pagamentos.
    ($this->pagamento)($venda, 30, 'cash');
    ($this->pagamento)($venda, 30, 'cash');

    $eventos = collect(($this->entrar)()->getJson("/api/sells/{$venda}/timeline-unified")->assertOk()->json('events'));
    $linhas = $eventos->where('type', 'activity')->map(fn ($e) => [$e['title'], $e['user']['id'], $e['payload']['registros'] ?? 1])->values()->all();

    expect($linhas)->toEqualCanonicalizing([['Venda alterada', $this->quem->id, 3], ['Venda alterada', $outra->id, 1], ['Venda alterada', $this->quem->id, 1], ['Pagamento alterado', $this->quem->id, 1]])
        ->and($eventos->where('type', 'payment'))->toHaveCount(2)
        ->and(DB::table('activity_log')->where('subject_id', $venda)->where('subject_type', \App\Transaction::class)->count())->toBe(6);
});

it('UC-VSHOW-37 · o histórico diz a hora da empresa, num formato só, e segue a ordem em que as coisas aconteceram', function () {
    $venda = ($this->venda)();
    DB::table('activity_log')->where('subject_id', $venda)->delete();
    foreach (['09:10:00' => 'updated', '08:00:00' => 'created'] as $hora => $o) {
        DB::table('activity_log')->insert(['log_name' => 'sales.transaction', 'description' => $o, 'subject_id' => $venda, 'subject_type' => \App\Transaction::class,
            'causer_id' => $this->quem->id, 'causer_type' => \App\User::class, 'business_id' => $this->biz, 'properties' => '[]', 'created_at' => "2026-12-20 {$hora}", 'updated_at' => now()]);
    }
    ($this->pagamento)($venda, 60, 'cash', ['paid_on' => '2026-12-20 15:30:00']);

    $eventos = ($this->entrar)()->getJson("/api/sells/{$venda}/timeline-unified")->assertOk()->json('events');
    expect(array_map(fn (array $e) => [$e['type'], $e['occurred_at']], $eventos))->toBe([
        ['payment', '2026-12-20T15:30:00'], ['activity', '2026-12-20T09:10:00'], ['activity', '2026-12-20T08:00:00'],
    ]);
});

it('UC-VSHOW-38 · o histórico manda a hora da empresa de agora, no mesmo formato dos acontecimentos', function () {
    $venda = ($this->venda)();
    $resposta = ($this->entrar)()->getJson("/api/sells/{$venda}/timeline-unified")->assertOk();
    expect($resposta->json('agora'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
        ->and(abs(strtotime($resposta->json('agora')) - strtotime(now()->format('Y-m-d\TH:i:s'))))->toBeLessThan(120);
});

// ── UC-S16 · a venda em português para quem tem o usuário em inglês ───────────

it('UC-S16 · com o usuário em inglês, a venda nova oferece a forma de pagamento em português e a numeração "Padrão"', function () {
    $dona = $this->usuarioComPermissoes(['sell.create', 'direct_sell.access', 'access_all_locations'], $this->seededTenant());
    $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => $this->biz, 'name' => 'Default', 'scheme_type' => 'blank', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    \Tests\Support\CaixaDaLoja::entrar($this, $dona);
    session(['user.language' => 'en']);

    // No link direto e no clique do menu.
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $direto = $this->get('/sells/create')->assertOk()->viewData('page')['props'];
    $clique = $this->get('/sells/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->assertOk()->json('props');
    foreach ([$direto, $clique] as $props) {
        $formas = json_encode($props['paymentTypes'], JSON_UNESCAPED_UNICODE);
        expect($formas)->toContain(__('lang_v1.bank_transfer', [], 'pt'))->not->toContain('Bank Transfer')
            ->and(((array) json_decode(json_encode($props['invoiceSchemes']), true))[$esquema])->toBe('Padrão');
    }
    // A venda do balcão (/pos/create) abre a mesma tela por outro controller: a rota dela também passa pela regra.
    expect(app('router')->getRoutes()->getByName('pos.create')->controllerMiddleware())->toContain(\App\Http\Middleware\VendaEmPortugues::class.':create');
    // O nome gravado não muda.
    expect(DB::table('invoice_schemes')->where('id', $esquema)->value('name'))->toBe('Default');
});

/** As formas oferecidas na venda nova, no PDV e na edição, com os nomes que a empresa deu às vagas livres. */
function formasOferecidas(object $t, ?array $nomes): array
{
    $dona = $t->usuarioComPermissoes(['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations'], $t->seededTenant());
    \Tests\Support\CaixaDaLoja::entrar($t, $dona);
    $venda = ($t->venda)();
    ($t->linha)($venda, EstoqueFixture::singleProduct($t->biz));
    $loja = DB::table('transactions')->where('id', $venda)->value('location_id');
    DB::table('cash_registers')->insert(['business_id' => $t->biz, 'location_id' => $loja, 'user_id' => $dona->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    $vagas = array_map(fn (int $n): string => "custom_pay_{$n}", range(1, 7));
    DB::table('business_locations')->where('id', $loja)
        ->update(['default_payment_accounts' => json_encode(array_fill_keys([...$vagas, 'cash'], ['is_enabled' => 1]))]);
    DB::table('business')->where('id', $t->biz)->update(['custom_labels' => $nomes === null ? null : json_encode(['payments' => $nomes])]);
    $manifesto = public_path('build-inertia/manifest.json');
    $edicao = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1', 'X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form'])
        ->get("/sells/{$venda}/edit")->assertOk()->json('props.form.paymentTypes');
    $t->flushHeaders();
    $abrir = fn (string $rota): array => (array) $t->get($rota)->assertOk()->viewData('page')['props']['paymentTypes'];

    return ['venda nova' => $abrir('/sells/create'), 'PDV' => $abrir('/pos/create'), 'edição' => $edicao];
}

it('UC-S16 · a vaga livre 1 é PIX, a 2 é Boleto, e o nome dado pela empresa vale mais', function () {
    foreach (formasOferecidas($this, null) as $tela => $sem) {
        expect([$sem['custom_pay_1'], $sem['custom_pay_2']])->toBe(['PIX', 'Boleto'], $tela);
    }
    foreach (formasOferecidas($this, ['custom_pay_1' => 'Vale da casa', 'custom_pay_2' => ' ']) as $tela => $com) {
        expect([$com['custom_pay_1'], $com['custom_pay_2']])->toBe(['Vale da casa', 'Boleto'], $tela);
    }
});

// Escolher "Crediário" ali gravava a venda como paga: a dívida do cliente sumia.
it('UC-S16 · "Crediário" não é oferecido como forma de pagar', function () {
    foreach (formasOferecidas($this, null) as $tela => $formas) {
        expect(implode('|', $formas))->not->toMatch('/credi[aá]rio/iu', $tela);
    }
});

// ── UC-S19 · a vaga 3 sem nome não é oferecida ───────────────────────────────

/** As opções do campo de forma de pagamento num pedaço de tela antiga, e a que está marcada. @return array{0: list<string>, 1: ?string} */
function opcoesDaForma(string $html, string $campo): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $opcoes = $marcada = [];
    foreach ((new DOMXPath($dom))->query("//select[@name='{$campo}']/option") as $o) {
        $opcoes[] = $o->getAttribute('value');
        if ($o->hasAttribute('selected')) {
            $marcada[] = $o->getAttribute('value');
        }
    }
    expect($opcoes)->toContain('cash', 'custom_pay_4'); // anti-vácuo: a lista está na tela, com outra vaga sem nome

    return [$opcoes, $marcada[0] ?? null];
}

/** Uma venda de 60,00 com 25,00 pagos na forma dada, a loja com todas as formas ligadas e o caixa aberto. @return array{int, int} venda e pagamento */
function vendaParaEditar(object $t, string $forma, ?array $nomes = null): array
{
    $dona = $t->usuarioComPermissoes(['sell.view', 'sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'sell.payments', 'edit_sell_payment', 'edit_pos_payment', 'access_all_locations'], $t->seededTenant());
    DB::table('business')->where('id', $t->biz)->update(['custom_labels' => $nomes === null ? null : json_encode(['payments' => $nomes])]);
    \Tests\Support\CaixaDaLoja::entrar($t, $dona);
    $venda = ($t->venda)(60, ['payment_status' => 'partial', 'contact_id' => DB::table('contacts')->where('business_id', $t->biz)->value('id')]);
    ($t->linha)($venda, EstoqueFixture::singleProduct($t->biz));
    $loja = DB::table('transactions')->where('id', $venda)->value('location_id');
    DB::table('cash_registers')->insert(['business_id' => $t->biz, 'location_id' => $loja, 'user_id' => $dona->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    $ligadas = array_fill_keys(['cash', ...array_map(fn (int $n): string => "custom_pay_{$n}", range(1, 7))], ['is_enabled' => 1]);
    DB::table('business_locations')->where('id', $loja)->update(['default_payment_accounts' => json_encode($ligadas)]);

    return [$venda, ($t->pagamento)($venda, 25, $forma)];
}

/** A forma em cada tela que edita ou completa a venda. @return array<string, array{0: list<string>, 1: ?string}> */
function formasNasEdicoes(object $t, int $venda, int $pagamento): array
{
    $janela = ['X-Requested-With' => 'XMLHttpRequest'];
    $pagina = (array) $t->get("/payments/v2/{$pagamento}/edit")->assertOk()->viewData('page')['props'];
    $loja = DB::table('transactions')->where('id', $venda)->value('location_id');

    return [
        'edição no PDV' => opcoesDaForma((string) $t->get("/pos/{$venda}/edit")->assertOk()->getContent(), 'payment[0][method]'),
        'janela do pagamento' => opcoesDaForma((string) $t->get("/payments/{$pagamento}/edit", $janela)->assertOk()->getContent(), 'method'),
        'tela do pagamento' => [array_keys((array) $pagina['payment_types']), $pagina['payment_line']['method']],
        'outra linha no PDV' => opcoesDaForma((string) $t->post('/sells/pos/get_payment_row', ['row_index' => 1, 'location_id' => $loja], $janela)->assertOk()->getContent(), 'payment[1][method]'),
        'receber na venda' => opcoesDaForma((string) json_decode((string) $t->get("/payments/add_payment/{$venda}", $janela)->assertOk()->getContent(), true)['view'], 'method'),
    ];
}

it('UC-S19 · a vaga 3 sem nome não é oferecida na venda nova, no PDV nem na edição; com nome, sim', function () {
    foreach ([null, ['custom_pay_3' => '  ']] as $nomes) {
        foreach (formasOferecidas($this, $nomes) as $tela => $formas) {
            expect($formas)->not->toHaveKey('custom_pay_3', message: $tela)->toHaveKey('custom_pay_4');
        }
    }
    foreach (formasOferecidas($this, ['custom_pay_3' => 'Permuta']) as $tela => $formas) {
        expect($formas['custom_pay_3'] ?? null)->toBe('Permuta', $tela);
    }
});

it('UC-S19 · editar uma venda paga de outra forma não oferece a vaga 3 sem nome; com nome, sim', function () {
    foreach (formasNasEdicoes($this, ...vendaParaEditar($this, 'cash')) as $tela => [$opcoes, $marcada]) {
        expect(in_array('custom_pay_3', $opcoes, true))->toBeFalse($tela)->and($marcada)->toBe('cash', $tela);
    }
    foreach (formasNasEdicoes($this, ...vendaParaEditar($this, 'cash', ['custom_pay_3' => 'Permuta'])) as $tela => [$opcoes]) {
        expect(in_array('custom_pay_3', $opcoes, true))->toBeTrue($tela);
    }
});

it('UC-S19 · a venda antiga na vaga 3 abre com ela marcada e salva igual: forma, valor e situação', function () {
    [$venda, $pagamento] = vendaParaEditar($this, 'custom_pay_3');
    $telas = formasNasEdicoes($this, $venda, $pagamento);
    foreach (['edição no PDV', 'janela do pagamento', 'tela do pagamento'] as $tela) {
        expect(in_array('custom_pay_3', $telas[$tela][0], true))->toBeTrue($tela)->and($telas[$tela][1])->toBe('custom_pay_3', $tela);
    }
    // Um pagamento a mais na mesma venda é escolha nova.
    expect($telas['outra linha no PDV'][0])->not->toContain('custom_pay_3')->and($telas['receber na venda'][0])->not->toContain('custom_pay_3');

    $foto = fn (): array => [DB::table('transaction_payments')->where('transaction_id', $venda)->get(['id', 'method', 'amount', 'is_return'])->map(fn ($p) => (array) $p)->all(),
        (array) DB::table('transactions')->where('id', $venda)->first(['payment_status', 'final_total'])];
    $antes = $foto();
    // O que a janela manda é a opção marcada nela.
    $this->put("/payments/{$pagamento}", ['method' => $telas['janela do pagamento'][1], 'amount' => '25,00', 'paid_on' => now()->format('d/m/Y H:i')])->assertSessionHasNoErrors();
    expect($foto())->toBe($antes)->and($antes[1]['payment_status'])->toBe('partial');
});

/** As formas nas outras telas em que se registra dinheiro: compra, despesa, ficha do contato, aplicativo e casco. @return array<string, list<string>> */
function formasForaDaVenda(object $t, int $compra, int $pagamento): array
{
    $janela = ['X-Requested-With' => 'XMLHttpRequest'];
    $compraNova = (array) $t->get('/purchases/create')->assertOk()->viewData('page')['props'];
    $t->flushHeaders();
    $contato = (int) DB::table('transactions')->where('id', $compra)->value('contact_id');
    $loja = \App\BusinessLocation::findOrFail(DB::table('transactions')->where('id', $compra)->value('location_id'));

    return [
        'compra nova' => array_keys($compraNova['payment_types']),
        'despesa nova' => opcoesDaForma((string) $t->get('/expenses/create', $janela)->assertOk()->getContent(), 'payment[0][method]')[0],
        'pagamento da compra' => opcoesDaForma((string) $t->get("/payments/{$pagamento}/edit", $janela)->assertOk()->getContent(), 'method')[0],
        'pagar o fornecedor' => opcoesDaForma((string) $t->get("/payments/pay-contact-due/{$contato}?type=purchase", $janela)->assertOk()->getContent(), 'method')[0],
        'Pagar na ficha, janela antiga' => opcoesDaForma((string) $t->get("/payments/pay-contact-due/{$contato}?type=sell", $janela)->assertOk()->getContent(), 'method')[0],
        'Pagar na ficha' => array_keys($t->getJson("/payments/pay-contact-due/{$contato}")->assertOk()->json('formas')),
        'aplicativo' => array_column((new \Modules\Connector\Transformers\BusinessLocationResource($loja))->toArray(request())['payment_methods'], 'name'),
        'casco' => array_keys(app(\App\Services\Suprimentos\Balcao\CascoDaVenda::class)->formas($t->biz)),
    ];
}

it('UC-S19 · compra, despesa, ficha do contato, aplicativo e casco também não oferecem a vaga 3 sem nome; com nome, sim', function () {
    foreach ([[null, false], [['custom_pay_3' => 'Permuta'], true]] as [$nomes, $oferece]) {
        [$compra, $pagamento] = vendaParaEditar($this, 'cash', $nomes);
        DB::table('transactions')->where('id', $compra)->update(['type' => 'purchase', 'status' => 'received']);
        foreach (['edit_purchase_payment', 'purchase.create', 'purchase.payments', 'expense.add'] as $permissao) {
            auth()->user()->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permissao, 'web'));
        }
        foreach (formasForaDaVenda($this, $compra, $pagamento) as $tela => $formas) {
            expect(in_array('cash', $formas, true))->toBeTrue($tela)->and(in_array('custom_pay_3', $formas, true))->toBe($oferece, $tela);
        }
    }
});

it('UC-S19 · o pagamento da compra que já usa a vaga 3 abre com ela marcada', function () {
    [$compra, $pagamento] = vendaParaEditar($this, 'custom_pay_3');
    DB::table('transactions')->where('id', $compra)->update(['type' => 'purchase', 'status' => 'received']);
    $html = (string) $this->get("/payments/{$pagamento}/edit", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    expect(opcoesDaForma($html, 'method')[1])->toBe('custom_pay_3');
});

it('UC-S16 · as janelas de editar e receber o pagamento da venda dizem PIX e Boleto, ou o nome que a empresa deu', function () {
    foreach ([[null, 'PIX', 'Boleto'], [['custom_pay_1' => 'Vale da casa'], 'Vale da casa', 'Boleto']] as [$nomes, $um, $dois]) {
        [$venda, $pagamento] = vendaParaEditar($this, 'custom_pay_1', $nomes);
        $contato = DB::table('transactions')->where('id', $venda)->value('contact_id');
        $janela = ['X-Requested-With' => 'XMLHttpRequest'];
        $telas = [
            'editar' => (string) $this->get("/payments/{$pagamento}/edit", $janela)->assertOk()->getContent(),
            'receber' => (string) json_decode((string) $this->get("/payments/add_payment/{$venda}", $janela)->assertOk()->getContent(), true)['view'],
            'Pagar na ficha' => (string) $this->get("/payments/pay-contact-due/{$contato}?type=sell", $janela)->assertOk()->getContent(),
        ];
        foreach ($telas as $tela => $html) {
            preg_match_all('/<option value="custom_pay_([12])"[^>]*>([^<]*)</', $html, $m);
            expect(array_combine($m[1], $m[2]))->toBe([1 => $um, 2 => $dois], $tela);
        }
        $this->flushHeaders();
        $pagina = $this->get("/payments/v2/{$pagamento}/edit")->assertOk()->viewData('page')['props']['payment_types'];
        expect([$pagina['custom_pay_1'], $pagina['custom_pay_2']])->toBe([$um, $dois]);
    }
});

it('UC-S20 · a edição antiga do PDV abre na empresa que nunca salvou as configurações do PDV, ou salvou pela metade', function () {
    foreach ([null, json_encode(['allow_overselling' => 1])] as $gravada) {
        [$venda] = vendaParaEditar($this, 'cash');
        DB::table('business')->where('id', $this->biz)->update(['pos_settings' => $gravada]);
        \Tests\Support\CaixaDaLoja::entrar($this, auth()->user());
        $loja = DB::table('transactions')->where('id', $venda)->value('location_id');
        expect(opcoesDaForma((string) $this->get("/pos/{$venda}/edit")->assertOk()->getContent(), 'payment[0][method]')[1])->toBe('cash');
        $linha = $this->post('/sells/pos/get_payment_row', ['row_index' => 1, 'location_id' => $loja], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        expect(opcoesDaForma((string) $linha, 'payment[1][method]')[1])->toBe('cash');
    }
});

it('UC-SEDIT-10 · a tela antiga chama de dívida total, e não de vencida, a conta que vence hoje', function () {
    [$venda] = vendaParaEditar($this, 'cash');
    DB::table('transactions')->where('id', $venda)->update(['transaction_date' => now(), 'pay_term_number' => 0, 'pay_term_type' => 'days']);
    session(['user.language' => 'pt']);
    foreach (["/sells/{$venda}/edit?classico=1", "/pos/{$venda}/edit"] as $rota) {
        $html = (string) $this->get($rota)->assertOk()->getContent();
        expect($html)->toContain('Dívida total do cliente')->not->toContain('Cliente vencido');
    }
});

it('UC-S16 · empresa que já tem PIX ou boleto em outra vaga não vê o nome repetido', function () {
    foreach (formasOferecidas($this, ['custom_pay_4' => 'Pix', 'custom_pay_5' => 'Boleto do banco']) as $tela => $formas) {
        expect(array_keys(preg_grep('/\bpix\b/iu', $formas)))->toBe(['custom_pay_4'], $tela)
            ->and(array_keys(preg_grep('/\bboleto\b/iu', $formas)))->toBe(['custom_pay_5'], $tela);
    }
});

it('UC-S16 · a venda antiga gravada na vaga 3 continua mostrando "Crediário"', function () {
    $venda = ($this->venda)();
    ($this->pagamento)($venda, 60, 'custom_pay_3');

    expect(($this->gaveta)($venda)['payments'][0]['forma'])->toBe('Crediário')
        ->and(($this->naLista)($venda)['payment_method_label'] ?? null)->toBe('Crediário');
});

it('UC-S16 · empresa nova nasce com cliente, numeração e recibo em português', function () {
    $modelo = (array) DB::table('business')->where('id', $this->biz)->first();
    unset($modelo['id']);
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $permissao) {
        \Spatie\Permission\Models\Permission::findOrCreate($permissao, 'web');
    }
    $nova = (int) DB::table('business')->insertGetId(['name' => 'Empresa Nova Fictícia'] + $modelo);
    app(\App\Utils\BusinessUtil::class)->newBusinessDefaultResources($nova, $this->quem->id);

    $recibo = (array) DB::table('invoice_layouts')->where('business_id', $nova)->first();
    expect(DB::table('contacts')->where('business_id', $nova)->where('is_default', 1)->value('name'))->toBe('Consumidor final')
        ->and(DB::table('invoice_schemes')->where('business_id', $nova)->value('name'))->toBe('Padrão')
        ->and([$recibo['invoice_heading'], $recibo['table_product_label'], $recibo['total_due_label'], $recibo['date_label']])->toBe(['Comprovante de venda', 'Produto', 'Falta pagar', 'Data']);
});

// ── Filtro "vencida" da lista ────────────────────────────────────────────────

it('o filtro de vencidas traz só o que passou do prazo e ainda deve, em dias ou em meses, da própria empresa', function () {
    // Relógio da aplicação atrás do relógio do banco: quem decide o que venceu é o "hoje" da empresa, não o CURDATE() do MySQL.
    $this->travelTo(now()->subDays(3)->setTime(22, 0));
    $prazo = fn (string $data, int $n, string $tipo, array $mais = []): array => $mais + ['payment_status' => 'due', 'transaction_date' => $data,
        'pay_term_number' => $n, 'pay_term_type' => $tipo];
    $ha = fn (int $dias): string => now()->subDays($dias)->format('Y-m-d 10:00:00');
    $vencidas = [($this->venda)(60, $prazo($ha(11), 10, 'days')), ($this->venda)(60, $prazo($ha(40), 1, 'months', ['payment_status' => 'partial']))];
    $fora = [
        ($this->venda)(60, $prazo($ha(10), 10, 'days')), // vence hoje
        ($this->venda)(60, $prazo($ha(20), 1, 'months')), // um mês não é um dia
        ($this->venda)(60, $prazo($ha(40), 10, 'days', ['payment_status' => 'paid'])),
        ($this->venda)(60, ['payment_status' => 'due', 'transaction_date' => $ha(40)]), // sem prazo
        ($this->venda)(60, $prazo($ha(40), 10, 'days', ['business_id' => $this->vizinha, 'location_id' => null])),
    ];
    $ids = collect(($this->entrar)()->getJson('/sells-list-json?payment_status=overdue&q=FLH-&per_page=100')->assertOk()->json('data'))->pluck('id');

    expect($ids->intersect($vencidas)->count())->toBe(2)->and($ids->intersect($fora)->all())->toBe([]);
});
