<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\Services\Jana\CompraNovaDaJana;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\RascunhoDeCompraAcao;

uses(Tests\TestCase::class);

/**
 * Etapa 5 da tela única da Jana ("o sim que executa", RUNBOOK-tela-unica): o pedido de compra.
 * Com a chave `janaSimPedidoCompra` ligada na empresa e o sim do dono no cartão de `repor_estoque`,
 * a requisição dá lugar a um RASCUNHO de pedido por fornecedor (o da última compra do item), só com
 * produto e quantidade. Regra mestre de valor e estoque: a Jana não grava preço, total, linha de
 * compra nem estoque; o pedido só nasce no Salvar da tela de Compras.
 *
 * GrowthBook é dublê. Empresas fictícias 98 e 99 (ADR 0358; nunca a 1 nem a 4). Era-sqlite:
 * tabelas sintéticas, só na lane sqlite (ci-sqlite-pest.list).
 *
 * @covers-us US-FORJA-014
 */
function pcMigrations(): array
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

function pcDerrubar(): void
{
    foreach (array_reverse(pcMigrations()) as $m) {
        $m->down();
    }
    foreach (['business', 'contacts', 'transactions', 'purchase_lines', 'products', 'variation_location_details', 'jana_acao_aprovacoes', 'jana_rascunhos'] as $t) {
        Schema::dropIfExists($t);
    }
}

function pcMontar(): void
{
    pcDerrubar();
    foreach (pcMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', fn ($t) => [$t->increments('id'), $t->string('name')]);
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type')->default('supplier');
        $t->string('name');
        $t->string('supplier_business_name')->nullable();
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('location_id')->nullable();
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('type');
        $t->string('status');
        $t->string('ref_no')->nullable();
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date')->nullable();
        $t->text('additional_notes')->nullable();
        $t->unsignedInteger('created_by')->nullable();
        $t->timestamps();
    });
    Schema::create('purchase_lines', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->decimal('quantity', 14, 4);
        $t->decimal('quantity_returned', 14, 4)->default(0);
        $t->decimal('purchase_price', 14, 4)->default(0);
        $t->decimal('purchase_price_inc_tax', 14, 4)->default(0);
        $t->decimal('item_tax', 14, 4)->default(0);
        $t->unsignedInteger('tax_id')->nullable();
        $t->timestamps();
    });
    Schema::create('products', fn ($t) => [$t->increments('id'), $t->unsignedInteger('business_id'), $t->string('name'), $t->decimal('alert_quantity', 14, 4)->nullable()]);
    Schema::create('variation_location_details', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->unsignedInteger('location_id');
        $t->decimal('qty_available', 14, 4)->default(0);
    });
    Schema::create('jana_acao_aprovacoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('acao_key', 64);
        $t->string('status', 16)->default('aprovada');
        $t->text('previa');
        $t->json('contexto')->nullable();
        $t->timestamp('aprovada_em')->nullable();
        $t->timestamps();
    });
    // As colunas da migration 2026_12_19_100000, sem a FK para business (no sqlite a FK não ajuda).
    Schema::create('jana_rascunhos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('tipo', 40);
        $t->unsignedBigInteger('registro_id');
        $t->json('campos');
        $t->string('motivo', 280)->nullable();
        $t->string('estado', 12)->default('aberto');
        $t->timestamps();
    });
}

/** Dublê do GrowthBook: `janaSimPedidoCompra` liga só nas empresas listadas. */
function pcChave(array $empresas): void
{
    app()->instance(FeatureFlagService::class, new class($empresas) extends FeatureFlagService
    {
        public function __construct(private array $empresas) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === RascunhoDeCompraAcao::CHAVE && in_array((int) ($attrs['business_id'] ?? 0), $this->empresas, true);
        }
    });
}

/**
 * Empresa com três itens abaixo do mínimo: lona (última compra do fornecedor A), tinta (do fornecedor B) e
 * cola (nunca comprada). E a tarefa de reposição do motor com os três.
 */
function pcCenario(int $biz): Tarefa
{
    $base = $biz * 100;
    DB::table('contacts')->insert([
        ['id' => $base + 1, 'business_id' => $biz, 'type' => 'supplier', 'name' => 'Lonas Fictícias '.$biz, 'supplier_business_name' => null, 'mobile' => null, 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => $base + 2, 'business_id' => $biz, 'type' => 'supplier', 'name' => 'Tintas Fictícias '.$biz, 'supplier_business_name' => null, 'mobile' => null, 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('products')->insert([
        ['id' => $base + 11, 'business_id' => $biz, 'name' => 'Lona 440g', 'alert_quantity' => 10],
        ['id' => $base + 12, 'business_id' => $biz, 'name' => 'Tinta ciano', 'alert_quantity' => 5],
        ['id' => $base + 13, 'business_id' => $biz, 'name' => 'Cola', 'alert_quantity' => 4],
    ]);
    DB::table('variation_location_details')->insert([
        ['id' => $base + 21, 'product_id' => $base + 11, 'variation_id' => $base + 31, 'location_id' => 1, 'qty_available' => 2.5],
        ['id' => $base + 22, 'product_id' => $base + 12, 'variation_id' => $base + 32, 'location_id' => 1, 'qty_available' => 1],
        ['id' => $base + 23, 'product_id' => $base + 13, 'variation_id' => $base + 33, 'location_id' => 1, 'qty_available' => 0],
    ]);
    foreach ([[$base + 1, $base + 11, $base + 31, 37.5], [$base + 2, $base + 12, $base + 32, 80.0]] as [$fornecedor, $produto, $variacao, $preco]) {
        $compra = DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => 1, 'contact_id' => $fornecedor, 'type' => 'purchase', 'status' => 'received', 'final_total' => $preco, 'transaction_date' => '2026-11-02 10:00:00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $produto, 'variation_id' => $variacao, 'quantity' => 1, 'purchase_price' => $preco, 'purchase_price_inc_tax' => $preco, 'created_at' => now(), 'updated_at' => now()]);
    }
    $itens = [];
    foreach ([[21, 11, 31, 'Lona 440g', 2.5, 10], [22, 12, 32, 'Tinta ciano', 1, 5], [23, 13, 33, 'Cola', 0, 4]] as [$vld, $p, $v, $nome, $saldo, $min]) {
        $itens[] = ['vld_id' => $base + $vld, 'variation_id' => $base + $v, 'product_id' => $base + $p, 'location_id' => 1, 'produto' => $nome, 'saldo' => $saldo, 'minimo' => $min];
    }

    return Tarefa::query()->create([
        'business_id' => $biz, 'ciclo_data' => '2026-12-14', 'objetivo' => 'entrega', 'acao_tipo' => 'repor_estoque',
        'acao_chave' => 'repor_estoque:teste', 'chave' => 'empresa', 'titulo' => 'Repor estoque', 'explicacao' => ['itens' => $itens],
        'rs_em_jogo' => 0, 'chance' => 0.5, 'urgencia' => 1.0, 'minutos_dono' => 3, 'risco' => 0.1, 'pontuacao' => 150.0,
        'grupo' => Tarefa::GRUPO_TRATADO, 'aviso' => 'lista', 'status' => Tarefa::PROPOSTA,
    ]);
}

/** O sim do dono (recibo em jana_acao_aprovacoes, como o DecisaoDoDono grava), ou o de um degrau "faz e me avisa". */
function pcAprovar(Tarefa $t, ?int $degrau = null): Tarefa
{
    $contexto = ['tarefa_id' => $t->id, 'chave' => $t->chave] + ($degrau !== null ? ['aprovador' => 'degrau:'.$degrau] : []);
    $recibo = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => $t->business_id, 'user_id' => 7, 'acao_key' => 'forja_motor.repor_estoque', 'status' => 'aprovada',
        'previa' => $t->titulo, 'contexto' => json_encode($contexto), 'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    Tarefa::query()->whereKey($t->id)->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7, 'aprovacao_id' => $recibo]);

    return $t->refresh();
}

function pcRodar(int $biz, Tarefa $t): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->executar($biz, $t->refresh(), 7));
}

/** O que a Jana poderia ter gravado de valor ou estoque: linhas de compra, transações e saldos. */
function pcValorEEstoque(): array
{
    return [
        'transactions'   => DB::table('transactions')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'purchase_lines' => DB::table('purchase_lines')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'saldos'         => DB::table('variation_location_details')->orderBy('id')->pluck('qty_available', 'id')->all(),
    ];
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('roda na lane sqlite (ci-sqlite-pest.list): tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config(['projectmgmt.motor.envio_cliente' => false, 'projectmgmt.motor.envio_por_regra' => true, 'projectmgmt.motor.desfazer_minutos' => 0]);
    pcMontar();
    pcChave([]);
    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Teste'], ['id' => 99, 'name' => 'Gráfica Outra']]);
});

afterEach(function () {
    Carbon::setTestNow();
    app()->forgetInstance(FeatureFlagService::class);
    if (config('database.default') === 'sqlite') {
        pcDerrubar();
    }
});

it('UC-MOTOR-495 · chave desligada: o sim do dono grava a requisição de compra como antes, e nenhum rascunho de pedido', function () {
    $t = pcAprovar(pcCenario(98));
    $cartao = app(ExecutorDeAcoes::class)->acao('repor_estoque')->preparar(98, $t);

    $r = pcRodar(98, $t);

    $req = DB::table('transactions')->where('business_id', 98)->where('type', 'purchase_requisition')->get();
    expect($cartao['mensagem'])->toContain('requisição de compra, sem fornecedor')
        ->and($r['status'])->toBe('rascunho_criado')
        ->and($r)->toHaveKey('requisicoes')->not->toHaveKey('pedidos')
        ->and($req)->toHaveCount(1)
        ->and($req[0]->additional_notes)->toBe(RascunhoDeCompraAcao::marca($t->id))
        ->and(DB::table('purchase_lines')->where('transaction_id', $req[0]->id)->count())->toBe(3)
        ->and(DB::table('jana_rascunhos')->count())->toBe(0);
});

it('UC-MOTOR-496 [T0] · chave ligada: o sim vira um rascunho de pedido por fornecedor, sem preço, sem linha de compra e sem mexer no estoque', function () {
    pcChave([98]);
    $t = pcAprovar(pcCenario(98));
    // A tinta voltou ao mínimo depois do sim: o saldo é relido no envio e ela sai.
    DB::table('variation_location_details')->where('id', 9822)->update(['qty_available' => 6]);
    $antes = pcValorEEstoque();

    $r = pcRodar(98, $t);
    $segunda = pcRodar(98, $t);

    $rascunhos = DB::table('jana_rascunhos')->orderBy('id')->get();
    $campos = $rascunhos->map(fn ($x) => json_decode($x->campos, true)[0])->all();
    expect($r['status'])->toBe('rascunho_criado')
        ->and($r['pedidos'])->toBe($rascunhos->pluck('id')->map(fn ($id) => (int) $id)->all())
        ->and($segunda['status'])->toBe('ja_executada')
        // Um por fornecedor: a cola nunca comprada fica sem fornecedor (a pessoa escolhe na tela); a lona, com o da última compra.
        // toEqual: a quantidade volta do JSON do rascunho como 4 (int), não 4.0 — o valor é o mesmo.
        ->and($campos)->toEqual([
            ['campo' => 'compra', 'fornecedor_id' => 0, 'itens' => [['product_id' => 9813, 'quantidade' => 4.0]]],
            ['campo' => 'compra', 'fornecedor_id' => 9801, 'itens' => [['product_id' => 9811, 'quantidade' => 8.0]]],
        ])
        ->and($rascunhos->pluck('business_id')->unique()->all())->toBe([98])
        ->and($rascunhos->pluck('user_id')->unique()->all())->toBe([7])
        ->and($rascunhos->pluck('registro_id')->unique()->all())->toBe([$t->id])
        ->and($rascunhos->pluck('motivo')->unique()->all())->toBe([RascunhoDeCompraAcao::marca($t->id)])
        // Regra mestre: nenhum valor no rascunho, e nada de valor ou estoque gravado pela Jana.
        ->and(json_encode($campos))->not->toContain('preco')->not->toContain('purchase_price')->not->toContain('total')
        ->and(pcValorEEstoque())->toBe($antes)
        ->and(DB::table('transactions')->where('type', 'purchase_requisition')->count())->toBe(0);

    // O rascunho abre para quem disse sim, nesta empresa, e o Salvar o fecha.
    expect(app(CompraNovaDaJana::class)->doMotor(98, RascunhoDeCompraAcao::marca($t->id)))->toBe($r['pedidos']);
});

it('UC-MOTOR-497 [T0] · a empresa 99 não vê nada da 98: chave, rascunho e itens ficam na empresa de cada um', function () {
    pcChave([98]);
    $t98 = pcAprovar(pcCenario(98));
    $t99 = pcAprovar(pcCenario(99));

    $r98 = pcRodar(98, $t98);
    $r99 = pcRodar(99, $t99);
    $id98 = $r98['pedidos'][0];

    // Na 99 a chave está desligada: segue a requisição dela, com os produtos dela.
    expect($r99)->toHaveKey('requisicoes')->not->toHaveKey('pedidos')
        ->and(DB::table('transactions')->where('type', 'purchase_requisition')->pluck('business_id')->all())->toBe([99])
        ->and(DB::table('jana_rascunhos')->where('business_id', 99)->count())->toBe(0)
        // O rascunho da 98 não abre na 99, nem para outra pessoa da 98.
        ->and(app(CompraNovaDaJana::class)->paraTela(99, 7, $id98))->toBeNull()
        ->and(app(CompraNovaDaJana::class)->paraTela(98, 8, $id98))->toBeNull()
        ->and(app(CompraNovaDaJana::class)->doMotor(99, RascunhoDeCompraAcao::marca($t98->id)))->toBe([])
        ->and(DB::table('jana_rascunhos')->pluck('campos')->implode(' '))->not->toContain('99');
});

it('UC-MOTOR-498 · o "faz e me avisa" não abre pedido mesmo com a chave ligada: segue a requisição', function () {
    pcChave([98]);
    $t = pcCenario(98);
    $degrau = DB::table('forja_motor_degraus')->insertGetId(['business_id' => 98, 'acao' => 'repor_estoque', 'degrau' => Degrau::AVISA, 'created_at' => now(), 'updated_at' => now()]);

    $r = pcRodar(98, pcAprovar($t, (int) $degrau));

    expect($r['status'])->toBe('rascunho_criado')
        ->and($r)->toHaveKey('requisicoes')->not->toHaveKey('pedidos')
        ->and(DB::table('jana_rascunhos')->count())->toBe(0);
});
