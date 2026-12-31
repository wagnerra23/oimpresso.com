<?php
// @covers-us US-COMVIS-001 US-COMVIS-003 US-COMVIS-007 US-COMVIS-008 US-COMVIS-020 US-COMVIS-023

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Database\Seeders\GraficaExtremeFicticiaSeeder;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\AgendaInstalacao;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Tests\Support\WithSeededTenant;

/**
 * Casos reais do piloto Extreme (CR-EXT-*), de ponta a ponta, sobre a gráfica FICTÍCIA.
 *
 * Âncora: memory/requisitos/ComunicacaoVisual/CASOS-REAIS-EXTREME.md (cenários, fonte de cada
 * dado e o que é estimado) + SPEC US-COMVIS-001 (m² no servidor), US-COMVIS-023 (aceite pelo
 * link), US-COMVIS-020 (vira OS), US-COMVIS-007 (agenda). Catálogo: GraficaExtremeFicticiaSeeder.
 * Preços FICTÍCIOS e redondos — nenhum valor real da Extreme. Cada total é conta à mão (escrita
 * no caso) e o servidor refaz a mesma conta: dois caminhos (regra de cálculo de valor).
 *
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=4.
 * PR 1 (#12023) e PR 2 (#12020) entraram; o PR 3 (claude/extreme-pronta) destravou CR-EXT-08/11/12.
 * CR-EXT-10 segue ->skip(): depende da conclusão da OS pelo fluxo de etapas, de outra sessão. CR-EXT-11/12
 * põem a OS em "concluida" por fixture e provam só o faturamento (ver crExtPrepararFaturamento).
 * ⚠️ SKIP em SQLite (lane sem as tabelas comvis_*): leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('comvis_orcamento_aceites')
        || ! Schema::hasTable('cv_acabamentos')
        || ! Schema::hasColumn('comvis_materiais', 'largura_bobina_m')
        || ! Schema::hasColumn('cv_instalacoes', 'os_id')) {
        $this->markTestSkipped('Requer MySQL com as tabelas comvis_*/cv_* migradas.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-12-07 08:00:00');
    session(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id]);

    $this->cat = (new GraficaExtremeFicticiaSeeder())->run($this->biz->id);
});

afterEach(fn () => Carbon::setTestNow());

/** Item de orçamento por material do catálogo fictício. */
function crExtItem($t, string $material, string $descricao, float $l, float $a, int $qtd = 1, array $acab = []): array
{
    return [
        'material_id' => $t->cat['materiais'][$material], 'descricao' => $descricao,
        'largura_m' => $l, 'altura_m' => $a, 'quantidade' => $qtd,
        'acabamentos' => array_map(fn ($x) => ['acabamento_id' => $t->cat['acabamentos'][$x[0]]] + ($x[1] ?? []), $acab),
    ];
}

function crExtPayload(array $itens, array $extra = []): array
{
    return $extra + ['data_emissao' => '2026-12-07', 'data_validade' => '2026-12-17', 'itens' => $itens];
}

/** Calcula no servidor e grava. Devolve [calculado, orçamento]. */
function crExtOrcar($t, array $payload): array
{
    $calc = app(OrcamentoCalculator::class)->calcular($payload, $t->biz->id);

    return [$calc, app(OrcamentoGravador::class)->gravar($t->biz->id, $calc)];
}

/** O cliente aceita pelo link público (sem login). Devolve a OS criada. */
function crExtAceitar($t, int $orcId): object
{
    $token = app(AceiteDoOrcamento::class)->gerar($t->biz->id, $orcId)['token'];
    $t->post("/orcamento-cv/{$token}/aceitar", ['versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertRedirect("/orcamento-cv/{$token}");

    return DB::table('comvis_os')->where('business_id', $t->biz->id)->where('orcamento_id', $orcId)->first();
}

function crExtBrl(float|string|null $v): string
{
    return number_format((float) $v, 2, '.', '');
}

it('CR-EXT-00 · a gráfica fictícia nasce com o catálogo, idempotente e só na empresa pedida', function () {
    $prefixo = GraficaExtremeFicticiaSeeder::PREFIXO.'%';
    $de = fn (string $tabela, int $biz) => DB::table($tabela)->where('business_id', $biz)->where('nome', 'like', $prefixo)->count();

    expect($de('comvis_materiais', $this->biz->id))->toBe(5)
        ->and($de('cv_acabamentos', $this->biz->id))->toBe(5)
        ->and($de('cv_instalacoes_catalogo', $this->biz->id))->toBe(2)
        ->and((bool) DB::table('cv_instalacoes_catalogo')->where('id', $this->cat['tipos_instalacao']['fachada_altura'])->value('exige_nr35'))->toBeTrue();

    // Rodar de novo devolve os mesmos ids e não duplica.
    expect((new GraficaExtremeFicticiaSeeder())->run($this->biz->id))->toBe($this->cat)
        ->and($de('comvis_materiais', $this->biz->id))->toBe(5)
        ->and($de('cv_acabamentos', $this->biz->id))->toBe(5);

    // A outra empresa não recebe nada.
    expect($de('comvis_materiais', $this->outra->id))->toBe(0)
        ->and($de('cv_acabamentos', $this->outra->id))->toBe(0);

    // Nunca a empresa 4; em produção só com ordem explícita.
    expect(fn () => (new GraficaExtremeFicticiaSeeder())->run(4))->toThrow(\RuntimeException::class);
    $env = $this->app['env'];
    $this->app['env'] = 'production';
    try {
        expect(fn () => (new GraficaExtremeFicticiaSeeder())->run($this->biz->id))->toThrow(\RuntimeException::class);
    } finally {
        $this->app['env'] = $env;
    }
});

it('CR-EXT-01 · banner promocional em lona 3,00 × 1,00 com bainha e 16 ilhós', function () {
    // À mão: 3,00 m² × 50 = 150,00 · bainha 2×(3+1)=8 m × 3 = 24,00 · 16 ilhós × 1 = 16,00 · total 190,00
    $payload = crExtPayload([crExtItem($this, 'lona_440', 'Banner promocional', 3.0, 1.0, 1, [['bainha'], ['ilhos', ['quantidade' => 16]]])]);
    [$calc, $orc] = crExtOrcar($this, $payload);

    expect(crExtBrl($calc['subtotal']))->toBe('150.00')
        ->and(crExtBrl($calc['acabamentos']))->toBe('40.00')
        ->and(crExtBrl($calc['total']))->toBe('190.00')
        ->and(array_column($calc['itens'][0]['acabamentos'], 'valor'))->toBe([24.0, 16.0]);

    $item = DB::table('comvis_orcamento_itens')->where('business_id', $this->biz->id)->where('orcamento_id', $orc->id)->first();
    expect(crExtBrl($orc->total))->toBe('190.00')
        ->and(number_format((float) $item->area_cobrada_m2, 3, '.', ''))->toBe('3.000')
        ->and(crExtBrl($item->valor_acabamentos))->toBe('40.00');
});

it('CR-EXT-02 · banner de fachada 5,00 × 3,00 passa da bobina de 1,60 e leva uma emenda', function () {
    // À mão: 15 m² × 50 = 750,00 · bainha 2×(5+3)=16 m × 3 = 48,00 · 32 ilhós (1 a cada 50 cm) = 32,00
    //        emenda: menor lado 3,00 ÷ 1,60 → 2 tiras → 1 emenda de 5,00 m × 10 = 50,00 · total 880,00
    $payload = crExtPayload([crExtItem($this, 'lona_440', 'Banner fachada', 5.0, 3.0, 1, [['bainha'], ['ilhos', ['quantidade' => 32]]])]);
    [$calc] = crExtOrcar($this, $payload);

    $emenda = collect($calc['itens'][0]['acabamentos'])->firstWhere('tipo', 'emenda');
    expect($emenda)->not->toBeNull()
        ->and($emenda['base'])->toBe(5.0)
        ->and($emenda['valor'])->toBe(50.0)
        ->and(crExtBrl($calc['subtotal']))->toBe('750.00')
        ->and(crExtBrl($calc['acabamentos']))->toBe('130.00')
        ->and(crExtBrl($calc['total']))->toBe('880.00');
});

it('CR-EXT-03 · 50 adesivos 0,30 × 0,20 pagam o mínimo por peça e a perda do vinil', function () {
    // À mão: peça 0,06 m² < mínimo 0,25 → 0,25 × 1,10 (perda) × 50 = 13,75 m² × 70 = 962,50
    //        a área física continua 0,06 × 50 = 3,00 m² (base do custo)
    [$calc, $orc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'vinil_impresso', 'Adesivo de produto', 0.30, 0.20, 50)]));

    expect($calc['itens'][0]['area_m2'])->toBe(3.0)
        ->and($calc['itens'][0]['area_cobrada_m2'])->toBe(13.75)
        ->and(crExtBrl($calc['total']))->toBe('962.50')
        ->and(crExtBrl($orc->total))->toBe('962.50');
});

it('CR-EXT-04 · adesivo recortado de vitrine 2,00 × 0,80 com recorte e aplicação', function () {
    // À mão: 1,60 m² × 60 = 96,00 · recorte 1,60 × 15 = 24,00 · aplicação 1,60 × 20 = 32,00 · total 152,00
    [$calc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'vinil_recorte', 'Vitrine recortada', 2.0, 0.80, 1, [['recorte'], ['aplicacao']])]));

    expect(array_column($calc['itens'][0]['acabamentos'], 'valor'))->toBe([24.0, 32.0])
        ->and(crExtBrl($calc['total']))->toBe('152.00');
});

it('CR-EXT-05 · placa ACM de fachada: aceite pelo link, OS e instalação em altura agendada', function () {
    // À mão: ACM 4,00 m² × 200 = 800,00 · estrutura 300,00 · instalação 600,00 · total 1.700,00
    $payload = crExtPayload(
        [crExtItem($this, 'acm_3mm', 'Placa fachada ACM', 4.0, 1.0, 1, [['estrutura']])],
        ['custo_instalacao' => 600, 'observacoes' => 'Instalação em altura (NR-35)'],
    );
    [$calc, $orc] = crExtOrcar($this, $payload);
    expect(crExtBrl($calc['total']))->toBe('1700.00');

    $os = crExtAceitar($this, (int) $orc->id);
    expect($os)->not->toBeNull()
        ->and(crExtBrl($os->valor_total))->toBe('1700.00')
        ->and($os->status_etapa)->toBe('arte')
        ->and(DB::table('comvis_os_itens')->where('os_id', $os->id)->value('descricao'))->toBe('Placa fachada ACM');

    $a = \App\User::factory()->create(['business_id' => $this->biz->id]);
    $b = \App\User::factory()->create(['business_id' => $this->biz->id]);
    $agenda = app(AgendaInstalacao::class);
    $inst = $agenda->agendar($this->biz->id, (int) $os->id, Carbon::parse('2026-12-09 08:00'), Carbon::parse('2026-12-09 12:00'), [$a->id, $b->id], 'Veículo fictício CR-EXT');
    expect($inst->status)->toBe('agendada')
        ->and((int) $inst->business_id)->toBe($this->biz->id);

    // A mesma equipe não pega outra fachada na mesma manhã.
    $outraOs = DB::table('comvis_os')->insertGetId([
        'business_id' => $this->biz->id, 'numero' => 'CR-'.substr(uniqid(), -10), 'status_etapa' => 'instalacao',
        'valor_total' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => $agenda->agendar($this->biz->id, $outraOs, Carbon::parse('2026-12-09 10:00'), Carbon::parse('2026-12-09 11:00'), [$a->id]))
        ->toThrow(\DomainException::class);

    // A empresa 99 não agenda a OS da 98.
    expect(fn () => $agenda->agendar($this->outra->id, (int) $os->id, Carbon::parse('2026-12-10 08:00'), Carbon::parse('2026-12-10 09:00'), [$a->id]))
        ->toThrow(ModelNotFoundException::class);
});

it('CR-EXT-06 · pedido de 3 itens do cliente recorrente vira uma OS com os 3 itens e o total', function () {
    // À mão: banner 3×1 = 150 + bainha 24 + ilhós 16 = 190 · vitrine 2×0,80 = 96 + 24 + 32 = 152
    //        placa ACM 1,00×0,50 = 0,50 m² (igual ao mínimo) × 200 = 100 · entrega 50 · total 492,00
    $payload = crExtPayload([
        crExtItem($this, 'lona_440', 'Banner', 3.0, 1.0, 1, [['bainha'], ['ilhos', ['quantidade' => 16]]]),
        crExtItem($this, 'vinil_recorte', 'Vitrine', 2.0, 0.80, 1, [['recorte'], ['aplicacao']]),
        crExtItem($this, 'acm_3mm', 'Placa de porta', 1.0, 0.50),
    ], ['custo_entrega' => 50]);
    [$calc, $orc] = crExtOrcar($this, $payload);
    expect(crExtBrl($calc['total']))->toBe('492.00');

    $os = crExtAceitar($this, (int) $orc->id);
    $itens = DB::table('comvis_os_itens')->where('os_id', $os->id)->orderBy('ordem')->pluck('descricao')->all();
    expect($itens)->toBe(['Banner', 'Vitrine', 'Placa de porta'])
        ->and(crExtBrl($os->valor_total))->toBe('492.00')
        ->and(crExtBrl(DB::table('comvis_orcamentos')->where('id', $orc->id)->value('total')))->toBe('492.00');
});

it('CR-EXT-07 · cliente pede troca de material pelo link, a gráfica refaz e ele aceita', function () {
    [, $orc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'lona_440', 'Banner luminoso', 3.0, 1.0)]));
    $token = app(AceiteDoOrcamento::class)->gerar($this->biz->id, (int) $orc->id)['token'];

    $this->post("/orcamento-cv/{$token}/ajuste", ['comentario' => 'Trocar para lona backlight', 'versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertRedirect("/orcamento-cv/{$token}");
    expect(DB::table('comvis_orcamentos')->where('id', $orc->id)->value('status'))->toBe('rascunho')
        ->and(DB::table('comvis_os')->where('orcamento_id', $orc->id)->exists())->toBeFalse();

    // À mão: backlight 3,00 m² × 80 = 240,00 (bobina 3,20 → sem emenda)
    $novo = app(OrcamentoCalculator::class)->calcular(crExtPayload([crExtItem($this, 'lona_backlight', 'Banner luminoso', 3.0, 1.0)]), $this->biz->id);
    app(OrcamentoGravador::class)->regravar($this->biz->id, Orcamento::query()->where('business_id', $this->biz->id)->findOrFail($orc->id), $novo);

    $os = crExtAceitar($this, (int) $orc->id);
    expect(crExtBrl($os->valor_total))->toBe('240.00');
    // O link antigo não decide mais nada.
    $this->post("/orcamento-cv/{$token}/aceitar")->assertSessionHasErrors('decisao');
});

it('CR-EXT-08 · a OS herda o prazo prometido ao cliente', function () {
    // Extreme preenche "Dt. Prometido" em 91% das vendas (perfil 03-extreme-grafica). O orçamento grava
    // o prazo (comvis_orcamentos.data_prazo) e o aceite pelo link passa para a OS (UC-CVPRZ-01/02).
    // À mão: ACM 2,00 m² × 200 = 400,00 — o prazo não mexe no valor.
    [$calc, $orc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'acm_3mm', 'Placa', 2.0, 1.0)], ['data_prazo' => '2026-12-14']));
    expect(crExtBrl($calc['total']))->toBe('400.00')
        ->and((string) DB::table('comvis_orcamentos')->where('id', $orc->id)->value('data_prazo'))->toStartWith('2026-12-14');

    $os = crExtAceitar($this, (int) $orc->id);
    expect((string) $os->data_prazo)->toStartWith('2026-12-14')
        ->and(crExtBrl($os->valor_total))->toBe('400.00');
});

it('CR-EXT-09 · orçamento salvo com o cliente da gráfica; cliente de outra empresa é recusado', function () {
    $operador = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $contato = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente fictício CR-EXT', 'contact_status' => 'active',
        'created_by' => $operador->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $como = fn () => $this->actingAs($operador)->withSession([
        'user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $operador->id,
    ]);
    $payload = fn (int $c) => crExtPayload([crExtItem($this, 'lona_440', 'Banner', 3.0, 1.0)], ['contato_id' => $c]);

    $como()->postJson('/comunicacao-visual/api/orcamentos', $payload($contato($this->outra->id)))
        ->assertStatus(422)->assertJsonValidationErrors('contato_id');

    $meu = $contato($this->biz->id);
    $id = $como()->postJson('/comunicacao-visual/api/orcamentos', $payload($meu))->assertStatus(201)->json('id');
    expect((int) DB::table('comvis_orcamentos')->where('id', $id)->value('contato_id'))->toBe($meu)
        ->and(crExtBrl(DB::table('comvis_orcamentos')->where('id', $id)->value('total')))->toBe('150.00');

    $os = crExtAceitar($this, (int) $id);
    expect($os)->not->toBeNull();
});

it('CR-EXT-10 · instalação concluída fecha a OS e ela sai da lista de abertas', function () {
    // Contrato esperado do PR 1 (B4 da auditoria de uso): concluir a instalação avança a OS até o fim.
    // Ao ligar: ajustar a chamada de conclusão ao serviço/rota que o PR 1 entregar.
    [, $orc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'acm_3mm', 'Placa', 2.0, 1.0)], ['custo_instalacao' => 300]));
    $os = crExtAceitar($this, (int) $orc->id);
    $a = \App\User::factory()->create(['business_id' => $this->biz->id]);
    $inst = app(AgendaInstalacao::class)->agendar($this->biz->id, (int) $os->id, Carbon::parse('2026-12-09 08:00'), Carbon::parse('2026-12-09 10:00'), [$a->id]);

    app(\Modules\ComunicacaoVisual\Services\ComprovanteInstalacao::class)->concluir($this->biz->id, (int) $inst->id);

    expect(DB::table('comvis_os')->where('id', $os->id)->value('status_etapa'))->toBe('concluida');
})->skip('depende da conclusão da OS pelo fluxo de etapas (FSM), trabalho de outra sessão: o #12023 fecha a OS por botão (POST api/os/{os}/etapa), não ao concluir a instalação — ligar quando a conclusão entrar');

/**
 * Prepara a 98 para faturar como no checklist do BRIEFING ("Antes de ligar o faturamento"): os dois produtos
 * pelo comando (SKU único por run, nunca colide com dado da base), local que numera a venda, cliente, flag ligada.
 * A OS chega a "concluida" por FIXTURE (update direto, sem o observer): o caminho de conclusão é o CR-EXT-10,
 * de outra sessão; estes casos provam só o faturamento de uma OS já concluída.
 */
function crExtPrepararFaturamento($t): void
{
    if (! Schema::hasColumn('comvis_os', 'transaction_id') || ! \Tests\Support\EstoqueFixture::schemaReady()) {
        $t->markTestSkipped('Requer o núcleo de venda migrado (transactions, variations, invoice_schemes).');
    }
    config([
        'comunicacao-visual.faturamento.sku_material' => 'CRMAT-'.strtoupper(bin2hex(random_bytes(3))),
        'comunicacao-visual.faturamento.sku_servico' => 'CRSRV-'.strtoupper(bin2hex(random_bytes(3))),
    ]);
    $t->artisan('comunicacao-visual:preparar-faturamento', ['business' => $t->biz->id])->assertExitCode(0);
    \Tests\Support\EstoqueFixture::locationId($t->biz->id, '-CREXT');
    config(['comunicacao-visual.faturamento.ligado' => true]);
    // O beforeEach grava `business.id` com chave pontuada, e isso deixa `session('business')` como ARRAY.
    // Em produção o SetSessionData guarda ali o model Business, e o núcleo da venda lê propriedade dele
    // (TransactionUtil::calculateRewardPoints → `$business->enable_rp`). O fixture fica igual à produção.
    session(['business' => \App\Business::query()->findOrFail($t->biz->id)]);
}

function crExtCliente($t): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $t->biz->id, 'type' => 'customer', 'name' => 'Cliente fictício CR-EXT', 'contact_status' => 'active',
        'mobile' => '', 'created_by' => \Tests\Support\EstoqueFixture::userId($t->biz->id), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Fixture da conclusão (ver crExtPrepararFaturamento) e o faturamento da OS. Devolve a venda. */
function crExtFaturar($t, object $os): object
{
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida']);
    [$txId, $criada] = app(OsViraVenda::class)->faturar($t->biz->id, (int) $os->id);
    expect($criada)->toBeTrue();

    return DB::table('transactions')->where('id', $txId)->first();
}

it('CR-EXT-11 · OS da placa com instalação fatura NF-e do produto e NFS-e do serviço', function () {
    // Placa = mercadoria (linha do produto CV-MATERIAL, NF-e) · instalação = serviço (linha do CV-SERVICO, NFS-e).
    // A separação em duas notas é do NfeBrasil na emissão; a natureza dos dois produtos fica PENDENTE do contador.
    // À mão: ACM 4,00 m² × 200 = 800,00 (material) · instalação 600,00 (serviço) · total 1.400,00
    crExtPrepararFaturamento($this);
    [$calc, $orc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'acm_3mm', 'Placa', 4.0, 1.0)], ['custo_instalacao' => 600, 'contato_id' => crExtCliente($this)]));
    expect(crExtBrl($calc['total']))->toBe('1400.00');
    $os = crExtAceitar($this, (int) $orc->id);

    $venda = crExtFaturar($this, $os);
    $linhas = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
        ->where('l.transaction_id', $venda->id)->orderBy('l.id')->get(['p.sku', 'l.unit_price_inc_tax', 'l.quantity']);

    // Caminho 1: conta à mão. Caminho 2: Σ linhas lidas da venda gravada.
    expect($linhas->pluck('sku')->all())->toBe([config('comunicacao-visual.faturamento.sku_material'), config('comunicacao-visual.faturamento.sku_servico')])
        ->and($linhas->map(fn ($l) => crExtBrl($l->unit_price_inc_tax))->all())->toBe(['800.00', '600.00'])
        ->and(crExtBrl($linhas->sum(fn ($l) => (float) $l->unit_price_inc_tax * (float) $l->quantity)))->toBe('1400.00')
        ->and(crExtBrl($venda->final_total))->toBe(crExtBrl($os->valor_total))
        ->and(crExtBrl($venda->final_total))->toBe('1400.00')
        ->and((int) $venda->business_id)->toBe($this->biz->id)
        ->and($venda->source)->toBe(OsViraVenda::SOURCE)
        ->and((int) DB::table('comvis_os')->where('id', $os->id)->value('transaction_id'))->toBe((int) $venda->id);

    if (Schema::hasTable('nfe_naturezas_produto')) {
        $naturezas = DB::table('nfe_naturezas_produto as n')->join('products as p', 'p.id', '=', 'n.product_id')
            ->where('n.business_id', $this->biz->id)
            ->whereIn('p.sku', [config('comunicacao-visual.faturamento.sku_material'), config('comunicacao-visual.faturamento.sku_servico')])
            ->pluck('n.natureza')->all();
        expect($naturezas)->toBe(['pendente', 'pendente']);
    }
});

it('CR-EXT-12 · a venda faturada gera o título a receber do cliente recorrente', function () {
    // À mão: banner lona 3,00 × 1,00 = 3,00 m² × 50 = 150,00. Sem pagamento lançado: a venda fica a receber.
    crExtPrepararFaturamento($this);
    $cliente = crExtCliente($this);
    [, $orc] = crExtOrcar($this, crExtPayload([crExtItem($this, 'lona_440', 'Banner', 3.0, 1.0)], ['contato_id' => $cliente]));
    $os = crExtAceitar($this, (int) $orc->id);

    $venda = crExtFaturar($this, $os);
    expect($venda->payment_status)->toBe('due')
        ->and((int) $venda->contact_id)->toBe($cliente)
        ->and(crExtBrl($venda->final_total))->toBe('150.00');

    if (Schema::hasTable('fin_titulos')) {
        $titulo = DB::table('fin_titulos')->where('business_id', $this->biz->id)
            ->where('origem', 'venda')->where('origem_id', $venda->id)->first();
        expect($titulo)->not->toBeNull()
            ->and(crExtBrl($titulo->valor_total))->toBe('150.00');
    }
});
