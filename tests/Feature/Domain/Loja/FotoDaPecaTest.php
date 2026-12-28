<?php

declare(strict_types=1);
// Cobre UC-VLOJ-579 a 581 (caso IA-P08: arrumar a foto da peça, com a original guardada). As contas da foto: tests/js/loja-foto-da-peca.test.tsx.

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Storage::fake((string) config('filesystems.default'));
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    app(RegrasDaLoja::class)->definir($this->biz, 'foto_da_peca', true);
    $this->quem = $this->usuarioComPermissoes(['product.update'], $this->empresa);
    Lojas::entrar($this, $this->quem);
    $this->peca = EstoqueFixture::singleProduct($this->biz)->productId;
    Storage::put('img/primeira.jpg', 'primeira');
    DB::table('products')->where('id', $this->peca)->update(['image' => 'primeira.jpg']);
    $this->foto = fn () => (string) DB::table('products')->where('id', $this->peca)->value('image');
    $this->mandar = fn (array $mais = []) => $this->post("/loja/foto-da-peca/{$this->peca}", $mais + ['foto' => UploadedFile::fake()->image('peca.jpg', 80, 100)], ['Accept' => 'application/json']);
    $this->props = function (): ?array {
        $p = null;
        $this->get("/loja/foto-da-peca?peca={$this->peca}")->assertOk()->assertInertia(function ($x) use (&$p) {
            $p = $x->component('Loja/FotoDaPeca/Index')->toArray()['props']['peca'];
        });

        return $p;
    };
});

it('UC-VLOJ-579 · a foto aprovada vira a do cadastro, a original fica guardada e volta quando a pessoa quer', function () {
    ($this->mandar)()->assertOk();
    $nova = ($this->foto)();
    expect($nova)->not->toBe('primeira.jpg')->and(Storage::exists('img/'.$nova))->toBeTrue()->and(Storage::get('img/primeira.jpg'))->toBe('primeira')
        ->and(($this->props)()['original'])->toEndWith('/uploads/img/primeira.jpg');
    // Arrumar a já arrumada não perde a primeira.
    ($this->mandar)()->assertOk();
    $this->postJson("/loja/foto-da-peca/{$this->peca}/voltar")->assertOk();
    expect(($this->foto)())->toBe('primeira.jpg')->and(($this->props)()['original'])->toBeNull();
    $this->postJson("/loja/foto-da-peca/{$this->peca}/voltar")->assertStatus(422);
});

it('UC-VLOJ-580 · foto do aparelho guarda também o arquivo original; sem foto e sem arquivo, avisa; arquivo que não é foto é recusado', function () {
    ($this->mandar)(['original' => UploadedFile::fake()->image('do-celular.png', 200, 200)])->assertOk();
    $l = DB::table('loja_fotos_da_peca')->where('product_id', $this->peca)->first();
    expect($l->original)->toEndWith('do-celular.png')->and(Storage::exists('img/'.$l->original))->toBeTrue()->and($l->nova)->toBe(($this->foto)());
    // Trocaram a foto no cadastro depois: "voltar" não passa por cima.
    DB::table('products')->where('id', $this->peca)->update(['image' => 'do-cadastro.jpg']);
    $this->postJson("/loja/foto-da-peca/{$this->peca}/voltar")->assertStatus(422);
    DB::table('products')->where('id', $this->peca)->update(['image' => null]);
    ($this->mandar)()->assertStatus(422);
    ($this->mandar)(['foto' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')])->assertStatus(422);
    expect(($this->foto)())->toBe('');
});

it('UC-VLOJ-581 · [T0] a vizinha não troca nem vê a peça, sem permissão é 403 e a chave desligada responde 404', function () {
    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'foto_da_peca', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['product.update'], $vizinha));
    ($this->mandar)()->assertNotFound();
    expect(($this->props)())->toBeNull()->and(($this->foto)())->toBe('primeira.jpg');
    Lojas::entrar($this, $this->usuarioComPermissoes(['product.view'], $this->empresa));
    ($this->mandar)()->assertForbidden();
    Lojas::entrar($this, $this->quem);
    app(RegrasDaLoja::class)->definir($this->biz, 'foto_da_peca', false);
    ($this->mandar)()->assertNotFound();
});
