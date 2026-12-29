<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Vida do bem: baixa, transferência, manutenção com custo, plano preventivo e conferência pela etiqueta.
 *
 * Contrato: resources/js/Pages/Patrimonio/Vida.casos.md (UC-VIDA-01 a 05).
 *
 * @covers-us US-ASSET-010
 * @covers-us US-ASSET-012
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Illuminate\Support\Facades\Schema::hasTable('asset_events')) {
        $this->markTestSkipped('Schema do patrimônio ausente: rode na lane MySQL (estoque-pest).');
    }
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'vida_do_bem', true);
    $this->user = S::entrar($this, ['asset.view', 'asset.update', 'view_purchase_price', 'superadmin']);
    $this->local = S::local();
    $this->bem = vidaBem($this->local);
});

/** Bem de 10 unidades a 120 cada, vida de 10 anos, comprado há 5: residual de 60 por unidade. */
function vidaBem(int $local, int $biz = S::BIZ, float $qtd = 10): int
{
    return (int) DB::table('assets')->insertGetId([
        'business_id' => $biz, 'asset_code' => 'BEM-'.uniqid(), 'name' => 'Plotter', 'quantity' => $qtd, 'unit_price' => 120, 'depreciation' => 10, 'purchase_date' => now()->subDays(1826)->toDateString(),
        'purchase_type' => 'owned', 'is_allocatable' => 1, 'location_id' => $local, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function vidaQtd(int $bem): float
{
    return (float) DB::table('assets')->where('id', $bem)->value('quantity');
}

/** @return array<string, mixed> o bem como a lista mostra */
function vidaNaLista(object $t, int $bem, string $query = ''): ?array
{
    $bens = [];
    $t->get('/asset/vida?'.$query)->assertOk()->assertInertia(function (AssertableInertia $p) use (&$bens) {
        $bens = $p->component('Patrimonio/Vida')->toArray()['props']['bens'];

        return $p;
    });

    return collect(json_decode((string) json_encode($bens), true))->firstWhere('id', $bem);
}

it('UC-VIDA-01 · baixar 3 tira 3 e mostra o resultado sobre o residual; desfazer devolve, uma vez', function () {
    $d = $this->postJson("/asset/vida/{$this->bem}/baixar", ['quantidade' => 3, 'motivo' => 'venda', 'valor' => 100])->assertOk()->json('bem');
    // Residual 3 × 60 = 180; recebido 100: prejuízo de 80.
    expect(vidaQtd($this->bem))->toBe(7.0)->and((float) $d['eventos'][0]['resultado'])->toBe(-80.0)->and((float) $d['residual'])->toBe(420.0);

    $desfazer = "/asset/vida/{$this->bem}/eventos/{$d['eventos'][0]['id']}/desfazer";
    $this->postJson($desfazer)->assertOk();
    $this->postJson($desfazer)->assertStatus(422);
    expect(vidaQtd($this->bem))->toBe(10.0);
});

it('UC-VIDA-01 · o mesmo envio repetido em seguida baixa e lança manutenção uma vez só', function () {
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $baixa = ['quantidade' => 3, 'motivo' => 'perda'];
    $this->postJson("/asset/vida/{$this->bem}/baixar", ['quantidade' => 999, 'motivo' => 'perda'], $ajax)->assertStatus(422);
    $this->postJson("/asset/vida/{$this->bem}/baixar", ['quantidade' => 999, 'motivo' => 'perda'], $ajax)->assertStatus(422); // recusado não prende
    $this->postJson("/asset/vida/{$this->bem}/baixar", $baixa, $ajax)->assertOk()->assertJsonStructure(['bem']);
    $this->postJson("/asset/vida/{$this->bem}/baixar", $baixa, $ajax)->assertOk()->assertJsonMissingPath('bem')->assertJsonStructure(['mensagem']);
    expect(vidaQtd($this->bem))->toBe(7.0);
    $feito = ['valor' => 50, 'detalhe' => 'Correia'];
    $this->postJson("/asset/vida/{$this->bem}/manutencao", $feito, $ajax)->assertOk()->assertJsonStructure(['bem']);
    $this->postJson("/asset/vida/{$this->bem}/manutencao", $feito, $ajax)->assertOk()->assertJsonMissingPath('bem');
});

it('UC-VIDA-01 · o que está com alguém não é baixado, nem mais do que existe', function () {
    DB::table('asset_transactions')->insert(['business_id' => S::BIZ, 'asset_id' => $this->bem, 'transaction_type' => 'allocate', 'ref_no' => 'A1', 'receiver' => $this->user->id, 'quantity' => 8,
        'transaction_datetime' => now(), 'created_by' => $this->user->id]);
    $this->postJson("/asset/vida/{$this->bem}/baixar", ['quantidade' => 3, 'motivo' => 'perda'])->assertStatus(422)->assertJsonPath('message', 'Dá para baixar até 2. O que está com alguém precisa ser devolvido antes.');
    expect(vidaQtd($this->bem))->toBe(10.0);
    $this->postJson("/asset/vida/{$this->bem}/baixar", ['quantidade' => 2, 'motivo' => 'perda'])->assertOk();
    expect(vidaQtd($this->bem))->toBe(8.0)->and(vidaNaLista($this, $this->bem)['com'])->toBe($this->user->first_name);
});

it('UC-VIDA-02 · mudar de filial guarda de onde e para onde', function () {
    $outra = S::local();
    $d = $this->postJson("/asset/vida/{$this->bem}/transferir", ['local' => $outra])->assertOk()->json('bem');
    expect($d['local_id'])->toBe($outra)->and($d['eventos'][0]['tipo'])->toBe('transferencia')->and($d['eventos'][0]['de'])->not->toBe($d['eventos'][0]['para']);
    $this->postJson("/asset/vida/{$this->bem}/transferir", ['local' => $outra])->assertStatus(422);
    $this->postJson("/asset/vida/{$this->bem}/transferir", ['local' => S::local(S::VIZINHA)])->assertNotFound();
});

it('UC-VIDA-03 · o plano vence por dias ou por uso, e a manutenção feita marca a próxima e soma o custo', function () {
    $url = "/asset/vida/{$this->bem}";
    $this->postJson("$url/planos", ['nome' => 'Limpeza', 'cada' => 30, 'medida' => 'dias'])->assertOk();
    $d = $this->postJson("$url/planos", ['nome' => 'Óleo', 'cada' => 500, 'medida' => 'horas', 'uso' => 100])->assertOk()->json('bem');
    [$limpeza, $oleo] = $d['planos'];
    expect($limpeza['proxima_em'])->toBe(now()->addDays(30)->toDateString())->and((float) $oleo['proximo_uso'])->toBe(600.0)->and(vidaNaLista($this, $this->bem)['manutencao'])->toBeNull();

    $this->postJson("$url/planos/{$oleo['id']}/uso", ['uso' => 90])->assertStatus(422);
    $this->postJson("$url/planos/{$oleo['id']}/uso", ['uso' => 560])->assertOk();
    expect(vidaNaLista($this, $this->bem)['manutencao'])->toBe('perto');
    $this->postJson("$url/planos/{$oleo['id']}/uso", ['uso' => 600])->assertOk();
    expect(vidaNaLista($this, $this->bem)['manutencao'])->toBe('vencida');

    $d = $this->postJson("$url/manutencao", ['valor' => 150.5, 'detalhe' => 'Troca', 'plano' => $oleo['id'], 'uso' => 610])->assertOk()->json('bem');
    expect((float) $d['planos'][1]['proximo_uso'])->toBe(1110.0)->and($d['planos'][1]['vencida'])->toBeFalse()->and((float) $d['custo_manutencao'])->toBe(150.5);

    DB::table('asset_maintenance_plans')->where('id', $limpeza['id'])->update(['proxima_em' => now()->toDateString()]);
    expect(vidaNaLista($this, $this->bem)['manutencao'])->toBe('vencida');
    $this->postJson("$url/planos/{$limpeza['id']}/encerrar")->assertOk();
    expect(vidaNaLista($this, $this->bem)['manutencao'])->toBeNull();
});

it('UC-VIDA-04 · a etiqueta lida confere o bem, avisa se está na filial errada e mostra quem falta', function () {
    $codigo = DB::table('assets')->where('id', $this->bem)->value('asset_code');
    expect(vidaNaLista($this, $this->bem)['conferido_em'])->toBeNull();
    $this->postJson('/asset/vida/conferir', ['codigo' => $codigo, 'local' => $this->local])->assertOk()->assertJson(['no_lugar' => true]);
    expect(vidaNaLista($this, $this->bem)['conferido_em'])->toBe(now()->toDateString())->and(vidaNaLista($this, $this->bem)['achado_em'])->toBeNull();

    $this->postJson('/asset/vida/conferir', ['codigo' => $codigo, 'local' => S::local()])->assertOk()->assertJson(['no_lugar' => false]);
    expect(vidaNaLista($this, $this->bem)['achado_em'])->not->toBeNull()
        ->and((int) DB::table('assets')->where('id', $this->bem)->value('location_id'))->toBe($this->local)
        ->and(vidaNaLista($this, $this->bem, 'desde='.now()->addDay()->toDateString())['conferido_em'])->toBeNull();

    $vizinho = vidaBem(S::local(S::VIZINHA), S::VIZINHA);
    $this->postJson('/asset/vida/conferir', ['codigo' => DB::table('assets')->where('id', $vizinho)->value('asset_code'), 'local' => $this->local])->assertStatus(422);
    $this->get('/asset/vida?etiquetas=1')->assertInertia(fn (AssertableInertia $p) => $p->where('etiquetas', fn ($e) => collect($e)->contains(fn ($x) => $x['codigo'] === $codigo && str_starts_with($x['barras'], 'data:image/svg'))));
});

it('UC-VIDA-05 · sem a regra não existe; bem de outra empresa ou de outra filial não abre; quem só vê não muda', function () {
    $vizinho = vidaBem(S::local(S::VIZINHA), S::VIZINHA);
    $this->postJson("/asset/vida/{$vizinho}/baixar", ['quantidade' => 1, 'motivo' => 'perda'])->assertNotFound();
    expect(vidaQtd($vizinho))->toBe(10.0);

    $deOutraFilial = vidaBem(S::local());
    S::entrar($this, ['asset.view', 'superadmin'], [$this->local]);
    expect(vidaNaLista($this, $deOutraFilial))->toBeNull()->and(vidaNaLista($this, $this->bem)['custo_manutencao'])->toBeNull();
    $this->get("/asset/vida?bem={$deOutraFilial}")->assertNotFound();
    $this->postJson("/asset/vida/{$this->bem}/transferir", ['local' => $this->local])->assertForbidden();

    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'vida_do_bem', false);
    $this->get('/asset/vida')->assertNotFound();
});
