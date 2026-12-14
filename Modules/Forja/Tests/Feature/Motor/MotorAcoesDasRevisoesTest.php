<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Motor\RascunhosDoGerente;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\AcaoAPessoa;
use Modules\Forja\Services\Motor\Acoes\AvisarContadorCertificadoAcao;
use Modules\Forja\Services\Motor\Acoes\AvisarContadorNfeAcao;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\PropostaDePrecoProdutoAcao;
use Modules\Forja\Services\Motor\Acoes\RascunhoDoGerente;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\EstadoDoCartao;

uses(Tests\TestCase::class);

/**
 * Onda D, parte 2 (US-FORJA-014 · UC-MOTOR-320 a 329): as sete fontes que só pediam revisão passam a
 * deixar a AÇÃO pronta no cartão, com o texto exato que o dono aprova.
 * - recado (sai da empresa, com as travas do recado da onda B): pedir prorrogação ao fornecedor no
 *   furo de caixa, avisar o contador do certificado vencendo e da NF-e rejeitada;
 * - mensagem ao cliente (com todas as travas da cobrança): lembrete do título grande antes de vencer;
 * - rascunho interno (nunca sai, nunca grava por cima): proposta de preço do orçamento e do produto,
 *   lista de ligação das vendas do mês.
 *
 * Duas empresas, 98 e 99 (nunca a 4, que é produção, nem a 1). Os canais de WhatsApp são dublês: o
 * teste prova quando NÃO são chamados e que, quando são, levam o texto exato aprovado. Tabelas do
 * motor pelas migrations; tabelas de origem sintéticas, só com as colunas lidas. Só roda no sqlite
 * :memory:. Relógio: segunda, 14/12/2026, 10h em Brasília (horário comercial). Valores em reais
 * aparecem no texto montado pelo sistema; aqui o teste confere os números.
 *
 * @covers-us US-FORJA-014
 */
function revAcMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return array_map(static fn (string $arq): object => require $dir.$arq, [
        '2026_12_12_100000_create_forja_motor_tables.php',
        '2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        '2026_12_12_300000_motor_fase3_execucao.php',
        '2026_12_12_330000_motor_fase4_regras_do_dono.php',
        '2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        '2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        '2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
        '2026_12_14_160200_create_forja_motor_rascunhos_table.php',
    ]);
}

function revAcOrigem(): array
{
    return ['business', 'contacts', 'fin_titulos', 'fin_titulo_baixas', 'transactions', 'transaction_sell_lines', 'jana_acao_aprovacoes', 'nfe_certificados', 'nfe_emissoes', 'comvis_orcamentos', 'comvis_orcamento_itens', 'products', 'variations'];
}

function revAcDerrubar(): void
{
    foreach (array_reverse(revAcMigrations()) as $m) {
        $m->down();
    }
    foreach (revAcOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function revAcMontar(): void
{
    revAcDerrubar();
    foreach (revAcMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type', 20)->default('customer');
        $t->string('name');
        $t->string('supplier_business_name')->nullable();
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->boolean('is_default')->default(false);
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulo_baixas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('titulo_id');
        $t->decimal('valor_baixa', 14, 2);
        $t->date('data_baixa');
        $t->unsignedBigInteger('estorno_de_id')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('type');
        $t->string('status');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date')->nullable();
    });
    // Só existe porque o preço do produto é lido com as tabelas de venda instaladas (MargemProdutoFonte).
    Schema::create('transaction_sell_lines', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedInteger('variation_id');
        $t->decimal('quantity', 14, 4)->default(1);
        $t->decimal('unit_price', 14, 4)->default(0);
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
    Schema::create('nfe_certificados', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->boolean('ativo')->default(true);
        $t->date('valido_ate')->nullable();
        $t->string('cnpj_titular', 20)->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('nfe_emissoes', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id')->nullable();
        $t->string('modelo', 2)->default('55');
        $t->string('serie', 3)->nullable();
        $t->string('numero', 9)->nullable();
        $t->string('status', 20);
        $t->string('cstat', 5)->nullable();
        $t->string('motivo')->nullable();
        $t->decimal('valor_total', 14, 2)->default(0);
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20);
        $t->unsignedInteger('contato_id')->nullable();
        $t->string('status', 20);
        $t->decimal('subtotal', 14, 2)->default(0);
        $t->decimal('desconto', 14, 2)->default(0);
        $t->date('data_emissao');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('comvis_orcamento_itens', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('orcamento_id');
        $t->decimal('custo_previsto', 14, 2)->nullable();
        $t->decimal('custo_maquina_previsto', 14, 2)->nullable();
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('variations', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->string('name')->default('DUMMY');
        $t->decimal('default_purchase_price', 14, 4)->default(0);
        $t->decimal('default_sell_price', 14, 4)->default(0);
    });
}

/** O valor como o sistema escreve no texto (a mesma formatação das ações). */
function revAcRs(float $v): string
{
    return 'R$ '.number_format($v, 2, ',', '.');
}

function revAcCanal(): object
{
    return new class implements AvisaClienteWhatsapp, AvisaClienteCobrancaWhatsapp {
        /** @var list<array{tipo: string, business_id: int, contact_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['tipo' => 'avisar', 'business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['tipo' => 'cobranca', 'business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    };
}

/**
 * @param  array<string, mixed>  $explicacao
 * @param  array<string, mixed>  $extra
 */
function revAcTarefa(int $biz, string $acao, string $objetivo, array $explicacao, array $extra = []): Tarefa
{
    static $n = 0;
    $n++;

    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => $objetivo,
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => $acao.':teste-'.$n, // uma chave por cartão: o mesmo dia não aceita chave repetida
        'titulo'       => 'Teste '.$acao,
        'explicacao'   => $explicacao,
        'rs_em_jogo'   => 100.0,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 50.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

/** O que o cartão mostra: o `preparado` montado agora. */
function revAcCartao(int $biz, Tarefa $t): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->acao((string) $t->acao_tipo)->preparar($biz, $t));
}

function revAcAprovar(int $biz, Tarefa $t, ?string $hash, ?string $mensagem = null): Tarefa
{
    return app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, DecisaoDoDono::APROVAR, 7, null, $hash, $mensagem);
}

function revAcRodar(int $biz, Tarefa $t): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->executar($biz, $t->refresh(), 7));
}

function revAcLigarPessoa(int $biz, string $tipo): void
{
    config(['projectmgmt.motor.envio_pessoas' => true]);
    Politica::query()->updateOrCreate(['business_id' => $biz], [ChaveDeEnvio::COLUNA_DA_PESSOA[$tipo] => true]);
}

function revAcLigarCliente(int $biz): void
{
    config(['projectmgmt.motor.envio_cliente' => true]);
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'envio_cliente' => true]);
}

/** @return array<string, mixed> */
function revAcRecibo(Tarefa $t): array
{
    $r = DB::table('jana_acao_aprovacoes')->where('id', $t->refresh()->aprovacao_id)->first();

    return $r === null ? [] : ['previa' => (string) $r->previa, 'contexto' => (array) json_decode((string) $r->contexto, true)];
}

/** Os cartões da onda D, com as explicações que as fontes gravam. */
function revAcFuro(int $biz = 98, array $maiores = [3 => 6000.0, 2 => 4000.0]): Tarefa
{
    return revAcTarefa($biz, 'revisar_furo_caixa', 'caixa', ['maiores_pagar' => $maiores, 'pior_dia' => '2026-12-20', 'furo' => 3000.0]);
}

function revAcCertificado(int $biz = 98, int $id = 701): Tarefa
{
    return revAcTarefa($biz, 'renovar_certificado', 'entrega', ['certificado_id' => $id, 'valido_ate' => '2026-12-20']);
}

function revAcNfe(int $biz = 98, int $id = 801): Tarefa
{
    return revAcTarefa($biz, 'corrigir_nfe_rejeitada', 'entrega', [
        'tabela' => 'nfe_emissoes', 'emissao_id' => $id, 'tipo' => 'nfe', 'numero' => '1-123', 'status' => 'rejeitada',
        'cstat' => '778', 'motivo' => 'Rejeição: Informado NCM inexistente', 'valor' => 1500.0, 'transaction_id' => 900,
    ]);
}

function revAcTituloGrande(int $biz = 98, array $titulos = [1 => 2500.0], int $cliente = 101): Tarefa
{
    return revAcTarefa($biz, 'lembrar_titulo_grande', 'caixa', ['cliente' => 'Ana Souza', 'cliente_id' => $cliente, 'titulos' => $titulos]);
}

function revAcOrcamento(int $biz = 98, int $id = 501): Tarefa
{
    return revAcTarefa($biz, 'revisar_margem_orcamento', 'margem', ['orcamento_id' => $id, 'numero' => 'ORC-77', 'cliente' => 'Ana Souza', 'margem_minima' => 0.20]);
}

function revAcProduto(int $biz = 98, int $variacao = 6011): Tarefa
{
    return revAcTarefa($biz, 'revisar_preco_produto', 'margem', ['variation_id' => $variacao, 'product_id' => 601, 'produto' => 'Banner 1x1', 'vendas' => 3, 'perda' => 25.0, 'menor_preco' => 40.0]);
}

function revAcVendas(int $biz = 98): Tarefa
{
    return revAcTarefa($biz, 'revisar_vendas_mes', 'vendas', ['periodo_ini' => '2026-12-01', 'periodo_fim' => '2026-12-31', 'periodo_id' => null, 'realizado' => 4000.0, 'esperado' => 6000.0]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.envio_cliente'          => false,
        'projectmgmt.motor.envio_pessoas'          => false,
        'projectmgmt.motor.envio_cliente_acoes'    => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        'projectmgmt.motor.desfazer_minutos'       => 0,
        'projectmgmt.motor.conversa_ia'            => false,
        'projectmgmt.motor.pedir_prorrogacao_dias' => 15,
        'projectmgmt.motor.margem_minima'          => 0.20,
        'financeiro.link_pagamento.enabled'        => false,
    ]);
    revAcMontar();

    $this->canal = revAcCanal();
    app()->instance(AvisaClienteWhatsapp::class, $this->canal);
    app()->instance(AvisaClienteCobrancaWhatsapp::class, $this->canal);
    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return [];
        }
    });

    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Noventa e Oito'], ['id' => 99, 'name' => 'Gráfica Noventa e Nove']]);
    $c = static fn (int $id, int $biz, string $tipo, string $nome, ?string $cel, ?bool $consent = null, bool $balcao = false): array => [
        'id' => $id, 'business_id' => $biz, 'type' => $tipo, 'name' => $nome, 'supplier_business_name' => null,
        'mobile' => $cel, 'whatsapp_consent' => $consent, 'is_default' => $balcao, 'deleted_at' => null,
    ];
    DB::table('contacts')->insert([
        $c(101, 98, 'customer', 'Ana Souza', '(48) 99999-1234'),
        $c(102, 98, 'customer', 'Bruno Lima', '48988887777', false),
        $c(103, 98, 'customer', 'Cliente Balcão', null, null, true),
        $c(104, 98, 'customer', 'Diego Alves', '48977775555'),
        $c(110, 98, 'supplier', 'Lonas Sul Ltda', '48933332222'),
        $c(111, 98, 'supplier', 'Papel Sem Celular Ltda', null),
        $c(120, 98, 'representative', 'Contabilidade Exata', '48911117777'),
        $c(121, 98, 'representative', 'Carlos Contador', '48911116666'),
        $c(201, 99, 'customer', 'Cliente da Outra', '48966664444'),
        $c(210, 99, 'supplier', 'Fornecedor da Outra Ltda', '48922221111'),
        $c(220, 99, 'representative', 'Contabilidade da Outra', '48900008888'),
    ]);
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => 98, 'numero' => 'R-201', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 101, 'valor_aberto' => 2500.00, 'vencimento' => '2026-12-16', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 98, 'numero' => 'P-301', 'tipo' => 'pagar', 'status' => 'aberto', 'cliente_id' => 110, 'valor_aberto' => 4000.00, 'vencimento' => '2026-12-18', 'deleted_at' => null],
        ['id' => 3, 'business_id' => 98, 'numero' => 'P-302', 'tipo' => 'pagar', 'status' => 'aberto', 'cliente_id' => 111, 'valor_aberto' => 6000.00, 'vencimento' => '2026-12-17', 'deleted_at' => null],
        ['id' => 9, 'business_id' => 99, 'numero' => 'R-900', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 201, 'valor_aberto' => 9000.00, 'vencimento' => '2026-12-16', 'deleted_at' => null],
        ['id' => 10, 'business_id' => 99, 'numero' => 'P-900', 'tipo' => 'pagar', 'status' => 'aberto', 'cliente_id' => 210, 'valor_aberto' => 5000.00, 'vencimento' => '2026-12-18', 'deleted_at' => null],
    ]);
    DB::table('nfe_certificados')->insert([
        ['id' => 701, 'business_id' => 98, 'ativo' => true, 'valido_ate' => '2026-12-20', 'cnpj_titular' => null, 'deleted_at' => null],
        ['id' => 702, 'business_id' => 99, 'ativo' => true, 'valido_ate' => '2026-12-21', 'cnpj_titular' => null, 'deleted_at' => null],
    ]);
    DB::table('nfe_emissoes')->insert([
        ['id' => 801, 'business_id' => 98, 'transaction_id' => 900, 'modelo' => '55', 'serie' => '1', 'numero' => '123', 'status' => 'rejeitada', 'cstat' => '778', 'motivo' => 'Rejeição: Informado NCM inexistente', 'valor_total' => 1500, 'created_at' => '2026-12-13 10:00:00', 'updated_at' => '2026-12-13 10:00:00', 'deleted_at' => null],
        ['id' => 802, 'business_id' => 99, 'transaction_id' => 990, 'modelo' => '55', 'serie' => '1', 'numero' => '50', 'status' => 'rejeitada', 'cstat' => '209', 'motivo' => 'IE do emitente inválida', 'valor_total' => 700, 'created_at' => '2026-12-13 10:00:00', 'updated_at' => '2026-12-13 10:00:00', 'deleted_at' => null],
    ]);
    DB::table('comvis_orcamentos')->insert([
        ['id' => 501, 'business_id' => 98, 'numero' => 'ORC-77', 'contato_id' => 101, 'status' => 'enviado', 'subtotal' => 1000, 'desconto' => 100, 'data_emissao' => '2026-12-10', 'deleted_at' => null],
        ['id' => 502, 'business_id' => 99, 'numero' => 'ORC-99', 'contato_id' => 201, 'status' => 'enviado', 'subtotal' => 1000, 'desconto' => 0, 'data_emissao' => '2026-12-10', 'deleted_at' => null],
    ]);
    DB::table('comvis_orcamento_itens')->insert([
        ['business_id' => 98, 'orcamento_id' => 501, 'custo_previsto' => 700, 'custo_maquina_previsto' => 60],
        ['business_id' => 99, 'orcamento_id' => 502, 'custo_previsto' => 900, 'custo_maquina_previsto' => 0],
    ]);
    DB::table('products')->insert([['id' => 601, 'business_id' => 98, 'name' => 'Banner 1x1'], ['id' => 602, 'business_id' => 99, 'name' => 'Banner da Outra']]);
    DB::table('variations')->insert([
        ['id' => 6011, 'product_id' => 601, 'name' => 'DUMMY', 'default_purchase_price' => 50, 'default_sell_price' => 45],
        ['id' => 6021, 'product_id' => 602, 'name' => 'DUMMY', 'default_purchase_price' => 80, 'default_sell_price' => 60],
    ]);
    DB::table('transactions')->insert([
        ['business_id' => 98, 'contact_id' => 101, 'type' => 'sell', 'status' => 'final', 'final_total' => 3000, 'transaction_date' => '2026-10-20 10:00:00'],
        ['business_id' => 98, 'contact_id' => 102, 'type' => 'sell', 'status' => 'final', 'final_total' => 1500, 'transaction_date' => '2026-11-10 10:00:00'],
        ['business_id' => 98, 'contact_id' => 102, 'type' => 'sell', 'status' => 'final', 'final_total' => 500, 'transaction_date' => '2026-11-20 10:00:00'],
        ['business_id' => 98, 'contact_id' => 103, 'type' => 'sell', 'status' => 'final', 'final_total' => 9000, 'transaction_date' => '2026-11-05 10:00:00'],
        ['business_id' => 98, 'contact_id' => 104, 'type' => 'sell', 'status' => 'final', 'final_total' => 800, 'transaction_date' => '2026-11-15 10:00:00'],
        ['business_id' => 98, 'contact_id' => 104, 'type' => 'sell', 'status' => 'final', 'final_total' => 300, 'transaction_date' => '2026-12-05 10:00:00'],
        ['business_id' => 98, 'contact_id' => 101, 'type' => 'sell', 'status' => 'draft', 'final_total' => 7000, 'transaction_date' => '2026-11-25 10:00:00'],
        ['business_id' => 99, 'contact_id' => 201, 'type' => 'sell', 'status' => 'final', 'final_total' => 7000, 'transaction_date' => '2026-11-01 10:00:00'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    revAcDerrubar();
});

// ── UC-MOTOR-320 · lembrete do título grande ────────────────────────────────────

it('UC-MOTOR-320 · título grande: o cartão mostra o lembrete exato; fora da lista de envio nada sai, na lista sai uma vez', function () {
    $t = revAcTituloGrande();
    $cartao = revAcCartao(98, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['destinatario'])->toBe(['cliente_id' => 101, 'nome' => 'Ana Souza', 'celular_final' => '1234'])
        ->and($cartao['mensagem'])->toContain('Olá, Ana!')->toContain('Aqui é da Gráfica Noventa e Oito.')
        ->toContain('Passando para lembrar que o título abaixo vence em breve:')
        ->toContain('- Título R-201, vence em 16/12/2026: '.revAcRs(2500))
        ->toContain('Total a vencer: '.revAcRs(2500).'.');

    // Envio ao cliente ligado, mas a ação não está na lista de envio (ADR 0497): fica pronta e nada sai.
    revAcLigarCliente(98);
    $t = revAcAprovar(98, $t, $cartao['hash']);
    $r = revAcRodar(98, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([]);

    // Com a ação na lista (decisão do dono, por ADR), sai uma vez, com o texto aprovado.
    config(['projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'lembrar_antes_vencimento', 'lembrar_titulo_grande']]);
    $outra = revAcTituloGrande(98, [1 => 2500.0]);
    $hash = revAcCartao(98, $outra)['hash'];
    $outra = revAcAprovar(98, $outra, $hash);
    expect(revAcRodar(98, $outra)['status'])->toBe('enviada')
        ->and(revAcRodar(98, $outra)['status'])->toBe('ja_executada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(101)
        ->and($this->canal->chamadas[0]['business_id'])->toBe(98)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);
});

it('UC-MOTOR-320 · título grande: pago some do lembrete; cliente que não quer receber e título da outra empresa não viram mensagem', function () {
    DB::table('fin_titulos')->where('business_id', 98)->where('id', 1)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    expect(revAcCartao(98, revAcTituloGrande())['status'])->toBe('dispensada');

    DB::table('fin_titulos')->insert(['id' => 4, 'business_id' => 98, 'numero' => 'R-202', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 102, 'valor_aberto' => 3000, 'vencimento' => '2026-12-16']);
    expect(revAcCartao(98, revAcTituloGrande(98, [4 => 3000.0], 102))['status'])->not->toBe('pronto');

    // A tarefa da 98 que aponta para o título 9 (da 99) não acha título nenhum.
    expect(revAcCartao(98, revAcTituloGrande(98, [9 => 9000.0], 201))['status'])->toBe('dispensada')
        ->and($this->canal->chamadas)->toBe([]);
});

// ── UC-MOTOR-321 · pedir prorrogação ao fornecedor no furo de caixa ─────────────

it('UC-MOTOR-321 · furo de caixa: recado exato ao fornecedor do maior pagamento com celular, pedindo a nova data', function () {
    $cartao = revAcCartao(98, revAcFuro());

    // O maior (6000) é de fornecedor sem celular: vai para o próximo, a Lonas Sul (4000, vence 18/12).
    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['destinatario'])->toBe(['tipo' => 'fornecedor', 'pessoa_id' => 110, 'nome' => 'Lonas Sul Ltda', 'celular_final' => '2222'])
        ->and($cartao['texto_livre'])->toBeFalse()
        ->and($cartao['mensagem'])->toBe(
            "Olá! Tudo bem? Aqui é da Gráfica Noventa e Oito.\n\n"
            .'Temos um pagamento de '.revAcRs(4000).' com vencimento em 18/12/2026.'
            ."\nConseguimos prorrogar para 02/01/2027? Se puder, me confirme por aqui.\n\nObrigado!"
        )
        ->and($cartao['campos']['titulo_id'])->toBe(2)
        ->and($cartao['campos']['nova_data'])->toBe('2027-01-02');

    // Ninguém com celular: diz por quê, e nada é preparado para sair.
    DB::table('contacts')->where('business_id', 98)->where('id', 110)->update(['mobile' => null]);
    $sem = revAcCartao(98, revAcFuro());
    expect($sem['status'])->toBe('sem_destinatario')->and($sem['motivo'])->toContain('fornecedor com celular');
});

it('UC-MOTOR-321 · furo de caixa: só sai depois da aprovação, com a chave de fornecedor ligada, uma vez e com o texto aprovado', function () {
    $t = revAcFuro();
    $cartao = revAcCartao(98, $t);

    // Sem o hash do que o dono viu, não aprova.
    expect(fn () => revAcAprovar(98, $t, null))->toThrow(DomainException::class, DecisaoDoDono::MENSAGEM_MUDOU);
    // Antes da aprovação, o executor não roda.
    expect(fn () => revAcRodar(98, $t))->toThrow(DomainException::class);

    $t = revAcAprovar(98, $t, $cartao['hash']);
    expect(revAcRecibo($t)['contexto']['preparado_hash'])->toBe($cartao['hash'])
        ->and(revAcRecibo($t)['contexto']['destinatario'])->toBe('fornecedor:110');

    // Chave de fornecedor desligada (padrão): nada sai, a mensagem fica guardada.
    $r = revAcRodar(98, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)->and($this->canal->chamadas)->toBe([]);

    // Ligada: um cartão novo aprovado sai uma vez, exatamente o texto aprovado (editado pelo dono).
    revAcLigarPessoa(98, 'fornecedor');
    $novo = revAcFuro();
    $visto = revAcCartao(98, $novo);
    $editado = str_replace('Se puder, me confirme por aqui.', 'Me avisa se der.', (string) $visto['mensagem']);
    $novo = revAcAprovar(98, $novo, $visto['hash'], $editado);
    expect(revAcRodar(98, $novo)['status'])->toBe('enviada')
        ->and(revAcRodar(98, $novo)['status'])->toBe('ja_executada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0])->toBe(['tipo' => 'avisar', 'business_id' => 98, 'contact_id' => 110, 'texto' => $editado]);

    // O valor vem do sistema: editar o valor em reais não aprova.
    $outro = revAcFuro();
    $v = revAcCartao(98, $outro);
    expect(fn () => revAcAprovar(98, $outro, $v['hash'], str_replace(revAcRs(4000), revAcRs(400), (string) $v['mensagem'])))
        ->toThrow(InvalidArgumentException::class);
});

it('UC-MOTOR-321 · furo de caixa: controle nunca executa; outra empresa não acha a tarefa nem o pagamento', function () {
    revAcLigarPessoa(98, 'fornecedor');
    revAcLigarPessoa(99, 'fornecedor');
    $controle = revAcFuro(98, [2 => 4000.0]);
    Tarefa::query()->whereKey($controle->id)->update(['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    expect(fn () => revAcRodar(98, $controle))->toThrow(DomainException::class, 'controle');

    $t = revAcFuro();
    $t = revAcAprovar(98, $t, revAcCartao(98, $t)['hash']);
    expect(fn () => revAcRodar(99, $t))->toThrow(ModelNotFoundException::class);

    // A tarefa da 99 que aponta para o pagamento 2 (da 98) não acha nada para pedir.
    expect(revAcCartao(99, revAcFuro(99, [2 => 4000.0]))['status'])->toBe('dispensada');
    $da99 = revAcCartao(99, revAcFuro(99, [10 => 5000.0]));
    expect($da99['destinatario']['pessoa_id'])->toBe(210)
        ->and($da99['mensagem'])->toContain('Aqui é da Gráfica Noventa e Nove.')
        ->and($this->canal->chamadas)->toBe([]);
});

// ── UC-MOTOR-322 · avisar o contador do certificado vencendo ────────────────────

it('UC-MOTOR-322 · certificado vencendo: recado exato ao contador da empresa; renovado ou sem contador, nada a mandar', function () {
    $t = revAcCertificado();
    $cartao = revAcCartao(98, $t);

    // Dois contadores no cadastro: vai para o primeiro cadastrado, e o cartão conta o outro.
    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['destinatario'])->toBe(['tipo' => 'parceiro', 'pessoa_id' => 120, 'nome' => 'Contabilidade Exata', 'celular_final' => '7777', 'papel' => 'contador'])
        ->and($cartao['campos']['outros_contadores'])->toBe(1)
        ->and($cartao['mensagem'])->toBe(
            "Olá! Aqui é da Gráfica Noventa e Oito.\n\n"
            ."O certificado digital A1 da empresa vence em 20/12/2026.\n"
            ."Você pode nos ajudar com a renovação antes dessa data? Sem ele não conseguimos emitir as notas.\n\nObrigado!"
        );

    // Só sai com a chave de parceiro ligada, depois da aprovação, uma vez.
    $t = revAcAprovar(98, $t, $cartao['hash']);
    expect(revAcRodar(98, $t)['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO);
    revAcLigarPessoa(98, 'parceiro');
    $t2 = revAcCertificado();
    $t2 = revAcAprovar(98, $t2, revAcCartao(98, $t2)['hash']);
    expect(revAcRodar(98, $t2)['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(120)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);

    // Renovado (outro ativo válido além): nada a mandar.
    DB::table('nfe_certificados')->insert(['id' => 703, 'business_id' => 98, 'ativo' => true, 'valido_ate' => '2027-12-20', 'cnpj_titular' => null, 'deleted_at' => null]);
    expect(revAcCartao(98, revAcCertificado())['status'])->toBe('dispensada');

    // Sem contador no cadastro: diz como cadastrar.
    DB::table('contacts')->where('business_id', 98)->whereIn('id', [120, 121])->update(['mobile' => null]);
    $sem = revAcCartao(98, revAcCertificado(98, 703));
    expect($sem['status'])->toBe('sem_destinatario')->and($sem['motivo'])->toBe(AvisarContadorCertificadoAcao::SEM_CONTADOR);
});

it('UC-MOTOR-322 · certificado: a empresa 99 só fala com o próprio contador e não lê o certificado da 98', function () {
    expect(revAcCartao(99, revAcCertificado(99, 701))['status'])->toBe('dispensada');

    $da99 = revAcCartao(99, revAcCertificado(99, 702));
    expect($da99['destinatario']['pessoa_id'])->toBe(220)
        ->and($da99['mensagem'])->toContain('vence em 21/12/2026');
});

// ── UC-MOTOR-323 · avisar o contador da NF-e rejeitada ──────────────────────────

it('UC-MOTOR-323 · NF-e rejeitada: recado exato ao contador com o motivo e o caminho; nada vai à SEFAZ', function () {
    $antes = DB::table('nfe_emissoes')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    $t = revAcNfe();
    $cartao = revAcCartao(98, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['destinatario']['pessoa_id'])->toBe(120)
        ->and($cartao['mensagem'])->toBe(
            "Olá! Aqui é da Gráfica Noventa e Oito.\n\n"
            .'A NF-e nº 1-123, de '.revAcRs(1500).', foi rejeitada pela SEFAZ (código 778): Informado NCM inexistente.'
            ."\nO que costuma resolver: o NCM de algum produto não existe na tabela da Receita: corrigir o NCM no cadastro do produto."
            ."\nVocê pode conferir e nos orientar? Depois corrigimos e emitimos de novo por aqui.\n\nObrigado!"
        );

    revAcLigarPessoa(98, 'parceiro');
    $t = revAcAprovar(98, $t, $cartao['hash']);
    expect(revAcRodar(98, $t)['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);

    // A nota não é tocada nem retransmitida: o motor só avisa.
    expect(DB::table('nfe_emissoes')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all())->toBe($antes);

    // Autorizada depois (nova emissão da mesma venda): nada a mandar.
    DB::table('nfe_emissoes')->insert(['id' => 803, 'business_id' => 98, 'transaction_id' => 900, 'modelo' => '55', 'serie' => '1', 'numero' => '124', 'status' => 'autorizada', 'valor_total' => 1500, 'created_at' => now(), 'updated_at' => now()]);
    expect(revAcCartao(98, revAcNfe())['status'])->toBe('dispensada');

    // A 98 não lê a nota da 99.
    expect(revAcCartao(98, revAcNfe(98, 802))['status'])->toBe('dispensada');
});

it('UC-MOTOR-323 · o caminho da correção segue o código da SEFAZ; erro no envio pede conferir internet e certificado', function () {
    expect(AvisarContadorNfeAcao::caminho('rejeitada', '210'))->toBe('a inscrição estadual do cliente está errada no cadastro')
        ->and(AvisarContadorNfeAcao::caminho('rejeitada', '204'))->toContain('não duplicar')
        ->and(AvisarContadorNfeAcao::caminho('rejeitada', '999'))->toBe(AvisarContadorNfeAcao::CAMINHO_GERAL)
        ->and(AvisarContadorNfeAcao::caminho('rejeitada', null))->toBe(AvisarContadorNfeAcao::CAMINHO_GERAL)
        ->and(AvisarContadorNfeAcao::caminho('erro_envio', '778'))->toBe(AvisarContadorNfeAcao::CAMINHO_ENVIO);
});

// ── UC-MOTOR-324 · proposta de preço do orçamento ───────────────────────────────

it('UC-MOTOR-324 · margem do orçamento: o cartão mostra a proposta exata; aprovada, fica guardada e o orçamento não muda', function () {
    $t = revAcOrcamento();
    $cartao = revAcCartao(98, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['canal'])->toBe(RascunhoDoGerente::CANAL)
        ->and($cartao['destinatario'])->toBeNull()
        ->and($cartao['mensagem'])->toBe(implode("\n", [
            'Proposta de preço do orçamento ORC-77 (Ana Souza).',
            'Hoje: subtotal '.revAcRs(1000).', desconto '.revAcRs(100).', preço final '.revAcRs(900).'. Custo previsto '.revAcRs(760).': margem de 15,6%.',
            'Para a margem mínima de 20,0%: subtotal de '.revAcRs(1050).', '.revAcRs(50).' a mais (+5,0%).',
            'Outra saída: baixar o desconto para '.revAcRs(50).'.',
            'Quem muda o preço é você, no orçamento. O motor não altera nada.',
        ]))
        ->and($cartao['campos']['subtotal_proposto'])->toBe(1050.0);

    $t = revAcAprovar(98, $t, $cartao['hash']);
    expect(revAcRecibo($t)['previa'])->toBe($cartao['mensagem'])
        ->and(revAcRecibo($t)['contexto']['preparado_hash'])->toBe($cartao['hash']);

    $r = revAcRodar(98, $t);
    expect($r['status'])->toBe(RascunhoDoGerente::REGISTRADO)
        ->and(revAcRodar(98, $t)['status'])->toBe('ja_executada');

    $linhas = DB::table('forja_motor_rascunhos')->get();
    expect($linhas)->toHaveCount(1)
        ->and((int) $linhas[0]->business_id)->toBe(98)
        ->and((int) $linhas[0]->tarefa_id)->toBe((int) $t->id)
        ->and($linhas[0]->alvo_tipo)->toBe('orcamento')
        ->and((int) $linhas[0]->alvo_id)->toBe(501)
        ->and($linhas[0]->texto)->toBe($cartao['mensagem'])
        ->and($linhas[0]->status)->toBe('aberto')
        ->and((int) $linhas[0]->criado_por)->toBe(7);

    // REGRA MESTRE: o orçamento continua com o mesmo preço; nenhum canal foi chamado.
    $o = DB::table('comvis_orcamentos')->where('id', 501)->first();
    expect((float) $o->subtotal)->toBe(1000.0)->and((float) $o->desconto)->toBe(100.0)->and($o->status)->toBe('enviado')
        ->and($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-324 · orçamento fechado, já repreçado ou de outra empresa: nada a propor', function () {
    expect(revAcCartao(99, revAcOrcamento(99, 501))['status'])->toBe('dispensada');

    DB::table('comvis_orcamentos')->where('id', 501)->update(['subtotal' => 1100]);
    expect(revAcCartao(98, revAcOrcamento())['motivo'])->toContain('já está na margem mínima');

    DB::table('comvis_orcamentos')->where('id', 501)->update(['subtotal' => 1000, 'status' => 'aprovado']);
    expect(revAcCartao(98, revAcOrcamento())['motivo'])->toContain('não está mais aberto');
});

// ── UC-MOTOR-325 · proposta de preço do produto ─────────────────────────────────

it('UC-MOTOR-325 · preço do produto: o cartão mostra o preço sugerido exato; aprovado, fica guardado e o cadastro não muda', function () {
    $t = revAcProduto();
    $cartao = revAcCartao(98, $t);

    expect($cartao['mensagem'])->toBe(implode("\n", [
        'Proposta de preço: Banner 1x1.',
        'Custo de compra cadastrado: '.revAcRs(50).'. Preço de venda cadastrado: '.revAcRs(45).'.',
        'Nos últimos 30 dias, 3 vendas saíram abaixo do custo (menor preço: '.revAcRs(40).'), com '.revAcRs(25).' de prejuízo.',
        'Preço sugerido: '.revAcRs(62.5).', para a margem mínima de 20,0% ('.revAcRs(17.5).' a mais).',
        'Quem muda o preço é você, no cadastro do produto. O motor não altera nada.',
    ]))
        ->and($cartao['campos']['tipo'])->toBe('preco')
        ->and($cartao['campos']['preco_proposto'])->toBe(62.5);

    $t = revAcAprovar(98, $t, $cartao['hash']);
    expect(revAcRodar(98, $t)['status'])->toBe(RascunhoDoGerente::REGISTRADO);
    $linha = DB::table('forja_motor_rascunhos')->where('business_id', 98)->first();
    expect($linha->alvo_tipo)->toBe('variacao')->and((int) $linha->alvo_id)->toBe(6011)
        ->and(json_decode((string) $linha->dados, true)['preco_proposto'])->toBe(62.5);

    $v = DB::table('variations')->where('id', 6011)->first();
    expect((float) $v->default_sell_price)->toBe(45.0)->and((float) $v->default_purchase_price)->toBe(50.0);

    // Arredonda para cima no centavo: nunca abaixo da margem mínima.
    expect(PropostaDePrecoProdutoAcao::precoMinimo(10.01, 0.20))->toBe(12.52)
        ->and(PropostaDePrecoProdutoAcao::precoMinimo(50.0, 0.20))->toBe(62.5);
});

it('UC-MOTOR-325 · preço cadastrado que já cobre: o rascunho fala do desconto; produto da outra empresa não é lido', function () {
    DB::table('variations')->where('id', 6011)->update(['default_sell_price' => 70]);
    $cartao = revAcCartao(98, revAcProduto());
    expect($cartao['campos']['tipo'])->toBe('desconto')
        ->and($cartao['campos']['preco_proposto'])->toBeNull()
        ->and($cartao['mensagem'])->toContain('o prejuízo veio do desconto na venda. Sugestão: não vender abaixo de '.revAcRs(50).'.');

    expect(revAcCartao(98, revAcProduto(98, 6021))['status'])->toBe('dispensada');
});

// ── UC-MOTOR-326 · lista de ligação das vendas do mês ───────────────────────────

it('UC-MOTOR-326 · vendas do mês: rascunho com os clientes que pararam de comprar, para a equipe ligar; nada vai a cliente', function () {
    $t = revAcVendas();
    $cartao = revAcCartao(98, $t);

    // Fora: o balcão, quem já voltou a comprar (Diego), venda que não é final e cliente da outra empresa.
    expect($cartao['mensagem'])->toBe(implode("\n", [
        'Clientes para ligar: compravam nos 90 dias antes de 01/12/2026 e não compraram desde então.',
        '1. Ana Souza: '.revAcRs(3000).' em 1 compra, a última em 20/10/2026',
        '2. Bruno Lima: '.revAcRs(2000).' em 2 compras, a última em 20/11/2026',
        'Vendas do período até o cartão: '.revAcRs(4000).' de '.revAcRs(6000).' esperados.',
        'A lista é só para a equipe. Nada é mandado ao cliente.',
    ]))
        ->and($cartao['mensagem'])->not->toContain('48');

    revAcLigarCliente(98);
    $t = revAcAprovar(98, $t, $cartao['hash']);
    expect(revAcRodar(98, $t)['status'])->toBe(RascunhoDoGerente::REGISTRADO)
        ->and(DB::table('forja_motor_rascunhos')->where('business_id', 98)->value('alvo_tipo'))->toBe('vendas_mes')
        ->and($this->canal->chamadas)->toBe([]);

    // Ninguém parado: nada a guardar.
    DB::table('transactions')->insert([
        ['business_id' => 98, 'contact_id' => 101, 'type' => 'sell', 'status' => 'final', 'final_total' => 10, 'transaction_date' => '2026-12-02 10:00:00'],
        ['business_id' => 98, 'contact_id' => 102, 'type' => 'sell', 'status' => 'final', 'final_total' => 10, 'transaction_date' => '2026-12-03 10:00:00'],
    ]);
    expect(revAcCartao(98, revAcVendas())['status'])->toBe('dispensada');
});

// ── UC-MOTOR-327 · o rascunho aprovado é o que foi visto ────────────────────────

it('UC-MOTOR-327 · rascunho: hash diferente do visto não aprova; números que mudaram depois são guardados com aviso; controle e outra empresa nunca', function () {
    $t = revAcOrcamento();
    expect(fn () => revAcAprovar(98, $t, str_repeat('a', 64)))->toThrow(DomainException::class, DecisaoDoDono::MENSAGEM_MUDOU);

    $t = revAcAprovar(98, $t, revAcCartao(98, $t)['hash']);
    // O custo de um item mudou entre a aprovação e a rodada: guarda o rascunho de hoje e diz.
    DB::table('comvis_orcamento_itens')->where('orcamento_id', 501)->update(['custo_previsto' => 720]);
    $r = revAcRodar(98, $t);
    expect($r['status'])->toBe(RascunhoDoGerente::REGISTRADO)
        ->and($r['motivo'])->toContain('Os números mudaram desde a aprovação')
        ->and(DB::table('forja_motor_rascunhos')->where('tarefa_id', $t->id)->value('texto'))->toContain(revAcRs(780));

    $controle = revAcProduto();
    Tarefa::query()->whereKey($controle->id)->update(['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    expect(fn () => revAcRodar(98, $controle))->toThrow(DomainException::class, 'controle');

    $p = revAcProduto();
    $p = revAcAprovar(98, $p, revAcCartao(98, $p)['hash']);
    expect(fn () => revAcRodar(99, $p))->toThrow(ModelNotFoundException::class)
        ->and(DB::table('forja_motor_rascunhos')->where('tarefa_id', $p->id)->count())->toBe(0);
});

// ── UC-MOTOR-328 · a tela dona lê a proposta pelo contrato; o cartão diz o que acontece ──

it('UC-MOTOR-328 · contrato RascunhosDoGerente: só leitura, só a própria empresa, só os abertos', function () {
    foreach ([98, 99] as $biz) {
        $t = revAcOrcamento($biz, $biz === 98 ? 501 : 502);
        $t = revAcAprovar($biz, $t, revAcCartao($biz, $t)['hash']);
        revAcRodar($biz, $t);
    }
    $rascunhos = app(RascunhosDoGerente::class);

    $da98 = $rascunhos->abertos(98, 'orcamento', 501);
    expect($da98)->toHaveCount(1)
        ->and($da98[0]['alvo_id'])->toBe(501)
        ->and((float) $da98[0]['dados']['subtotal_proposto'])->toBe(1050.0) // o JSON do MySQL guarda 1050.0 como 1050
        ->and($rascunhos->abertos(98, 'orcamento', 502))->toBe([])
        ->and($rascunhos->abertos(99, 'orcamento'))->toHaveCount(1)
        ->and($rascunhos->abertos(98, 'desconhecido'))->toBe([]);

    DB::table('forja_motor_rascunhos')->where('business_id', 98)->update(['status' => 'aplicado']);
    expect($rascunhos->abertos(98, 'orcamento'))->toBe([]);
});

it('UC-MOTOR-328 · o cartão mostra o rascunho só para ler e o próximo passo diz que nada sai; recado de fonte tem os valores travados', function () {
    $tela = new class extends MotorController
    {
        /** @return array<string, mixed>|null */
        public function mensagem(int $biz, Tarefa $t): ?array
        {
            return $this->mensagemDoCartao($biz, $t);
        }

        public function aprovacao(int $biz, Tarefa $t): string
        {
            return $this->textoDaAprovacao($biz, $t);
        }
    };

    $orc = revAcOrcamento();
    $m = $tela->mensagem(98, $orc);
    expect($m['status'])->toBe(RascunhoDoGerente::NO_CARTAO)
        ->and($m['texto'])->toBe(revAcCartao(98, $orc)['mensagem'])
        ->and($m['livre'])->toBeFalse()
        ->and(app(EstadoDoCartao::class)->estadoDaProposta($orc, $m, false)['proximo'])->toContain('Nada sai da empresa');
    $orc = revAcAprovar(98, $orc, $m['hash']);
    expect($tela->aprovacao(98, $orc))->toContain('Nada sai da empresa');
    revAcRodar(98, $orc);
    expect(app(EstadoDoCartao::class)->estados(98, [$orc->refresh()])[(int) $orc->id]['chave'])->toBe('feito');

    $furo = $tela->mensagem(98, revAcFuro());
    expect($furo['para'])->toBe('fornecedor')
        ->and($furo['livre'])->toBeFalse()
        ->and($furo['valores'])->toBe(['4.000,00'])
        ->and($furo['envio_ligado'])->toBeFalse()
        ->and($furo['destinatario']['celular'])->toBe('(••) •••••-2222');

    $cert = $tela->mensagem(98, revAcCertificado());
    expect($cert['para'])->toBe('parceiro')->and($cert['para_rotulo'])->toBe('contador');
});

// ── UC-MOTOR-329 · travas que valem para todas ──────────────────────────────────

it('UC-MOTOR-329 · recados nunca ficam em "faz e me avisa"; as sete ações estão registradas; nenhuma fala com a SEFAZ nem grava por cima', function () {
    $degraus = app(DegrausDeConfianca::class);
    foreach (['revisar_furo_caixa', 'renovar_certificado', 'corrigir_nfe_rejeitada'] as $acao) {
        expect($degraus->podeFazerSozinho($acao))->toBeFalse()
            ->and(app(ExecutorDeAcoes::class)->acao($acao))->toBeInstanceOf(AcaoAPessoa::class);
    }
    // Lembrete do título grande fora da lista de envio: o motor não faz sozinho.
    expect($degraus->podeFazerSozinho('lembrar_titulo_grande'))->toBeFalse();
    foreach (['revisar_margem_orcamento', 'revisar_preco_produto', 'revisar_vendas_mes'] as $acao) {
        expect(app(ExecutorDeAcoes::class)->acao($acao))->toBeInstanceOf(RascunhoDoGerente::class)
            ->and(app(ExecutorDeAcoes::class)->acao($acao)->chegaAoCliente())->toBeFalse();
    }

    $dir = base_path('Modules/Forja/Services/Motor/Acoes/');
    foreach (['LembrarTituloGrandeAcao', 'PedirProrrogacaoAcao', 'AvisarContadorCertificadoAcao', 'AvisarContadorNfeAcao', 'RecadoDoGerente', 'RascunhoDoGerente', 'PropostaDePrecoOrcamentoAcao', 'PropostaDePrecoProdutoAcao', 'ListaDeLigacaoAcao'] as $classe) {
        $codigo = (string) file_get_contents($dir.$classe.'.php');
        // Nenhuma conversa com a SEFAZ, com o módulo fiscal ou com um canal: o recado sai pelo executor do recado.
        expect($codigo)->not->toMatch('/Modules\\\\(NfeBrasil|NFSe|Fiscal|Whatsapp)\\\\|Mail::to|Notification::send|->enviar\(|->transmitir\(/')
            ->and($codigo)->not->toMatch("/DB::table\\('(comvis_orcamentos|comvis_orcamento_itens|variations|products|fin_titulos|nfe_emissoes|nfe_certificados)'\\)\\s*->[^;]*->(update|insert|delete)\\(/");
    }
    // O único lugar onde um rascunho escreve é a tabela do próprio motor.
    $base = (string) file_get_contents($dir.'RascunhoDoGerente.php');
    expect(substr_count($base, 'insertGetId('))->toBe(1)
        ->and($base)->toContain("public const TABELA = 'forja_motor_rascunhos'")
        ->and($base)->not->toContain('->update(');
});
