<?php
// @covers-us US-COMVIS-002

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\ComunicacaoVisual\Http\Controllers\CatalogoController;
use Modules\ComunicacaoVisual\Services\CatalogoInicial;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * Catálogo de materiais e acabamentos da empresa + semente inicial por empresa.
 *
 * Âncora: SPEC US-COMVIS-002 e a auditoria de uso de 2026-12-06 (BRIEFING ComunicacaoVisual, lacuna B2:
 * "não existe tela para materiais nem para acabamentos"; "o instalador semeia 5 materiais só na empresa da
 * sessão de quem instala, que é a do superadmin: a empresa do cliente começa com o seletor vazio").
 * Contrato: resources/js/Pages/ComunicacaoVisual/Materiais.casos.md UC-CVMAT-01..05 · UC-CVCAT-01..03.
 *
 * Arranjo (tenant 98 contra 99, ADR 0358). O catálogo da 98 é zerado DENTRO da transação do teste.
 * ⚠️ SKIP em SQLite ou sem as colunas de perda/emenda: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_materiais', 'perda_pct')) {
        $this->markTestSkipped('Requer MySQL com comvis_materiais.perda_pct.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->sufixo = substr(uniqid(), -8);
    $this->gestor = $this->usuarioComPermissoes(['comvis.material.manage'], $this->biz);
    $this->materialOutra = DB::table('comvis_materiais')->insertGetId([
        'business_id' => $this->outra->id, 'nome' => 'Lona alheia '.$this->sufixo, 'categoria' => 'lona',
        'unidade' => 'm2', 'preco_custo_m2' => 10, 'preco_venda_m2' => 30, 'ativo' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->acabamentoOutra = DB::table('cv_acabamentos')->insertGetId([
        'business_id' => $this->outra->id, 'nome' => 'Ilhós alheio '.$this->sufixo, 'tipo' => 'unitario',
        'preco' => 1, 'ativo' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

/** Chama o controller como a rota chamaria, com a sessão da empresa do usuário. */
function cvCatalogo($t, \App\User $user, string $acao, array $dados = [], array $params = []): \Illuminate\Http\JsonResponse
{
    $t->actingAs($user);
    session(['user.business_id' => $user->business_id, 'business.id' => $user->business_id, 'user.id' => $user->id]);
    $metodo = str_ends_with($acao, 'Update') ? 'PUT' : 'POST';
    app()->instance('request', Request::create('/comunicacao-visual/api/materiais', $metodo, $dados));

    try {
        return app()->call([app(CatalogoController::class), $acao], $params);
    } catch (HttpException $e) {
        return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
    } catch (ValidationException $e) {
        return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
    }
}

/** Abre a tela e devolve o "page" Inertia; $parcial busca as props deferidas. */
function cvCatalogoPagina($t, \App\User $user, ?string $parcial = null): array
{
    $t->actingAs($user);
    session(['user.business_id' => $user->business_id, 'business.id' => $user->business_id, 'user.id' => $user->id]);
    $request = Request::create('/comunicacao-visual/materiais', 'GET');
    $request->headers->set('X-Inertia', 'true');
    if ($parcial !== null) {
        $request->headers->set('X-Inertia-Partial-Component', 'ComunicacaoVisual/Materiais');
        $request->headers->set('X-Inertia-Partial-Data', $parcial);
    }
    app()->instance('request', $request);

    try {
        $resposta = app()->call([app(CatalogoController::class), 'index']);
    } catch (HttpException $e) {
        return ['status' => $e->getStatusCode()];
    }

    return ['status' => 200] + json_decode($resposta->toResponse($request)->getContent(), true);
}

/** O limite de produtos do pacote é do Superadmin; aqui só importa a resposta dele. */
function cvCotaDeProdutos(bool $cabe): void
{
    $util = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial(); // partialMock() do TestCase é protegido: não abre daqui
    $util->shouldReceive('isQuotaAvailable')->andReturn($cabe);
    app()->instance(\App\Utils\ModuleUtil::class, $util);
}

it('UC-CVMAT-01 · cria material com preço, mínimo, perda e emenda, e a lista só traz os da empresa', function () {
    $r = cvCatalogo($this, $this->gestor, 'materialStore', [
        'nome' => '  Lona 440g '.$this->sufixo.' ', 'categoria' => 'lona', 'preco_venda_m2' => 52.5,
        'preco_custo_m2' => 21, 'minimo_m2' => 1, 'perda_pct' => 5, 'largura_bobina_m' => 3.2, 'preco_solda_m' => 4,
    ]);

    expect($r->getStatusCode())->toBe(201);
    $m = $r->getData(true)['material'];
    expect($m)->toMatchArray([
        'nome' => 'Lona 440g '.$this->sufixo, 'categoria' => 'lona', 'unidade' => 'm2', 'preco_venda_m2' => 52.5,
        'preco_custo_m2' => 21.0, 'minimo_m2' => 1.0, 'perda_pct' => 5.0, 'largura_bobina_m' => 3.2, 'preco_solda_m' => 4.0,
        'ativo' => true,
    ]);
    expect((int) DB::table('comvis_materiais')->where('id', $m['id'])->value('business_id'))->toBe($this->biz->id);

    $pagina = cvCatalogoPagina($this, $this->gestor, 'materiais');
    $ids = collect($pagina['props']['materiais'])->pluck('id');
    expect($pagina['component'])->toBe('ComunicacaoVisual/Materiais')
        ->and($ids)->toContain($m['id'])
        ->and($ids)->not->toContain($this->materialOutra);
});

it('UC-CVMAT-02 · nome vazio ou repetido, preço negativo e perda acima de 100% são recusados sem gravar', function () {
    cvCatalogo($this, $this->gestor, 'materialStore', ['nome' => 'Vinil '.$this->sufixo, 'categoria' => 'vinil', 'preco_venda_m2' => 40]);
    $antes = DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count();

    $casos = [
        'nome' => ['nome' => '  ', 'categoria' => 'vinil', 'preco_venda_m2' => 40],
        'repetido' => ['nome' => 'VINIL '.$this->sufixo, 'categoria' => 'vinil', 'preco_venda_m2' => 40],
        'negativo' => ['nome' => 'ACM '.$this->sufixo, 'categoria' => 'acm', 'preco_venda_m2' => -1],
        'perda' => ['nome' => 'ACM '.$this->sufixo, 'categoria' => 'acm', 'preco_venda_m2' => 90, 'perda_pct' => 101],
    ];
    foreach ($casos as $caso => $dados) {
        expect(cvCatalogo($this, $this->gestor, 'materialStore', $dados)->getStatusCode())->toBe(422, "caso {$caso}");
    }
    expect(cvCatalogo($this, $this->gestor, 'materialStore', $casos['repetido'])->getData(true)['errors']['nome'][0])
        ->toBe('Já existe um material com esse nome.');
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe($antes);
});

it('UC-CVMAT-03 · edita preço e desativa; desativado sai da calculadora e continua no cadastro', function () {
    $id = cvCatalogo($this, $this->gestor, 'materialStore', ['nome' => 'Adesivo '.$this->sufixo, 'categoria' => 'vinil', 'preco_venda_m2' => 40])
        ->getData(true)['material']['id'];

    $r = cvCatalogo($this, $this->gestor, 'materialUpdate', ['preco_venda_m2' => 45, 'ativo' => false], ['id' => $id]);

    expect($r->getStatusCode())->toBe(200)
        ->and($r->getData(true)['material'])->toMatchArray(['preco_venda_m2' => 45.0, 'ativo' => false]);
    $ativosDaCalculadora = \Modules\ComunicacaoVisual\Entities\Material::ativos()
        ->where('comvis_materiais.business_id', $this->biz->id)->pluck('id');
    expect($ativosDaCalculadora)->not->toContain($id);
    expect(DB::table('comvis_materiais')->where('id', $id)->whereNull('deleted_at')->exists())->toBeTrue();
});

it('UC-CVMAT-04 · acabamento: cria, recusa tipo desconhecido e edita; o da 99 é não encontrado e não muda', function () {
    $r = cvCatalogo($this, $this->gestor, 'acabamentoStore', ['nome' => 'Ilhós '.$this->sufixo, 'tipo' => 'unitario', 'preco' => 0.8]);
    expect($r->getStatusCode())->toBe(201);
    $id = $r->getData(true)['acabamento']['id'];

    expect(cvCatalogo($this, $this->gestor, 'acabamentoStore', ['nome' => 'Bainha '.$this->sufixo, 'tipo' => 'por_peca', 'preco' => 2])->getStatusCode())
        ->toBe(422);
    expect(cvCatalogo($this, $this->gestor, 'acabamentoUpdate', ['tipo' => 'm_linear', 'preco' => 1.5], ['id' => $id])->getData(true)['acabamento'])
        ->toMatchArray(['tipo' => 'm_linear', 'preco' => 1.5]);

    expect(cvCatalogo($this, $this->gestor, 'acabamentoUpdate', ['preco' => 999], ['id' => $this->acabamentoOutra])->getStatusCode())->toBe(404)
        ->and(cvCatalogo($this, $this->gestor, 'materialUpdate', ['preco_venda_m2' => 999], ['id' => $this->materialOutra])->getStatusCode())->toBe(404);
    expect((float) DB::table('cv_acabamentos')->where('id', $this->acabamentoOutra)->value('preco'))->toBe(1.0)
        ->and((float) DB::table('comvis_materiais')->where('id', $this->materialOutra)->value('preco_venda_m2'))->toBe(30.0);

    $acabamentos = collect(cvCatalogoPagina($this, $this->gestor, 'acabamentos')['props']['acabamentos'])->pluck('id');
    expect($acabamentos)->toContain($id)->and($acabamentos)->not->toContain($this->acabamentoOutra);
});

it('UC-CVMAT-05 · sem comvis.material.manage não abre nem grava', function () {
    $soVe = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);
    $antes = DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count();

    expect(cvCatalogoPagina($this, $soVe)['status'])->toBe(403)
        ->and(cvCatalogo($this, $soVe, 'materialStore', ['nome' => 'X '.$this->sufixo, 'categoria' => 'x', 'preco_venda_m2' => 1])->getStatusCode())->toBe(403)
        ->and(cvCatalogo($this, $soVe, 'catalogoPronto', ['materiais' => [['nome' => 'Lona Front 280g', 'preco' => 1]], 'acabamentos' => []])->getStatusCode())->toBe(403);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe($antes);
});

it('UC-CVCAT-01 · a empresa que abre o módulo pela primeira vez recebe os 5 materiais padrão, uma vez só', function () {
    DB::table('comvis_materiais')->where('business_id', $this->biz->id)->delete();
    $outraAntes = DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count();

    $pagina = cvCatalogoPagina($this, $this->gestor);
    expect($pagina['status'])->toBe(200);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe(5);
    expect(DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count())->toBe($outraAntes);

    // Desativar e apagar o padrão não o faz voltar: a semente vale para quem NUNCA teve material.
    DB::table('comvis_materiais')->where('business_id', $this->biz->id)->update(['deleted_at' => now()]);
    cvCatalogoPagina($this, $this->gestor);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->whereNull('deleted_at')->count())->toBe(0);
    expect(app(CatalogoInicial::class)->garantir($this->biz->id))->toBe(0);
});

it('UC-CVCAT-02 · superadmin navegando não semeia a empresa dele; o catálogo pronto cria só na da sessão', function () {
    DB::table('comvis_materiais')->where('business_id', $this->biz->id)->delete();
    $super = $this->usuarioComPermissoes(['superadmin'], $this->biz);
    $outraAntes = DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count();

    expect(cvCatalogoPagina($this, $super)['status'])->toBe(200);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe(0);
    $sugestao = cvCatalogoPagina($this, $super, 'sugestao')['props']['sugestao'];
    expect(array_column($sugestao['materiais'], 'nome'))->toContain('Lona Front 280g')
        ->and(array_column($sugestao['materiais'], 'nome'))->not->toContain('Lona alheia '.$this->sufixo);

    $corpo = ['materiais' => array_map(fn ($m) => ['nome' => $m['nome'], 'preco' => $m['preco']], $sugestao['materiais']), 'acabamentos' => []];
    cvCotaDeProdutos(true);
    expect(cvCatalogo($this, $super, 'catalogoPronto', $corpo)->getData(true)['materiais'])->toBe(count($sugestao['materiais']));
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe(count($sugestao['materiais']))
        ->and(DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count())->toBe($outraAntes);
    // Repetir não duplica.
    expect(cvCatalogo($this, $super, 'catalogoPronto', $corpo)->getData(true))->toMatchArray(['materiais' => 0, 'produtos' => 0]);
});

it('UC-CVCAT-03 · instalar o módulo não semeia mais a empresa de quem instala', function () {
    $metodo = new ReflectionMethod(\Modules\ComunicacaoVisual\Http\Controllers\InstallController::class, 'postMigrationSteps');
    expect($metodo->getDeclaringClass()->getName())
        ->not->toBe(\Modules\ComunicacaoVisual\Http\Controllers\InstallController::class);
});

it('UC-CVMAT-06 · material liga a um produto em m² da própria empresa, um material ativo por produto', function () {
    if (! Schema::hasColumn('comvis_materiais', 'product_id')) {
        $this->markTestSkipped('Requer comvis_materiais.product_id.');
    }
    $produto = function (int $biz, string $unidade): int {
        $un = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => $unidade, 'short_name' => $unidade, 'allow_decimal' => 1,
            'created_by' => $this->gestor->id, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('products')->insertGetId(['business_id' => $biz, 'name' => 'Produto '.$unidade.' '.$this->sufixo, 'type' => 'single', 'unit_id' => $un,
            'tax_type' => 'exclusive', 'enable_stock' => 0, 'alert_quantity' => 0, 'sku' => 'CVM-'.uniqid(), 'barcode_type' => 'C128',
            'created_by' => $this->gestor->id, 'created_at' => now(), 'updated_at' => now()]);
    };
    $emM2 = $produto($this->biz->id, 'm2');
    $dados = fn (string $nome, ?int $id, string $unidade = 'm2') => ['nome' => $nome.' '.$this->sufixo, 'categoria' => 'lona', 'unidade' => $unidade,
        'preco_venda_m2' => 50, 'product_id' => $id];

    $m = cvCatalogo($this, $this->gestor, 'materialStore', $dados('Lona', $emM2))->getData(true)['material'];
    expect($m['product_id'])->toBe($emM2)->and($m['produto'])->toBe('Produto m2 '.$this->sufixo);

    $recusas = [
        'unidade do produto não é m²' => $dados('A', $produto($this->biz->id, 'un')),
        'produto da 99' => $dados('B', $produto($this->outra->id, 'm2')),
        'produto já ligado' => $dados('C', $emM2),
        'material por unidade' => $dados('D', $emM2, 'unidade'),
    ];
    foreach ($recusas as $caso => $corpo) {
        $r = cvCatalogo($this, $this->gestor, 'materialStore', $corpo);
        expect($r->getStatusCode())->toBe(422, $caso)->and($r->getData(true)['errors'])->toHaveKey('product_id');
    }

    // Desativado o primeiro, o produto fica livre; e desligar limpa o vínculo.
    cvCatalogo($this, $this->gestor, 'materialUpdate', ['ativo' => false], ['id' => $m['id']]);
    $novo = cvCatalogo($this, $this->gestor, 'materialStore', $dados('C', $emM2));
    expect($novo->getStatusCode())->toBe(201);
    $solto = cvCatalogo($this, $this->gestor, 'materialUpdate', ['product_id' => null], ['id' => $novo->getData(true)['material']['id']]);
    expect($solto->getData(true)['material']['product_id'])->toBeNull();
});

it('UC-CVCAT-04 · catálogo pronto cria material, acabamento e produto em m² ligado, com o preço confirmado, sem tocar o que já existe', function () {
    if (! Schema::hasColumn('comvis_materiais', 'product_id')) {
        $this->markTestSkipped('Requer comvis_materiais.product_id.');
    }
    $biz = $this->biz->id;
    DB::table('comvis_materiais')->where('business_id', $biz)->delete();
    DB::table('cv_acabamentos')->where('business_id', $biz)->delete();
    DB::table('products')->where('business_id', $biz)->whereIn('name', ['Lona Front 280g', 'ACM 3mm Branco'])->update(['name' => 'Outro '.$this->sufixo]);
    $gestor = $this->usuarioComPermissoes(['comvis.material.manage', 'product.create'], $this->biz);
    $agora = ['created_at' => now(), 'updated_at' => now()];
    // Já existem: um material próprio com regra dele, um do catálogo sem regra, um desativado e um ilhós com preço próprio.
    $base = ['business_id' => $biz, 'categoria' => 'lona', 'unidade' => 'm2', 'preco_custo_m2' => 0, 'ativo' => true] + $agora;
    $proprio = DB::table('comvis_materiais')->insertGetId(['nome' => 'Tecido '.$this->sufixo, 'preco_venda_m2' => 70, 'minimo_m2' => 1.5] + $base);
    $acm = DB::table('comvis_materiais')->insertGetId(['nome' => 'ACM 3mm Branco', 'preco_venda_m2' => 210] + $base);
    $parado = DB::table('comvis_materiais')->insertGetId(['nome' => 'PS 2mm Branco', 'preco_venda_m2' => 99, 'ativo' => false] + $base);
    DB::table('cv_acabamentos')->insert(['business_id' => $biz, 'nome' => 'ilhós', 'tipo' => 'unitario', 'preco' => 0.9, 'ativo' => true] + $agora);

    $sugestao = cvCatalogoPagina($this, $gestor, 'sugestao')['props']['sugestao'];
    $porNome = collect($sugestao['materiais'])->keyBy('nome');
    expect($sugestao['temProdutoLigado'])->toBeFalse()->and($sugestao['podeCriarProduto'])->toBeTrue()
        ->and($porNome['ACM 3mm Branco'])->toMatchArray(['id' => $acm, 'preco' => 210.0, 'minimo_m2' => 0.25, 'perda_pct' => 10.0])
        ->and($porNome['Tecido '.$this->sufixo])->toMatchArray(['id' => $proprio, 'preco' => 70.0, 'minimo_m2' => 1.5, 'perda_pct' => null])
        ->and($porNome->keys())->not->toContain('PS 2mm Branco')
        ->and(array_column($sugestao['acabamentos'], 'nome'))->not->toContain('Ilhós');

    cvCotaDeProdutos(true);
    $corpo = ['materiais' => [['nome' => 'Lona Front 280g', 'preco' => 42.9], ['nome' => 'ACM 3mm Branco', 'preco' => 210],
        ['nome' => 'Lona alheia '.$this->sufixo, 'preco' => 1]], 'acabamentos' => [['nome' => 'Bainha', 'preco' => 3.5]]];
    $r = cvCatalogo($this, $gestor, 'catalogoPronto', $corpo);
    expect($r->getStatusCode())->toBe(200)
        ->and($r->getData(true))->toBe(['materiais' => 1, 'acabamentos' => 1, 'produtos' => 2, 'sem_produto' => [], 'motivo' => null]);

    $lona = DB::table('comvis_materiais')->where('business_id', $biz)->where('nome', 'Lona Front 280g')->first();
    expect([(float) $lona->preco_venda_m2, (float) $lona->minimo_m2, (float) $lona->perda_pct, (float) $lona->largura_bobina_m, (float) $lona->preco_solda_m])
        ->toBe([42.9, 0.5, 5.0, 3.2, 8.0]);
    $produto = DB::table('products as p')->join('units as u', 'u.id', '=', 'p.unit_id')->join('variations as v', 'v.product_id', '=', 'p.id')
        ->where('p.id', $lona->product_id)->first(['p.business_id', 'p.name', 'p.sku', 'p.enable_stock', 'p.ncm', 'u.short_name', 'u.allow_decimal', 'v.sub_sku', 'v.default_sell_price']);
    expect((int) $produto->business_id)->toBe($biz)->and($produto->name)->toBe('Lona Front 280g')->and((int) $produto->enable_stock)->toBe(0)
        ->and((string) $produto->ncm)->toBe('')->and($produto->short_name)->toBeIn(['m2', 'm²'])->and((int) $produto->allow_decimal)->toBe(1)
        ->and(trim((string) $produto->sku))->not->toBe('')->and($produto->sub_sku)->toBe($produto->sku)->and((float) $produto->default_sell_price)->toBe(42.9);
    // UC-CVCAT-05 · o produto nasce com o custo do material. Conta à mão: lona de custo 12,00 a 42,90 → lucro de (42,90 − 12) ÷ 12 = 257,5%.
    $preco = DB::table('variations')->where('product_id', $lona->product_id)->first(['default_purchase_price', 'dpp_inc_tax', 'profit_percent']);
    expect([(float) $lona->preco_custo_m2, (float) $preco->default_purchase_price, (float) $preco->dpp_inc_tax, (float) $preco->profit_percent])->toBe([12.0, 12.0, 12.0, 257.5]);
    expect(DB::table('product_locations')->where('product_id', $lona->product_id)->count())
        ->toBe(DB::table('business_locations')->where('business_id', $biz)->count());

    // O que não foi marcado, o desativado e o ilhós próprio continuam como estavam; a 99 também.
    expect(DB::table('comvis_materiais')->where('id', $proprio)->value('product_id'))->toBeNull()
        ->and((float) DB::table('comvis_materiais')->where('id', $parado)->value('preco_venda_m2'))->toBe(99.0)
        ->and((float) DB::table('cv_acabamentos')->where('business_id', $biz)->where('nome', 'ilhós')->value('preco'))->toBe(0.9)
        ->and((float) DB::table('comvis_materiais')->where('id', $this->materialOutra)->value('preco_venda_m2'))->toBe(30.0);

    // Repetir não duplica nem muda preço.
    $corpo['materiais'][0]['preco'] = 1;
    expect(cvCatalogo($this, $gestor, 'catalogoPronto', $corpo)->getData(true))->toMatchArray(['materiais' => 0, 'acabamentos' => 0, 'produtos' => 0]);
    expect((float) DB::table('comvis_materiais')->where('id', $lona->id)->value('preco_venda_m2'))->toBe(42.9);
});

it('UC-CVCAT-04 · sem criar produto o material nasce solto e o motivo aparece; preço zero é recusado; produto livre com o nome é reaproveitado', function () {
    if (! Schema::hasColumn('comvis_materiais', 'product_id')) {
        $this->markTestSkipped('Requer comvis_materiais.product_id.');
    }
    $biz = $this->biz->id;
    DB::table('comvis_materiais')->where('business_id', $biz)->delete();
    DB::table('products')->where('business_id', $biz)->whereIn('name', ['Lona Front 280g', 'PS 2mm Branco'])->update(['name' => 'Outro '.$this->sufixo]);
    $um = fn (string $nome, float $preco) => ['materiais' => [['nome' => $nome, 'preco' => $preco]], 'acabamentos' => []];
    $produtos = fn () => DB::table('products')->where('business_id', $biz)->count();
    $antes = $produtos();

    expect(cvCatalogo($this, $this->gestor, 'catalogoPronto', $um('Lona Front 280g', 0))->getStatusCode())->toBe(422);
    $r = cvCatalogo($this, $this->gestor, 'catalogoPronto', $um('Lona Front 280g', 35))->getData(true);
    expect($r)->toMatchArray(['materiais' => 1, 'produtos' => 0, 'sem_produto' => ['Lona Front 280g']])->and($r['motivo'])->toContain('não cria produto');

    $gestor = $this->usuarioComPermissoes(['comvis.material.manage', 'product.create'], $this->biz);
    cvCotaDeProdutos(false);
    expect(cvCatalogo($this, $gestor, 'catalogoPronto', $um('Lona Front 280g', 35))->getData(true)['motivo'])->toContain('limite de produtos');
    expect($produtos())->toBe($antes);

    $un = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Metro quadrado', 'short_name' => 'm2', 'allow_decimal' => 1,
        'created_by' => $gestor->id, 'created_at' => now(), 'updated_at' => now()]);
    $livre = DB::table('products')->insertGetId(['business_id' => $biz, 'name' => 'PS 2mm Branco', 'type' => 'single', 'unit_id' => $un, 'tax_type' => 'exclusive',
        'enable_stock' => 0, 'alert_quantity' => 0, 'sku' => 'CVP-'.uniqid(), 'barcode_type' => 'C128', 'created_by' => $gestor->id, 'created_at' => now(), 'updated_at' => now()]);
    expect(cvCatalogo($this, $gestor, 'catalogoPronto', $um('PS 2mm Branco', 110))->getData(true)['produtos'])->toBe(1);
    expect(DB::table('variations')->where('product_id', $livre)->count())->toBe(0); // UC-CVCAT-05: o que já existia não ganha custo nem preço
    expect((int) DB::table('comvis_materiais')->where('business_id', $biz)->where('nome', 'PS 2mm Branco')->value('product_id'))->toBe($livre)
        ->and($produtos())->toBe($antes + 1);
});

it('UC-CVMAT-07 · o material diz se controla estoque, liga o controle com a permissão de produto e mostra o saldo; o da 99 não existe', function () {
    $biz = $this->biz->id;
    DB::table('comvis_materiais')->where('business_id', $biz)->delete();
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $un = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Metro quadrado', 'short_name' => 'm2', 'allow_decimal' => 1, 'created_by' => $this->gestor->id] + $agora);
    $produto = DB::table('products')->insertGetId(['business_id' => $biz, 'name' => 'Lona '.$this->sufixo, 'type' => 'single', 'unit_id' => $un, 'tax_type' => 'exclusive', 'enable_stock' => 0,
        'alert_quantity' => 0, 'sku' => 'CVE-'.uniqid(), 'barcode_type' => 'C128', 'created_by' => $this->gestor->id] + $agora);
    $novo = fn (string $nome, ?int $p) => DB::table('comvis_materiais')->insertGetId(['business_id' => $biz, 'nome' => $nome, 'categoria' => 'lona', 'unidade' => 'm2', 'preco_custo_m2' => 12, 'preco_venda_m2' => 42.9, 'ativo' => true, 'product_id' => $p] + $agora);
    $lona = $novo('Lona Estoque', $produto);
    $solto = $novo('Vinil Solto', null);
    $gestor = $this->usuarioComPermissoes(['comvis.material.manage', 'product.update'], $this->biz);
    $lista = fn () => collect(cvCatalogoPagina($this, $gestor, 'materiais')['props']['materiais'])->pluck('estoque_m2', 'nome')->all();
    $aviso = fn () => collect(app(RecursosDaGrafica::class)->paraTela($biz))->firstWhere('recurso', 'baixa_estoque')['aviso'];

    expect($lista())->toBe(['Lona Estoque' => null, 'Vinil Solto' => null])->and($aviso())->toContain('2 materiais não controlam estoque')->toContain('Lona Estoque');
    expect(cvCatalogoPagina($this, $gestor)['props']['podeEstoque'])->toBe(['controlar' => true, 'lancar' => false]);

    $ligar = fn ($user, int $id) => cvCatalogo($this, $user, 'controlarEstoque', [], ['id' => $id])->getStatusCode();
    expect([$ligar($this->gestor, $lona), $ligar($gestor, (int) $this->materialOutra), $ligar($gestor, $solto)])->toBe([403, 404, 422])
        ->and((int) DB::table('products')->where('id', $produto)->value('enable_stock'))->toBe(0);
    expect(cvCatalogo($this, $gestor, 'controlarEstoque', [], ['id' => $lona])->getData(true))->toBe(['product_id' => $produto]);

    // Ligado, o saldo começa em zero e o produto tem os locais da empresa: é neles que o estoque inicial entra.
    expect((int) DB::table('products')->where('id', $produto)->value('enable_stock'))->toBe(1)
        ->and(DB::table('product_locations')->where('product_id', $produto)->count())->toBe(DB::table('business_locations')->where('business_id', $biz)->whereNull('deleted_at')->count())
        ->and((float) $lista()['Lona Estoque'])->toBe(0.0)->and($aviso())->toContain('Vinil Solto não controla estoque');
});
