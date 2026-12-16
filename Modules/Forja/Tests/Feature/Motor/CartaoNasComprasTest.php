<?php

declare(strict_types=1);

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Http\Controllers\Purchase\CartoesDoGerenteDasComprasController;
use App\Services\Purchase\PedidosAtrasados;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Compras\Http\Controllers\ComprasController;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

uses(Tests\TestCase::class);

/**
 * Onda E parte 3 — "telas da gráfica no ar", compras e estoque: as telas de compra mostram o que o gerente
 * aponta, pelo contrato do núcleo `App\Contracts\Motor\CartoesDoTrabalho` (origens `pedido_compra` e
 * `estoque_minimo`):
 *
 *  - lista de pedidos de compra: `GET /purchase-order/cartoes-do-gerente` — "cobrar o fornecedor" dos pedidos
 *    atrasados (a régua de `PedidosAtrasados`, a mesma da `CompraAtrasadaFonte`);
 *  - requisições (necessidade de compra): `GET /purchase-requisition/cartoes-do-gerente` — "repor estoque";
 *  - cockpit do módulo Compras: `GET /compras/cartoes-do-gerente` — os dois juntos.
 *
 * Passo 2 igual ao das outras telas do trabalho: o cartão completo vem do motor
 * (`GET /forja/motor/cartoes-do-trabalho`) e a decisão vai pelo `POST /forja/motor/{id}/decidir`.
 *
 * Empresas 98 e 99 (nunca a 1 nem a 4). O pedido 52 da empresa 99 está atrasado como o 50 da 98, e um cartão
 * da 99 aponta o pedido 50 de propósito (ADR 0093 Tier 0). Tabelas de origem sintéticas com as colunas lidas;
 * as do motor pelas próprias migrations. Só roda no sqlite :memory:. Segunda, 14/12/2026.
 *
 * @covers-us US-FORJA-014
 */
function cncMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        require $dir.'2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
    ];
}

function cncDerrubar(): void
{
    foreach (array_reverse(cncMigrations()) as $m) {
        $m->down();
    }
    foreach (['transactions', 'purchase_lines'] as $t) {
        Schema::dropIfExists($t);
    }
}

function cncMontar(): void
{
    cncDerrubar();
    foreach (cncMigrations() as $m) {
        $m->up();
    }
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type', 20);
        $t->string('status', 20)->default('ordered');
        $t->string('ref_no')->nullable();
        $t->unsignedInteger('contact_id')->nullable();
        $t->dateTime('delivery_date')->nullable();
    });
    Schema::create('purchase_lines', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('transaction_id');
        $t->decimal('quantity', 22, 4)->default(0);
        $t->decimal('po_quantity_purchased', 22, 4)->default(0);
    });

    // Empresa 98: o 50 atrasado (entrega 10/12, falta item); o 51 com entrega amanhã; o 53 atrasado mas
    // já todo recebido (só o status ficou para trás); o 54 concluído; o 55 sem data prometida; o 56 é
    // uma compra, não pedido. Empresa 99: o 52 atrasado.
    DB::table('transactions')->insert([
        ['id' => 50, 'business_id' => 98, 'type' => 'purchase_order', 'status' => 'partial', 'ref_no' => 'PC-50', 'contact_id' => 10, 'delivery_date' => '2026-12-10 00:00:00'],
        ['id' => 51, 'business_id' => 98, 'type' => 'purchase_order', 'status' => 'ordered', 'ref_no' => 'PC-51', 'contact_id' => 10, 'delivery_date' => '2026-12-15 00:00:00'],
        ['id' => 52, 'business_id' => 99, 'type' => 'purchase_order', 'status' => 'ordered', 'ref_no' => 'PC-52', 'contact_id' => 20, 'delivery_date' => '2026-12-09 00:00:00'],
        ['id' => 53, 'business_id' => 98, 'type' => 'purchase_order', 'status' => 'ordered', 'ref_no' => 'PC-53', 'contact_id' => 10, 'delivery_date' => '2026-12-01 00:00:00'],
        ['id' => 54, 'business_id' => 98, 'type' => 'purchase_order', 'status' => 'completed', 'ref_no' => 'PC-54', 'contact_id' => 10, 'delivery_date' => '2026-12-01 00:00:00'],
        ['id' => 55, 'business_id' => 98, 'type' => 'purchase_order', 'status' => 'ordered', 'ref_no' => 'PC-55', 'contact_id' => 10, 'delivery_date' => null],
        ['id' => 56, 'business_id' => 98, 'type' => 'purchase', 'status' => 'ordered', 'ref_no' => 'C-56', 'contact_id' => 10, 'delivery_date' => '2026-12-01 00:00:00'],
    ]);
    DB::table('purchase_lines')->insert([
        ['transaction_id' => 50, 'quantity' => 10, 'po_quantity_purchased' => 4],
        ['transaction_id' => 51, 'quantity' => 5, 'po_quantity_purchased' => 0],
        ['transaction_id' => 52, 'quantity' => 3, 'po_quantity_purchased' => 0],
        ['transaction_id' => 53, 'quantity' => 2, 'po_quantity_purchased' => 2],
        ['transaction_id' => 54, 'quantity' => 2, 'po_quantity_purchased' => 0],
        ['transaction_id' => 55, 'quantity' => 2, 'po_quantity_purchased' => 0],
        ['transaction_id' => 56, 'quantity' => 2, 'po_quantity_purchased' => 0],
    ]);
}

/** @param  array<string, mixed>  $extra */
function cncTarefa(int $biz, string $acao, string $chave, array $explicacao, array $extra = []): Tarefa
{
    // chave única (empresa, ciclo, ação, chave): cada tarefa do teste num dia diferente
    static $dia = 0;
    $dia++;

    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => Carbon::parse('2026-11-01')->addDays($dia)->toDateString(),
        'objetivo'     => 'entrega',
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => $chave,
        'titulo'       => 'Cartão '.$acao.' '.$chave.' da empresa '.$biz,
        'explicacao'   => $explicacao,
        'rs_em_jogo'   => 100.0,
        'chance'       => 0.5,
        'urgencia'     => 1.2,
        'minutos_dono' => 5,
        'risco'        => 0.05,
        'pontuacao'    => 50.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

/** "Cobrar o fornecedor" de um pedido atrasado, como a `CompraAtrasadaFonte` grava. */
function cncPedido(int $biz, int $pedido, array $extra = []): Tarefa
{
    return cncTarefa($biz, 'cobrar_fornecedor_atraso', 'pedido_compra:'.$pedido, [
        'origem' => 'pedido_compra', 'pedido_id' => $pedido, 'numero' => 'PC-'.$pedido, 'status' => 'partial',
        'fornecedor_id' => 10, 'fornecedor' => 'Papelaria Fornecedora', 'prometido_para' => '2026-12-10',
        'dias_atraso' => 4, 'dias_minimo' => 1, 'valor_pendente' => 60.0, 'itens' => [], 'itens_total' => 2,
    ], $extra);
}

/** "Repor estoque" da empresa, como a `EstoqueMinimoFonte` grava (chave `empresa`). */
function cncEstoque(int $biz, array $extra = []): Tarefa
{
    return cncTarefa($biz, 'repor_estoque', 'empresa', [
        'itens' => [], 'listados' => 3, 'abaixo_total' => 3, 'zerados' => 1, 'soma_em_falta' => 90.0, 'teto' => 20000.0,
    ], $extra);
}

/**
 * Usuário de mentira (o Spatie não existe no sqlite deste teste): papéis do motor e permissões das telas.
 *
 * @param  list<string>  $papeis
 * @param  list<string>  $permissoes
 */
function cncUsuario(array $papeis, array $permissoes = ['purchase_order.view_all', 'purchase_requisition.view_all', 'compras.view']): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        /** @var list<string> */
        public array $permissoes = [];

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return in_array($abilities, $this->permissoes, true);
        }
    };
    $u->papeis = $papeis;
    $u->permissoes = $permissoes;
    $u->setAttribute('id', 7);

    return $u;
}

function cncDono(int $biz = 98): Autenticavel
{
    return cncUsuario(['Admin#'.$biz]);
}

/** @param  array<string, mixed>  $dados */
function cncReq(string $uri, array $dados, int $biz, Autenticavel $user): Request
{
    $req = Request::create($uri, 'GET', $dados);
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $user);

    return $req;
}

/** Roda a chamada e devolve o JSON, ou o código do abort. */
function cncChamar(callable $chamada): array|int
{
    try {
        /** @var JsonResponse $r */
        $r = $chamada();

        return (array) $r->getData(true);
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }
}

/** `GET /purchase-order/cartoes-do-gerente`. */
function cncDosPedidos(?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cncReq('/purchase-order/cartoes-do-gerente', [], $biz, $user ?? cncDono($biz));

    return cncChamar(fn () => app(CartoesDoGerenteDasComprasController::class)->pedidos($req, app(CartoesDoTrabalho::class), app(PedidosAtrasados::class)));
}

/** `GET /purchase-requisition/cartoes-do-gerente`. */
function cncDoEstoque(?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cncReq('/purchase-requisition/cartoes-do-gerente', [], $biz, $user ?? cncDono($biz));

    return cncChamar(fn () => app(CartoesDoGerenteDasComprasController::class)->estoque($req, app(CartoesDoTrabalho::class)));
}

/** `GET /compras/cartoes-do-gerente`. */
function cncDoCockpit(?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cncReq('/compras/cartoes-do-gerente', [], $biz, $user ?? cncDono($biz));

    return cncChamar(fn () => app(ComprasController::class)->cartoesDoGerente($req, app(CartoesDoTrabalho::class), app(PedidosAtrasados::class)));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config(['projectmgmt.motor.envio_cliente' => false]);
    cncMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        cncDerrubar();
    }
});

it('UC-PEDC-12 · a régua do atraso é a do cartão do gerente: entrega prometida até ontem, pedido aberto e item faltando', function () {
    $hoje = Carbon::parse('2026-12-14');

    // Só o 50 é atrasado na empresa 98: o 51 vence amanhã, o 53 já chegou inteiro, o 54 está concluído,
    // o 55 não tem data, o 56 é compra. O 52 é atrasado, mas da empresa 99.
    expect(app(PedidosAtrasados::class)->ids(98, $hoje))->toBe([50])
        ->and(app(PedidosAtrasados::class)->ids(99, $hoje))->toBe([52])
        ->and(app(PedidosAtrasados::class)->ids(0, $hoje))->toBe([]);

    // A linha da lista: os mesmos critérios, com os dias de atraso.
    expect(PedidosAtrasados::diasDeAtraso('2026-12-10 00:00:00', 'partial', 6.0, $hoje))->toBe(4)
        ->and(PedidosAtrasados::diasDeAtraso('2026-12-13', 'ordered', 1.0, $hoje))->toBe(1)
        ->and(PedidosAtrasados::diasDeAtraso('2026-12-14', 'ordered', 1.0, $hoje))->toBeNull()  // vence hoje: ainda no prazo
        ->and(PedidosAtrasados::diasDeAtraso('2026-12-10', 'completed', 1.0, $hoje))->toBeNull()
        ->and(PedidosAtrasados::diasDeAtraso('2026-12-10', 'ordered', 0.0, $hoje))->toBeNull()   // nada falta
        ->and(PedidosAtrasados::diasDeAtraso(null, 'ordered', 1.0, $hoje))->toBeNull();
});

it('UC-PEDC-13 · na lista de pedidos o dono vê o cartão "cobrar o fornecedor" do pedido atrasado, e o motor entrega o cartão completo', function () {
    $cobrar = cncPedido(98, 50);
    cncPedido(98, 51); // cartão velho de um pedido que não está mais atrasado: a tela não pede
    cncEstoque(98);    // outra tela

    $lista = cncDosPedidos();
    expect(array_column($lista['cartoes'], 'id'))->toBe([$cobrar->id]);
    $c = $lista['cartoes'][0];
    expect($c['origem'])->toBe('pedido_compra')
        ->and($c['ref_id'])->toBe(50)
        ->and($c['proposta'])->toBe('Cobrar o fornecedor da entrega')
        ->and($c['motivo'])->toBe('Atrasado há 4 dias, prometido para 10/12, 2 itens por entregar')
        ->and($c['estado'])->toBe('proposta')
        ->and($c['url'])->toBe('/forja/motor?ver=tudo&cartao='.$cobrar->id);

    // Passo 2: o motor devolve o cartão inteiro para decidir ali mesmo (revisão interna, sem mensagem).
    $req = cncReq('/forja/motor/cartoes-do-trabalho', ['ids' => [$cobrar->id]], 98, cncDono());
    $m = cncChamar(fn () => app(MotorController::class)->cartoesDoTrabalho($req));
    expect(array_column($m['cartoes'], 'id'))->toBe([$cobrar->id])
        ->and($m['cartoes'][0]['acao'])->toBe('cobrar_fornecedor_atraso')
        ->and($m['cartoes'][0]['status'])->toBe('proposta')
        ->and($m['cartoes'][0]['mensagem'])->toBeNull();
});

it('UC-PEDC-14 · quem não é dono não vê cartão; sem permissão de pedido de compra, 403; outra empresa não aparece', function () {
    $nosso = cncPedido(98, 50);
    cncPedido(99, 52);
    // Cartão forjado da 99 apontando o pedido 50 da 98: nunca aparece para a 98.
    cncPedido(99, 50, ['explicacao' => ['origem' => 'pedido_compra', 'pedido_id' => 50, 'dias_atraso' => 9]]);

    expect(cncDosPedidos(cncUsuario([], ['purchase_order.view_all']))['cartoes'])->toBe([])   // comprador, não dono
        ->and(cncDosPedidos(cncUsuario(['Admin#98'], [])))->toBe(403)                          // dono sem a permissão da tela
        ->and(cncDosPedidos(cncUsuario(['Admin#98'], ['purchase_order.view_own']))['cartoes'][0]['id'])->toBe($nosso->id)
        ->and(array_column(cncDosPedidos()['cartoes'], 'id'))->toBe([$nosso->id]);

    $daOutra = cncDosPedidos(cncDono(99), 99);
    expect(array_column($daOutra['cartoes'], 'ref_id'))->toBe([52]);
    // O dono da 98 com a sessão da 99 não vê nada (o papel é por empresa).
    expect(cncDosPedidos(cncDono(98), 99)['cartoes'])->toBe([]);
});

it('UC-REQC-09 · nas requisições o dono vê o cartão "repor estoque" da própria empresa, e só ele', function () {
    $repor = cncEstoque(98);
    cncEstoque(99);
    // Outra ação que também grava a chave `empresa`: não é do estoque e não aparece aqui.
    cncTarefa(98, 'vendas_abaixo_meta', 'empresa', ['meta' => 1]);

    $lista = cncDoEstoque();
    expect(array_column($lista['cartoes'], 'id'))->toBe([$repor->id]);
    $c = $lista['cartoes'][0];
    expect($c['origem'])->toBe('estoque_minimo')
        ->and($c['ref_id'])->toBe(98)
        ->and($c['proposta'])->toBe('Fazer o rascunho de compra dos itens que faltam')
        ->and($c['motivo'])->toBe('3 itens abaixo do mínimo, 1 zerado');

    expect(cncDoEstoque(cncUsuario([], ['purchase_requisition.view_all']))['cartoes'])->toBe([])
        ->and(cncDoEstoque(cncUsuario(['Admin#98'], ['purchase_order.view_all'])))->toBe(403)
        ->and(cncDoEstoque(cncDono(98), 99)['cartoes'])->toBe([]);

    // Pelo contrato direto: a origem do estoque só aceita a própria empresa como id.
    expect(app(CartoesDoTrabalho::class)->cartoes(98, cncDono(), 'estoque_minimo', 99))->toBe([])
        ->and(array_column(app(CartoesDoTrabalho::class)->cartoes(98, cncDono(), 'estoque_minimo', 98), 'id'))->toBe([$repor->id]);
});

it('UC-CMP-14 · no cockpit de Compras o dono vê o estoque mínimo e os pedidos atrasados juntos, propostas antes das aprovadas', function () {
    $repor = cncEstoque(98, ['status' => Tarefa::APROVADA, 'decidida_em' => Carbon::parse('2026-12-13 10:00:00')]);
    $cobrar = cncPedido(98, 50);
    cncPedido(99, 52);

    $lista = cncDoCockpit();
    expect(array_column($lista['cartoes'], 'id'))->toBe([$cobrar->id, $repor->id])
        ->and(array_column($lista['cartoes'], 'origem'))->toBe(['pedido_compra', 'estoque_minimo'])
        ->and($lista['cartoes'][1]['estado'])->toBe('aprovada');

    expect(cncDoCockpit(cncUsuario(['Admin#98'], ['purchase_order.view_all'])))->toBe(403) // sem compras.view
        ->and(cncDoCockpit(cncUsuario([], ['compras.view']))['cartoes'])->toBe([])
        ->and(array_column(cncDoCockpit(cncDono(99), 99)['cartoes'], 'ref_id'))->toBe([52]);
});
