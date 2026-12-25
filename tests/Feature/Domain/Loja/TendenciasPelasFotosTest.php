<?php

declare(strict_types=1);
// Cobre UC-VLOJ-698 a UC-VLOJ-706 (tendência lida das fotos que a compradora separou).

use App\Services\Loja\Ia\RoupasDaFotoAgent;
use App\Services\Loja\Ia\TendenciasPelasFotos;
use App\Services\Loja\Ia\VocabularioDeModa;
use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\TendenciasNaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\IaFalsa;

/**
 * IA e limite são dublês: nenhuma chamada real. CONTA À MÃO, quatro fotos:
 *   1 vestido verde midi liso (e o mesmo, repetido); 2 vestido verde longo floral; 3 vestido azul midi floral e bolsa preta;
 *   4 blazer com cor fora da lista e um item que não é roupa.
 *   Repetem em 2 fotos: vestido verde (1, 2), vestido midi (1, 3) e vestido floral (2, 3). Mais nada.
 *   Vestido Aurora verde: vendeu 6 e tem 2 → 6 ÷ 8 = 75%: vende bem. Midi: nenhum no cadastro: falta.
 *   Vestido Jardim (descrição "florido"): vendeu 1 e tem 9 → 10%: parado.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    Storage::fake('arquivos');
    RoupasDaFotoAgent::fake()->preventStrayPrompts();
    $this->limite = IaFalsa::ligar();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-TEND');
    $this->compradora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'purchase.create', 'view_purchase_price'], $empresa);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'tendencia_por_foto', true);
    CaixaDaLoja::entrar($this, $this->compradora);
    $this->nova = fn (string $nome = 'Desfiles de inverno') => (int) $this->postJson('/loja/tendencias', ['nome' => $nome])->assertOk()->json('id');
    $this->enviar = fn (int $id, int $quantas = 1) => array_map(fn () => (int) $this->post("/loja/tendencias/{$id}/fotos", ['foto' => UploadedFile::fake()->image('instagram_fulana.png', 60, 80)], ['Accept' => 'application/json'])->assertOk()->json('id'), range(1, $quantas));
    $this->ver = fn (int $id) => $this->get("/loja/tendencias?ver={$id}")->assertOk()->viewData('page')['props'];
    $this->item = fn (string $peca, ?string $cor = null, ?string $estampa = null, ?string $comprimento = null, ?string $estilo = null) => compact('peca', 'cor', 'estampa', 'comprimento', 'estilo');
});

it('UC-VLOJ-698 · desligada não existe; só quem compra abre; até 20 fotos, só imagem, e no disco privado', function () {
    $id = ($this->nova)();
    [$foto] = ($this->enviar)($id);
    $caminho = (string) DB::table('loja_tendencia_fotos')->where('id', $foto)->value('caminho');
    expect($caminho)->toStartWith("tendencias/{$this->biz}/{$id}/")->not->toContain('fulana');
    Storage::disk('arquivos')->assertExists($caminho);
    expect((string) config('filesystems.disks.arquivos.root'))->not->toStartWith(public_path());
    $r = $this->get("/loja/tendencias/fotos/{$foto}")->assertOk();
    expect($r->headers->get('Cache-Control'))->toContain('private')->and($r->headers->get('Content-Type'))->toBe('image/jpeg');
    $this->post("/loja/tendencias/{$id}/fotos", ['foto' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
    DB::table('loja_tendencia_fotos')->insert(array_fill(0, 19, ['business_id' => $this->biz, 'tendencia_id' => $id, 'caminho' => null, 'created_at' => now()]));
    $this->post("/loja/tendencias/{$id}/fotos", ['foto' => UploadedFile::fake()->image('a.jpg', 10, 10)], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('message', 'São até 20 fotos por vez. Tire uma, ou comece outra leitura.');
    expect(array_column(app(MenuDaLoja::class)->itens($this->compradora), 'url'))->toContain('/loja/tendencias');

    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create'], $this->seededTenant()));
    $this->get('/loja/tendencias')->assertForbidden();
    CaixaDaLoja::entrar($this, $this->compradora);
    $this->regras->definir($this->biz, 'tendencia_por_foto', false);
    $this->get('/loja/tendencias')->assertNotFound();
    $this->postJson("/loja/tendencias/{$id}/ler")->assertNotFound();
    $this->get("/loja/tendencias/fotos/{$foto}")->assertNotFound();
    expect($this->limite->usos)->toBe([]);
});

it('UC-VLOJ-699 · a foto guardada perde o que o celular escreveu nela (lugar e data)', function () {
    $id = ($this->nova)();
    ob_start();
    imagejpeg(imagecreatetruecolor(2400, 1200));
    $jpeg = (string) ob_get_clean();
    // Marca APP1 (EXIF) com um texto dentro, como o aparelho grava.
    $exif = "Exif\0\0GPS-LUGAR-SECRETO";
    $comExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    $arq = tempnam(sys_get_temp_dir(), 'tend');
    file_put_contents($arq, $comExif);
    $foto = $this->post("/loja/tendencias/{$id}/fotos", ['foto' => new UploadedFile($arq, 'a.jpg', 'image/jpeg', null, true)], ['Accept' => 'application/json'])->assertOk()->json('id');
    $guardada = $this->get("/loja/tendencias/fotos/{$foto}")->getContent();
    expect($comExif)->toContain('GPS-LUGAR')->and($guardada)->not->toContain('GPS-LUGAR')->and(array_slice((array) getimagesizefromstring($guardada), 0, 2))->toBe([1600, 800]);
});

it('UC-VLOJ-700 · mostra antes quantas respostas vai gastar; cada foto conta uma, uma vez só; no limite para sem perder o que leu', function () {
    $id = ($this->nova)();
    ($this->enviar)($id, 3);
    $this->limite->franquia = 2;
    expect(($this->ver)($id)['aberta']['previa'])->toBe(['fotos' => 3, 'restam' => 2]);
    RoupasDaFotoAgent::fake([['pecas' => [($this->item)('saia', 'preto')]], ['pecas' => []]])->preventStrayPrompts();
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk()->assertExactJson(['faltam' => 2, 'pecas' => 1]);
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk()->assertExactJson(['faltam' => 1, 'pecas' => 0]); // foto sem roupa também foi lida
    $this->postJson("/loja/tendencias/{$id}/ler")->assertStatus(429);
    expect(($this->ver)($id)['aberta']['previa'])->toBe(['fotos' => 1, 'restam' => 0])
        ->and($this->limite->usos)->toBe(array_fill(0, 2, ['empresa' => $this->biz, 'funcao' => 'loja.tendencia_por_foto', 'user' => (int) $this->compradora->id]));
    // A IA caiu: a foto continua esperando e nada conta.
    $this->limite->franquia = 10;
    RoupasDaFotoAgent::fake(fn () => throw new RuntimeException('fora do ar'));
    $this->postJson("/loja/tendencias/{$id}/ler")->assertStatus(422);
    expect($this->limite->usos)->toHaveCount(2)->and(($this->ver)($id)['aberta']['previa']['fotos'])->toBe(1);
    RoupasDaFotoAgent::fake([['pecas' => []]])->preventStrayPrompts();
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk()->assertJsonPath('faltam', 0);
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk()->assertJsonPath('faltam', 0); // nada a ler: a IA não é chamada
    expect($this->limite->usos)->toHaveCount(3);
});

it('UC-VLOJ-701 · só guarda o que está na lista de palavras: nada sobre a pessoa, nada inventado', function () {
    $agente = new RoupasDaFotoAgent($this->biz);
    expect((string) $agente->instructions())->toContain('Não identifique, não descreva e não comente a pessoa')->toContain('Descreva só as roupas');
    $id = ($this->nova)();
    [$foto] = ($this->enviar)($id);
    RoupasDaFotoAgent::fake([['pecas' => [
        ($this->item)('vestido', 'verde', 'floral', 'midi', 'romantico') + ['pessoa' => 'Fulana de Tal, loira, 30 anos'],
        ($this->item)('vestido', 'verde', 'floral', 'midi', 'romantico'),                       // repetido
        ($this->item)('Fulana de Tal', 'verde'),                                                 // não é peça
        ($this->item)('blazer', 'verde-limão da marca X', 'lisa', 'enorme', 'chique'),            // valores fora da lista
        'texto solto', ['cor' => 'azul'],
    ]]])->preventStrayPrompts();
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk()->assertExactJson(['faltam' => 0, 'pecas' => 2]);
    $guardado = (string) DB::table('loja_tendencia_fotos')->where('id', $foto)->value('pecas');
    expect(json_decode($guardado, true))->toEqual([($this->item)('vestido', 'verde', 'floral', 'midi', 'romantico'), ($this->item)('blazer', null, 'lisa')])->and($guardado)->not->toContain('Fulana')->not->toContain('loira');
    RoupasDaFotoAgent::assertPrompted(fn ($p) => ! str_contains($p->prompt, 'fulana') && count($p->attachments) === 1);
    expect(TendenciasPelasFotos::soOQueConhece('nada'))->toBe([])->and(TendenciasPelasFotos::soOQueConhece(null))->toBe([]);
});

it('UC-VLOJ-702 · soma o que se repete e cruza com o estoque e as vendas da loja', function () {
    $aurora = CaixaDaLoja::peca($this->biz, ['P/Verde', 'P/Azul'], 100.0, [$this->loja => 10.0]);
    DB::table('products')->where('id', $aurora->productId)->update(['name' => 'Vestido Aurora', 'type' => 'variable', 'colecao' => 'Verão 27 T']);
    $jardim = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->loja => 10.0]);
    DB::table('products')->where('id', $jardim->productId)->update(['name' => 'Vestido Jardim', 'product_description' => '<p>Florido, com bolso.</p>']);
    // Não entram: outra peça da mesma cor, e o vestido verde da vizinha.
    $camisa = CaixaDaLoja::peca($this->biz, ['P/Verde'], 100.0, [$this->loja => 50.0]);
    DB::table('products')->where('id', $camisa->productId)->update(['name' => 'Camisa social', 'type' => 'variable']);
    $dela = CaixaDaLoja::peca($this->vizinha, ['P/Verde'], 100.0, []);
    DB::table('products')->where('id', $dela->productId)->update(['name' => 'Vestido da vizinha', 'type' => 'variable']);
    $cliente = CaixaDaLoja::cliente($this->biz);
    expect(CaixaDaLoja::vender($this, $this->loja, $cliente, [CaixaDaLoja::linha($aurora, 0, 8, 100), CaixaDaLoja::linha($jardim, 0, 1, 100)], 900, ['cash' => 900]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Duas voltaram: vendeu 6 e, com o saldo de agora em 2, giro de 75%.
    DB::table('transaction_sell_lines')->where('variation_id', $aurora->variations[0]['variation_id'])->update(['quantity_returned' => 2]);
    EstoqueFixture::setStock($aurora, 0, $this->loja, 2.0);

    $id = ($this->nova)();
    $f = ($this->enviar)($id, 4);
    $i = $this->item;
    RoupasDaFotoAgent::fake([
        ['pecas' => [$i('vestido', 'verde', 'lisa', 'midi'), $i('vestido', 'verde', 'lisa', 'midi', 'casual')]], ['pecas' => [$i('vestido', 'verde', 'floral', 'longo')]],
        ['pecas' => [$i('vestido', 'azul', 'floral', 'midi'), $i('bolsa', 'preto')]], ['pecas' => [$i('blazer', 'verde-limão', 'lisa', null, 'alfaiataria'), $i('pessoa')]],
    ])->preventStrayPrompts();
    foreach ($f as $x) {
        $this->postJson("/loja/tendencias/{$id}/ler")->assertOk();
    }
    $t = array_column(($this->ver)($id)['aberta']['tendencias'], null, 'nome');
    expect(array_keys($t))->toEqualCanonicalizing(['Vestido em verde', 'Vestido, comprimento midi', 'Vestido, estampa floral'])
        ->and($t['Vestido em verde']['fotos'])->toBe([$f[0], $f[1]])->and($t['Vestido, comprimento midi']['fotos'])->toBe([$f[0], $f[2]])->and($t['Vestido, estampa floral']['fotos'])->toBe([$f[1], $f[2]])
        ->and($t['Vestido em verde']['loja'])->toMatchArray(['modelos' => 1, 'exemplos' => ['Vestido Aurora'], 'saldo' => 2.0, 'vendeu' => 6.0, 'situacao' => 'vende_bem', 'colecao' => 'Verão 27 T'])
        ->and($t['Vestido, comprimento midi']['loja'])->toMatchArray(['modelos' => 0, 'situacao' => 'falta'])
        ->and($t['Vestido, estampa floral']['loja'])->toMatchArray(['modelos' => 1, 'exemplos' => ['Vestido Jardim'], 'saldo' => 9.0, 'vendeu' => 1.0, 'situacao' => 'parado']);
    // Segundo caminho: o saldo e o vendido lidos direto das tabelas.
    expect((float) DB::table('variation_location_details')->where('location_id', $this->loja)->where('variation_id', $aurora->variations[0]['variation_id'])->sum('qty_available'))->toBe($t['Vestido em verde']['loja']['saldo'])
        ->and((float) DB::table('transaction_sell_lines')->where('variation_id', $aurora->variations[0]['variation_id'])->sum(DB::raw('quantity - quantity_returned')))->toBe($t['Vestido em verde']['loja']['vendeu']);
});

it('UC-VLOJ-703 · situação pela conta e palavra inteira no cadastro', function () {
    expect(TendenciasNaLoja::situacao(0, 0, 0))->toBe('falta')->and(TendenciasNaLoja::situacao(2, 0, 0))->toBe('falta')->and(TendenciasNaLoja::situacao(1, 0, 3))->toBe('acabou')
        ->and(TendenciasNaLoja::situacao(1, 5, 5))->toBe('vende_bem')->and(TendenciasNaLoja::situacao(1, 8, 2))->toBe('tem')->and(TendenciasNaLoja::situacao(1, 81, 19))->toBe('parado')->and(TendenciasNaLoja::situacao(1, 4, 0))->toBe('parado');
    $fala = fn (string $t, string $campo, string $c) => VocabularioDeModa::fala(VocabularioDeModa::limpar($t), $campo, $c);
    expect($fala('CAMISETA básica', 'peca', 'camisa'))->toBeFalse()->and($fala('Camisas sociais', 'peca', 'camisa'))->toBeTrue()->and($fala('Calça Pantalona', 'peca', 'calca'))->toBeTrue()
        ->and($fala('Off-White', 'cor', 'off_white'))->toBeTrue()->and($fala('Estampa de onça', 'estampa', 'animal_print'))->toBeTrue()->and($fala('Rosana', 'cor', 'rosa'))->toBeFalse();
});

it('UC-VLOJ-704 · leva ao orçamento da coleção e à previsão da categoria, só com a chave e a permissão delas', function () {
    $id = ($this->nova)();
    expect(($this->ver)($id))->toMatchArray(['orcamento' => false, 'previsao' => false]);
    $this->regras->definir($this->biz, 'orcamento_de_compra', true);
    $this->regras->definir($this->biz, 'previsao_de_compra', true);
    expect(($this->ver)($id))->toMatchArray(['orcamento' => true, 'previsao' => true]);
    expect($this->get('/loja/orcamento?colecao='.urlencode('Verão 27 T'))->assertOk()->viewData('page')['props']['sugerida'])->toBe('Verão 27 T')
        ->and($this->get('/loja/orcamento')->assertOk()->viewData('page')['props']['sugerida'])->toBe('');
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['purchase.create'], $this->seededTenant()));
    expect(($this->ver)($id))->toMatchArray(['orcamento' => false, 'previsao' => true]);
});

it('UC-VLOJ-705 · [T0] foto e leitura são só da empresa; excluir apaga os arquivos', function () {
    $id = ($this->nova)();
    [$a, $b] = ($this->enviar)($id, 2);
    $caminhos = DB::table('loja_tendencia_fotos')->where('tendencia_id', $id)->pluck('caminho', 'id');
    $this->regras->definir($this->vizinha, 'tendencia_por_foto', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->seededSupportClientTenant()));
    $this->get("/loja/tendencias/fotos/{$a}")->assertNotFound();
    $this->get("/loja/tendencias?ver={$id}")->assertNotFound();
    foreach (["{$id}/ler", "{$id}/excluir", "fotos/{$a}/tirar"] as $rota) {
        $this->postJson("/loja/tendencias/{$rota}")->assertNotFound();
    }
    $this->post("/loja/tendencias/{$id}/fotos", ['foto' => UploadedFile::fake()->image('a.jpg', 10, 10)], ['Accept' => 'application/json'])->assertNotFound();
    expect($this->get('/loja/tendencias')->viewData('page')['props']['leituras'])->toBe([])->and($this->limite->usos)->toBe([]);
    CaixaDaLoja::entrar($this, $this->compradora);
    $this->postJson("/loja/tendencias/fotos/{$a}/tirar")->assertOk();
    Storage::disk('arquivos')->assertMissing($caminhos[$a]);
    Storage::disk('arquivos')->assertExists($caminhos[$b]);
    $this->postJson("/loja/tendencias/{$id}/excluir")->assertOk();
    Storage::disk('arquivos')->assertMissing($caminhos[$b]);
    expect(DB::table('loja_tendencia_fotos')->where('tendencia_id', $id)->count())->toBe(0);
});

it('UC-VLOJ-706 · com 90 dias a foto é apagada e a tendência lida continua', function () {
    $id = ($this->nova)();
    $f = ($this->enviar)($id, 2);
    RoupasDaFotoAgent::fake([['pecas' => [($this->item)('saia', 'preto')]], ['pecas' => [($this->item)('saia', 'preto')]]])->preventStrayPrompts();
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk();
    $this->postJson("/loja/tendencias/{$id}/ler")->assertOk();
    $caminhos = DB::table('loja_tendencia_fotos')->where('tendencia_id', $id)->pluck('caminho')->all();
    $this->travel(89)->days();
    $this->artisan('loja:apagar-fotos-de-tendencia')->assertSuccessful();
    Storage::disk('arquivos')->assertExists($caminhos);
    $this->travel(2)->days();
    $this->artisan('loja:apagar-fotos-de-tendencia')->assertSuccessful();
    Storage::disk('arquivos')->assertMissing($caminhos);
    CaixaDaLoja::entrar($this, $this->compradora);
    $p = ($this->ver)($id)['aberta'];
    expect(array_column($p['fotos'], 'tem'))->toBe([false, false])->and(array_column($p['tendencias'], 'nome'))->toBe(['Saia em preto']);
    $this->get("/loja/tendencias/fotos/{$f[0]}")->assertNotFound();
});
