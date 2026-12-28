<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * US-ESTOQUE-008: a contagem de estoque aberta pela regra de suprimentos, com a segunda contagem e a segunda pessoa.
 * O resto da tela está em tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php.
 *
 * Contrato: memory/requisitos/Estoque/SPEC.md §US-ESTOQUE-008, casos UC-SUPRI-51 a UC-SUPRI-53
 * (resources/js/Pages/Estoque/Contagem/Show.casos.md).
 *
 * @covers-us US-ESTOQUE-008
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->regras = app(RegrasDeSuprimentos::class);
    $this->quem = S::entrar($this, ['estoque.contar', 'estoque.aprovar_contagem', 'access_all_locations']);
    $this->local = S::local();
    $this->abrir = fn () => $this->postJson('/estoque/contagens', ['location_id' => $this->local]);
    $this->ler = fn (int $id, object $p, float $qtd) => $this->postJson("/estoque/contagens/{$id}/leituras", ['codigo' => (string) DB::table('variations')->where('id', $p->variationId())->value('sub_sku'), 'quantidade' => $qtd]);
});

it('UC-SUPRI-51 · a regra de suprimentos abre a tela; desligada, ela não existe, e a do vizinho não vale aqui', function () {
    $this->regras->definir(S::VIZINHA, 'contagem_de_estoque', true);
    $this->get('/estoque/contagens')->assertNotFound();
    ($this->abrir)()->assertNotFound();
    $this->regras->definir(S::BIZ, 'contagem_de_estoque', true);
    $this->get('/estoque/contagens')->assertOk();
    ($this->abrir)()->assertOk();
});

it('UC-SUPRI-52 · diferença acima do limite só fecha depois de contar o item de novo, e a recusa não diz o saldo', function () {
    $this->regras->definir(S::BIZ, 'contagem_de_estoque', true);
    $this->regras->definir(S::BIZ, 'recontar_acima_de', 10);
    [$dentro, $fora] = [S::produtoComSaldo($this->local, 10), S::produtoComSaldo($this->local, 10)];
    $id = (int) ($this->abrir)()->assertOk()->json('contagem.id');
    ($this->ler)($id, $dentro, 9)->assertOk(); // 10% certos ficam no limite
    ($this->ler)($id, $fora, 7)->assertOk();
    $nome = fn (object $p) => (string) DB::table('products')->where('id', $p->productId)->value('name');
    $recusa = (string) $this->postJson("/estoque/contagens/{$id}/fechar")->assertStatus(422)->assertJsonPath('codigo', 'recontar')->json('mensagem');
    expect($recusa)->toBe('Conte de novo antes de fechar: '.$nome($fora).'. A diferença passa do limite da empresa.');
    $this->deleteJson("/estoque/contagens/{$id}/itens/{$fora->variationId()}")->assertOk();
    ($this->ler)($id, $fora, 7)->assertOk();
    $this->postJson("/estoque/contagens/{$id}/fechar")->assertOk();
    expect(DB::table('estoque_contagens')->where('id', $id)->value('status'))->toBe('fechada');
    expect(S::saldo($fora, $this->local))->toBe(10.0);
});

it('UC-SUPRI-53 · quem abriu não aprova quando a empresa pede outra pessoa, nem sendo administrador', function () {
    $this->regras->definir(S::BIZ, 'contagem_de_estoque', true);
    $this->regras->definir(S::BIZ, 'contagem_aprovada_por_outro', true);
    $papel = Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.S::BIZ, 'guard_name' => 'web'], ['business_id' => S::BIZ]);
    $this->quem->assignRole($papel);
    $p = S::produtoComSaldo($this->local, 10);
    $id = (int) ($this->abrir)()->assertOk()->json('contagem.id');
    ($this->ler)($id, $p, 8)->assertOk();
    $this->postJson("/estoque/contagens/{$id}/fechar")->assertOk();
    $this->postJson("/estoque/contagens/{$id}/aprovar")->assertStatus(422)->assertJsonPath('mensagem', 'Quem abriu a contagem não aprova. Peça a outra pessoa com permissão.');
    expect(S::saldo($p, $this->local))->toBe(10.0);
    S::entrar($this, ['estoque.aprovar_contagem', 'access_all_locations']);
    $this->postJson("/estoque/contagens/{$id}/aprovar")->assertOk();
    expect(S::saldo($p, $this->local))->toBe(8.0);
});
