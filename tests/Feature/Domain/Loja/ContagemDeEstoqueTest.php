<?php

declare(strict_types=1);
// Cobre UC-VLOJ-116 a UC-VLOJ-128 (contagem de estoque na tela, por setor, com aprovação).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Pelas rotas que a tela chama. Custo de compra 10,00 a peça (EstoqueFixture).
 *
 * CONTA À MÃO: saldo P 5 e M 5. Conta P = 3 e M = 6: falta 2 (−20,00) e sobra 1 (+10,00).
 * Aprovado: P 5 − 2 = 3, M 5 + 1 = 6. Vendeu 1 P depois de contado: P 5 − 1 − 2 = 2.
 * @covers-us US-ESTOQUE-008
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('estoque_contagem_leituras')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'contagem_de_estoque', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-CONT');
    $this->contadora = $this->usuarioComPermissoes(['estoque.contar', 'access_all_locations'], $empresa);
    $this->gerente = $this->usuarioComPermissoes(['estoque.contar', 'estoque.aprovar_contagem', 'access_all_locations', 'view_purchase_price'], $empresa);
    CaixaDaLoja::entrar($this, $this->contadora);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->v = fn (int $i, $p = null) => (int) ($p ?? $this->peca)->variations[$i]['variation_id'];
    $this->sku = fn (int $i, $p = null) => (string) DB::table('variations')->where('id', ($this->v)($i, $p))->value('sub_sku');
    $this->saldo = fn (int $i, $p = null) => EstoqueFixture::currentStock($p ?? $this->peca, $i, $this->loja);
    $this->abrir = fn (array $mais = []) => $this->postJson('/estoque/contagens', $mais + ['location_id' => $this->loja]);
    $this->ler = fn (int $id, string $codigo, $qtd = 1, array $mais = []) => $this->postJson("/estoque/contagens/{$id}/leituras", $mais + ['codigo' => $codigo, 'quantidade' => $qtd]);
    $this->acao = fn (int $id, string $acao, array $dados = []) => $this->postJson("/estoque/contagens/{$id}/{$acao}", $dados);
    $this->tela = function (string $url) {
        $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get($url);
        $this->flushHeaders();

        return $r;
    };
    /** Conta P = 3 e M = 6 e fecha. */
    $this->contada = function (): int {
        $id = (int) ($this->abrir)()->assertOk()->json('contagem.id');
        ($this->ler)($id, ($this->sku)(0), 3)->assertOk();
        ($this->ler)($id, ($this->sku)(1), 6)->assertOk();
        ($this->acao)($id, 'fechar')->assertOk();

        return $id;
    };
    $this->como = fn ($u) => CaixaDaLoja::entrar($this, $u);
});

it('UC-VLOJ-116 · desligada não existe; ligada, só abre para quem conta ou aprova', function () {
    ($this->tela)('/estoque/contagens')->assertOk()->assertJsonPath('component', 'Estoque/Contagem/Index')
        ->assertJsonPath('props.permissions', ['contar' => true, 'aprovar' => false]);
    $noMenu = fn (string $url) => in_array('/estoque/contagens', array_column(($this->tela)($url)->assertOk()->json('props.shell.menu'), 'href'), true);
    expect($noMenu('/estoque/contagens'))->toBeTrue();
    ($this->como)($this->usuarioComPermissoes(['access_all_locations', 'purchase.view'], $this->seededTenant()));
    $this->get('/estoque/contagens')->assertForbidden();
    ($this->abrir)()->assertForbidden();
    ($this->como)($this->contadora);
    $this->regras->definir($this->biz, 'contagem_de_estoque', false);
    $this->get('/estoque/contagens')->assertNotFound();
    ($this->abrir)()->assertNotFound();
    ($this->como)($this->usuarioComPermissoes(['estoque.contar', 'purchase.view', 'access_all_locations'], $this->seededTenant()));
    expect($noMenu('/stock-adjustments'))->toBeFalse();
});

it('UC-VLOJ-117 · o leitor soma a cada leitura; a leitura reenviada não soma de novo; o número digitado errado se corrige', function () {
    $id = (int) ($this->abrir)()->assertOk()->json('contagem.id');
    ($this->ler)($id, ($this->sku)(0))->assertOk()->assertJsonPath('item.grade', 'P');
    ($this->ler)($id, ($this->sku)(0), 1, ['chave' => 'leitura-1'])->assertJsonPath('item.qtd_contada', 2);
    ($this->ler)($id, ($this->sku)(0), 1, ['chave' => 'leitura-1'])->assertOk()->assertJsonPath('item.qtd_contada', 2);
    ($this->ler)($id, ($this->sku)(0), 10)->assertJsonPath('item.qtd_contada', 12)->assertJsonPath('totais.itens', 1)->assertJsonPath('totais.pecas', 12);
    $this->putJson("/estoque/contagens/{$id}/itens/".($this->v)(0), ['quantidade' => 4])->assertOk()->assertJsonPath('item.qtd_contada', 4);
    ($this->ler)($id, 'NAO-EXISTE-VLOJ')->assertStatus(422)->assertJsonPath('mensagem', 'Código NAO-EXISTE-VLOJ não encontrado. Confira a etiqueta.');
    ($this->ler)($id, ($this->sku)(0), -1)->assertStatus(422);
    expect(($this->saldo)(0))->toBe(5.0); // contar não mexe no saldo
});

it('UC-VLOJ-118 · contagem por setor: categoria, marca ou coleção; peça de fora é recusada na leitura', function (string $campo) {
    $criar = fn (string $tabela, array $mais = []) => (int) DB::table($tabela)->insertGetId($mais + ['name' => 'Setor VLOJ '.uniqid(), 'business_id' => $this->biz,
        'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    if ($campo === 'colecao' && ! Schema::hasColumn('products', 'colecao')) {
        $this->markTestSkipped('O cadastro ainda não tem coleção.');
    }
    [$filtro, $produto] = match ($campo) {
        'category_id' => (function () use ($criar) {
            $pai = $criar('categories', ['category_type' => 'product', 'parent_id' => 0]);

            return [$pai, ['category_id' => $criar('categories', ['category_type' => 'product', 'parent_id' => 0]), 'sub_category_id' => $pai]];
        })(),
        'brand_id' => (fn ($m) => [$m, ['brand_id' => $m]])($criar('brands')),
        'colecao' => ['Verão Fictício', ['colecao' => 'Verão Fictício']],
    };
    $doSetor = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 2.0], $produto);
    $id = (int) ($this->abrir)([$campo => $filtro])->assertOk()->json('contagem.id');
    ($this->ler)($id, ($this->sku)(0))->assertStatus(422)->assertJsonPath('codigo', 'fora_do_setor');
    // Faltam contar só as duas grades do setor, e não a loja inteira.
    ($this->ler)($id, ($this->sku)(0, $doSetor), 2)->assertOk()->assertJsonPath('totais.faltam', 1);
    expect(array_column(($this->tela)("/estoque/contagens/{$id}")->json('props.faltantes'), 'variation_id'))->toBe([($this->v)(1, $doSetor)]);
})->with(['category_id', 'brand_id', 'colecao']);

it('UC-VLOJ-119 · conta com a loja aberta: a venda feita depois de contar não vira falta', function () {
    $id = ($this->contada)();
    $vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededTenant());
    ($this->como)($vendedora);
    expect(CaixaDaLoja::vender($this, $this->loja, CaixaDaLoja::cliente($this->biz), [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, ['cash' => 80]))
        ->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(($this->saldo)(0))->toBe(4.0);
    ($this->como)($this->gerente);
    ($this->acao)($id, 'aprovar')->assertOk();
    // 5 − 1 vendida − 2 de falta = 2, e não os 3 contados.
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([2.0, 6.0]);
});

it('UC-VLOJ-120 · só a diferença aprovada mexe no saldo, uma vez, e os movimentos fecham com ele', function () {
    $id = ($this->contada)();
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([5.0, 5.0]);
    ($this->como)($this->gerente);
    $dif = collect(($this->tela)("/estoque/contagens/{$id}")->json('props.diferencas'))->keyBy('grade');
    expect(array_map('floatval', [$dif['P']['saldo'], $dif['P']['contado'], $dif['P']['diferenca'], $dif['P']['valor'], $dif['M']['diferenca'], $dif['M']['valor']]))
        ->toBe([5.0, 3.0, -2.0, -20.0, 1.0, 10.0]);

    $r = ($this->acao)($id, 'aprovar')->assertOk()->json('ajuste');
    expect([$r['valor_falta'], $r['valor_sobra']])->toBe(['20.00', '10.00'])->and([($this->saldo)(0), ($this->saldo)(1)])->toBe([3.0, 6.0]);
    ($this->acao)($id, 'aprovar')->assertStatus(422);
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([3.0, 6.0]);
    // Segundo caminho: compras − vendido − ajustado, lote a lote.
    foreach ([0 => 3.0, 1 => 6.0] as $i => $esperado) {
        expect((float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.location_id', $this->loja)
            ->where('l.variation_id', ($this->v)($i))->sum(DB::raw('l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned')))->toBe($esperado);
    }
});

it('UC-VLOJ-121 · quem contou não aprova, nem depois de outra pessoa corrigir; outra pessoa ou o administrador aprova', function () {
    ($this->como)($this->gerente);
    $id = (int) ($this->abrir)()->json('contagem.id');
    ($this->ler)($id, ($this->sku)(0), 3)->assertOk();
    ($this->como)($this->contadora);
    $this->putJson("/estoque/contagens/{$id}/itens/".($this->v)(0), ['quantidade' => 4])->assertOk();
    ($this->acao)($id, 'fechar')->assertOk();
    ($this->acao)($id, 'aprovar')->assertForbidden(); // só conta

    ($this->como)($this->gerente);
    expect((string) ($this->tela)("/estoque/contagens/{$id}")->json('props.recusa_aprovar'))->toContain('Quem contou não aprova');
    ($this->acao)($id, 'aprovar')->assertStatus(422)->assertJsonPath('codigo', 'quem_contou');
    expect(($this->saldo)(0))->toBe(5.0);

    $this->gerente->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web', 'business_id' => $this->biz]));
    ($this->como)($this->gerente->fresh());
    ($this->acao)($id, 'aprovar')->assertOk();
    expect(($this->saldo)(0))->toBe(4.0);
});

it('UC-VLOJ-122 · quem só conta não vê o saldo do sistema nem as diferenças; o valor só aparece para quem vê custo', function () {
    $id = (int) ($this->abrir)()->json('contagem.id');
    ($this->ler)($id, ($this->sku)(0), 3)->assertOk();
    $aberta = ($this->tela)("/estoque/contagens/{$id}")->json('props');
    expect($aberta['diferencas'])->toBeNull()->and(array_keys($aberta['contados'][0]))->toBe(['variation_id', 'produto', 'grade', 'sku', 'qtd_contada', 'contado_por'])
        ->and(array_keys($aberta['faltantes'][0]))->not->toContain('saldo');
    ($this->acao)($id, 'fechar')->assertOk();
    expect(($this->tela)("/estoque/contagens/{$id}")->json('props.diferencas'))->toBeNull();
    ($this->acao)($id, 'reabrir')->assertForbidden();
    ($this->acao)($id, 'cancelar')->assertForbidden();

    ($this->como)($this->usuarioComPermissoes(['estoque.aprovar_contagem', 'access_all_locations'], $this->seededTenant()));
    $dif = ($this->tela)("/estoque/contagens/{$id}")->json('props.diferencas');
    expect($dif)->toHaveCount(1)->and($dif[0]['valor'])->toBeNull();
});

it('UC-VLOJ-123 · peça que ninguém leu aparece como "falta contar" e só vira zero quando a pessoa confirma', function () {
    $marca = (int) DB::table('brands')->insertGetId(['name' => 'Marca VLOJ '.uniqid(), 'business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $this->peca->productId)->update(['brand_id' => $marca]);
    $id = (int) ($this->abrir)(['brand_id' => $marca])->json('contagem.id');
    ($this->acao)($id, 'fechar')->assertStatus(422)->assertJsonPath('codigo', 'vazia');
    ($this->ler)($id, ($this->sku)(0), 5)->assertOk()->assertJsonPath('totais.faltam', 1);
    ($this->acao)($id, 'zerar-faltantes')->assertOk()->assertJsonPath('zeradas', 1);
    ($this->acao)($id, 'fechar')->assertOk();
    ($this->como)($this->gerente);
    ($this->acao)($id, 'aprovar')->assertOk();
    // P contado 5 = 5. M não estava na prateleira: 5 − 5 = 0.
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([5.0, 0.0]);
});

it('UC-VLOJ-124 · mandar recontar reabre a contagem e a peça volta do zero, com o saldo da hora', function () {
    $id = ($this->contada)();
    ($this->como)($this->gerente);
    ($this->acao)($id, 'reabrir', ['variacoes' => [($this->v)(0)]])->assertOk();
    expect(DB::table('estoque_contagens')->where('id', $id)->value('status'))->toBe('aberta')
        ->and(DB::table('estoque_contagem_itens')->where('contagem_id', $id)->pluck('variation_id')->all())->toBe([($this->v)(1)]);
    // Nesse meio tempo vendeu uma P (saldo 4). Recontou e achou 4: sem falta.
    ($this->como)($this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededTenant()));
    expect(CaixaDaLoja::vender($this, $this->loja, CaixaDaLoja::cliente($this->biz), [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, ['cash' => 80]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    ($this->como)($this->contadora);
    ($this->ler)($id, ($this->sku)(0), 4)->assertOk();
    ($this->acao)($id, 'fechar')->assertOk();
    ($this->como)($this->gerente->fresh());
    // Mandar recontar não é contar: a gerente segue podendo aprovar.
    ($this->acao)($id, 'aprovar')->assertOk();
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([4.0, 6.0]);
});

it('UC-VLOJ-125 · uma contagem aberta por loja; cancelar não mexe no saldo; a mesma falta não é tirada duas vezes', function () {
    $primeira = ($this->contada)();
    $segunda = ($this->contada)(); // contada antes de a primeira ser aprovada: vê a mesma falta
    $terceira = (int) ($this->abrir)()->json('contagem.id');
    ($this->abrir)()->assertStatus(422)->assertJsonPath('codigo', 'ja_aberta');
    ($this->acao)($terceira, 'cancelar')->assertOk();

    ($this->como)($this->gerente);
    ($this->acao)($primeira, 'aprovar')->assertOk();
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([3.0, 6.0]);
    expect((string) ($this->acao)($segunda, 'aprovar')->assertStatus(422)->assertJsonPath('codigo', 'ja_ajustada')->json('mensagem'))->toContain("contagem #{$primeira}");
    ($this->acao)($segunda, 'cancelar')->assertOk();
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([3.0, 6.0]);
});

it('UC-VLOJ-126 · a sugestão do dia traz só os itens que mais venderam na loja, e não repete os já contados', function () {
    $vende = function ($peca, int $i, float $qtd, int $dias = 5, ?int $loja = null) {
        $venda = EstoqueFixture::saleWithLine($peca, $i, $loja ?? $this->loja, $qtd, 80.0);
        DB::table('transactions')->where('id', $venda['transaction_id'])->update(['transaction_date' => now()->subDays($dias)]);
    };
    // Faturamento 800 + 160 + 40 = 1.000: P chega a 80% e é A sozinho (M fica B, a outra C).
    $outra = CaixaDaLoja::peca($this->biz, ['U'], 80.0, [$this->loja => 5.0]);
    $vende($this->peca, 0, 10);
    $vende($this->peca, 1, 2);
    $vende($outra, 0, 0.5);
    $vende($outra, 0, 50, 120);                                                     // fora dos 90 dias
    $vende($outra, 0, 50, 5, EstoqueFixture::locationId($this->biz, '-VLOJ-OUTRA')); // outra loja

    $id = (int) ($this->abrir)(['sugestao' => true])->assertOk()->json('contagem.id');
    $tela = ($this->tela)("/estoque/contagens/{$id}")->json('props');
    expect($tela['contagem']['setor'])->toBe('Mais vendidos (1 item)')->and(array_column($tela['faltantes'], 'variation_id'))->toBe([($this->v)(0)]);
    ($this->ler)($id, ($this->sku)(1))->assertStatus(422)->assertJsonPath('codigo', 'fora_do_setor');
    ($this->ler)($id, ($this->sku)(0), 5)->assertOk();
    ($this->acao)($id, 'fechar')->assertOk();
    ($this->abrir)(['sugestao' => true])->assertStatus(422)->assertJsonPath('codigo', 'sem_sugestao');
});

it('UC-VLOJ-127 · [T0] contagem de outra empresa ou de loja que não é do usuário responde 404 e nada muda', function () {
    $id = ($this->contada)();
    $aberta = (int) ($this->abrir)()->json('contagem.id');
    $soOutra = $this->usuarioComPermissoes(['estoque.contar', 'estoque.aprovar_contagem', 'location.'.EstoqueFixture::locationId($this->biz, '-VLOJ-OUTRA')], $this->seededTenant());
    $this->regras->definir($this->vizinha, 'contagem_de_estoque', true);
    $daVizinha = $this->usuarioComPermissoes(['estoque.contar', 'estoque.aprovar_contagem', 'access_all_locations'], $this->seededSupportClientTenant());
    foreach ([$soOutra, $daVizinha] as $u) {
        ($this->como)($u);
        $this->get("/estoque/contagens/{$id}")->assertNotFound();
        ($this->ler)($aberta, ($this->sku)(0))->assertNotFound();
        foreach (['fechar', 'aprovar', 'cancelar', 'reabrir', 'zerar-faltantes'] as $acao) {
            ($this->acao)($acao === 'aprovar' ? $id : $aberta, $acao)->assertNotFound();
        }
        ($this->abrir)()->assertForbidden();
        expect(($this->tela)('/estoque/contagens')->json('props.contagens'))->toBe([]);
    }
    // O código de uma peça daqui não é achado na contagem da vizinha.
    $la = (int) $this->postJson('/estoque/contagens', ['location_id' => EstoqueFixture::locationId($this->vizinha, '-VLOJ-CONT')])->assertOk()->json('contagem.id');
    ($this->ler)($la, ($this->sku)(0))->assertStatus(422)->assertJsonPath('codigo', 'codigo_desconhecido');
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([5.0, 5.0]);
});

it('UC-VLOJ-128 · a falta maior que o saldo de agora é recusada inteira, com o que fazer', function () {
    $id = (int) ($this->abrir)()->json('contagem.id');
    ($this->ler)($id, ($this->sku)(0), 1)->assertOk(); // falta 4 de 5
    ($this->ler)($id, ($this->sku)(1), 6)->assertOk();
    ($this->acao)($id, 'fechar')->assertOk();
    ($this->como)($this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededTenant()));
    expect(CaixaDaLoja::vender($this, $this->loja, CaixaDaLoja::cliente($this->biz), [CaixaDaLoja::linha($this->peca, 0, 3, 80)], 240, ['cash' => 240]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    ($this->como)($this->gerente);
    ($this->acao)($id, 'aprovar')->assertStatus(422)->assertJsonPath('codigo', 'sem_saldo');
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([2.0, 5.0])
        ->and(DB::table('estoque_contagens')->where('id', $id)->value('status'))->toBe('fechada');
});
