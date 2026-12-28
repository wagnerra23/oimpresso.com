<?php

declare(strict_types=1);

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\Motor\InstalacaoEmRiscoSinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\ArteEsperandoAprovacaoFonte;
use Modules\Forja\Services\Motor\Fontes\FeriasVencendoFonte;
use Modules\Forja\Services\Motor\Fontes\InstalacaoEmRiscoFonte;
use Modules\Forja\Services\Motor\Fontes\NotaSemManifestacaoFonte;
use Modules\Forja\Services\Motor\Fontes\PontoComDivergenciaFonte;
use Modules\Forja\Services\Motor\Fontes\RefugoAcimaDoNormalFonte;
use Modules\Forja\Services\Motor\RegistroDeFontes;
use Modules\NfeBrasil\Services\Motor\NotaRecebidaSemManifestacaoSinal;
use Modules\Ponto\Services\Motor\FeriasVencendoSinal;
use Modules\Ponto\Services\Motor\PontoComDivergenciaSinal;
use Modules\Producao\Services\Motor\ArteEsperandoClienteSinal;
use Modules\Producao\Services\Motor\RefugoAcimaDoNormalSinal;

uses(Tests\TestCase::class);

/**
 * Onda D do gerente (US-FORJA-014), parte 4: seis fontes cujo fato mora no módulo dono e chega
 * pelo contrato `SinaisDoModulo` (Produção, Comunicação Visual, NF-e e Ponto). Cada fonte propõe
 * no caso certo, com título e valor certos, mede no banco e nunca enxerga outra empresa.
 *
 * Empresas fictícias 98 e 99 (nunca a 4 nem a 1). Tabelas de origem sintéticas, só com as colunas
 * que os sinais leem; as do motor não são usadas (só candidatas e medida). Sinais marcados com a
 * tag no próprio teste, como o provider do módulo dono faz. Só roda no sqlite :memory:.
 */
const ODP4_TABELAS = [
    'contacts', 'products', 'transactions', 'transaction_sell_lines', 'pcp_ordens', 'pcp_aprovacoes_arte',
    'pcp_refugos', 'pcp_consumos', 'comvis_orcamentos', 'comvis_os', 'cv_ordens_producao', 'cv_instalacoes',
    'nfe_dfe_recebidos', 'users', 'ponto_colaborador_config', 'ponto_apuracao_dia', 'essentials_leave_types',
    'essentials_leaves',
];

const ODP4_SINAIS = [
    ArteEsperandoClienteSinal::class, RefugoAcimaDoNormalSinal::class, InstalacaoEmRiscoSinal::class,
    NotaRecebidaSemManifestacaoSinal::class, PontoComDivergenciaSinal::class, FeriasVencendoSinal::class,
];

function odp4Derrubar(): void
{
    foreach (array_reverse(ODP4_TABELAS) as $t) {
        Schema::dropIfExists($t);
    }
}

function odp4MontarTabelas(): void
{
    odp4Derrubar();
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id')->nullable();
    });
    Schema::create('transaction_sell_lines', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('transaction_id');
        $t->decimal('quantity', 22, 4);
        $t->decimal('unit_price_inc_tax', 22, 4)->default(0);
    });
    Schema::create('pcp_ordens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id')->nullable();
        $t->unsignedInteger('transaction_sell_line_id')->nullable();
        $t->unsignedInteger('product_id')->nullable();
        $t->unsignedInteger('current_stage_id')->nullable();
        $t->decimal('quantidade', 22, 4)->default(0);
        $t->dateTime('pronta_em')->nullable();
        $t->dateTime('created_at')->nullable();
    });
    Schema::create('pcp_aprovacoes_arte', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('ordem_id');
        $t->unsignedInteger('versao')->default(1);
        $t->string('decisao')->nullable();
        $t->dateTime('decidido_em')->nullable();
        $t->dateTime('expira_em');
        $t->dateTime('created_at');
    });
    Schema::create('pcp_refugos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('ordem_id');
        $t->string('motivo');
        $t->decimal('quantidade', 22, 4);
        $t->dateTime('momento');
    });
    Schema::create('pcp_consumos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('ordem_id');
        $t->string('chave');
        $t->decimal('custo', 15, 2)->default(0);
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contato_id')->nullable();
        $t->decimal('total', 15, 2)->default(0);
    });
    Schema::create('comvis_os', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('orcamento_id')->nullable();
        $t->string('numero');
        $t->decimal('valor_total', 15, 2)->default(0);
    });
    Schema::create('cv_ordens_producao', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('codigo');
        $t->decimal('total', 15, 2)->default(0);
        $t->unsignedInteger('contato_id')->nullable();
    });
    Schema::create('cv_instalacoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('ordem_id')->nullable();
        $t->unsignedBigInteger('os_id')->nullable();
        $t->string('status');
        $t->dateTime('data_agendada')->nullable();
        $t->dateTime('data_fim')->nullable();
        $t->dateTime('data_realizada')->nullable();
        $t->text('equipe_user_ids_json')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('nfe_dfe_recebidos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('nome_emitente')->nullable();
        $t->decimal('valor_total', 15, 2)->default(0);
        $t->dateTime('data_emissao')->nullable();
        $t->dateTime('prazo_confirmacao_em')->nullable();
        $t->string('status_manifestacao');
        $t->dateTime('manifestado_em')->nullable();
    });
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('first_name');
        $t->string('last_name')->nullable();
    });
    Schema::create('ponto_colaborador_config', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('matricula')->nullable();
        $t->boolean('controla_ponto')->default(true);
        $t->date('admissao')->nullable();
        $t->date('desligamento')->nullable();
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('ponto_apuracao_dia', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('colaborador_config_id');
        $t->date('data');
        $t->string('estado');
        $t->integer('prevista_carga_minutos')->default(0);
        $t->integer('realizada_trabalhada_minutos')->default(0);
        $t->integer('falta_minutos')->default(0);
        $t->text('divergencias')->nullable();
    });
    Schema::create('essentials_leave_types', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('leave_type');
        $t->boolean('ferias_clt')->default(false);
    });
    Schema::create('essentials_leaves', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->unsignedInteger('essentials_leave_type_id');
        $t->date('start_date');
        $t->date('end_date');
        $t->string('status');
    });

    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 98, 'name' => 'Gráfica Alfa'],
        ['id' => 11, 'business_id' => 98, 'name' => 'Loja Beta'],
        ['id' => 20, 'business_id' => 99, 'name' => 'Cliente da Outra'],
    ]);
    DB::table('products')->insert([
        ['id' => 1, 'business_id' => 98, 'name' => 'Banner lona'],
        ['id' => 2, 'business_id' => 99, 'name' => 'Produto da Outra'],
    ]);
}

function odp4Ctx(int $biz): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-14'), (array) config('projectmgmt.motor', []), null, 100000.0);
}

/** @return array<string, Candidata> por chave */
function odp4PorChave(array $candidatas): array
{
    $saida = [];
    foreach ($candidatas as $c) {
        $saida[$c->chave] = $c;
    }

    return $saida;
}

function odp4Tarefa(int $biz, string $acao, array $explicacao, float $rs, string $data = '2026-12-14'): Tarefa
{
    return new Tarefa(['business_id' => $biz, 'ciclo_data' => $data, 'acao_tipo' => $acao, 'explicacao' => $explicacao, 'rs_em_jogo' => $rs]);
}

/** Roda `$fn` como numa instalação sem os módulos donos: nenhum sinal marcado com a tag. */
function odp4SemModulosDonos(callable $fn): mixed
{
    $app = app();
    $antes = (fn () => $this->tags)->call($app);
    (function () {
        unset($this->tags[SinaisDoModulo::TAG]);
    })->call($app);
    try {
        return $fn();
    } finally {
        (function () use ($antes) {
            $this->tags = $antes;
        })->call($app);
    }
}

/** Venda da empresa com uma linha (quantidade × unitário) e a OS por item dela. */
function odp4OrdemComVenda(int $biz, int $ordemId, ?int $contato, float $qtd, float $unit, array $extra = []): void
{
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'contact_id' => $contato]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'quantity' => $qtd, 'unit_price_inc_tax' => $unit]);
    DB::table('pcp_ordens')->insert(array_merge([
        'id' => $ordemId, 'business_id' => $biz, 'transaction_id' => $venda, 'transaction_sell_line_id' => $linha,
        'product_id' => $biz === 98 ? 1 : 2, 'quantidade' => $qtd, 'created_at' => '2026-12-01 08:00:00',
    ], $extra));
}

function odp4PedidoArte(int $biz, int $ordemId, string $enviado, string $expira, ?string $decisao = null, ?string $decididoEm = null): int
{
    return (int) DB::table('pcp_aprovacoes_arte')->insertGetId([
        'business_id' => $biz, 'ordem_id' => $ordemId, 'versao' => 1, 'decisao' => $decisao,
        'decidido_em' => $decididoEm, 'expira_em' => $expira, 'created_at' => $enviado,
    ]);
}

function odp4Pessoa(int $biz, int $colabId, int $userId, string $nome, string $sobrenome, array $extra = []): void
{
    DB::table('users')->insert(['id' => $userId, 'business_id' => $biz, 'first_name' => $nome, 'last_name' => $sobrenome]);
    DB::table('ponto_colaborador_config')->insert(array_merge([
        'id' => $colabId, 'business_id' => $biz, 'user_id' => $userId, 'matricula' => 'M-'.$colabId,
        'controla_ponto' => true, 'admissao' => '2024-02-01',
    ], $extra));
}

function odp4Apuracao(int $biz, int $id, int $colabId, string $data, string $estado, array $chaves, int $falta = 0): void
{
    DB::table('ponto_apuracao_dia')->insert([
        'id' => $id, 'business_id' => $biz, 'colaborador_config_id' => $colabId, 'data' => $data, 'estado' => $estado,
        'falta_minutos' => $falta, 'divergencias' => json_encode(array_map(static fn (string $c): array => ['chave' => $c], $chaves)),
    ]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 05:30:00'));
    odp4MontarTabelas();
    app()->tag(ODP4_SINAIS, SinaisDoModulo::TAG);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    odp4Derrubar();
});

// ── Registro ────────────────────────────────────────────────────────────────

it('UC-MOTOR-360 · as seis fontes estão no catálogo, cada uma no objetivo dela e com o sinal do módulo dono', function () {
    $registro = app(RegistroDeFontes::class);
    $esperado = [
        ArteEsperandoAprovacaoFonte::ACAO => 'entrega',
        InstalacaoEmRiscoFonte::ACAO      => 'entrega',
        PontoComDivergenciaFonte::ACAO    => 'entrega',
        FeriasVencendoFonte::ACAO         => 'entrega',
        RefugoAcimaDoNormalFonte::ACAO    => 'margem',
        NotaSemManifestacaoFonte::ACAO    => 'fiscal',
    ];
    foreach ($esperado as $acao => $objetivo) {
        $fonte = $registro->porAcao($acao);
        expect($fonte)->not->toBeNull("fonte de {$acao} fora do catálogo")
            ->and($fonte->objetivo())->toBe($objetivo)
            ->and($fonte->janelaDias())->toBeGreaterThan(0);
    }

    $leitor = app(\App\Contracts\Motor\LeitorDeSinais::class);
    foreach (['arte_esperando_cliente', 'refugo_acima_do_normal', 'instalacao_em_risco', 'nota_recebida_sem_manifestacao', 'ponto_com_divergencia', 'ferias_vencendo'] as $sinal) {
        expect($leitor->porNome($sinal))->not->toBeNull("sinal {$sinal} sem implementação");
    }
});

// ── Entrega · arte esperando o cliente aprovar ──────────────────────────────

it('UC-MOTOR-361 · arte sem resposta do cliente há 2 dias ou mais vira cobrança, com cliente e valor da venda', function () {
    odp4OrdemComVenda(98, 501, 10, 2, 600);
    odp4PedidoArte(98, 501, '2026-12-11 10:00:00', '2026-12-18 10:00:00');
    // Enviada ontem: ainda dentro do prazo de 2 dias.
    odp4OrdemComVenda(98, 502, 11, 1, 300);
    odp4PedidoArte(98, 502, '2026-12-13 09:00:00', '2026-12-20 09:00:00');
    // OS já pronta: fora.
    odp4OrdemComVenda(98, 503, 10, 1, 300, ['pronta_em' => '2026-12-12 17:00:00']);
    odp4PedidoArte(98, 503, '2026-12-01 09:00:00', '2026-12-08 09:00:00');
    // O pedido mais recente já tem resposta: o antigo, sem resposta, não conta.
    odp4OrdemComVenda(98, 504, 10, 1, 300);
    odp4PedidoArte(98, 504, '2026-12-01 09:00:00', '2026-12-08 09:00:00');
    odp4PedidoArte(98, 504, '2026-12-05 09:00:00', '2026-12-12 09:00:00', 'reprovada', '2026-12-06 11:00:00');
    // Sem venda e com o link vencido: entra com valor zero e o aviso do link.
    DB::table('pcp_ordens')->insert(['id' => 505, 'business_id' => 98, 'product_id' => 1, 'quantidade' => 1, 'created_at' => '2026-11-30 08:00:00']);
    odp4PedidoArte(98, 505, '2026-12-01 09:00:00', '2026-12-08 09:00:00');

    $c = odp4PorChave(app(ArteEsperandoAprovacaoFonte::class)->candidatas(odp4Ctx(98)));

    expect(array_keys($c))->toBe(['op:501', 'op:505']);
    expect($c['op:501']->titulo)->toStartWith('Cobrar Gráfica Alfa pela aprovação da arte da OP 501: esperando há 3 dias,')
        ->and($c['op:501']->titulo)->toEndWith('1.200,00')
        ->and($c['op:501']->rsEmJogo)->toBe(1200.0)
        ->and($c['op:501']->urgencia)->toBe(1.75)
        ->and($c['op:501']->assunto())->toBe('cliente:10')
        ->and($c['op:501']->prazoCurto)->toBeFalse()
        ->and($c['op:501']->objetivo)->toBe('entrega');
    expect($c['op:505']->titulo)->toStartWith('Cobrar o cliente pela aprovação da arte da OP 505: esperando há 13 dias e o link venceu,')
        ->and($c['op:505']->rsEmJogo)->toBe(0.0)
        ->and($c['op:505']->acaoChave)->toBe('cobrar_aprovacao_arte:link_vencido')
        ->and($c['op:505']->prazoCurto)->toBeTrue()
        ->and($c['op:505']->urgencia)->toBe(2.5);
});

it('UC-MOTOR-362 · arte de outra empresa nunca vira cartão, nem por join com a venda da outra', function () {
    odp4OrdemComVenda(99, 901, 20, 5, 1000);
    odp4PedidoArte(99, 901, '2026-12-01 09:00:00', '2026-12-08 09:00:00');
    // OS da 98 apontando (por engano) para a venda da 99: entra sem cliente e sem valor.
    DB::table('pcp_ordens')->insert(['id' => 506, 'business_id' => 98, 'transaction_id' => 1, 'transaction_sell_line_id' => 1, 'product_id' => 1, 'quantidade' => 1, 'created_at' => '2026-12-01 08:00:00']);
    odp4PedidoArte(98, 506, '2026-12-10 09:00:00', '2026-12-17 09:00:00');

    $daUm = odp4PorChave(app(ArteEsperandoAprovacaoFonte::class)->candidatas(odp4Ctx(98)));
    $daOutra = odp4PorChave(app(ArteEsperandoAprovacaoFonte::class)->candidatas(odp4Ctx(99)));

    expect(array_keys($daUm))->toBe(['op:506'])
        ->and($daUm['op:506']->rsEmJogo)->toBe(0.0)
        ->and($daUm['op:506']->assunto())->toBe('op:506')
        ->and($daUm['op:506']->titulo)->not->toContain('Cliente da Outra');
    expect(array_keys($daOutra))->toBe(['op:901'])
        ->and($daOutra['op:901']->rsEmJogo)->toBe(5000.0);
    // Medir a OS da outra empresa pela 98: sem resultado.
    expect(app(ArteEsperandoAprovacaoFonte::class)->medir(98, odp4Tarefa(98, ArteEsperandoAprovacaoFonte::ACAO, ['ordem_id' => 901], 5000.0), CarbonImmutable::parse('2026-12-20')))->toBeNull();
});

it('UC-MOTOR-363 · rendeu = o cliente respondeu na janela; o valor só conta se aprovou', function () {
    odp4OrdemComVenda(98, 501, 10, 2, 600);
    $pedido = odp4PedidoArte(98, 501, '2026-12-11 10:00:00', '2026-12-18 10:00:00');
    $fonte = app(ArteEsperandoAprovacaoFonte::class);
    $tarefa = odp4Tarefa(98, ArteEsperandoAprovacaoFonte::ACAO, ['ordem_id' => 501], 1200.0);

    $semResposta = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-21'));
    expect($semResposta['sucesso'])->toBeFalse()->and($semResposta['rs_recuperado'])->toBe(0.0);

    DB::table('pcp_aprovacoes_arte')->where('id', $pedido)->update(['decisao' => 'aprovada', 'decidido_em' => '2026-12-15 10:00:00']);
    $aprovou = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-21'));
    expect($aprovou['sucesso'])->toBeTrue()->and($aprovou['rs_recuperado'])->toBe(1200.0);

    DB::table('pcp_aprovacoes_arte')->where('id', $pedido)->update(['decisao' => 'reprovada']);
    $reprovou = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-21'));
    expect($reprovou['sucesso'])->toBeTrue()->and($reprovou['rs_recuperado'])->toBe(0.0);
});

// ── Entrega · instalação em risco ───────────────────────────────────────────

it('UC-MOTOR-364 · instalação atrasada ou de amanhã sem equipe vira cartão, com OS, cliente e valor', function () {
    DB::table('comvis_orcamentos')->insert([
        ['id' => 701, 'business_id' => 98, 'contato_id' => 10, 'total' => 1200],
        ['id' => 702, 'business_id' => 98, 'contato_id' => 11, 'total' => 800],
    ]);
    DB::table('comvis_os')->insert([
        ['id' => 501, 'business_id' => 98, 'orcamento_id' => 701, 'numero' => 'OS-501', 'valor_total' => 1200],
        ['id' => 502, 'business_id' => 98, 'orcamento_id' => 702, 'numero' => 'OS-502', 'valor_total' => 0],
    ]);
    DB::table('cv_ordens_producao')->insert(['id' => 30, 'business_id' => 98, 'codigo' => 'OP-30', 'total' => 450, 'contato_id' => 10]);
    DB::table('cv_instalacoes')->insert([
        ['id' => 1, 'business_id' => 98, 'os_id' => 501, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-10 08:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[5]', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 98, 'os_id' => 502, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-15 14:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[]', 'deleted_at' => null],
        // Amanhã, com equipe: fora.
        ['id' => 3, 'business_id' => 98, 'os_id' => 502, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-15 09:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[5,6]', 'deleted_at' => null],
        // Concluída: fora.
        ['id' => 4, 'business_id' => 98, 'os_id' => 501, 'ordem_id' => null, 'status' => 'concluida', 'data_agendada' => '2026-12-09 08:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[5]', 'deleted_at' => null],
        // Em execução, termina depois de amanhã: no prazo.
        ['id' => 5, 'business_id' => 98, 'os_id' => 501, 'ordem_id' => null, 'status' => 'em_execucao', 'data_agendada' => '2026-12-12 08:00:00', 'data_fim' => '2026-12-16 18:00:00', 'data_realizada' => null, 'equipe_user_ids_json' => '[5]', 'deleted_at' => null],
        // Apagada: fora.
        ['id' => 6, 'business_id' => 98, 'os_id' => 501, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-05 08:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[5]', 'deleted_at' => '2026-12-06 10:00:00'],
        // Instalação antiga, presa à ordem de produção.
        ['id' => 8, 'business_id' => 98, 'os_id' => null, 'ordem_id' => 30, 'status' => 'agendada', 'data_agendada' => '2026-12-13 09:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[5]', 'deleted_at' => null],
    ]);

    $c = odp4PorChave(app(InstalacaoEmRiscoFonte::class)->candidatas(odp4Ctx(98)));

    expect(array_keys($c))->toBe(['instalacao:1', 'instalacao:2', 'instalacao:8']);
    expect($c['instalacao:1']->titulo)->toStartWith('Confirmar a instalação da OS-501 de Gráfica Alfa: era para 10/12, atrasada há 4 dias,')
        ->and($c['instalacao:1']->rsEmJogo)->toBe(1200.0)
        ->and($c['instalacao:1']->urgencia)->toBe(2.5)
        ->and($c['instalacao:1']->assunto())->toBe('cliente:10')
        ->and($c['instalacao:1']->acaoChave)->toBe('confirmar_instalacao:atrasada');
    expect($c['instalacao:2']->titulo)->toStartWith('Confirmar a instalação da OS-502 de Loja Beta amanhã às 14:00: falta definir a equipe,')
        ->and($c['instalacao:2']->rsEmJogo)->toBe(800.0) // OS sem valor: total do orçamento
        ->and($c['instalacao:2']->urgencia)->toBe(2.0)
        ->and($c['instalacao:2']->prazoCurto)->toBeTrue();
    expect($c['instalacao:8']->titulo)->toStartWith('Confirmar a instalação da OP-30 de Gráfica Alfa: era para 13/12, atrasada há 1 dia,')
        ->and($c['instalacao:8']->rsEmJogo)->toBe(450.0);
});

it('UC-MOTOR-365 · instalação de outra empresa nunca aparece, nem o valor da OS da outra', function () {
    DB::table('comvis_os')->insert(['id' => 901, 'business_id' => 99, 'orcamento_id' => null, 'numero' => 'OS-901', 'valor_total' => 9999]);
    DB::table('cv_instalacoes')->insert([
        ['id' => 70, 'business_id' => 99, 'os_id' => 901, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-01 08:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[1]', 'deleted_at' => null],
        // Instalação da 98 apontando (por engano) para a OS da 99.
        ['id' => 71, 'business_id' => 98, 'os_id' => 901, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-12 08:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[1]', 'deleted_at' => null],
    ]);

    $daUm = odp4PorChave(app(InstalacaoEmRiscoFonte::class)->candidatas(odp4Ctx(98)));

    expect(array_keys($daUm))->toBe(['instalacao:71'])
        ->and($daUm['instalacao:71']->rsEmJogo)->toBe(0.0)
        ->and($daUm['instalacao:71']->titulo)->toStartWith('Confirmar a instalação nº 71: era para 12/12, atrasada há 2 dias,')
        ->and($daUm['instalacao:71']->titulo)->not->toContain('OS-901');
    expect(array_keys(odp4PorChave(app(InstalacaoEmRiscoFonte::class)->candidatas(odp4Ctx(99)))))->toBe(['instalacao:70']);
    expect(app(InstalacaoEmRiscoFonte::class)->medir(98, odp4Tarefa(98, InstalacaoEmRiscoFonte::ACAO, ['instalacao_id' => 70, 'motivo' => 'atrasada'], 0.0), CarbonImmutable::parse('2026-12-20')))->toBeNull();
});

it('UC-MOTOR-366 · rendeu = instalação feita ou reagendada; equipe definida resolve a de amanhã', function () {
    DB::table('cv_instalacoes')->insert([
        ['id' => 1, 'business_id' => 98, 'os_id' => null, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-10 08:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[5]', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 98, 'os_id' => null, 'ordem_id' => null, 'status' => 'agendada', 'data_agendada' => '2026-12-15 14:00:00', 'data_fim' => null, 'data_realizada' => null, 'equipe_user_ids_json' => '[]', 'deleted_at' => null],
    ]);
    $fonte = app(InstalacaoEmRiscoFonte::class);
    $atrasada = odp4Tarefa(98, InstalacaoEmRiscoFonte::ACAO, ['instalacao_id' => 1, 'motivo' => 'atrasada'], 1200.0);
    $semEquipe = odp4Tarefa(98, InstalacaoEmRiscoFonte::ACAO, ['instalacao_id' => 2, 'motivo' => 'sem_equipe'], 800.0);
    $quando = CarbonImmutable::parse('2026-12-21');

    expect($fonte->medir(98, $atrasada, $quando)['sucesso'])->toBeFalse();
    expect($fonte->medir(98, $semEquipe, $quando)['sucesso'])->toBeFalse();

    DB::table('cv_instalacoes')->where('id', 1)->update(['data_agendada' => '2026-12-18 08:00:00']);
    $reagendada = $fonte->medir(98, $atrasada, $quando);
    expect($reagendada['sucesso'])->toBeTrue()->and($reagendada['rs_recuperado'])->toBe(0.0);

    DB::table('cv_instalacoes')->where('id', 1)->update(['status' => 'concluida', 'data_realizada' => '2026-12-18 16:00:00']);
    $feita = $fonte->medir(98, $atrasada, $quando);
    expect($feita['sucesso'])->toBeTrue()->and($feita['rs_recuperado'])->toBe(1200.0);

    DB::table('cv_instalacoes')->where('id', 2)->update(['equipe_user_ids_json' => '[7]']);
    expect($fonte->medir(98, $semEquipe, $quando)['sucesso'])->toBeTrue();
});

// ── Margem · refugo acima do normal ─────────────────────────────────────────

it('UC-MOTOR-367 · OS com refugo acima do normal da empresa vira revisão, com o material perdido', function () {
    DB::table('pcp_ordens')->insert([
        ['id' => 601, 'business_id' => 98, 'product_id' => 1, 'quantidade' => 100, 'created_at' => '2026-12-05 08:00:00'],
        ['id' => 602, 'business_id' => 98, 'product_id' => 1, 'quantidade' => 1000, 'created_at' => '2026-11-01 08:00:00'],
        ['id' => 603, 'business_id' => 98, 'product_id' => 1, 'quantidade' => 900, 'created_at' => '2026-10-01 08:00:00'],
        ['id' => 902, 'business_id' => 99, 'product_id' => 2, 'quantidade' => 10, 'created_at' => '2026-12-05 08:00:00'],
        ['id' => 903, 'business_id' => 99, 'product_id' => 2, 'quantidade' => 990, 'created_at' => '2026-11-01 08:00:00'],
    ]);
    DB::table('pcp_refugos')->insert([
        ['business_id' => 98, 'ordem_id' => 601, 'motivo' => 'cor errada', 'quantidade' => 15, 'momento' => '2026-12-10 10:00:00'],
        ['business_id' => 98, 'ordem_id' => 601, 'motivo' => 'manchou', 'quantidade' => 5, 'momento' => '2026-12-11 10:00:00'],
        ['business_id' => 98, 'ordem_id' => 602, 'motivo' => 'manchou', 'quantidade' => 10, 'momento' => '2026-12-12 10:00:00'],
        ['business_id' => 99, 'ordem_id' => 902, 'motivo' => 'rasgou', 'quantidade' => 9, 'momento' => '2026-12-12 10:00:00'],
    ]);
    DB::table('pcp_consumos')->insert([
        ['business_id' => 98, 'ordem_id' => 601, 'chave' => 'refugo:1', 'custo' => 80.5],
        ['business_id' => 98, 'ordem_id' => 601, 'chave' => 'refugo:2', 'custo' => 19.5],
        ['business_id' => 98, 'ordem_id' => 601, 'chave' => 'insumo:1', 'custo' => 500],
        ['business_id' => 99, 'ordem_id' => 601, 'chave' => 'refugo:9', 'custo' => 7000],
    ]);

    $c = odp4PorChave(app(RefugoAcimaDoNormalFonte::class)->candidatas(odp4Ctx(98)));

    // Normal da empresa: 30 refugados ÷ 2000 produzidos = 1,5%; corte = o maior entre 10% e 2 × 1,5%.
    expect(array_keys($c))->toBe(['op:601']);
    expect($c['op:601']->titulo)->toStartWith('Revisar o refugo da OP 601 (Banner lona): 20% refugado, o normal é 1,5%,')
        ->and($c['op:601']->titulo)->toContain('100,00 de material perdido')
        ->and($c['op:601']->rsEmJogo)->toBe(100.0)
        ->and($c['op:601']->urgencia)->toBe(1.5)
        ->and($c['op:601']->objetivo)->toBe('margem')
        ->and($c['op:601']->explicacao['motivo_principal'])->toBe('cor errada');

    $daOutra = odp4PorChave(app(RefugoAcimaDoNormalFonte::class)->candidatas(odp4Ctx(99)));
    expect(array_keys($daOutra))->toBe(['op:902'])
        ->and($daOutra['op:902']->rsEmJogo)->toBe(0.0);
});

it('UC-MOTOR-368 · rendeu = nenhum refugo novo depois do cartão; o motor nunca conta valor recuperado', function () {
    DB::table('pcp_ordens')->insert(['id' => 601, 'business_id' => 98, 'product_id' => 1, 'quantidade' => 100, 'created_at' => '2026-12-05 08:00:00']);
    DB::table('pcp_refugos')->insert(['business_id' => 98, 'ordem_id' => 601, 'motivo' => 'cor errada', 'quantidade' => 20, 'momento' => '2026-12-10 10:00:00']);
    $fonte = app(RefugoAcimaDoNormalFonte::class);
    $tarefa = odp4Tarefa(98, RefugoAcimaDoNormalFonte::ACAO, ['ordem_id' => 601, 'refugado' => 20], 100.0);

    $parou = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-28'));
    expect($parou['sucesso'])->toBeTrue()->and($parou['rs_recuperado'])->toBe(0.0);

    DB::table('pcp_refugos')->insert(['business_id' => 98, 'ordem_id' => 601, 'motivo' => 'cor errada', 'quantidade' => 3, 'momento' => '2026-12-16 10:00:00']);
    expect($fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-28'))['sucesso'])->toBeFalse();
    expect($fonte->medir(99, $tarefa, CarbonImmutable::parse('2026-12-28')))->toBeNull();
});

// ── Fiscal · nota de fornecedor sem manifestação ────────────────────────────

it('UC-MOTOR-369 · notas de fornecedor com prazo de manifestar chegando viram um cartão só da empresa, que só propõe', function () {
    DB::table('nfe_dfe_recebidos')->insert([
        ['id' => 1, 'business_id' => 98, 'nome_emitente' => 'Papelaria Norte', 'valor_total' => 500, 'data_emissao' => '2026-11-20 10:00:00', 'prazo_confirmacao_em' => '2026-12-17 00:00:00', 'status_manifestacao' => 'pendente', 'manifestado_em' => null],
        ['id' => 2, 'business_id' => 98, 'nome_emitente' => 'Tintas Sul', 'valor_total' => 1500.5, 'data_emissao' => '2026-11-25 10:00:00', 'prazo_confirmacao_em' => '2026-12-24 00:00:00', 'status_manifestacao' => 'ciencia', 'manifestado_em' => null],
        // Prazo longe: fora.
        ['id' => 3, 'business_id' => 98, 'nome_emitente' => 'Papelaria Norte', 'valor_total' => 50, 'data_emissao' => '2026-12-10 10:00:00', 'prazo_confirmacao_em' => '2027-01-20 00:00:00', 'status_manifestacao' => 'pendente', 'manifestado_em' => null],
        // Já confirmada: fora.
        ['id' => 4, 'business_id' => 98, 'nome_emitente' => 'Tintas Sul', 'valor_total' => 70, 'data_emissao' => '2026-11-20 10:00:00', 'prazo_confirmacao_em' => '2026-12-16 00:00:00', 'status_manifestacao' => 'confirmada', 'manifestado_em' => '2026-12-01 10:00:00'],
        // Da outra empresa: fora.
        ['id' => 5, 'business_id' => 99, 'nome_emitente' => 'Fornecedor da Outra', 'valor_total' => 9000, 'data_emissao' => '2026-11-20 10:00:00', 'prazo_confirmacao_em' => '2026-12-15 00:00:00', 'status_manifestacao' => 'pendente', 'manifestado_em' => null],
    ]);

    $c = odp4PorChave(app(NotaSemManifestacaoFonte::class)->candidatas(odp4Ctx(98)));

    expect(array_keys($c))->toBe(['empresa']);
    $cartao = $c['empresa'];
    expect($cartao->titulo)->toStartWith('Manifestar 2 notas de fornecedor: o prazo da primeira acaba em 3 dias,')
        ->and($cartao->titulo)->toContain('2.000,50 em notas')
        ->and($cartao->rsEmJogo)->toBe(2000.5)
        ->and($cartao->riscoFiscal)->toBeTrue()
        ->and($cartao->semControle)->toBeTrue() // UC-MOTOR-528
        ->and($cartao->prazoCurto)->toBeTrue()
        ->and($cartao->urgencia)->toBe(2.5)
        ->and($cartao->objetivo)->toBe('fiscal')
        ->and(array_column($cartao->explicacao['notas'], 'dfe_id'))->toBe([1, 2])
        ->and($cartao->explicacao['so_propoe'])->toContain('não transmite nada à SEFAZ')
        ->and($cartao->titulo)->not->toContain('Fornecedor da Outra');
});

it('UC-MOTOR-370 · rendeu = ao menos metade das notas manifestadas na tela; vale o valor das manifestadas', function () {
    DB::table('nfe_dfe_recebidos')->insert([
        ['id' => 1, 'business_id' => 98, 'nome_emitente' => 'Papelaria Norte', 'valor_total' => 500, 'data_emissao' => '2026-11-20 10:00:00', 'prazo_confirmacao_em' => '2026-12-17 00:00:00', 'status_manifestacao' => 'pendente', 'manifestado_em' => null],
        ['id' => 2, 'business_id' => 98, 'nome_emitente' => 'Tintas Sul', 'valor_total' => 1500.5, 'data_emissao' => '2026-11-25 10:00:00', 'prazo_confirmacao_em' => '2026-12-24 00:00:00', 'status_manifestacao' => 'ciencia', 'manifestado_em' => null],
    ]);
    $fonte = app(NotaSemManifestacaoFonte::class);
    $tarefa = odp4Tarefa(98, NotaSemManifestacaoFonte::ACAO, ['notas' => [['dfe_id' => 1, 'valor' => 500.0], ['dfe_id' => 2, 'valor' => 1500.5]]], 2000.5);

    $nada = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-29'));
    expect($nada['sucesso'])->toBeFalse()->and($nada['rs_recuperado'])->toBe(0.0);

    DB::table('nfe_dfe_recebidos')->where('id', 1)->update(['status_manifestacao' => 'confirmada', 'manifestado_em' => '2026-12-15 10:00:00']);
    $metade = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-29'));
    expect($metade['sucesso'])->toBeTrue()->and($metade['rs_recuperado'])->toBe(500.0);

    // A outra empresa não mede as notas da 98.
    expect($fonte->medir(99, $tarefa, CarbonImmutable::parse('2026-12-29')))->toBeNull();
});

// ── Entrega · ponto com divergência ─────────────────────────────────────────

it('UC-MOTOR-371 · divergências de ponto de ontem viram um cartão do dia, só com nome e o que ajustar', function () {
    odp4Pessoa(98, 1, 1, 'Ana', 'Souza');
    odp4Pessoa(98, 2, 2, 'Bruno', 'Lima');
    odp4Pessoa(98, 3, 3, 'Carla', 'Dias', ['desligamento' => '2026-12-01']);
    odp4Pessoa(98, 4, 4, 'Davi', 'Reis', ['controla_ponto' => false]);
    odp4Pessoa(99, 9, 9, 'Outro', 'Funcionário');
    odp4Apuracao(98, 1, 1, '2026-12-13', 'DIVERGENCIA', ['marcacoes_impares']);
    odp4Apuracao(98, 2, 2, '2026-12-13', 'DIVERGENCIA', ['atraso_acima_tolerancia', 'falta'], 480);
    odp4Apuracao(98, 3, 1, '2026-12-12', 'DIVERGENCIA', ['marcacoes_impares']); // anteontem: fora
    odp4Apuracao(98, 4, 3, '2026-12-13', 'DIVERGENCIA', ['marcacoes_impares']); // desligada: fora
    odp4Apuracao(98, 5, 4, '2026-12-13', 'DIVERGENCIA', ['marcacoes_impares']); // não controla ponto: fora
    odp4Apuracao(99, 6, 9, '2026-12-13', 'DIVERGENCIA', ['marcacoes_impares']);

    $c = odp4PorChave(app(PontoComDivergenciaFonte::class)->candidatas(odp4Ctx(98)));

    expect(array_keys($c))->toBe(['ponto:2026-12-13']);
    $cartao = $c['ponto:2026-12-13'];
    expect($cartao->titulo)->toBe('Ajustar o ponto de ontem (13/12): 2 pessoas com batida faltando ou fora do horário')
        ->and($cartao->rsEmJogo)->toBe(0.0)
        ->and($cartao->urgencia)->toBe(1.4)
        ->and(array_column($cartao->explicacao['pessoas'], 'nome'))->toBe(['Ana Souza', 'Bruno Lima'])
        ->and($cartao->explicacao['pessoas'][1]['ajustes'])->toBe(['sem batida no dia', 'entrada fora do horário']);
    // Dado pessoal: só nome e o que ajustar (nada de documento ou matrícula).
    foreach ($cartao->explicacao['pessoas'] as $p) {
        expect(array_keys($p))->toBe(['apuracao_id', 'nome', 'ajustes']);
    }
    expect(json_encode($cartao->explicacao))->not->toContain('M-1')->not->toContain('Outro');
});

it('UC-MOTOR-372 · uma pessoa só leva o nome no título; dia abonado por licença não é falta a ajustar', function () {
    odp4Pessoa(98, 1, 1, 'Ana', 'Souza');
    odp4Pessoa(98, 2, 2, 'Bruno', 'Lima');
    odp4Apuracao(98, 1, 1, '2026-12-13', 'DIVERGENCIA', ['marcacoes_impares']);
    odp4Apuracao(98, 2, 2, '2026-12-13', 'DIVERGENCIA', ['falta', 'licenca_abonou_dia'], 480);

    $c = odp4PorChave(app(PontoComDivergenciaFonte::class)->candidatas(odp4Ctx(98)));

    expect($c['ponto:2026-12-13']->titulo)->toBe('Ajustar o ponto de Ana Souza de ontem (13/12): batida faltando')
        ->and($c['ponto:2026-12-13']->explicacao['listadas'])->toBe(1);
    expect(app(PontoComDivergenciaFonte::class)->candidatas(odp4Ctx(99)))->toBe([]);
});

it('UC-MOTOR-373 · rendeu = todas as pessoas do cartão com o dia ajustado', function () {
    odp4Pessoa(98, 1, 1, 'Ana', 'Souza');
    odp4Pessoa(98, 2, 2, 'Bruno', 'Lima');
    odp4Apuracao(98, 1, 1, '2026-12-13', 'DIVERGENCIA', ['marcacoes_impares']);
    odp4Apuracao(98, 2, 2, '2026-12-13', 'DIVERGENCIA', ['atraso_acima_tolerancia']);
    $fonte = app(PontoComDivergenciaFonte::class);
    $tarefa = odp4Tarefa(98, PontoComDivergenciaFonte::ACAO, ['pessoas' => [['apuracao_id' => 1], ['apuracao_id' => 2]]], 0.0);

    DB::table('ponto_apuracao_dia')->where('id', 1)->update(['estado' => 'AJUSTADO']);
    $meio = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-20'));
    expect($meio['sucesso'])->toBeFalse()->and($meio['dados']['ajustadas'])->toBe([1]);

    DB::table('ponto_apuracao_dia')->where('id', 2)->update(['estado' => 'AJUSTADO']);
    $tudo = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-20'));
    expect($tudo['sucesso'])->toBeTrue()->and($tudo['rs_recuperado'])->toBe(0.0);
    expect($fonte->medir(99, $tarefa, CarbonImmutable::parse('2026-12-20')))->toBeNull();
});

// ── Entrega · férias vencendo ───────────────────────────────────────────────

it('UC-MOTOR-374 · férias vencidas ou com prazo em até 60 dias viram cartão por pessoa, sem valor de salário', function () {
    $tipo = (int) DB::table('essentials_leave_types')->insertGetId(['business_id' => 98, 'leave_type' => 'Férias', 'ferias_clt' => true]);
    // Ana: 1º período já gozado; o 2º acaba de dar em 31/01/2027 (48 dias).
    odp4Pessoa(98, 1, 1, 'Ana', 'Souza', ['admissao' => '2024-02-01']);
    DB::table('essentials_leaves')->insert(['business_id' => 98, 'user_id' => 1, 'essentials_leave_type_id' => $tipo, 'start_date' => '2025-03-01', 'end_date' => '2025-03-30', 'status' => 'approved']);
    // Bruno: 1º período venceu em 31/10/2026 sem gozo.
    odp4Pessoa(98, 2, 2, 'Bruno', 'Lima', ['admissao' => '2024-11-01']);
    // Carla: desligada, fora. Da outra empresa: nunca na 98.
    odp4Pessoa(98, 3, 3, 'Carla', 'Dias', ['admissao' => '2023-01-01', 'desligamento' => '2026-06-30']);
    odp4Pessoa(99, 9, 9, 'Outro', 'Funcionário', ['admissao' => '2024-11-01']);

    $c = odp4PorChave(app(FeriasVencendoFonte::class)->candidatas(odp4Ctx(98)));

    expect(array_keys($c))->toBe(['ferias:1:2', 'ferias:2:1']);
    expect($c['ferias:2:1']->titulo)->toBe('Marcar as férias de Bruno Lima: 30 dias vencidos desde 31/10/2026, já pagam em dobro')
        ->and($c['ferias:2:1']->urgencia)->toBe(3.0)
        ->and($c['ferias:2:1']->prazoCurto)->toBeTrue()
        ->and($c['ferias:2:1']->assunto())->toBe('funcionario:2')
        ->and($c['ferias:2:1']->acaoChave)->toBe('programar_ferias:vencidas');
    expect($c['ferias:1:2']->titulo)->toBe('Marcar as férias de Ana Souza: 30 dias, o prazo acaba em 48 dias (31/01/2027)')
        ->and($c['ferias:1:2']->urgencia)->toBe(1.2)
        ->and($c['ferias:1:2']->prazoCurto)->toBeFalse()
        ->and($c['ferias:1:2']->rsEmJogo)->toBe(0.0);
    expect(json_encode(array_map(static fn (Candidata $x): array => $x->explicacao, $c)))->not->toContain('M-')->not->toContain('Outro');

    expect(array_keys(odp4PorChave(app(FeriasVencendoFonte::class)->candidatas(odp4Ctx(99)))))->toBe(['ferias:9:1']);
});

it('UC-MOTOR-375 · rendeu = o período ficou quitado com as férias aprovadas no RH', function () {
    $tipo = (int) DB::table('essentials_leave_types')->insertGetId(['business_id' => 98, 'leave_type' => 'Férias', 'ferias_clt' => true]);
    odp4Pessoa(98, 2, 2, 'Bruno', 'Lima', ['admissao' => '2024-11-01']);
    $fonte = app(FeriasVencendoFonte::class);
    $tarefa = odp4Tarefa(98, FeriasVencendoFonte::ACAO, ['colaborador_id' => 2, 'periodo' => 1, 'saldo_dias' => 30], 0.0);

    $antes = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-14'));
    expect($antes['sucesso'])->toBeFalse()->and($antes['dados']['saldo_dias'])->toBe(30);

    DB::table('essentials_leaves')->insert(['business_id' => 98, 'user_id' => 2, 'essentials_leave_type_id' => $tipo, 'start_date' => '2026-12-15', 'end_date' => '2027-01-13', 'status' => 'approved']);
    $depois = $fonte->medir(98, $tarefa, CarbonImmutable::parse('2026-12-14'));
    expect($depois['sucesso'])->toBeTrue()->and($depois['rs_recuperado'])->toBe(0.0);

    expect($fonte->medir(99, $tarefa, CarbonImmutable::parse('2026-12-14')))->toBeNull();
});

// ── Sem o módulo dono ───────────────────────────────────────────────────────

it('UC-MOTOR-376 · sem o módulo dono (sinal fora do container) ou sem a tabela, a fonte fica vazia e não mede', function () {
    $fontes = [
        app(ArteEsperandoAprovacaoFonte::class), app(InstalacaoEmRiscoFonte::class), app(RefugoAcimaDoNormalFonte::class),
        app(NotaSemManifestacaoFonte::class), app(PontoComDivergenciaFonte::class), app(FeriasVencendoFonte::class),
    ];
    $explicacoes = [
        ArteEsperandoAprovacaoFonte::ACAO => ['ordem_id' => 1],
        InstalacaoEmRiscoFonte::ACAO      => ['instalacao_id' => 1, 'motivo' => 'atrasada'],
        RefugoAcimaDoNormalFonte::ACAO    => ['ordem_id' => 1],
        NotaSemManifestacaoFonte::ACAO    => ['notas' => [['dfe_id' => 1, 'valor' => 10.0]]],
        PontoComDivergenciaFonte::ACAO    => ['pessoas' => [['apuracao_id' => 1]]],
        FeriasVencendoFonte::ACAO         => ['colaborador_id' => 1, 'periodo' => 1],
    ];

    odp4SemModulosDonos(function () use ($fontes, $explicacoes) {
        foreach ($fontes as $fonte) {
            expect($fonte->candidatas(odp4Ctx(98)))->toBe([]);
            expect($fonte->medir(98, odp4Tarefa(98, $fonte->acaoTipo(), $explicacoes[$fonte->acaoTipo()], 10.0), CarbonImmutable::parse('2026-12-20')))->toBeNull();
        }
    });

    odp4Derrubar();
    foreach ($fontes as $fonte) {
        expect($fonte->candidatas(odp4Ctx(98)))->toBe([]);
        expect($fonte->medir(98, odp4Tarefa(98, $fonte->acaoTipo(), $explicacoes[$fonte->acaoTipo()], 10.0), CarbonImmutable::parse('2026-12-20')))->toBeNull();
    }
});
