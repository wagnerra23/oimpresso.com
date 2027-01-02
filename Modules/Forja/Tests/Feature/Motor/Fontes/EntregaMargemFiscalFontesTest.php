<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\RascunhoDeCompraAcao;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\CertificadoVencendoFonte;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;
use Modules\Forja\Services\Motor\Fontes\MargemOrcamentoFonte;
use Modules\Forja\Services\Motor\Fontes\MargemProdutoFonte;
use Modules\Forja\Services\Motor\Fontes\NfeRejeitadaFonte;
use Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte;

uses(Tests\TestCase::class);

/**
 * Fontes do motor de Entrega, Margem e Fiscal (ADR 0496): cada uma propõe no caso certo,
 * mede no banco e nunca enxerga dado de outra empresa — nem por join.
 *
 * Duas empresas (1 e 2 — nunca a 4, que é produção). Era-sqlite: tabelas de origem
 * sintéticas, só com as colunas que as fontes leem; as do motor pela própria migration.
 * O Quadro da Produção é trocado por um falso no container (como o teste do bloqueio).
 * Só roda no sqlite :memory:.
 */
const EMF_TABELAS = [
    'contacts', 'comvis_os', 'comvis_orcamentos', 'comvis_orcamento_itens', 'products', 'variations',
    'variation_location_details', 'business_locations', 'transactions', 'transaction_sell_lines',
    'nfe_certificados', 'nfe_emissoes', 'nfse_emissoes', 'business', 'estoque_enderecos', 'estoque_por_endereco', 'stock_reservations', 'purchase_lines',
];

/** @return list<object> migrations do motor, na ordem (a da fase 2 só se existir) */
function emfMotorMigrations(): array
{
    $saida = [];
    foreach (['2026_12_12_100000_create_forja_motor_tables.php', '2026_12_12_200000_motor_fase2_objetivos_e_resumo.php'] as $arq) {
        $caminho = base_path('Modules/Forja/Database/Migrations/'.$arq);
        if (is_file($caminho)) {
            $saida[] = require $caminho;
        }
    }

    return $saida;
}

function emfDerrubar(): void
{
    foreach (array_reverse(emfMotorMigrations()) as $m) {
        $m->down();
    }
    foreach (array_reverse(EMF_TABELAS) as $t) {
        Schema::dropIfExists($t);
    }
}

function emfMontarTabelas(): void
{
    emfDerrubar();
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero');
        $t->unsignedInteger('contato_id')->nullable();
        $t->string('status');
        $t->date('data_emissao');
        $t->decimal('subtotal', 15, 2)->default(0);
        $t->decimal('desconto', 15, 2)->default(0);
        $t->decimal('total', 15, 2)->default(0);
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('comvis_orcamento_itens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('orcamento_id');
        $t->decimal('subtotal', 15, 2)->default(0);
        $t->decimal('custo_previsto', 15, 2)->nullable();
        $t->decimal('custo_maquina_previsto', 15, 2)->nullable();
    });
    Schema::create('comvis_os', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('orcamento_id')->nullable();
        $t->string('numero');
        $t->string('status_etapa')->default('producao');
        $t->date('data_prazo')->nullable();
        $t->date('data_conclusao')->nullable();
        $t->decimal('valor_total', 15, 2)->default(0);
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('business_locations', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->boolean('enable_stock')->default(1);
        $t->decimal('alert_quantity', 22, 4)->nullable();
        $t->boolean('is_inactive')->default(0);
    });
    Schema::create('variations', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->string('name')->default('DUMMY');
        $t->string('sub_sku')->nullable();
        $t->decimal('default_purchase_price', 22, 4)->default(0);
        $t->decimal('default_sell_price', 22, 4)->default(0);
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('variation_location_details', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->unsignedInteger('location_id');
        $t->decimal('qty_available', 22, 4)->default(0);
    });
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('status');
        $t->unsignedInteger('contact_id')->nullable();
        $t->decimal('final_total', 22, 4)->default(0);
        $t->dateTime('transaction_date');
    });
    Schema::create('transaction_sell_lines', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->decimal('quantity', 22, 4);
        $t->decimal('quantity_returned', 22, 4)->default(0);
        $t->decimal('unit_price', 22, 4);
        $t->decimal('unit_price_inc_tax', 22, 4)->default(0);
        $t->unsignedInteger('parent_sell_line_id')->nullable();
    });
    Schema::create('nfe_certificados', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('cnpj_titular', 14)->nullable();
        $t->date('valido_ate');
        $t->boolean('ativo')->default(true);
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('nfe_emissoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id')->nullable();
        $t->string('modelo', 2);
        $t->string('serie', 3);
        $t->unsignedInteger('numero');
        $t->string('status');
        $t->string('cstat', 5)->nullable();
        $t->text('motivo')->nullable();
        $t->decimal('valor_total', 15, 2);
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('nfse_emissoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id')->nullable();
        $t->unsignedBigInteger('numero_rps')->nullable();
        $t->decimal('value_servico', 22, 4);
        $t->string('status');
        $t->text('error_msg')->nullable();
        $t->timestamps();
    });
    foreach (emfMotorMigrations() as $m) {
        $m->up();
    }

    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Gráfica Alfa'],
        ['id' => 11, 'business_id' => 1, 'name' => 'Loja Beta'],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra'],
    ]);
    DB::table('business_locations')->insert([
        ['id' => 1, 'business_id' => 1, 'name' => 'Matriz 1'],
        ['id' => 2, 'business_id' => 2, 'name' => 'Matriz 2'],
    ]);
}

function emfCtx(int $biz, float $fat30 = 100000.0): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-12'), (array) config('projectmgmt.motor', []), null, $fat30);
}

/** @return array<string, Candidata> por chave */
function emfPorChave(array $candidatas): array
{
    $saida = [];
    foreach ($candidatas as $c) {
        $saida[$c->chave] = $c;
    }

    return $saida;
}

function emfTarefa(int $biz, string $acao, array $explicacao, float $rs, string $data = '2026-12-12'): Tarefa
{
    return new Tarefa(['business_id' => $biz, 'ciclo_data' => $data, 'acao_tipo' => $acao, 'explicacao' => $explicacao, 'rs_em_jogo' => $rs]);
}

/** Cartão do Quadro da Produção como `QuadroDaProducao::cartoes` devolve (só os campos lidos). */
function emfCartao(string $tipo, int $osId, ?string $cliente, string $prazo, ?string $atraso): array
{
    return ['chave' => $tipo.':'.$osId, 'os_tipo' => $tipo, 'os_id' => $osId, 'numero' => 'OS-'.$osId, 'cliente' => $cliente,
        'etapa' => ['nome' => 'Impressão'], 'prazo' => $prazo, 'atraso' => $atraso];
}

function emfProduto(int $biz, string $nome, float $alerta, float $custo, float $preco, bool $estoque = true): array
{
    $p = (int) DB::table('products')->insertGetId(['business_id' => $biz, 'name' => $nome, 'enable_stock' => $estoque ? 1 : 0, 'alert_quantity' => $alerta]);
    $v = (int) DB::table('variations')->insertGetId(['product_id' => $p, 'default_purchase_price' => $custo, 'default_sell_price' => $preco]);

    return [$p, $v];
}

function emfSaldo(array $pv, int $local, float $qtd): int
{
    return (int) DB::table('variation_location_details')->insertGetId(['product_id' => $pv[0], 'variation_id' => $pv[1], 'location_id' => $local, 'qty_available' => $qtd]);
}

function emfVenda(int $biz, array $pv, float $preco, float $qtd, string $data = '2026-12-05 10:00:00', string $status = 'final', float $devolvida = 0): int
{
    $t = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => $status, 'final_total' => $preco * $qtd, 'transaction_date' => $data]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $t, 'product_id' => $pv[0], 'variation_id' => $pv[1], 'quantity' => $qtd, 'quantity_returned' => $devolvida, 'unit_price' => $preco]);

    return $t;
}

function emfOrcamento(int $biz, int $id, string $status, float $subtotal, array $custos, ?int $contato = 10, float $desconto = 0): void
{
    DB::table('comvis_orcamentos')->insert(['id' => $id, 'business_id' => $biz, 'numero' => 'ORC-'.$id, 'contato_id' => $contato, 'status' => $status,
        'data_emissao' => '2026-12-01', 'subtotal' => $subtotal, 'desconto' => $desconto, 'total' => $subtotal - $desconto]);
    foreach ($custos as [$material, $maquina]) {
        DB::table('comvis_orcamento_itens')->insert(['business_id' => $biz, 'orcamento_id' => $id, 'subtotal' => $subtotal / max(1, count($custos)), 'custo_previsto' => $material, 'custo_maquina_previsto' => $maquina]);
    }
}

function emfNfe(int $biz, int $id, string $status, float $valor, string $quando, string $modelo = '55', ?string $cstat = null, ?int $venda = null): void
{
    DB::table('nfe_emissoes')->insert(['id' => $id, 'business_id' => $biz, 'transaction_id' => $venda, 'modelo' => $modelo, 'serie' => '1', 'numero' => 100 + $id,
        'status' => $status, 'cstat' => $cstat, 'motivo' => $cstat !== null ? 'Rejeição '.$cstat : null, 'valor_total' => $valor, 'created_at' => $quando, 'updated_at' => $quando]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 05:30:00'));
    emfMontarTabelas();

    // Quadro da Produção falso: cartões por empresa, como o real devolve.
    $this->quadro = new class {
        /** @var array<int, list<array<string, mixed>>> */
        public array $cartoes = [];

        public function cartoes(int $businessId, $hoje): array
        {
            return $this->cartoes[$businessId] ?? [];
        }
    };
    app()->instance(\Modules\Producao\Services\QuadroDaProducao::class, $this->quadro);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    emfDerrubar();
});

// ── Entrega · OS atrasada ────────────────────────────────────────────────────

it('UC-MOTOR-20 · OS atrasada e OS que vence hoje viram proposta de aviso, com valor e cliente da OS', function () {
    DB::table('comvis_orcamentos')->insert([
        ['id' => 701, 'business_id' => 1, 'numero' => 'ORC-701', 'contato_id' => 10, 'status' => 'aprovado', 'data_emissao' => '2026-11-20', 'total' => 1200],
        ['id' => 702, 'business_id' => 1, 'numero' => 'ORC-702', 'contato_id' => 11, 'status' => 'aprovado', 'data_emissao' => '2026-11-20', 'total' => 800],
    ]);
    DB::table('comvis_os')->insert([
        ['id' => 501, 'business_id' => 1, 'orcamento_id' => 701, 'numero' => 'OS-501', 'data_prazo' => '2026-12-09', 'valor_total' => 1200],
        ['id' => 502, 'business_id' => 1, 'orcamento_id' => 702, 'numero' => 'OS-502', 'data_prazo' => '2026-12-12', 'valor_total' => 0],
        ['id' => 503, 'business_id' => 1, 'orcamento_id' => null, 'numero' => 'OS-503', 'data_prazo' => '2026-12-20', 'valor_total' => 300],
    ]);
    $this->quadro->cartoes[1] = [
        emfCartao('comvis_os', 501, 'Gráfica Alfa', '2026-12-09', 'atrasada'),
        emfCartao('comvis_os', 502, 'Loja Beta', '2026-12-12', 'vence hoje'),
        emfCartao('comvis_os', 503, 'Loja Beta', '2026-12-20', null), // no prazo: fora
    ];

    $c = emfPorChave(app(OsAtrasadaFonte::class)->candidatas(emfCtx(1)));

    expect(array_keys($c))->toBe(['os:501', 'os:502']);
    expect($c['os:501']->titulo)->toBe('Avisar Gráfica Alfa: OS-501 atrasada há 3 dias, R$ 1.200,00');
    expect($c['os:501']->assunto())->toBe('cliente:10');
    expect($c['os:501']->prazoCurto)->toBeTrue();
    expect($c['os:501']->urgencia)->toBe(1.8);
    expect($c['os:502']->rsEmJogo)->toBe(800.0); // OS sem valor: total do orçamento
    expect($c['os:502']->titulo)->toContain('vence hoje');

    // De ponta a ponta: o ciclo grava as duas como tarefas da empresa 1.
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(CicloDoMotor::class)->rodar(1, CarbonImmutable::parse('2026-12-12'), [OsAtrasadaFonte::ACAO]));
    expect(Tarefa::query()->where('business_id', 1)->where('acao_tipo', OsAtrasadaFonte::ACAO)->orderBy('chave')->pluck('chave')->all())->toBe(['os:501', 'os:502']);
    expect(Tarefa::query()->where('business_id', 2)->count())->toBe(0);
});

it('UC-MOTOR-21 · OS de outra empresa nunca completa o cartão (valor e cliente ficam na empresa dona)', function () {
    DB::table('comvis_orcamentos')->insert(['id' => 790, 'business_id' => 2, 'numero' => 'ORC-790', 'contato_id' => 20, 'status' => 'aprovado', 'data_emissao' => '2026-11-20', 'total' => 9999]);
    DB::table('comvis_os')->insert(['id' => 900, 'business_id' => 2, 'orcamento_id' => 790, 'numero' => 'OS-900', 'data_prazo' => '2026-12-01', 'valor_total' => 9999]);
    // Cartão da empresa 1 apontando (por engano) para o id da OS da empresa 2.
    $this->quadro->cartoes[1] = [emfCartao('comvis_os', 900, 'Nome no Quadro', '2026-12-10', 'atrasada')];
    $this->quadro->cartoes[2] = [emfCartao('comvis_os', 900, 'Cliente da Outra', '2026-12-01', 'atrasada')];

    $daUm = app(OsAtrasadaFonte::class)->candidatas(emfCtx(1));
    expect($daUm)->toHaveCount(1);
    expect($daUm[0]->rsEmJogo)->toBe(0.0);
    expect($daUm[0]->assunto())->toBe('os:900');
    expect($daUm[0]->titulo)->not->toContain('Cliente da Outra');

    $daDois = app(OsAtrasadaFonte::class)->candidatas(emfCtx(2));
    expect($daDois[0]->rsEmJogo)->toBe(9999.0);
    expect($daDois[0]->assunto())->toBe('cliente:20');
});

it('UC-MOTOR-557 · OS sem cliente não vira "Avisar Cliente sem nome", e OS sem valor não diz R$ 0,00', function () {
    DB::table('comvis_os')->insert([
        ['id' => 601, 'business_id' => 98, 'orcamento_id' => null, 'numero' => 'OS-601', 'data_prazo' => '2026-12-09', 'valor_total' => 0],
        ['id' => 602, 'business_id' => 98, 'orcamento_id' => null, 'numero' => 'OS-602', 'data_prazo' => '2026-12-09', 'valor_total' => 0],
    ]);
    $this->quadro->cartoes[98] = [emfCartao('comvis_os', 601, null, '2026-12-09', 'atrasada'), emfCartao('comvis_os', 602, 'Gráfica Alfa', '2026-12-09', 'atrasada')];

    $ctx = emfCtx(98);
    $c = app(OsAtrasadaFonte::class)->candidatas($ctx);

    expect($c)->toHaveCount(1)
        ->and($c[0]->titulo)->toBe('Avisar Gráfica Alfa: OS-602 atrasada há 3 dias')
        ->and($ctx->contador('os_sem_cliente'))->toBe(1)
        ->and($ctx->sinal('os_atrasadas')['valor'])->toBe(2.0); // as duas seguem contando como atrasadas
});

it('UC-MOTOR-22 · aviso de atraso rendeu quando a OS foi concluída dentro de 7 dias, medido na empresa da tarefa', function () {
    DB::table('comvis_os')->insert(['id' => 501, 'business_id' => 1, 'numero' => 'OS-501', 'status_etapa' => 'concluida', 'data_prazo' => '2026-12-09', 'data_conclusao' => '2026-12-15', 'valor_total' => 1200]);
    $fonte = app(OsAtrasadaFonte::class);
    $t = emfTarefa(1, OsAtrasadaFonte::ACAO, ['os_tipo' => 'comvis_os', 'os_id' => 501], 1200.0);

    $m = $fonte->medir(1, $t, CarbonImmutable::parse('2026-12-19'));
    expect($m['sucesso'])->toBeTrue();
    expect($m['rs_recuperado'])->toBe(1200.0);

    // Concluída depois da janela não conta; e a empresa 2 não mede OS da empresa 1.
    DB::table('comvis_os')->where('id', 501)->update(['data_conclusao' => '2026-12-25']);
    expect($fonte->medir(1, $t, CarbonImmutable::parse('2026-12-26'))['sucesso'])->toBeFalse();
    expect($fonte->medir(2, $t, CarbonImmutable::parse('2026-12-26')))->toBeNull();
});

// ── Entrega · estoque mínimo ─────────────────────────────────────────────────

it('UC-MOTOR-23 · itens abaixo do mínimo viram UMA proposta por empresa, com o valor em falta', function () {
    $lona = emfProduto(1, 'Lona 440g', 10, 20, 50);
    $tinta = emfProduto(1, 'Tinta ciano', 5, 60, 100);
    $ok = emfProduto(1, 'Vinil', 5, 10, 30);
    $semEstoque = emfProduto(1, 'Arte', 5, 0, 80, estoque: false);
    $vLona = emfSaldo($lona, 1, 2);    // falta 8 × 50 = 400
    $vTinta = emfSaldo($tinta, 1, 0);  // falta 5 × 100 = 500 (zerado)
    emfSaldo($ok, 1, 7);
    emfSaldo($semEstoque, 1, 0);

    $c = app(EstoqueMinimoFonte::class)->candidatas(emfCtx(1));

    expect($c)->toHaveCount(1);
    expect($c[0]->chave)->toBe('empresa');
    expect($c[0]->titulo)->toBe('Repor estoque: 2 itens abaixo do mínimo, R$ 900,00 em vendas em risco');
    expect($c[0]->semControle)->toBeTrue(); // UC-MOTOR-528
    expect($c[0]->rsEmJogo)->toBe(900.0);
    expect($c[0]->urgencia)->toBe(1.5);
    expect(array_column($c[0]->explicacao['itens'], 'vld_id'))->toBe([$vTinta, $vLona]); // maior valor primeiro

    // Teto: 25% do faturamento de 30 dias.
    expect(app(EstoqueMinimoFonte::class)->candidatas(emfCtx(1, 2000.0))[0]->rsEmJogo)->toBe(500.0);
});

it('UC-MOTOR-24 · estoque de outra empresa não entra, nem pelo local nem pelo produto', function () {
    $daOutra = emfProduto(2, 'Produto da Outra', 10, 5, 70);
    emfSaldo($daOutra, 2, 1);
    $meu = emfProduto(1, 'Lona 440g', 10, 20, 50);
    emfSaldo($meu, 2, 0); // saldo do meu produto num local da empresa 2: dado inconsistente, fica fora

    expect(app(EstoqueMinimoFonte::class)->candidatas(emfCtx(1)))->toBe([]);
    $daDois = app(EstoqueMinimoFonte::class)->candidatas(emfCtx(2));
    expect($daDois)->toHaveCount(1);
    expect(array_column($daDois[0]->explicacao['itens'], 'produto'))->toBe(['Produto da Outra']);
});

it('UC-MOTOR-540 · o que está em endereço bloqueado não conta no saldo: a proposta, o rascunho e a medição concordam', function () {
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->text('common_settings')->nullable();
    });
    Schema::create('estoque_enderecos', fn ($t) => [$t->increments('id'), $t->unsignedInteger('business_id'), $t->unsignedInteger('location_id'), $t->string('situacao')]);
    Schema::create('estoque_por_endereco', fn ($t) => [$t->increments('id'), $t->unsignedInteger('business_id'), $t->unsignedInteger('endereco_id'), $t->unsignedInteger('variation_id'), $t->decimal('quantidade', 22, 4)]);
    DB::table('business')->insert([['id' => 98, 'name' => 'Fictícia 98'], ['id' => 99, 'name' => 'Fictícia 99']]);
    DB::table('business_locations')->insert([['id' => 980, 'business_id' => 98, 'name' => 'Matriz 98'], ['id' => 990, 'business_id' => 99, 'name' => 'Matriz 99']]);
    $guardar = function (int $biz, int $local, array $pv, float $qtd, string $situacao): void {
        $e = DB::table('estoque_enderecos')->insertGetId(['business_id' => $biz, 'location_id' => $local, 'situacao' => $situacao]);
        DB::table('estoque_por_endereco')->insert(['business_id' => $biz, 'endereco_id' => $e, 'variation_id' => $pv[1], 'quantidade' => $qtd]);
    };
    $lona = emfProduto(98, 'Lona 440g', 8, 20, 50);
    $vinil = emfProduto(98, 'Vinil', 8, 20, 50);
    $tinta = emfProduto(98, 'Tinta', 8, 20, 50);
    $vLona = emfSaldo($lona, 980, 10);
    emfSaldo($vinil, 980, 10);
    emfSaldo($tinta, 980, 10);
    $guardar(98, 980, $lona, 4, 'bloqueado');   // sobram 6: faltam 2
    $guardar(98, 980, $vinil, 1, 'bloqueado');  // sobram 9: cobre
    $guardar(98, 980, $tinta, 4, 'inspecao');   // só espera: conta
    $guardar(99, 990, $tinta, 9, 'bloqueado');  // da empresa 99

    $fonte = app(EstoqueMinimoFonte::class);
    expect($fonte->candidatas(emfCtx(98)))->toBe([]); // regra de endereços desligada: 10 passa de 8

    DB::table('business')->update(['common_settings' => json_encode(['regras_de_suprimentos' => ['enderecos_do_estoque' => true]])]);
    $c = $fonte->candidatas(emfCtx(98));
    expect($c)->toHaveCount(1);
    expect($c[0]->rsEmJogo)->toBe(100.0); // 2 × 50
    expect($c[0]->explicacao['itens'])->toHaveCount(1);
    expect($c[0]->explicacao['itens'][0])->toMatchArray(['vld_id' => $vLona, 'saldo' => 10.0, 'bloqueado' => 4.0, 'falta' => 2.0]);

    $t = emfTarefa(98, EstoqueMinimoFonte::ACAO, $c[0]->explicacao, 100.0);
    $p = app(RascunhoDeCompraAcao::class)->preparar(98, $t);
    expect($p['campos']['itens'])->toHaveCount(1);
    expect($p['campos']['itens'][0]['quantidade'])->toBe(2);
    expect($p['mensagem'])->toContain('- Lona 440g: 2 un. (saldo 10, bloqueado 4, mínimo 8)');

    // Nada chegou: não conta como reposto. Chegaram 2 (12 − 4 = 8): conta.
    $fim = CarbonImmutable::parse('2026-12-26');
    expect($fonte->medir(98, $t, $fim)['sucesso'])->toBeFalse();
    DB::table('variation_location_details')->where('id', $vLona)->update(['qty_available' => 12]);
    expect($fonte->medir(98, $t, $fim)['sucesso'])->toBeTrue();
    expect(app(RascunhoDeCompraAcao::class)->preparar(98, $t)['status'])->toBe('dispensada');
});

it('UC-MOTOR-541 · o reservado soma e o que está a caminho desconta: a proposta e o rascunho pedem 4, e só o que chega conta como reposto', function () {
    DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', fn (...$n) => max(...$n)); // o sqlite não tem
    Schema::create('business', fn ($t) => [$t->increments('id'), $t->string('name'), $t->text('common_settings')->nullable()]);
    Schema::create('estoque_enderecos', fn ($t) => [$t->increments('id'), $t->unsignedInteger('business_id'), $t->unsignedInteger('location_id'), $t->string('situacao')]);
    Schema::create('estoque_por_endereco', fn ($t) => [$t->increments('id'), $t->unsignedInteger('business_id'), $t->unsignedInteger('endereco_id'), $t->unsignedInteger('variation_id'), $t->decimal('quantidade', 22, 4)]);
    Schema::create('stock_reservations', fn ($t) => [$t->increments('id'), $t->unsignedInteger('business_id'), $t->unsignedInteger('transaction_id')->nullable(), $t->unsignedInteger('variation_id'), $t->unsignedInteger('location_id'), $t->decimal('qty_reserved', 22, 4), $t->string('status')]);
    Schema::create('purchase_lines', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('transaction_id');
        $t->unsignedInteger('variation_id');
        foreach (['quantity', 'quantity_returned', 'po_quantity_purchased', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'] as $c) {
            $t->decimal($c, 22, 4)->default(0);
        }
        $t->unsignedInteger('tax_id')->nullable();
    });
    Schema::table('transactions', fn ($t) => [$t->unsignedInteger('location_id')->nullable(), $t->dateTime('pedido_encerrado_em')->nullable(), $t->unsignedInteger('mfg_parent_production_purchase_id')->nullable()]);
    Schema::table('transaction_sell_lines', fn ($t) => $t->decimal('so_quantity_invoiced', 22, 4)->default(0));
    DB::table('business')->insert(['id' => 98, 'name' => 'Fictícia 98', 'common_settings' => json_encode(['regras_de_suprimentos' => ['enderecos_do_estoque' => true]])]);
    DB::table('business_locations')->insert(['id' => 980, 'business_id' => 98, 'name' => 'Matriz 98']);
    $lona = emfProduto(98, 'Lona 440g', 8, 20, 50);
    $vinil = emfProduto(98, 'Vinil', 8, 20, 50);
    $vLona = emfSaldo($lona, 980, 10);
    emfSaldo($vinil, 980, 5);
    $e = DB::table('estoque_enderecos')->insertGetId(['business_id' => 98, 'location_id' => 980, 'situacao' => 'bloqueado']);
    DB::table('estoque_por_endereco')->insert(['business_id' => 98, 'endereco_id' => $e, 'variation_id' => $lona[1], 'quantidade' => 4]);
    foreach ([98 => 5, 99 => 50] as $biz => $q) { // a reserva da 99 não conta
        DB::table('stock_reservations')->insert(['business_id' => $biz, 'variation_id' => $lona[1], 'location_id' => 980, 'qty_reserved' => $q, 'status' => 'active']);
    }
    $pedido = DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => 980, 'type' => 'purchase_order', 'status' => 'ordered', 'transaction_date' => '2026-12-11 08:00:00']);
    DB::table('purchase_lines')->insert([['transaction_id' => $pedido, 'variation_id' => $lona[1], 'quantity' => 3], ['transaction_id' => $pedido, 'variation_id' => $vinil[1], 'quantity' => 3]]);

    // Lona: 8 + 5 − (10 − 4) − 3 = 4. Vinil: 8 − 5 − 3 = 0, o pedido já cobre.
    $fonte = app(EstoqueMinimoFonte::class);
    $itens = $fonte->candidatas(emfCtx(98))[0]->explicacao['itens'];
    expect($itens)->toHaveCount(1);
    expect($itens[0])->toMatchArray(['vld_id' => $vLona, 'saldo' => 10.0, 'falta' => 4.0, 'bloqueado' => 4.0, 'prometido' => 5.0, 'a_caminho' => 3.0]);

    $t = emfTarefa(98, EstoqueMinimoFonte::ACAO, ['itens' => $itens], 200.0);
    $p = app(RascunhoDeCompraAcao::class)->preparar(98, $t);
    expect($p['campos']['itens'][0]['quantidade'])->toBe(4);
    expect($p['mensagem'])->toContain('- Lona 440g: 4 un. (saldo 10, bloqueado 4, prometido 5, a caminho 3, mínimo 8)');

    // O pedido de mais 4 dispensa o rascunho, mas nada chegou: não conta como reposto.
    $fim = CarbonImmutable::parse('2026-12-26');
    DB::table('purchase_lines')->where('variation_id', $lona[1])->update(['quantity' => 7]);
    expect(app(RascunhoDeCompraAcao::class)->preparar(98, $t)['status'])->toBe('dispensada');
    expect($fonte->medir(98, $t, $fim)['sucesso'])->toBeFalse();
    DB::table('purchase_lines')->where('variation_id', $lona[1])->update(['po_quantity_purchased' => 7]);
    DB::table('variation_location_details')->where('id', $vLona)->update(['qty_available' => 17]); // 17 − 4 − 5 = 8
    expect($fonte->medir(98, $t, $fim)['sucesso'])->toBeTrue();
});

// ── Margem · orçamento abaixo da mínima ──────────────────────────────────────

it('UC-MOTOR-25 · orçamento aberto abaixo da margem mínima vira proposta com o que falta no preço', function () {
    emfOrcamento(1, 801, 'enviado', 1000, [[700, 200]]);      // custo 900 → 10%
    emfOrcamento(1, 802, 'rascunho', 1000, [[400, 100]]);     // 50% → fora
    emfOrcamento(1, 803, 'enviado', 1000, [[900, null], [null, null]]); // item sem custo → fora
    emfOrcamento(1, 804, 'aprovado', 1000, [[950, 0]]);       // fechado → fora

    $ctx = emfCtx(1);
    $c = emfPorChave(app(MargemOrcamentoFonte::class)->candidatas($ctx));

    expect(array_keys($c))->toBe(['orcamento:801']);
    expect($c['orcamento:801']->assunto())->toBe('orcamento:801');
    expect($c['orcamento:801']->rsEmJogo)->toBe(125.0); // 900 ÷ 0,8 − 1000
    expect($c['orcamento:801']->titulo)->toBe('Revisar margem do orçamento ORC-801 (Gráfica Alfa): 10,0% de margem, faltam R$ 125,00 para 20%');
    expect($ctx->contador('orcamento_sem_custo'))->toBe(1);
});

it('UC-MOTOR-26 · margem do orçamento só soma itens e custos da própria empresa', function () {
    emfOrcamento(1, 802, 'rascunho', 1000, [[400, 100]]);      // 50%: fica fora
    // Item da empresa 2 pendurado no id do orçamento da empresa 1: não pode derrubar a margem dele.
    DB::table('comvis_orcamento_itens')->insert(['business_id' => 2, 'orcamento_id' => 802, 'subtotal' => 0, 'custo_previsto' => 5000, 'custo_maquina_previsto' => 0]);
    emfOrcamento(2, 805, 'enviado', 1000, [[950, 0]], 20);

    expect(app(MargemOrcamentoFonte::class)->candidatas(emfCtx(1)))->toBe([]);
    expect(array_keys(emfPorChave(app(MargemOrcamentoFonte::class)->candidatas(emfCtx(2)))))->toBe(['orcamento:805']);
});

it('UC-MOTOR-27 · revisão de margem rendeu quando o orçamento foi repreçado ou cancelado', function () {
    emfOrcamento(1, 801, 'enviado', 1000, [[700, 200]]);
    $fonte = app(MargemOrcamentoFonte::class);
    $t = emfTarefa(1, MargemOrcamentoFonte::ACAO, $fonte->candidatas(emfCtx(1))[0]->explicacao, 125.0);
    $fim = CarbonImmutable::parse('2026-12-26');

    expect($fonte->medir(1, $t, $fim)['sucesso'])->toBeFalse(); // nada mudou

    DB::table('comvis_orcamentos')->where('id', 801)->update(['subtotal' => 1200]);
    $m = $fonte->medir(1, $t, $fim);
    expect($m['sucesso'])->toBeTrue();
    expect($m['rs_recuperado'])->toBe(125.0);

    DB::table('comvis_orcamentos')->where('id', 801)->update(['subtotal' => 1000, 'status' => 'recusado']);
    expect($fonte->medir(1, $t, $fim)['dados']['desfecho'])->toBe('cancelado');
    expect($fonte->medir(2, $t, $fim))->toBeNull(); // o orçamento 801 não existe na empresa 2
});

// ── Margem · produto vendido abaixo do custo ─────────────────────────────────

it('UC-MOTOR-28 · produto vendido abaixo do custo nos últimos 30 dias vira proposta com o prejuízo', function () {
    $placa = emfProduto(1, 'Placa PS', 0, 10, 12);
    $semCusto = emfProduto(1, 'Serviço', 0, 0, 5);
    emfVenda(1, $placa, 8, 5);                        // perda 2 × 5 = 10
    emfVenda(1, $placa, 9, 2, devolvida: 1);           // perda 1 × 1 = 1
    emfVenda(1, $placa, 11.5, 3);                      // acima do custo: sem perda
    emfVenda(1, $placa, 1, 10, '2026-12-05 10:00:00', 'draft'); // rascunho: fora
    emfVenda(1, $placa, 1, 10, '2026-10-30 10:00:00'); // fora dos 30 dias
    emfVenda(1, $semCusto, 1, 10);                     // sem custo cadastrado: fora

    $c = app(MargemProdutoFonte::class)->candidatas(emfCtx(1));

    expect($c)->toHaveCount(1);
    expect($c[0]->chave)->toBe('produto:'.$placa[1]);
    expect($c[0]->rsEmJogo)->toBe(11.0);
    expect($c[0]->titulo)->toBe('Revisar preço de Placa PS: R$ 11,00 de prejuízo em 2 vendas nos últimos 30 dias');
    expect($c[0]->explicacao['menor_preco'])->toBe(8.0);
});

it('UC-MOTOR-29 · venda ou produto de outra empresa não entra na conta de prejuízo', function () {
    $placa = emfProduto(1, 'Placa PS', 0, 10, 12);
    emfVenda(1, $placa, 8, 5);   // perda 10 na empresa 1
    emfVenda(2, $placa, 1, 100); // venda da empresa 2 com variação da empresa 1: não soma em nenhuma
    $daOutra = emfProduto(2, 'Produto da Outra', 0, 50, 60);
    emfVenda(2, $daOutra, 40, 1);

    $daUm = app(MargemProdutoFonte::class)->candidatas(emfCtx(1));
    expect($daUm)->toHaveCount(1);
    expect($daUm[0]->rsEmJogo)->toBe(10.0);
    $daDois = app(MargemProdutoFonte::class)->candidatas(emfCtx(2));
    expect(array_map(fn (Candidata $c) => $c->chave, $daDois))->toBe(['produto:'.$daOutra[1]]);
    expect($daDois[0]->rsEmJogo)->toBe(10.0);
});

// ── Fiscal · certificado A1 ──────────────────────────────────────────────────

it('UC-MOTOR-30 · certificado A1 que vence em até 30 dias vira proposta com risco fiscal', function () {
    DB::table('nfe_certificados')->insert([
        ['id' => 1, 'business_id' => 1, 'cnpj_titular' => '11222333000144', 'valido_ate' => '2026-12-17', 'ativo' => true],
        ['id' => 2, 'business_id' => 1, 'cnpj_titular' => '11222333000144', 'valido_ate' => '2025-12-17', 'ativo' => false],
    ]);

    $c = app(CertificadoVencendoFonte::class)->candidatas(emfCtx(1, 30000.0));

    expect($c)->toHaveCount(1);
    expect($c[0]->chave)->toBe('certificado:1');
    expect($c[0]->titulo)->toBe('Renovar certificado digital A1 (CNPJ 11222333000144): vence em 5 dias, R$ 3.000,00 de faturamento em risco');
    expect($c[0]->rsEmJogo)->toBe(3000.0); // 30.000 ÷ 30 × 3 dias
    expect($c[0]->riscoFiscal)->toBeTrue();
    expect($c[0]->prazoCurto)->toBeTrue();

    // Renovado (outro ativo do mesmo titular válido por mais tempo): nada a propor, e a medida rende.
    DB::table('nfe_certificados')->insert(['id' => 3, 'business_id' => 1, 'cnpj_titular' => '11222333000144', 'valido_ate' => '2027-12-10', 'ativo' => true]);
    expect(app(CertificadoVencendoFonte::class)->candidatas(emfCtx(1, 30000.0)))->toBe([]);
    $m = app(CertificadoVencendoFonte::class)->medir(1, emfTarefa(1, CertificadoVencendoFonte::ACAO, $c[0]->explicacao, 3000.0), CarbonImmutable::parse('2027-01-11'));
    expect($m['sucesso'])->toBeTrue();
    expect($m['dados']['valido_ate_hoje'])->toBe('2027-12-10');
});

it('UC-MOTOR-31 · certificado de outra empresa não propõe nem conta como renovação', function () {
    DB::table('nfe_certificados')->insert([
        ['id' => 1, 'business_id' => 1, 'cnpj_titular' => '11222333000144', 'valido_ate' => '2026-12-30', 'ativo' => true],
        ['id' => 9, 'business_id' => 2, 'cnpj_titular' => '11222333000144', 'valido_ate' => '2027-12-10', 'ativo' => true],
        ['id' => 8, 'business_id' => 2, 'cnpj_titular' => '99888777000166', 'valido_ate' => '2026-12-14', 'ativo' => true],
    ]);

    expect(array_map(fn (Candidata $c) => $c->chave, app(CertificadoVencendoFonte::class)->candidatas(emfCtx(1))))->toBe(['certificado:1']);
    expect(array_map(fn (Candidata $c) => $c->chave, app(CertificadoVencendoFonte::class)->candidatas(emfCtx(2))))->toBe(['certificado:8']);
    $t = emfTarefa(1, CertificadoVencendoFonte::ACAO, ['certificado_id' => 1, 'valido_ate' => '2026-12-30'], 100.0);
    expect(app(CertificadoVencendoFonte::class)->medir(1, $t, CarbonImmutable::parse('2027-01-11'))['sucesso'])->toBeFalse();
});

// ── Fiscal · nota rejeitada ──────────────────────────────────────────────────

it('UC-MOTOR-32 · NF-e, NFC-e e NFS-e rejeitadas nas últimas 72 h viram proposta de correção', function () {
    emfNfe(1, 1, 'rejeitada', 500, '2026-12-11 14:00:00', '55', '539');
    emfNfe(1, 2, 'autorizada', 700, '2026-12-11 15:00:00', '55', '100');
    emfNfe(1, 3, 'rejeitada', 900, '2026-12-01 10:00:00', '55', '204'); // mais de 72 h: fora
    emfNfe(1, 4, 'erro_envio', 80, '2026-12-12 01:00:00', '65');
    DB::table('nfse_emissoes')->insert(['id' => 1, 'business_id' => 1, 'numero_rps' => 33, 'value_servico' => 300, 'status' => 'rejected', 'error_msg' => 'E160', 'created_at' => '2026-12-10 09:00:00', 'updated_at' => '2026-12-10 09:00:00']);

    $c = emfPorChave(app(NfeRejeitadaFonte::class)->candidatas(emfCtx(1)));

    expect(array_keys($c))->toBe(['nfe:1', 'nfe:4', 'nfse:1']);
    expect($c['nfe:1']->titulo)->toBe('Corrigir NF-e nº 1-101 rejeitada: R$ 500,00 (cStat 539)');
    expect($c['nfe:4']->titulo)->toContain('NFC-e');
    expect($c['nfse:1']->rsEmJogo)->toBe(300.0);
    foreach ($c as $cand) {
        expect($cand->riscoFiscal)->toBeTrue();
        expect($cand->prazoCurto)->toBeTrue();
    }
});

it('UC-MOTOR-33 · nota rejeitada de outra empresa não aparece', function () {
    emfNfe(2, 7, 'rejeitada', 4000, '2026-12-11 14:00:00', '55', '539');
    DB::table('nfse_emissoes')->insert(['id' => 2, 'business_id' => 2, 'value_servico' => 300, 'status' => 'rejected', 'created_at' => '2026-12-11 09:00:00', 'updated_at' => '2026-12-11 09:00:00']);

    expect(app(NfeRejeitadaFonte::class)->candidatas(emfCtx(1)))->toBe([]);
    expect(array_keys(emfPorChave(app(NfeRejeitadaFonte::class)->candidatas(emfCtx(2)))))->toBe(['nfe:7', 'nfse:2']);
});

it('UC-MOTOR-34 · correção de nota rendeu quando a nota foi autorizada ou substituída', function () {
    emfNfe(1, 1, 'rejeitada', 500, '2026-12-11 14:00:00', '55', '539', venda: 55);
    $fonte = app(NfeRejeitadaFonte::class);
    $t = emfTarefa(1, NfeRejeitadaFonte::ACAO, $fonte->candidatas(emfCtx(1))[0]->explicacao, 500.0);
    $fim = CarbonImmutable::parse('2026-12-15');

    expect($fonte->medir(1, $t, $fim)['sucesso'])->toBeFalse();
    DB::table('nfe_emissoes')->where('id', 1)->update(['status' => 'autorizada', 'cstat' => '100']);
    $m = $fonte->medir(1, $t, $fim);
    expect($m['sucesso'])->toBeTrue();
    expect($m['rs_recuperado'])->toBe(500.0);
    expect($fonte->medir(2, $t, $fim))->toBeNull(); // a empresa 2 não enxerga a nota
});
