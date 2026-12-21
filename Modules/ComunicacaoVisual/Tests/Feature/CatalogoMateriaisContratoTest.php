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
        ->and(cvCatalogo($this, $soVe, 'catalogoPadrao')->getStatusCode())->toBe(403);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe($antes);
});

it('UC-CVCAT-01 · a empresa que abre o módulo pela primeira vez recebe os 5 materiais padrão, uma vez só', function () {
    DB::table('comvis_materiais')->where('business_id', $this->biz->id)->delete();
    $outraAntes = DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count();

    $pagina = cvCatalogoPagina($this, $this->gestor);
    expect($pagina['status'])->toBe(200)
        ->and($pagina['props']['catalogoVazio'])->toBeFalse();
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe(5);
    expect(DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count())->toBe($outraAntes);

    // Desativar e apagar o padrão não o faz voltar: a semente vale para quem NUNCA teve material.
    DB::table('comvis_materiais')->where('business_id', $this->biz->id)->update(['deleted_at' => now()]);
    cvCatalogoPagina($this, $this->gestor);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->whereNull('deleted_at')->count())->toBe(0);
    expect(app(CatalogoInicial::class)->garantir($this->biz->id))->toBe(0);
});

it('UC-CVCAT-02 · superadmin navegando não semeia a empresa dele; o botão semeia só a da sessão', function () {
    DB::table('comvis_materiais')->where('business_id', $this->biz->id)->delete();
    $super = $this->usuarioComPermissoes(['superadmin'], $this->biz);
    $outraAntes = DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count();

    $pagina = cvCatalogoPagina($this, $super);
    expect($pagina['status'])->toBe(200)
        ->and($pagina['props']['catalogoVazio'])->toBeTrue();
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe(0);

    $r = cvCatalogo($this, $super, 'catalogoPadrao');
    expect($r->getData(true)['criados'])->toBe(5);
    expect(DB::table('comvis_materiais')->where('business_id', $this->biz->id)->count())->toBe(5)
        ->and(DB::table('comvis_materiais')->where('business_id', $this->outra->id)->count())->toBe($outraAntes);
    // Repetir não duplica.
    expect(cvCatalogo($this, $super, 'catalogoPadrao')->getData(true)['criados'])->toBe(0);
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
