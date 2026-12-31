<?php

// @covers-us US-COMVIS-001
// @covers-us US-COMVIS-007
// @covers-us US-COMVIS-020
// @covers-us US-COMVIS-023

declare(strict_types=1);

// Cobre UC-CVJOR-01 a UC-CVJOR-04 (resources/js/Pages/ComunicacaoVisual/Ordens.casos.md).

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\EstoqueFixture;

/**
 * Jornada da gráfica pela Comunicação Visual: da calculadora ao dinheiro recebido.
 *
 * O caminho pela Venda V3 é do GraficaVirtualJornadaTest (UC-V421) e não se repete aqui. Este prova o outro:
 * calculadora → PDF e link → o cliente aceita sem senha → a OS nasce com as medidas → etapas → agenda →
 * comprovante da instalação → venda lançada à mão → título → baixa. Tudo por HTTP, nas rotas que as telas
 * chamam, com a sessão montada pelo SetSessionData como em produção.
 *
 * Empresa 98, vizinha 99 (ADR 0358). Cinco pessoas, cada uma só com as permissões do papel; ninguém é admin.
 * Preços inventados. Contas à mão:
 *   lona 5,00 × 3,00 = 15 m² × 50 = 750 · bainha 2 × (5 + 3) = 16 m × 3 = 48 · 32 ilhós × 1 = 32
 *     emenda: 3,00 ÷ bobina 1,60 → 2 tiras → 1 emenda de 5 m × 10 = 50 · total 880,00 (830,00 sem a emenda)
 *   50 adesivos 0,30 × 0,20: só pela medida 3 m² × 70 = 210,00
 *     com mínimo de 0,25 m² por peça e perda de 10%: 0,25 × 1,10 × 50 = 13,75 m² × 70 = 962,50
 *
 * O faturamento automático da OS (`comunicacao-visual.faturamento.ligado`) fica como vem: desligado. O caminho
 * com a chave ligada já é do OsConcluidaPelaTelaViraVendaTest (UC-CVOSL-06) e do CasosReaisExtremeTest (CR-EXT-11/12).
 */
uses(DatabaseTransactions::class);

const JGC_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

/** Troca de pessoa: sessão nova, montada pelo middleware da própria aplicação. */
function jgcComo($t, User $user)
{
    session()->flush();

    return $t->actingAs($user);
}

/** Props de uma tela Inertia, com as deferidas pedidas pelo nome (a segunda chamada que o navegador faz). */
function jgcTela($t, User $user, string $url, string $componente, string $props): array
{
    jgcComo($t, $user);
    $r = $t->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $props,
    ])->get($url);
    $t->flushHeaders();
    $r->assertOk();

    return $r->json('props');
}

function jgcContato(int $biz, int $userId): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Padaria Fictícia JGC', 'mobile' => '48900000000',
        'contact_id' => 'JGC-'.uniqid(), 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Peça "lona de fachada" como a calculadora manda: bainha pelo perímetro e 32 ilhós. */
function jgcLona($t): array
{
    return ['material_id' => $t->lona, 'descricao' => 'Lona de fachada', 'largura_m' => 5, 'altura_m' => 3, 'quantidade' => 1,
        'acabamentos' => [['acabamento_id' => $t->bainha], ['acabamento_id' => $t->ilhos, 'quantidade' => 32]]];
}

function jgcAdesivos($t): array
{
    return ['material_id' => $t->vinil, 'descricao' => 'Adesivo de produto', 'largura_m' => 0.30, 'altura_m' => 0.20, 'quantidade' => 50];
}

function jgcOrcamento($t, array $itens): array
{
    return ['data_emissao' => now()->toDateString(), 'data_validade' => now()->addDays(10)->toDateString(),
        'data_prazo' => now()->addDays(7)->toDateString(), 'contato_id' => $t->cliente, 'desconto' => 0, 'extras' => 0,
        'custo_instalacao' => 0, 'custo_entrega' => 0, 'itens' => $itens];
}

/** Salva o orçamento, gera o link e o cliente aceita sem estar logado. */
function jgcOsAceita($t, array $itens): object
{
    jgcComo($t, $t->vendedor);
    $orc = $t->postJson('/comunicacao-visual/api/orcamentos', jgcOrcamento($t, $itens))->assertCreated()->json();
    $url = $t->postJson("/comunicacao-visual/api/orcamentos/{$orc['id']}/link")->assertCreated()->json('url');
    $caminho = (string) parse_url($url, PHP_URL_PATH);
    jgcSair($t);
    $versao = $t->get($caminho)->assertOk()->viewData('page')['props']['orcamento']['versao'];
    $t->post("{$caminho}/aceitar", ['versao' => $versao])->assertRedirect($caminho)->assertSessionHasNoErrors();
    $os = DB::table('comvis_os')->where('business_id', $t->biz)->where('orcamento_id', $orc['id'])->first();
    expect($os)->not->toBeNull('o aceite não criou a OS');

    return (object) ['orc' => (int) $orc['id'], 'os' => (int) $os->id, 'numero' => $os->numero, 'link' => $caminho];
}

function jgcSair($t): void
{
    auth()->logout();
    session()->flush();
    $t->assertGuest();
}

function jgcEtapa($t, User $user, int $os, string $etapa)
{
    return jgcComo($t, $user)->postJson("/comunicacao-visual/api/os/{$os}/etapa", ['etapa' => $etapa]);
}

function jgcAgendar($t, int $os, string $inicio, string $fim, array $equipe, ?string $veiculo = null)
{
    return jgcComo($t, $t->producao)->postJson("/comunicacao-visual/api/os/{$os}/instalacao",
        ['inicio' => $inicio, 'fim' => $fim, 'equipe' => $equipe, 'veiculo' => $veiculo]);
}

function jgcFoto($t, int $inst, string $tipo)
{
    $caminho = tempnam(sys_get_temp_dir(), 'jgc');
    file_put_contents($caminho, base64_decode(JGC_PNG));

    return $t->post("/comunicacao-visual/api/instalacoes/{$inst}/fotos",
        ['tipo' => $tipo, 'arquivo' => new UploadedFile($caminho, "{$tipo}.png", 'image/png', null, true)], ['Accept' => 'application/json']);
}

/** Venda direta lançada à mão, como a tela de venda manda: uma linha de produto sem estoque, a prazo. */
function jgcVendaAMao($t, float $total): object
{
    jgcComo($t, $t->caixa)->post('/pos', [
        'location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [[
            'product_id' => $t->servico->productId, 'variation_id' => (int) $t->servico->variations[0]['variation_id'], 'quantity' => 1,
            'unit_price' => $total, 'unit_price_inc_tax' => $total, 'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'fixed',
            'line_discount_amount' => 0, 'enable_stock' => 0, 'product_type' => 'single', 'imei_number' => '',
        ]],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'is_direct_sale' => 1, 'is_recurring' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => 'Venda da OS',
        'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'final_total' => $total,
    ])->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, 'a venda não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    return DB::table('transactions')->where('business_id', $t->biz)->where('type', 'sell')->where('contact_id', $t->cliente)->orderByDesc('id')->first();
}

/** Conta nova pelas duas telas do Financeiro: o cadastro e os dados de boleto. */
function jgcContaCadastro($t): int
{
    jgcComo($t, $t->caixa)->post('/financeiro/contas-bancarias', ['name' => 'Conta fictícia JGC'])->assertSessionHasNoErrors()->assertSessionHas('success');

    return (int) DB::table('accounts')->where('business_id', $t->biz)->where('name', 'Conta fictícia JGC')->value('id');
}

function jgcContaBoleto($t, int $conta): void
{
    jgcComo($t, $t->caixa)->post("/financeiro/contas-bancarias/{$conta}", ['banco_codigo' => '001', 'agencia' => '0001', 'carteira' => '17',
        'beneficiario_documento' => '00000000000', 'beneficiario_razao_social' => 'Gráfica Fictícia JGC', 'ativo_para_boleto' => true])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
}

function jgcCent(mixed $v): string
{
    return number_format((float) $v, 2, '.', '');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('comvis_orcamento_aceites')
        || ! Schema::hasTable('cv_instalacao_comprovantes') || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Requer MySQL com as tabelas da Comunicação Visual e do Financeiro.');
    }
    // Nada sai para fora: o que for HTTP cai no fake (o SSR do Inertia é da própria casa).
    $ssr = rtrim((string) config('inertia.ssr.url'), '/');
    $this->saidas = [];
    Http::preventStrayRequests();
    Http::fake(function ($request) use ($ssr) {
        if ($ssr === '' || ! str_starts_with($request->url(), $ssr)) {
            $this->saidas[] = $request->method().' '.$request->url();
        }

        return Http::response('', 599);
    });
    Queue::fake();
    Mail::fake();
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake('arquivos');

    $empresa = $this->seededTenant();
    $vizinha = $this->seededSupportClientTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98)->and((int) $vizinha->id)->toBe(99);
    DB::table('business')->where('id', $this->biz)->update(['date_format' => 'd/m/Y', 'time_format' => 24]);
    $this->loc = EstoqueFixture::locationId($this->biz, '-JGC');

    // As duas empresas têm o módulo no pacote: a recusa à vizinha tem de vir da empresa do registro.
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('comunicacao_visual_module')->andReturn(true);
    });

    $this->dono = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.material.manage'], $empresa);
    $this->vendedor = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $empresa);
    $this->producao = $this->usuarioComPermissoes(['comvis.os.view', 'comvis.os.update_status'], $empresa);
    $this->instalador = $this->usuarioComPermissoes([], $empresa); // fictício: está na agenda, não usa o sistema
    $this->caixa = $this->usuarioComPermissoes(['sell.create', 'sell.view', 'direct_sell.access', 'direct_sell.view', 'access_all_locations',
        'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_bancarias.manage'], $empresa);
    $this->vizinho = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create', 'comvis.os.view', 'comvis.os.update_status',
        'comvis.material.manage', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $vizinha);

    $this->cliente = jgcContato($this->biz, (int) $this->dono->id);
    $this->servico = EstoqueFixture::singleProduct($this->biz, false);

    // Catálogo pela tela de Materiais.
    jgcComo($this, $this->dono);
    $material = fn (array $d) => (int) $this->postJson('/comunicacao-visual/api/materiais', $d + ['unidade' => 'm2'])->assertCreated()->json('material.id');
    $acabamento = fn (array $d) => (int) $this->postJson('/comunicacao-visual/api/acabamentos', $d)->assertCreated()->json('acabamento.id');
    $this->lona = $material(['nome' => 'Lona JGC', 'categoria' => 'lona', 'preco_venda_m2' => 50, 'largura_bobina_m' => 1.60, 'preco_solda_m' => 10]);
    $this->vinil = $material(['nome' => 'Vinil JGC', 'categoria' => 'vinil_adesivo', 'preco_venda_m2' => 70, 'minimo_m2' => 0.25, 'perda_pct' => 10]);
    $this->bainha = $acabamento(['nome' => 'Bainha JGC', 'tipo' => 'm_linear', 'preco' => 3]);
    $this->ilhos = $acabamento(['nome' => 'Ilhós JGC', 'tipo' => 'unitario', 'preco' => 1]);
});

it('UC-CVJOR-01 · da calculadora à OS: valor conferido, PDF, link que o cliente aceita sem senha e OS com as medidas', function () {
    // Calculadora: a tela abre com o catálogo e o servidor dá o valor oficial.
    $catalogo = collect(jgcTela($this, $this->vendedor, '/comunicacao-visual', 'ComunicacaoVisual/Index', 'materiais')['materiais']);
    expect((float) $catalogo->firstWhere('id', $this->lona)['preco_venda_m2'])->toBe(50.0);

    jgcComo($this, $this->vendedor);
    $lona = $this->postJson('/comunicacao-visual/api/calcular', jgcOrcamento($this, [jgcLona($this)]))->assertOk()->json();
    $emenda = collect($lona['itens'][0]['acabamentos'])->firstWhere('tipo', 'emenda');
    expect(jgcCent($lona['total']))->toBe('880.00')
        ->and(jgcCent($lona['subtotal']))->toBe('750.00')
        ->and(jgcCent($emenda['valor']))->toBe('50.00')
        ->and(jgcCent($lona['total'] - $emenda['valor']))->toBe('830.00'); // a prévia da tela, antes de conferir no servidor

    $adesivos = $this->postJson('/comunicacao-visual/api/calcular', jgcOrcamento($this, [jgcAdesivos($this)]))->assertOk()->json();
    expect((float) $adesivos['itens'][0]['area_m2'])->toBe(3.0) // 3 m² × 70 = 210,00, só pela medida
        ->and((float) $adesivos['itens'][0]['area_cobrada_m2'])->toBe(13.75)
        ->and(jgcCent($adesivos['total']))->toBe('962.50');
    // Somar os adesivos à lona no mesmo orçamento muda o total da tela: 880,00 + 962,50.
    expect(jgcCent($this->postJson('/comunicacao-visual/api/calcular', jgcOrcamento($this, [jgcLona($this), jgcAdesivos($this)]))->json('total')))->toBe('1842.50');
    // Quem vende não vê custo nem margem.
    expect($lona)->not->toHaveKey('margem');

    // Salvar, PDF e link.
    $orc = $this->postJson('/comunicacao-visual/api/orcamentos', jgcOrcamento($this, [jgcLona($this)]))->assertCreated()->json();
    expect(jgcCent(DB::table('comvis_orcamentos')->where('id', $orc['id'])->value('total')))->toBe('880.00')
        ->and(DB::table('comvis_orcamentos')->where('id', $orc['id'])->value('status'))->toBe('rascunho');
    $pdf = $this->get("/comunicacao-visual/orcamentos/{$orc['id']}/pdf")->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf')->and(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');
    $url = $this->postJson("/comunicacao-visual/api/orcamentos/{$orc['id']}/link")->assertCreated()->json('url');
    $link = (string) parse_url($url, PHP_URL_PATH);

    // O cliente, sem login: vê o mesmo total, baixa o PDF e aceita.
    jgcSair($this);
    $visto = $this->get($link)->assertOk()->viewData('page')['props']['orcamento'];
    expect($visto['situacao'])->toBe('aberto')->and(jgcCent($visto['total']))->toBe('880.00');
    $this->get("{$link}/pdf")->assertOk();
    $this->post("{$link}/aceitar", ['versao' => $visto['versao']])->assertRedirect($link)->assertSessionHasNoErrors();
    expect($this->get($link)->viewData('page')['props']['orcamento']['situacao'])->toBe('decidido');

    // A OS nasceu com número, prazo, valor e medidas, sem ninguém digitar de novo.
    $os = DB::table('comvis_os')->where('business_id', $this->biz)->where('orcamento_id', $orc['id'])->get();
    expect($os)->toHaveCount(1)
        ->and($os[0]->status_etapa)->toBe('arte')
        ->and(jgcCent($os[0]->valor_total))->toBe('880.00')
        ->and(Carbon::parse($os[0]->data_prazo)->toDateString())->toBe(now()->addDays(7)->toDateString());
    $ficha = jgcTela($this, $this->producao, "/comunicacao-visual/ordens/{$os[0]->id}", 'ComunicacaoVisual/Ordem', 'os,itens,podeVerOrcamento');
    expect($ficha['os']['cliente'])->toBe('Padaria Fictícia JGC')
        ->and($ficha['itens'])->toHaveCount(1)
        ->and([(float) $ficha['itens'][0]['largura_m'], (float) $ficha['itens'][0]['altura_m'], $ficha['itens'][0]['quantidade']])->toBe([5.0, 3.0, 1])
        ->and($ficha['itens'][0]['material'])->toBe('Lona JGC')
        ->and($ficha['itens'][0]['acabamentos'])->toContain('Bainha JGC: 16 m')->toContain('Ilhós JGC: 32 un.')
        ->and($ficha['podeVerOrcamento'])->toBeFalse(); // a produção não vê o valor

    // Aceitar de novo não cria outra OS.
    jgcSair($this);
    $this->post("{$link}/aceitar", ['versao' => $visto['versao']])->assertSessionHasErrors('decisao');
    expect(DB::table('comvis_os')->where('orcamento_id', $orc['id'])->count())->toBe(1);
    // Cada um no seu papel: a produção não cria orçamento e o vendedor não muda etapa.
    jgcComo($this, $this->producao)->postJson('/comunicacao-visual/api/orcamentos', jgcOrcamento($this, [jgcLona($this)]))->assertForbidden();
    jgcEtapa($this, $this->vendedor, (int) $os[0]->id, 'producao')->assertForbidden();
    expect($this->saidas)->toBe([]);
});

it('UC-CVJOR-02 · da arte à instalação: um clique por etapa, agenda sem horário repetido e só fecha com foto e assinatura', function () {
    $vespera = jgcOsAceita($this, [jgcAdesivos($this)]);
    $lona = jgcOsAceita($this, [jgcLona($this)]);
    expect((int) substr($lona->numero, -5))->toBe((int) substr($vespera->numero, -5) + 1);

    // Lista de ordens: um clique por etapa, na ordem da tela.
    $naLista = fn () => collect(jgcTela($this, $this->producao, '/comunicacao-visual/ordens', 'ComunicacaoVisual/Ordens', 'ordens')['ordens'])->firstWhere('id', $lona->os);
    expect($naLista()['etapa'])->toBe('arte')->and($naLista()['proximas'])->toBe(['producao']);
    foreach (['producao', 'finalizando', 'entrega', 'instalacao'] as $etapa) {
        jgcEtapa($this, $this->producao, $lona->os, $etapa)->assertOk()->assertJsonPath('os.etapa', $etapa);
        expect($naLista()['etapa'])->toBe($etapa);
    }

    // Agenda: a ordem da véspera ocupa 9h às 11h; repetir a pessoa no mesmo horário é recusado e nada grava.
    $dia = now()->addDays(3)->toDateString();
    $eu = [(int) $this->instalador->id];
    jgcAgendar($this, $vespera->os, "{$dia} 09:00", "{$dia} 11:00", $eu, 'Van JGC')->assertCreated();
    $recusa = jgcAgendar($this, $lona->os, "{$dia} 10:00", "{$dia} 12:00", $eu)->assertStatus(422)->json('message');
    expect($recusa)->toStartWith('Horário ocupado: ')->toContain($vespera->numero)
        ->and(DB::table('cv_instalacoes')->where('os_id', $lona->os)->count())->toBe(0);
    // Horário encostado passa.
    $inst = (int) jgcAgendar($this, $lona->os, "{$dia} 11:00", "{$dia} 13:00", $eu, 'Van JGC')->assertCreated()->json('id');
    $semana = collect(jgcTela($this, $this->producao, "/comunicacao-visual/agenda?semana={$dia}", 'ComunicacaoVisual/Agenda', 'instalacoes')['instalacoes']);
    expect($semana->pluck('os_numero')->all())->toContain($vespera->numero)->toContain($lona->numero);

    // Instalação no celular: não fecha sem as duas fotos e a assinatura.
    $api = "/comunicacao-visual/api/instalacoes/{$inst}";
    jgcComo($this, $this->producao)->get("/comunicacao-visual/instalacoes/{$inst}")->assertOk();
    $this->postJson("{$api}/concluir")->assertStatus(422)->assertJsonPath('message', 'Para concluir falta: foto antes, foto depois, assinatura do cliente.');
    jgcFoto($this, $inst, 'foto_antes')->assertCreated();
    jgcFoto($this, $inst, 'foto_depois')->assertCreated();
    $this->postJson("{$api}/concluir")->assertStatus(422)->assertJsonPath('message', 'Para concluir falta: assinatura do cliente.');
    $this->postJson("{$api}/assinatura", ['png' => 'data:image/png;base64,'.JGC_PNG, 'assinado_por' => 'Cliente Fictício', 'consentimento' => true])->assertCreated();
    $this->postJson("{$api}/concluir")->assertOk()->assertJsonPath('status', 'concluida');
    $this->get("/comunicacao-visual/instalacoes/{$inst}/protocolo")->assertOk()->assertHeader('content-type', 'application/pdf');

    // Hoje concluir a instalação NÃO entrega a OS: falta o clique "Marcar entregue" (backlog do casos.md).
    expect(DB::table('comvis_os')->where('id', $lona->os)->value('status_etapa'))->toBe('instalacao');
    jgcEtapa($this, $this->producao, $lona->os, 'concluida')->assertOk()->assertJsonPath('os.concluida_em', now()->toDateString());
    expect($naLista())->toBeNull('a OS entregue sai da lista das abertas')
        ->and($this->saidas)->toBe([]);
});

it('UC-CVJOR-03 · da OS entregue ao dinheiro, à mão: a venda não nasce sozinha, a lançada vira título e a baixa pede uma conta cadastrada', function () {
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->delete();
    expect((bool) config('comunicacao-visual.faturamento.ligado'))->toBeFalse(); // como vem de fábrica
    $saldos = fn () => (float) DB::table('variation_location_details')->join('products as p', 'p.id', '=', 'variation_location_details.product_id')
        ->where('p.business_id', $this->biz)->sum('qty_available');
    $estoque = $saldos();

    $lona = jgcOsAceita($this, [jgcLona($this)]);
    foreach (['producao', 'finalizando', 'entrega', 'concluida'] as $etapa) {
        jgcEtapa($this, $this->producao, $lona->os, $etapa)->assertOk();
    }
    $vendas = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('contact_id', $this->cliente)->count();
    expect($vendas())->toBe(0)->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('valor_total', 880)->count())->toBe(0);

    // O caixa lança a venda à mão, com o total da OS.
    $venda = jgcVendaAMao($this, 880.0);
    expect($vendas())->toBe(1)
        ->and(jgcCent($venda->final_total))->toBe(jgcCent(DB::table('comvis_os')->where('id', $lona->os)->value('valor_total')))
        ->and($venda->payment_status)->toBe('due');
    $titulo = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda->id)->get();
    expect($titulo)->toHaveCount(1)
        ->and([$titulo[0]->tipo, $titulo[0]->status, jgcCent($titulo[0]->valor_aberto)])->toBe(['receber', 'aberto', '880.00']);
    // A OS não sabe da venda lançada à mão, e a lona usada não sai do estoque.
    expect(DB::table('comvis_os')->where('id', $lona->os)->value('transaction_id'))->toBeNull()
        ->and($saldos())->toBe($estoque);

    // Sem conta, a baixa é recusada.
    $baixar = fn (User $u) => jgcComo($this, $u)->post("/financeiro/unificado/{$titulo[0]->id}/baixar", ['valor_baixa' => '880.00', 'meio_pagamento' => 'pix']);
    $aberto = fn () => jgcCent(DB::table('fin_titulos')->where('id', $titulo[0]->id)->value('valor_aberto'));
    $baixar($this->caixa)->assertSessionHas('error', 'Sem conta bancária cadastrada. Cadastre em /financeiro/contas-bancarias.');
    $conta = jgcContaCadastro($this);
    expect($aberto())->toBe('880.00');
    // Vendedor e vizinho não recebem.
    $baixar($this->vendedor)->assertForbidden();
    $baixar($this->vizinho)->assertNotFound();

    // Conta criada só com o nome, sem dados de boleto, já recebe.
    $baixar($this->caixa)->assertSessionHas('success', 'Recebimento confirmado');
    expect($aberto())->toBe('0.00')
        ->and(DB::table('fin_titulos')->where('id', $titulo[0]->id)->value('status'))->toBe('quitado')
        ->and(jgcCent(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo[0]->id)->sum('valor_baixa')))->toBe('880.00')
        ->and(DB::table('transactions')->where('id', $venda->id)->value('payment_status'))->toBe('paid');
    // Repetir não recebe duas vezes.
    $baixar($this->caixa)->assertSessionHas('error');
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo[0]->id)->count())->toBe(1);

    // Com os dados de boleto salvos na mesma conta, o próximo recebimento continua passando.
    jgcContaBoleto($this, $conta);

    // Título vencido em mês anterior: a lista abre no mês corrente e não o mostra; em "Só atrasados" ele aparece e recebe a baixa.
    jgcComo($this, $this->caixa)->post('/financeiro/unificado', ['tipo' => 'receber', 'valor_total' => 150, 'cliente_descricao' => 'Título vencido JGC',
        'vencimento' => now()->subDays(40)->toDateString()])->assertSessionHasNoErrors()->assertSessionHas('success');
    $vencido = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Título vencido JGC')->value('id');
    $naLista = fn (string $filtro) => collect(jgcTela($this, $this->caixa, "/financeiro/unificado{$filtro}", 'Financeiro/Unificado/Index', 'lancamentos')['lancamentos'])
        ->first(fn ($l) => str_contains((string) json_encode($l, JSON_UNESCAPED_UNICODE), 'Título vencido JGC'));
    expect($naLista(''))->toBeNull()
        ->and($naLista('?overdue=1')['status'] ?? null)->toBe('atrasado');
    jgcComo($this, $this->caixa)->post("/financeiro/unificado/{$vencido}/baixar", ['meio_pagamento' => 'pix'])->assertSessionHas('success', 'Recebimento confirmado');
    expect(DB::table('fin_titulos')->where('id', $vencido)->value('status'))->toBe('quitado')
        ->and($this->saidas)->toBe([]);
});

it('UC-CVJOR-04 · a empresa vizinha não vê nem mexe no orçamento, na OS e na instalação', function () {
    jgcComo($this, $this->vendedor);
    $aberto = (int) $this->postJson('/comunicacao-visual/api/orcamentos', jgcOrcamento($this, [jgcAdesivos($this)]))->assertCreated()->json('id');
    $lona = jgcOsAceita($this, [jgcLona($this)]);
    $dia = now()->addDays(3)->toDateString();
    $inst = (int) jgcAgendar($this, $lona->os, "{$dia} 09:00", "{$dia} 11:00", [(int) $this->instalador->id])->assertCreated()->json('id');
    $foto = fn () => json_encode([
        DB::table('comvis_orcamentos')->where('business_id', $this->biz)->whereIn('id', [$aberto, $lona->orc])->orderBy('id')->get(),
        DB::table('comvis_os')->where('id', $lona->os)->get(), DB::table('cv_instalacoes')->where('id', $inst)->get(),
        DB::table('comvis_orcamento_aceites')->where('business_id', $this->biz)->count(),
    ]);
    $antes = $foto();

    jgcComo($this, $this->vizinho);
    $this->getJson("/comunicacao-visual/api/orcamentos/{$aberto}")->assertNotFound();
    $this->putJson("/comunicacao-visual/api/orcamentos/{$aberto}", ['data_emissao' => now()->toDateString(),
        'itens' => [['descricao' => 'x', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 1]]])->assertNotFound();
    $this->get("/comunicacao-visual/orcamentos/{$aberto}/pdf")->assertNotFound();
    $this->postJson("/comunicacao-visual/api/orcamentos/{$aberto}/link")->assertNotFound();
    $this->postJson("/comunicacao-visual/api/orcamentos/{$aberto}/aprovar")->assertNotFound();
    $this->get("/comunicacao-visual/ordens/{$lona->os}")->assertNotFound();
    $this->postJson("/comunicacao-visual/api/os/{$lona->os}/etapa", ['etapa' => 'producao'])->assertNotFound();
    $this->postJson("/comunicacao-visual/api/os/{$lona->os}/instalacao", ['inicio' => "{$dia} 14:00", 'fim' => "{$dia} 15:00", 'equipe' => [(int) $this->vizinho->id]])->assertNotFound();
    $this->get("/comunicacao-visual/instalacoes/{$inst}")->assertNotFound();
    $this->postJson("/comunicacao-visual/api/instalacoes/{$inst}/concluir")->assertNotFound();
    expect($foto())->toBe($antes);

    // As listas dela também não trazem nada da gráfica.
    $ids = fn (string $url, string $tela, string $prop) => collect(jgcTela($this, $this->vizinho, $url, $tela, $prop)[$prop])->pluck('id')->all();
    expect($ids('/comunicacao-visual', 'ComunicacaoVisual/Index', 'recentes'))->not->toContain($aberto)->not->toContain($lona->orc)
        ->and($ids('/comunicacao-visual', 'ComunicacaoVisual/Index', 'materiais'))->not->toContain($this->lona)
        ->and($ids('/comunicacao-visual/ordens?todas=1', 'ComunicacaoVisual/Ordens', 'ordens'))->not->toContain($lona->os)
        ->and($ids("/comunicacao-visual/agenda?semana={$dia}", 'ComunicacaoVisual/Agenda', 'instalacoes'))->not->toContain($inst);
    // Controle: a gráfica vê a própria OS.
    expect(collect(jgcTela($this, $this->producao, '/comunicacao-visual/ordens', 'ComunicacaoVisual/Ordens', 'ordens')['ordens'])->pluck('id')->all())->toContain($lona->os);
});

it('UC-CVJOR-05 · com instalação em aberto a OS não é entregue', function () {
    $os = jgcOsAceita($this, [jgcAdesivos($this)]);
    foreach (['producao', 'finalizando', 'entrega', 'instalacao'] as $etapa) {
        jgcEtapa($this, $this->producao, $os->os, $etapa)->assertOk();
    }
    $dia = now()->addDays(3)->toDateString();
    $inst = (int) jgcAgendar($this, $os->os, "{$dia} 09:00", "{$dia} 11:00", [(int) $this->instalador->id])->assertCreated()->json('id');

    expect(jgcEtapa($this, $this->producao, $os->os, 'concluida')->assertStatus(422)->json('message'))->toContain('instalação em aberto');
    expect(DB::table('comvis_os')->where('id', $os->os)->value('status_etapa'))->toBe('instalacao');

    DB::table('cv_instalacoes')->where('id', $inst)->update(['status' => 'cancelada']);
    jgcEtapa($this, $this->producao, $os->os, 'concluida')->assertOk();
});

it('UC-CVJOR-06 · instalação não se marca em data passada; hoje vale', function () {
    $os = jgcOsAceita($this, [jgcLona($this)]);
    $equipe = [(int) $this->instalador->id];
    $ontem = now()->subDay()->toDateString();
    jgcAgendar($this, $os->os, "{$ontem} 09:00", "{$ontem} 11:00", $equipe)->assertStatus(422)
        ->assertJsonPath('message', 'A data da instalação já passou. Escolha hoje ou um dia à frente.');
    expect(DB::table('cv_instalacoes')->where('os_id', $os->os)->exists())->toBeFalse();

    // Hoje, mesmo num horário que já passou: a equipe saiu cedo e a marcação veio depois.
    $hoje = now()->toDateString();
    jgcAgendar($this, $os->os, "{$hoje} 00:05", "{$hoje} 23:50", $equipe)->assertCreated();
});
