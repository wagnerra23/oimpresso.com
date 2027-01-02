<?php

declare(strict_types=1);
// Cobre UC-VLOJ-710, 711, 713, 714, 715, 716, 717, 719, 721, 722, 723, 725, 823 e 824, e UC-S31 (defeitos que o percurso da loja de roupa achou nas telas).

use App\Barcode;
use App\CashRegister;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** O percurso de 25/12/2026 na empresa de demonstração, refeito pelas rotas que as telas chamam. Vizinha = 99. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->travelTo(now()->setTime(14, 0)); // turno, fila e "hoje" não podem cair na virada da meia-noite
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha->id])
        ->update(['common_settings' => null, 'time_zone' => 'America/Sao_Paulo', 'pos_settings' => json_encode(['allow_overselling' => 0])]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->regras = app(RegrasDaLoja::class);
    $this->pessoa = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access', 'sell.delete', 'view_cash_register', 'close_cash_register', 'discount.manage',
        'product.create', 'print_labels.access'], $this->empresa);
    CaixaDaLoja::entrar($this, $this->pessoa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M', 'G'], 100.0, [$this->loja => 5.0]);
    $this->vender = fn (array $qtds, float $total, array $pago, array $mais = []) => CaixaDaLoja::vender($this, $this->loja, $this->cliente,
        array_map(fn (int $i, float $q) => CaixaDaLoja::linha($this->peca, $i, $q, round($total / array_sum($qtds), 4)), array_keys($qtds), $qtds), $total, $pago, $mais);
    $this->abrirCaixa = function (float $fundo) {
        $t = CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $this->pessoa->id, 'status' => 'open']);
        $t->cash_register_transactions()->create(['amount' => $fundo, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial']);

        return $t;
    };
    $this->inertia = fn (string $url) => $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get($url);
});

it('UC-VLOJ-710 · com a grade pronta ou a coleção ligada, Adicionar produto abre a tela que tem as duas; desligadas, a de sempre', function () {
    $abre = fn (string $url = '/products/create') => $this->flushHeaders()->get($url)->assertOk();
    $abre()->assertViewIs('product.create');
    foreach (['grade_cruzada', 'colecao'] as $chave) {
        $this->regras->definir($this->biz, $chave, true);
        $abre()->assertInertia(fn ($p) => $p->component('Produto/Create')->etc());
        $abre('/products/create?classico=1')->assertViewIs('product.create'); // a saída para a tela antiga continua
        $this->regras->definir($this->biz, $chave, false);
    }
    // Ligada só na vizinha: aqui nada muda.
    $this->regras->definir((int) $this->vizinha->id, 'grade_cruzada', true);
    $abre()->assertViewIs('product.create');
});

it('UC-VLOJ-711 · empresa sem modelo de etiqueta cria os prontos no clique, só para ela, uma vez só, e com a permissão do cadastro', function () {
    Barcode::query()->delete(); // como a empresa nova em produção: nenhum modelo dela nem do sistema
    $tela = fn () => ($this->inertia)('/labels/show?product_id='.$this->peca->productId)->assertOk()->json('props');
    expect($tela())->toMatchArray(['modelos' => [], 'podeCriarModelo' => false]);
    $this->flushHeaders()->post('/barcodes/modelos-prontos')->assertForbidden();
    expect(Barcode::count())->toBe(0); // abrir a tela não cria nada

    $dona = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'print_labels.access', 'barcode_settings.access'], $this->empresa);
    CaixaDaLoja::entrar($this, $dona);
    expect($tela()['podeCriarModelo'])->toBeTrue();
    foreach ([1, 2] as $clique) {
        $this->flushHeaders()->from('/labels/show')->post('/barcodes/modelos-prontos')->assertRedirect('/labels/show');
    }
    $criados = Barcode::where('business_id', $this->biz)->orderBy('id')->get();
    expect($criados)->toHaveCount(3)->and(Barcode::count())->toBe(3)->and($criados->where('is_default', 1))->toHaveCount(1)
        ->and(array_column($tela()['modelos'], 'por_folha'))->toEqualCanonicalizing([33, 3, 1]);

    // CONTA À MÃO (cm, a unidade da folha impressa): A4 21,0 × 29,7. Etiqueta Pimaco de 6,35 × 2,54, 3 por linha e 11 linhas, 0,25 entre colunas.
    // A tabela da impressão soma 2 px (0,0529 cm) a cada casa e o vão também nas pontas. Tem de caber na folha, e o passo tem de ser o do papel.
    $px2 = 2 * 2.54 / 96;
    foreach ($criados as $b) {
        $vao = $b->stickers_in_one_row > 1 ? (float) $b->col_distance : 0.0;
        $largura = $b->stickers_in_one_row * ($b->width + $px2) + ($b->stickers_in_one_row + 1) * $vao;
        $margens = $b->is_continuous ? 0.0 : 2 * $b->left_margin;
        expect($largura + $margens)->toBeLessThanOrEqual($b->paper_width + 0.06, $b->name);
    }
    $a4 = $criados->firstWhere('is_continuous', 0);
    $linhas = $a4->stickers_in_one_sheet / $a4->stickers_in_one_row;
    expect([$a4->paper_width, $a4->paper_height, $linhas])->toEqual([21, 29.7, 11])
        ->and($linhas * ($a4->height + $px2) + 2 * $a4->top_margin)->toBeLessThanOrEqual(29.7)
        ->and(abs($a4->width + $px2 + $a4->col_distance - 6.604))->toBeLessThan(0.02) // de uma coluna à outra
        ->and(abs($a4->height + $px2 - 2.54))->toBeLessThan(0.01);                    // de uma linha à outra

    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['print_labels.access'], $this->vizinha));
    expect(($this->inertia)('/labels/show')->json('props.modelos'))->toBe([]);
});

it('UC-VLOJ-713 · a venda guardada sem internet entra na hora da loja, mesmo com o relógio do computador em outro fuso', function () {
    $this->regras->definir($this->biz, 'venda_sem_internet', true);
    // São 14h na loja. O computador está em outro fuso e marca 17h; a venda foi feita há 20 minutos: 13h40.
    $corpo = fn (array $mais) => $mais + ['location_id' => $this->loja, 'contact_id' => $this->cliente, 'transaction_date' => now()->addHours(3)->format('d/m/Y H:i'), 'status' => 'final',
        'products' => [CaixaDaLoja::linha($this->peca, 0, 1, 100)], 'discount_type' => 'percentage', 'discount_amount' => 0, 'tax_rate_id' => null, 'is_direct_sale' => 1,
        'payment' => [['method' => 'cash', 'amount' => 100, 'paid_on' => '', 'account_id' => null, 'note' => '']], 'final_total' => 100, 'offline_uuid' => (string) Str::uuid(),
        'offline_vendida_em' => now()->addHours(3)->toIso8601String()];
    $hora = fn (array $mais) => DB::table('transactions')->where('id', $this->flushHeaders()->postJson('/pos', $corpo($mais))->assertOk()->json('transaction_id'))->value('transaction_date');
    expect($hora(['offline_ha_segundos' => 1200]))->toBe(now()->setTime(13, 40)->format('Y-m-d H:i:s'))
        // Relógio que andou para trás ou número sem sentido: fica a hora de agora, nunca o futuro.
        ->and($hora(['offline_ha_segundos' => -500]))->toBe(now()->format('Y-m-d H:i:s'))
        // A data que a pessoa escolheu na tela, e a venda que já estava na fila antes do conserto, seguem como vieram.
        ->and($hora([]))->toBe(now()->addHours(3)->format('Y-m-d H:i:00'));
    expect(DB::table('vendas_offline_recebidas')->where('business_id', $this->biz)->orderBy('id')->value('vendida_em'))->toBe(now()->setTime(13, 40)->format('Y-m-d H:i:s'));
});

it('UC-VLOJ-714 · servidor lento: a venda que gravou e não respondeu é enviada de novo e não vira outra', function () {
    $this->regras->definir($this->biz, 'venda_sem_internet', true);
    $uuid = (string) Str::uuid();
    $a = ($this->vender)([0 => 2], 200, ['cash' => 200], ['envio_uuid' => $uuid]);
    expect($a)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(($this->vender)([0 => 2], 200, ['cash' => 200], ['envio_uuid' => $uuid]))->toBe(0) // nenhuma venda nova
        ->and((int) data_get(session('status'), 'success'))->toBe(1)                          // e a pessoa vê que ela entrou
        ->and(session('errors'))->toBeNull()
        ->and(DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->count())->toBe(1)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(3.0);
});

it('UC-VLOJ-715 · a promoção mostra a hora que foi digitada, e editar e salvar sem mudar nada não a empurra 3 horas', function () {
    // O desvio vinha de `createFromTimestamp`, que no Carbon 3 volta em UTC: aparece aqui porque a empresa do teste está em America/Sao_Paulo. Com a
    // empresa em UTC as duas contas coincidem e o defeito some, por isso o fuso é fixado no preparo.
    $id = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 10, ['starts_at' => '2026-12-25 01:35:00', 'ends_at' => '2026-12-31 01:35:00'],
        [$this->peca->variations[2]['variation_id']]);
    $ajax = fn (string $url) => $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url)->assertOk();
    $linha = collect($ajax('/discount')->json('data'))->firstWhere('id', $id);
    expect([$linha['starts_at'], $linha['ends_at']])->toBe(['25/12/2026 01:35', '31/12/2026 01:35']);

    foreach ([1, 2] as $vez) {
        $form = $ajax("/discount/{$id}/edit");
        $campos = ['starts_at' => $form->viewData('starts_at'), 'ends_at' => $form->viewData('ends_at')];
        $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/discount/{$id}", $campos + ['name' => 'Promoção VLOJ', 'location_id' => $this->loja, 'priority' => 1,
            'discount_type' => 'percentage', 'discount_amount' => '10,00', 'is_active' => 1, 'variation_ids' => [$this->peca->variations[2]['variation_id']]])->assertOk();
    }
    expect((array) DB::table('discounts')->where('id', $id)->first(['starts_at', 'ends_at']))->toBe(['starts_at' => '2026-12-25 01:35:00', 'ends_at' => '2026-12-31 01:35:00']);
});

it('UC-VLOJ-716 · resumo do turno: vendas 780,00, a crédito 0,00, vale-presente à parte e as 9 peças na lista', function () {
    // CONTA À MÃO (a do percurso): 100 + 190 + 200 + 90 + 100 + 100 = 780,00 em 6 vendas e 9 peças. Vale-presente de 50,00 entra no dinheiro e não é venda.
    //   Dinheiro: 100 de fundo + 100 + 190 + 200 + 90 + 33,33 + 100 + 50 = 863,33. O vale da troca (66,67) paga parte da quinta e não é dinheiro.
    $this->regras->definir($this->biz, 'vale_presente', true);
    $deAntes = ($this->vender)([0 => 1], 100, ['cash' => 100]); // feita antes de abrir o caixa: não é deste turno
    $this->travel(5)->minutes();
    ($this->abrirCaixa)(100);
    $this->travel(5)->minutes();
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 66.67]);
    $vendas = [
        ($this->vender)([0 => 1], 100, ['cash' => 100]), ($this->vender)([1 => 1, 2 => 1], 190, ['cash' => 190]), ($this->vender)([0 => 1, 1 => 1, 2 => 1], 200, ['cash' => 200]),
        ($this->vender)([0 => 1], 90, ['cash' => 90]), ($this->vender)([2 => 1], 100, ['advance' => 66.67, 'cash' => 33.33]), ($this->vender)([1 => 1], 100, ['cash' => 100]),
    ];
    expect(array_filter($vendas))->toHaveCount(6, CaixaDaLoja::recusa())->and($deAntes)->toBeGreaterThan(0);
    $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/vales-presente', ['valor' => 50, 'metodo' => 'cash', 'location_id' => $this->loja])->assertOk();
    $this->travel(1)->minutes();

    foreach (['/cash-register/register-details', '/cash-register/close-register'] as $url) { // o resumo e a tela de fechar o caixa
        $r = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($url)->assertOk();
        $turno = $r->viewData('register_details');
        $d = $r->viewData('details');
        expect([round((float) $turno->total_sale, 2), round((float) $turno->total_sem_venda, 2), round((float) $d['transaction_details']->total_sales, 2)])->toBe([780.0, 50.0, 780.0])
            ->and(round((float) $turno->cash_in_hand + (float) $turno->total_cash - (float) $turno->total_cash_refund, 2))->toBe(863.33)
            ->and((float) $d['product_details']->sum('total_quantity'))->toBe(9.0)->and($d['product_details'])->toHaveCount(3)
            ->and((float) $d['product_details_by_brand']->sum('total_quantity'))->toBe(9.0)
            // Segundo caminho: a soma das linhas é o total das vendas.
            ->and(round((float) $d['product_details']->sum('total_amount'), 2))->toBe(780.0);
        $texto = preg_replace('/\s+/', ' ', strip_tags((string) $r->getContent()));
        expect($texto)->toContain('Vale-presente, sinal, crédito e recebido no Financeiro (não é venda): 50')->toMatch('/'.preg_quote(__('lang_v1.credit_sales'), '/').': 0 /');
    }
    // A tela Caixa (React) diz o mesmo.
    $caixa = $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Data' => 'turno', 'X-Inertia-Partial-Component' => 'Sells/Caixa/Index',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get('/vendas/caixa')->assertOk()->json('props.turno');
    expect([(float) $caixa['totalVendas'], (float) $caixa['semVenda'], (float) $caixa['esperadoDinheiro']])->toBe([780.0, 50.0, 863.33]);
});

it('UC-VLOJ-717 · turno sem venda direta e sem vale: o resumo é o de antes, número por número, e a vizinha não entra', function () {
    ($this->abrirCaixa)(50);
    $this->travel(1)->minutes();
    // PDV antigo: 2 peças a 100,00 com 150,00 pagos (50,00 a crédito), e 1 peça paga inteira no cartão.
    foreach ([[[0 => 2], 200, ['cash' => 150]], [[1 => 1], 100, ['card' => 100]]] as [$q, $total, $pago]) {
        expect(($this->vender)($q, $total, $pago, ['is_direct_sale' => 0]))->toBeGreaterThan(0);
    }
    $antes = DB::table('transactions')->where('created_by', $this->pessoa->id)->where('type', 'sell')->where('status', 'final')->where('is_direct_sale', 0);
    $r = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/cash-register/register-details')->assertOk();
    $d = $r->viewData('details');
    $t = $r->viewData('register_details');
    expect((float) $d['transaction_details']->total_sales)->toBe((float) $antes->sum('final_total'))->toBe(300.0)
        ->and([(float) $t->total_sale, (float) $t->total_sem_venda])->toBe([250.0, 0.0])
        ->and((float) $d['transaction_details']->total_sales - (float) $t->total_sale)->toBe(50.0)
        ->and((float) $d['product_details']->sum('total_quantity'))->toBe(3.0)
        ->and((string) $r->getContent())->not->toContain('não é venda');

    // Venda direta lançada em outro turno (de outra pessoa) com a mesma hora: não entra neste.
    $outra = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access'], $this->empresa);
    CaixaDaLoja::entrar($this, $outra);
    CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $outra->id, 'status' => 'open']);
    expect(($this->vender)([2 => 1], 100, ['cash' => 100]))->toBeGreaterThan(0);
    CaixaDaLoja::entrar($this, $this->pessoa);
    expect((float) $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/cash-register/register-details')->viewData('details')['transaction_details']->total_sales)->toBe(300.0);
});

it('UC-VLOJ-823 e 824 · o fechamento conta a venda direta a prazo e a lista de produtos soma o que foi vendido', function () {
    // CONTA À MÃO: 100,00 pagos + 200,00 a prazo + 2 peças de 100,00 com 40,00 de desconto na linha (160,00 pagos) = 460,00 em 5 peças.
    ($this->vender)([0 => 1], 70, []); // a prazo, antes do turno: não é deste caixa
    $this->travel(5)->minutes();
    $caixa = ($this->abrirCaixa)(50);
    $this->travel(1)->minutes();
    $aPrazo = ($this->vender)([1 => 2], 200, []);
    expect(($this->vender)([0 => 1], 100, ['cash' => 100]))->toBeGreaterThan(0, CaixaDaLoja::recusa())->and($aPrazo)->toBeGreaterThan(0);
    $comDesconto = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 2, 2, 100.0, 40.0)], 160, ['cash' => 160]);
    expect($comDesconto)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Bonificação e venda vinda de fora do balcão não são dinheiro a receber deste caixa.
    foreach ([['sub_type' => 'bonificacao'], ['source' => 'woocommerce']] as $marca) {
        DB::table('transactions')->where('id', ($this->vender)([0 => 1], 90, []))->update($marca);
    }
    $orcamento = ($this->vender)([0 => 2], 200, [], ['status' => 'quotation']);
    $this->travel(1)->minutes();

    $resumo = fn () => app(\App\Services\Caixa\FechamentoDoCaixa::class)->resumo($caixa->fresh());
    $r = $resumo();
    expect([$r['totais']['vendido'], $r['totais']['a_prazo'], $r['totais']['vendas'], $r['conferencia']['esperado']])->toBe([460.0, 200.0, 260.0, 310.0])
        ->and([$r['rodape']['quantidade'], $r['rodape']['produtos'], $r['rodape']['total']])->toBe([5.0, 460.0, 460.0])
        ->and(round(array_sum(array_column($r['marcas'], 'total')), 2))->toBe(460.0);

    // Fechado o caixa, receber a venda a prazo no dia seguinte não muda o fechamento de ontem.
    DB::table('cash_registers')->where('id', $caixa->id)->update(['status' => 'close', 'closed_at' => now()]);
    $this->travel(1)->days();
    DB::table('transaction_payments')->insert(['transaction_id' => $aPrazo, 'business_id' => $this->biz, 'amount' => 200, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $aPrazo)->update(['payment_status' => 'paid']);
    expect([$resumo()['totais']['vendido'], $resumo()['totais']['a_prazo']])->toBe([460.0, 200.0]);

    // O orçamento feito no turno e aprovado no dia seguinte também não entra no fechamento de ontem.
    \App\Transaction::findOrFail($orcamento)->update(['status' => 'final', 'sub_status' => null, 'is_quotation' => 0, 'payment_status' => 'due']);
    expect([$resumo()['totais']['vendido'], $resumo()['totais']['a_prazo'], $resumo()['rodape']['produtos']])->toBe([460.0, 200.0, 460.0]);
    // Aprovado ainda dentro do turno, conta.
    DB::table('transaction_payments')->where('transaction_id', $aPrazo)->delete();
    DB::table('cash_registers')->where('id', $caixa->id)->update(['status' => 'open', 'closed_at' => null]);
    expect([$resumo()['totais']['vendido'], $resumo()['totais']['a_prazo']])->toBe([660.0, 400.0]);
});

it('UC-S31 · o aviso diz o que foi salvo: venda, orçamento ou rascunho', function () {
    ($this->vender)([0 => 1], 100, [], ['status' => 'quotation']);
    expect(session('status')['msg'] ?? null)->toBe(__('lang_v1.quotation_added'))->and(__('lang_v1.quotation_added', [], 'pt'))->toBe('Orçamento salvo com sucesso');
    ($this->vender)([0 => 1], 100, [], ['status' => 'draft']);
    expect(session('status')['msg'] ?? null)->toBe(__('sale.draft_added'))->and(__('sale.draft_added', [], 'pt'))->toBe('Rascunho salvo com sucesso');
    ($this->vender)([0 => 1], 100, []);
    expect(session('status')['msg'] ?? null)->toBe(__('sale.pos_sale_added'))->and(__('sale.pos_sale_added', [], 'pt'))->toBe('Venda adicionada com sucesso');
});

it('UC-VLOJ-719 · na troca dá para dizer que não serviu ou que a cliente não gostou; o que já estava gravado e o relatório seguem iguais', function () {
    $venda = ($this->vender)([0 => 2], 200, ['cash' => 200]);
    $causas = array_column(($this->inertia)("/vendas/devolucoes/venda/{$venda}")->assertOk()->json('props.causas'), 'rotulo', 'valor');
    expect($causas)->toHaveKeys(['producao', 'arte', 'comercial', 'transporte', 'cliente'])->toMatchArray(['nao_serviu' => 'Não serviu / trocou o tamanho', 'arrependimento' => 'Não gostou / arrependimento']);
    $relatorio = fn () => $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Data' => 'relatorio', 'X-Inertia-Partial-Component' => 'SellReturn/PorCausa/Index',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get('/vendas/devolucoes/por-causa')->assertOk()->json('props.relatorio');
    expect(array_column($relatorio()['causas'], 'causa'))->toBe(['producao', 'arte', 'comercial', 'transporte', 'cliente']); // quem não usa não ganha coluna

    $linha = (int) CaixaDaLoja::gravada($venda, $this->peca->variations[0]['variation_id'])->id;
    $this->flushHeaders()->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'vale'],
        'itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia', 'causa' => 'nao_serviu']]])->assertOk();
    $r = $relatorio();
    $efetivadas = collect($r['grupos'])->firstWhere('grupo', 'efetivadas');
    expect(array_column($r['causas'], 'causa'))->toBe(['producao', 'arte', 'comercial', 'transporte', 'cliente', 'nao_serviu'])
        ->and((float) collect($efetivadas['linhas'])->firstWhere('causa', 'nao_serviu')['valor'])->toBe(100.0)
        ->and((float) $efetivadas['total']['valor'])->toBe((float) array_sum(array_column($efetivadas['linhas'], 'valor')));
    $this->flushHeaders()->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'vale'],
        'itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia', 'causa' => 'inventada']]])->assertUnprocessable();
});

it('UC-VLOJ-721 · o acerto da condicional recebe em cartão de crédito e de débito, como o caixa grava, e o turno confere', function () {
    // CONTA À MÃO: 2 P e 1 M a 100,00. P no crédito = 200,00, M no débito = 100,00. Turno: cartão 300,00, dinheiro só o fundo (50,00).
    $this->regras->definir($this->biz, 'condicional', true);
    $turno = ($this->abrirCaixa)(50);
    $this->travel(1)->minutes();
    $this->flushHeaders();
    $id = (int) $this->postJson('/vendas/condicionais', ['contact_id' => $this->cliente, 'location_id' => $this->loja, 'devolver_ate' => now()->addDays(3)->toDateString(),
        'itens' => [['variation_id' => $this->peca->variations[0]['variation_id'], 'quantidade' => 2, 'preco_unitario' => 100], ['variation_id' => $this->peca->variations[1]['variation_id'], 'quantidade' => 1, 'preco_unitario' => 100]]])
        ->assertOk()->json('remessa.id');
    expect(array_column(($this->inertia)("/vendas/condicionais/{$id}/acerto")->json('props.formas'), 'label', 'value'))
        ->toMatchArray(['cartao_credito' => 'Cartão de crédito', 'cartao_debito' => 'Cartão de débito', 'dinheiro' => 'Dinheiro']);
    $item = fn (int $i) => (int) DB::table('consignacao_remessa_itens')->where('remessa_id', $id)->where('variation_id', $this->peca->variations[$i]['variation_id'])->value('id');
    $this->flushHeaders();
    $this->postJson("/vendas/condicionais/{$id}/acerto", ['forma' => 'cartao_credito', 'itens' => [['item_id' => $item(0), 'vendeu' => 2, 'volta' => 0]]])->assertOk();
    $this->postJson("/vendas/condicionais/{$id}/acerto", ['forma' => 'cartao_debito', 'itens' => [['item_id' => $item(1), 'vendeu' => 1, 'volta' => 0]]])->assertOk();

    $pagos = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.contact_id', $this->cliente)->orderBy('p.id')
        ->get(['p.method', 'p.card_type', 'p.amount', 't.payment_status'])->map(fn ($p) => [$p->method, $p->card_type, (float) $p->amount, $p->payment_status])->all();
    expect($pagos)->toBe([['card', 'credit', 200.0, 'paid'], ['card', 'debit', 100.0, 'paid']]);
    $r = app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails($turno->id);
    expect([(float) $r->total_card, (float) $r->total_cash, (float) $r->total_sale, (int) $r->total_card_slips])->toBe([300.0, 0.0, 300.0, 2]);
});

it('UC-VLOJ-722 · ao terminar o atendimento só aparecem as vendas desta loja feitas depois que ele começou', function () {
    $this->regras->definir($this->biz, 'lista_da_vez', true);
    $antes = ($this->vender)([0 => 1], 100, ['cash' => 100]);
    $mover = fn (string $acao, array $mais = []) => $this->flushHeaders()->postJson("/loja/lista-da-vez/{$acao}", $mais + ['loja' => $this->loja, 'user_id' => (int) $this->pessoa->id]);
    $tela = fn () => $this->flushHeaders()->get('/loja/lista-da-vez?loja='.$this->loja)->assertOk()->viewData('page')['props']['vendas'];
    $this->travel(10)->minutes();
    $mover('entrar')->assertOk();
    $mover('atender')->assertOk();
    expect($tela())->toBe([]); // a de antes não é deste atendimento
    $mover('terminar', ['vendeu' => true, 'transaction_id' => $antes])->assertUnprocessable();
    $this->travel(10)->minutes();
    $dela = ($this->vender)([1 => 1], 100, ['cash' => 100]);
    DB::table('transactions')->where('id', $dela)->update(['invoice_no' => null]);
    expect($tela())->toHaveCount(1)->and($tela()[0])->toMatchArray(['id' => $dela, 'numero' => '']);
    $mover('terminar', ['vendeu' => true, 'transaction_id' => $dela])->assertOk();
});

it('UC-VLOJ-723 · a grade da venda diz se o saldo trava: peça sem controle de estoque e empresa que vende sem estoque não travam', function () {
    $this->regras->definir($this->biz, 'pedido_por_grade', true);
    $grade = fn () => $this->flushHeaders()->getJson("/loja/pedido-por-grade/{$this->peca->productId}?loja={$this->loja}&cliente={$this->cliente}")->assertOk()->json();
    $g = $grade();
    expect($g['trava_no_saldo'])->toBeTrue()->and((float) $g['pecas'][$this->peca->variations[0]['variation_id']]['saldo'])->toBe(5.0);
    DB::table('products')->where('id', $this->peca->productId)->update(['enable_stock' => 0]);
    expect($grade()['trava_no_saldo'])->toBeFalse();
    DB::table('products')->where('id', $this->peca->productId)->update(['enable_stock' => 1]);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 1])]);
    expect($grade()['trava_no_saldo'])->toBeFalse();
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 0])]);
    $this->regras->definir($this->biz, 'peca_de_outra_loja', true); // a peça pode sair de outra loja
    expect($grade()['trava_no_saldo'])->toBeFalse();
});

it('UC-VLOJ-725 · na lista de vendas, a paga com vale e dinheiro diz as duas formas; a de uma forma só segue igual', function () {
    $this->regras->definir($this->biz, 'vale_presente', true);
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 66.67]);
    $credito = ($this->vender)([0 => 1], 100, ['advance' => 66.67, 'cash' => 33.33]);
    $codigo = $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/vales-presente', ['valor' => 50, 'metodo' => 'cash', 'location_id' => $this->loja])->assertOk()->json('codigo');
    $presente = ($this->vender)([1 => 1], 100, ['cash' => 50], ['vales_presente' => [['codigo' => $codigo, 'valor' => 50]]]);
    $so = ($this->vender)([2 => 1], 100, ['cash' => 100]);
    expect(min($credito, $presente, $so))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $linhas = collect($this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get('/sells-list-json?per_page=200&limit=200')->assertOk()->json('data'))->keyBy('id');
    $ver = fn (int $id) => [$linhas[$id]['payment_method_label'], $linhas[$id]['formas_diferentes']];
    expect($ver($credito))->toBe(['Adiantamento + Dinheiro', true])->and($ver($presente))->toBe(['Dinheiro + Vale-presente', true])->and($ver($so))->toBe(['Dinheiro', false]);
});
