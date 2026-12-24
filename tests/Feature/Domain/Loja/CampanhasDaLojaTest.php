<?php

declare(strict_types=1);
// Cobre UC-VLOJ-520 a UC-VLOJ-526 (segmentos, campanhas e a lista do dia de quem chamar). Nada é enviado.

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** Pessoas inventadas. Ana comprou M ontem; Bia comprou 42 há 100 dias, duas vezes; Cida recusou mensagem; Duda não respondeu; Eva não tem celular. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    // Venda deixada por outro teste não entra na conta (desfeito no fim, com o resto da transação).
    DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->update(['transaction_date' => now()->subYears(5)]);
    $this->vizinha = $this->seededSupportClientTenant();
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha->id])->update(['common_settings' => null]);
    DB::table('contacts')->where('business_id', $this->biz)->update(['whatsapp_consent' => 0]); // só as daqui entram
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'campanhas_da_loja', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $dono = EstoqueFixture::userId($this->biz);
    $this->categoria = fn (string $nome) => (int) DB::table('categories')->insertGetId(['business_id' => $this->biz, 'name' => $nome, 'category_type' => 'product', 'parent_id' => 0, 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]);
    [$this->blusas, $this->calcas] = [($this->categoria)('Blusas CAMP'), ($this->categoria)('Calças CAMP')];
    $this->blusa = CaixaDaLoja::peca($this->biz, ['P/Preto', 'M/Preto'], 100, [$this->loja => 50.0], ['category_id' => $this->blusas, 'colecao' => 'Verão CAMP', 'created_at' => now()->subYear()]);
    $this->calca = CaixaDaLoja::peca($this->biz, ['40', '42'], 200, [$this->loja => 50.0], ['category_id' => $this->calcas, 'created_at' => now()->subYear()]);
    $this->cliente = function (string $nome, ?int $aceita, array $mais = []): int {
        $id = CaixaDaLoja::cliente($this->biz);
        DB::table('contacts')->where('id', $id)->update($mais + ['name' => $nome, 'whatsapp_consent' => $aceita, 'is_customer' => 1]);

        return $id;
    };
    $this->comprou = function (int $cliente, object $peca, int $i, int $dias, float $valor, float $voltou = 0) {
        $v = EstoqueFixture::saleWithLine($peca, $i, $this->loja, 1, $valor);
        DB::table('transactions')->where('id', $v['transaction_id'])->update(['contact_id' => $cliente, 'transaction_date' => now()->subDays($dias)]);
        DB::table('transaction_sell_lines')->where('transaction_id', $v['transaction_id'])->update(['quantity_returned' => $voltou]);
    };
    $this->ana = ($this->cliente)('ANA FICTÍCIA', 1);
    $this->bia = ($this->cliente)('Bia Fictícia', 1);
    $this->cida = ($this->cliente)('Cida Fictícia', 0);
    $this->duda = ($this->cliente)('Duda Fictícia', null);
    $this->eva = ($this->cliente)('Eva Fictícia', 1, ['mobile' => '']);
    ($this->comprou)($this->ana, $this->blusa, 1, 1, 100);
    ($this->comprou)($this->bia, $this->calca, 1, 100, 200);
    ($this->comprou)($this->bia, $this->calca, 1, 130, 200);
    foreach ([$this->cida, $this->duda, $this->eva] as $c) {
        ($this->comprou)($c, $this->blusa, 1, 2, 100);
    }
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.view', 'customer.update'], $empresa);
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.view'], $empresa);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->criar = fn (array $filtro, string $texto = 'Oi, {nome}! Chegou novidade.') => (int) $this->postJson('/loja/campanhas', ['nome' => 'Teste', 'texto' => $texto, 'filtro' => $filtro])->assertOk()->json('id');
    $this->quem = fn (array $filtro) => array_column($this->getJson('/loja/campanhas/'.($this->criar)($filtro))->assertOk()->json('clientes'), 'id');
    $this->hoje = function (string $mais = '') {
        $h = [];
        $this->get('/loja/campanhas'.$mais)->assertInertia(function ($p) use (&$h) {
            $h = $p->component('Loja/Campanhas/Index')->toArray()['props']['hoje'];
        });

        return $h;
    };
});

it('UC-VLOJ-520 · o segmento por tempo, valor, tamanho, categoria e coleção traz só quem atende a tudo', function () {
    expect(($this->quem)(['comprou_dias' => 30]))->toBe([$this->ana])
        ->and(($this->quem)(['sem_comprar_dias' => 90]))->toBe([$this->bia])
        ->and(($this->quem)(['gastou' => 400]))->toBe([$this->bia]) // 200 + 200 em 12 meses
        ->and(($this->quem)(['gastou' => 400.01]))->toBe([])
        ->and(($this->quem)(['gastou' => 100, 'comprou_dias' => 30]))->toBe([$this->ana])
        ->and(($this->quem)(['tamanho' => 'm']))->toBe([$this->ana])
        ->and(($this->quem)(['tamanho' => '42', 'categoria' => $this->calcas]))->toBe([$this->bia])
        ->and(($this->quem)(['tamanho' => '42', 'categoria' => $this->blusas]))->toBe([])
        ->and(($this->quem)(['colecao' => 'Verão CAMP']))->toBe([$this->ana]);
    // Peça devolvida não diz o tamanho; a ficha diz.
    $fabi = ($this->cliente)('Fabi Fictícia', 1);
    ($this->comprou)($fabi, $this->calca, 0, 5, 200, 1);
    expect(($this->quem)(['tamanho' => '40']))->toBe([]);
    DB::table('contacts')->where('id', $fabi)->update(['tamanho_calca' => '40']);
    expect(($this->quem)(['tamanho' => '40']))->toBe([$fabi]);
});

it('UC-VLOJ-521 · quem recusou nunca entra, quem não respondeu só se a pessoa pedir, e a prévia diz quantas ficam de fora', function () {
    $previa = fn (array $f) => $this->postJson('/loja/campanhas/previa', ['filtro' => $f])->assertOk()->json();
    expect($previa(['comprou_dias' => 30]))->toBe(['entram' => 1, 'sem_resposta' => 1, 'recusaram' => 1, 'sem_celular' => 1])
        ->and($previa(['comprou_dias' => 30, 'sem_resposta' => true]))->toBe(['entram' => 2, 'sem_resposta' => 0, 'recusaram' => 1, 'sem_celular' => 1])
        ->and(($this->quem)(['comprou_dias' => 30, 'sem_resposta' => true]))->toBe([$this->ana, $this->duda]);
});

it('UC-VLOJ-522 · a campanha traz a mensagem com o nome, nada é enviado, e quem já foi chamada vai para o fim', function () {
    $id = ($this->criar)(['comprou_dias' => 365], 'Oi, {nome}! Separei para você.');
    $l = $this->getJson("/loja/campanhas/{$id}")->json('clientes');
    expect(array_column($l, 'id'))->toBe([$this->ana, $this->bia])->and($l[0]['texto'])->toBe('Oi, Ana! Separei para você.')->and($l[0]['celular'])->toBe('48900000000');

    $chamei = fn () => $this->postJson('/loja/campanhas/chamei', ['cliente' => $this->ana, 'campanha' => $id])->assertOk();
    $chamei();
    $chamei(); // clique duplo
    $l = $this->getJson("/loja/campanhas/{$id}")->json('clientes');
    expect(array_column($l, 'id'))->toBe([$this->bia, $this->ana])->and($l[1]['chamada_em'])->not->toBeNull()->and(DB::table('loja_chamadas')->where('campanha_id', $id)->count())->toBe(1);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('UC-VLOJ-523 · a lista do dia traz o motivo e o texto: aniversário, peça nova do tamanho, crédito e quem sumiu', function () {
    $gabi = ($this->cliente)('Gabi Fictícia', 1, ['nascimento' => now()->subYears(30)->toDateString()]);
    $helo = ($this->cliente)('Helô Fictícia', 1, ['balance' => 35.5]);
    ($this->comprou)($helo, $this->calca, 0, 10, 200);
    $nova = CaixaDaLoja::peca($this->biz, ['P/Azul', 'M/Azul'], 120, [$this->loja => 3.0], ['category_id' => $this->blusas]);
    $nome = (string) DB::table('products')->where('id', $nova->productId)->value('name');

    $l = array_column(($this->hoje)()['clientes'], null, 'id');
    expect(array_map(fn ($c) => $c['motivo'], $l))->toBe([$gabi => 'aniversario', $this->ana => 'novidade', $helo => 'credito', $this->bia => 'sumiu'])
        ->and($l[$this->ana]['porque'])->toBe("Chegou {$nome} no tamanho dela (M).")->and($l[$helo]['porque'])->toContain('35,50')
        ->and($l[$this->bia]['porque'])->toBe('Comprava sempre e não vem há 100 dias.')->and($l[$gabi]['texto'])->toStartWith('Oi, Gabi!');
    // Sem saldo do tamanho, a novidade não vale para ela.
    EstoqueFixture::setStock($nova, 1, $this->loja, 0);
    expect(array_column(($this->hoje)()['clientes'], 'id'))->not->toContain($this->ana);
});

it('UC-VLOJ-524 · quem foi chamada sai da lista do dia por 30 dias', function () {
    expect(array_column(($this->hoje)()['clientes'], 'id'))->toBe([$this->bia]);
    $this->postJson('/loja/campanhas/chamei', ['cliente' => $this->bia, 'motivo' => 'sumiu'])->assertOk();
    expect(($this->hoje)()['clientes'])->toBe([]);
    $this->travel(31)->days();
    expect(array_column(($this->hoje)()['clientes'], 'id'))->toContain($this->bia);
});

it('UC-VLOJ-525 · a vendedora chama e marca, mas não cria campanha; quem só vê os próprios clientes só recebe os próprios', function () {
    $id = ($this->criar)(['comprou_dias' => 365]);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->getJson("/loja/campanhas/{$id}")->assertOk()->assertJsonCount(2, 'clientes');
    $this->postJson('/loja/campanhas', ['nome' => 'x', 'texto' => 'y', 'filtro' => []])->assertForbidden();
    $this->postJson("/loja/campanhas/{$id}/excluir")->assertForbidden();

    $so = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.view_own'], $this->seededTenant());
    DB::table('contacts')->where('id', $this->bia)->update(['created_by' => $so->id]);
    CaixaDaLoja::entrar($this, $so);
    expect(array_column($this->getJson("/loja/campanhas/{$id}")->json('clientes'), 'id'))->toBe([$this->bia]);
    $this->postJson('/loja/campanhas/chamei', ['cliente' => $this->ana, 'campanha' => $id])->assertNotFound();
});

it('UC-VLOJ-526 · [T0] desligada responde 404, e a vizinha não vê a campanha nem os clientes da outra', function () {
    $id = ($this->criar)(['comprou_dias' => 365]);
    $this->regras->definir($this->biz, 'campanhas_da_loja', false);
    $this->get('/loja/campanhas')->assertNotFound();
    $this->postJson('/loja/campanhas/previa', ['filtro' => []])->assertNotFound();

    $this->regras->definir((int) $this->vizinha->id, 'campanhas_da_loja', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['customer.view', 'customer.update', 'access_all_locations'], $this->vizinha));
    $this->getJson("/loja/campanhas/{$id}")->assertNotFound();
    $this->postJson("/loja/campanhas/{$id}/excluir")->assertNotFound();
    $this->postJson('/loja/campanhas/chamei', ['cliente' => $this->ana])->assertNotFound();
    $this->postJson('/loja/campanhas/previa', ['filtro' => ['categoria' => $this->blusas]])->assertStatus(422);
    $ids = [$this->ana, $this->bia];
    expect(array_intersect(array_column(($this->hoje)()['clientes'], 'id'), $ids))->toBe([]);
});
