<?php

declare(strict_types=1);
// Cobre UC-VLOJ-231 a UC-VLOJ-234 (lista da vez das vendedoras, motivo de não venda e conversão).

use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->travelTo(now()->setTime(12, 0)); // a fila zera por dia: rodar na virada da meia-noite quebrava o teste
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-VEZ-'.uniqid());
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-VEZB-'.uniqid());
    [$this->ana, $this->bia, $this->caren] = array_map(function (string $n) use ($empresa) {
        $u = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
        $u->forceFill(['first_name' => $n, 'last_name' => null, 'surname' => null])->save();

        return $u;
    }, ['Ana', 'Bia', 'Caren']);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'essentials.access_sales_target'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'lista_da_vez', true);
    CaixaDaLoja::entrar($this, $this->ana);
    $this->mover = fn (string $acao, $quem, array $mais = []) => $this->postJson("/loja/lista-da-vez/{$acao}", $mais + ['loja' => $this->loja, 'user_id' => (int) $quem->id]);
    $this->ordem = fn (): array => collect($this->postJson('/loja/lista-da-vez/entrar', ['loja' => $this->loja, 'user_id' => (int) $this->ana->id])->json('fila'))
        ->map(fn ($v) => $v['nome'].':'.$v['situacao'])->all();
    $this->todas = function () {
        foreach ([$this->ana, $this->bia, $this->caren] as $u) {
            ($this->mover)('entrar', $u)->assertOk();
        }
    };
});

it('UC-VLOJ-231 · a fila anda: atende a primeira, quem termina vai para o fim, pausa sai da vez e volta por último', function () {
    ($this->todas)();
    expect(($this->ordem)())->toBe(['Ana:fila', 'Bia:fila', 'Caren:fila']); // entrar de novo não muda o lugar
    ($this->mover)('atender', $this->bia)->assertUnprocessable()->assertJsonPath('message', 'Não é a vez dela. Se a cliente pediu por esta vendedora, marque "a cliente pediu".');
    ($this->mover)('atender', $this->ana)->assertOk();
    ($this->mover)('sair', $this->ana)->assertUnprocessable();
    ($this->mover)('atender', $this->bia)->assertOk(); // com a Ana atendendo, a vez é da Bia
    ($this->mover)('terminar', $this->ana, ['vendeu' => false, 'motivo' => 'olhando'])->assertOk();
    expect(($this->ordem)())->toBe(['Bia:atendendo', 'Caren:fila', 'Ana:fila']);
    ($this->mover)('pausar', $this->caren)->assertOk();
    ($this->mover)('atender', $this->ana)->assertOk(); // a Caren pausou: a vez passou para a Ana
    ($this->mover)('entrar', $this->caren)->assertOk();
    ($this->mover)('terminar', $this->bia, ['vendeu' => false, 'motivo' => 'preco'])->assertOk();
    expect(($this->ordem)())->toBe(['Ana:atendendo', 'Caren:fila', 'Bia:fila']);
    // A cliente pediu a Bia: ela atende sem perder o lugar.
    ($this->mover)('atender', $this->bia, ['preferencia' => true])->assertOk();
    ($this->mover)('terminar', $this->bia, ['vendeu' => false, 'motivo' => 'outro', 'observacao' => 'volta amanhã'])->assertOk();
    ($this->mover)('sair', $this->caren)->assertOk();
    expect(($this->ordem)())->toBe(['Ana:atendendo', 'Bia:fila']);
    // No dia seguinte a fila começa vazia.
    $this->travel(1)->days();
    expect(collect(($this->mover)('entrar', $this->bia)->json('fila'))->pluck('nome')->all())->toBe(['Bia']);
});

it('UC-VLOJ-232 · termina ligado à venda: só de hoje, desta loja, e cada venda em um atendimento só', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->loja => 5.0, $this->lojaB => 5.0]);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($peca, 0, 1, 80)], 80, ['cash' => 80]);
    $deOutra = CaixaDaLoja::vender($this, $this->lojaB, $this->cliente, [CaixaDaLoja::linha($peca, 0, 1, 80)], 80, ['cash' => 80]);
    ($this->todas)();
    ($this->mover)('atender', $this->ana)->assertOk();
    ($this->mover)('terminar', $this->ana, ['vendeu' => false])->assertUnprocessable()->assertJsonPath('message', 'Diga por que não vendeu.');
    ($this->mover)('terminar', $this->ana, ['vendeu' => true, 'transaction_id' => $deOutra])->assertUnprocessable();
    $this->flushHeaders();
    $this->get('/loja/lista-da-vez?loja='.$this->loja)->assertInertia(fn ($p) => $p->component('Loja/ListaDaVez/Index')->where('vendas.0.id', $venda)->where('vendas.0.total', 80)->etc());
    ($this->mover)('terminar', $this->ana, ['vendeu' => true, 'transaction_id' => $venda])->assertOk();
    $a = DB::table('loja_atendimentos')->where('user_id', $this->ana->id)->first();
    expect([(int) $a->vendeu, (int) $a->transaction_id, $a->motivo])->toBe([1, $venda, null]);
    ($this->mover)('atender', $this->bia)->assertOk();
    ($this->mover)('terminar', $this->bia, ['vendeu' => true, 'transaction_id' => $venda])->assertUnprocessable();
    ($this->mover)('terminar', $this->bia, ['vendeu' => true])->assertOk(); // a venda ainda vai ser lançada
    ($this->mover)('terminar', $this->bia, ['vendeu' => true])->assertUnprocessable();
});

it('UC-VLOJ-233 · conversão, motivos e tamanho que faltou no período; a vendedora não vê o resultado das colegas', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'GG'], 80.0, [$this->loja => 0.0]);
    ($this->todas)();
    // Ana: 1 venda e 1 sem. Bia: 2 sem. São 4 atendimentos, 1 venda: 25%.
    foreach ([[$this->ana, ['vendeu' => true]], [$this->bia, ['vendeu' => false, 'motivo' => 'tamanho', 'product_id' => $peca->productId, 'tamanho' => 'GG']],
        [$this->ana, ['vendeu' => false, 'motivo' => 'tamanho', 'product_id' => $peca->productId, 'tamanho' => 'GG']], [$this->bia, ['vendeu' => false, 'motivo' => 'preco', 'product_id' => $peca->productId]]] as [$quem, $como]) {
        ($this->mover)('atender', $quem, ['preferencia' => true])->assertOk();
        ($this->mover)('terminar', $quem, $como)->assertOk();
    }
    ($this->mover)('atender', $this->caren, ['preferencia' => true])->assertOk(); // aberto: não conta
    $this->flushHeaders();
    $this->get('/loja/lista-da-vez?loja='.$this->loja)->assertInertia(fn ($p) => $p->where('resultado', null)->etc());
    CaixaDaLoja::entrar($this, $this->gerente);
    $r = $this->get('/loja/lista-da-vez?loja='.$this->loja)->assertOk()->viewData('page')['props']['resultado'];
    expect($r)->toMatchArray(['atendimentos' => 4, 'vendas' => 1, 'conversao' => 25])
        ->and($r['motivos'])->toEqual([['motivo' => 'tamanho', 'nome' => 'Não tinha o tamanho', 'vezes' => 2], ['motivo' => 'preco', 'nome' => 'Achou caro', 'vezes' => 1]])
        ->and(collect($r['vendedoras'])->pluck('conversao', 'nome')->all())->toEqual(['Ana' => 50, 'Bia' => 0])
        ->and($r['faltou'])->toHaveCount(1)->and($r['faltou'][0])->toMatchArray(['tamanho' => 'GG', 'vezes' => 2]);
    // Segundo caminho: vendas + motivos = atendimentos.
    expect($r['vendas'] + array_sum(array_column($r['motivos'], 'vezes')))->toBe($r['atendimentos']);
    $this->get('/loja/lista-da-vez?loja='.$this->loja.'&de=2020-01-01&ate=2020-01-31')->assertInertia(fn ($p) => $p->where('resultado.atendimentos', 0)->where('resultado.conversao', null)->etc());
    $this->getJson('/loja/lista-da-vez/pecas?term='.urlencode((string) DB::table('products')->where('id', $peca->productId)->value('name')))->assertOk()->assertJsonPath('0.tamanhos', ['P', 'GG']);
});

it('UC-VLOJ-234 · empresa vizinha, loja sem permissão e chave desligada', function () {
    $dela = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->vizinha);
    ($this->mover)('entrar', $dela)->assertUnprocessable(); // vendedora de outra empresa
    ($this->mover)('entrar', $this->ana, ['loja' => EstoqueFixture::locationId((int) $this->vizinha->id, '-VEZ-Z')])->assertUnprocessable();
    ($this->mover)('entrar', $this->ana)->assertOk();
    $menu = fn ($u) => array_column(app(MenuDaLoja::class)->itens($u), 'url');
    expect($menu($this->ana))->toContain('/loja/lista-da-vez');

    $this->regras->definir((int) $this->vizinha->id, 'lista_da_vez', true);
    CaixaDaLoja::entrar($this, $dela);
    $this->get('/loja/lista-da-vez?loja='.$this->loja)->assertOk()->assertInertia(fn ($p) => $p->where('fila', [])->etc())->assertDontSee('"nome":"Ana"', false);
    ($this->mover)('entrar', $dela)->assertUnprocessable();

    $so = $this->usuarioComPermissoes(['sell.create', 'location.'.$this->lojaB], $this->seededTenant());
    CaixaDaLoja::entrar($this, $so);
    ($this->mover)('entrar', $so)->assertUnprocessable(); // só pode usar a loja B

    $this->regras->definir($this->biz, 'lista_da_vez', false);
    CaixaDaLoja::entrar($this, $this->ana);
    $this->get('/loja/lista-da-vez')->assertNotFound();
    ($this->mover)('sair', $this->ana)->assertNotFound();
    expect($menu($this->ana))->toBe([]);
});
