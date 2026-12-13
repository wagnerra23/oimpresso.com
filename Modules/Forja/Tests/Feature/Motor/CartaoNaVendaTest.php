<?php

declare(strict_types=1);

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Contracts\Motor\Nulo\SemCartoesDoTrabalho;
use App\Contracts\Producao\ProducaoDaVenda;
use App\Http\Controllers\Sells\ProducaoDaVendaController;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\CartoesDoTrabalhoDoMotor;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

uses(Tests\TestCase::class);

/**
 * Cartão do gerente dentro da gaveta da venda (US-SELL-083 · UC-MOTOR-280..283), porta da frente E
 * do núcleo da gráfica para a Venda V3: `GET /sells/{id}/cartoes-do-gerente`
 * (`App\Http\Controllers\Sells\ProducaoDaVendaController::cartoes`) chama o contrato
 * `App\Contracts\Motor\CartoesDoTrabalho`, que a Forja implementa (`CartoesDoTrabalhoDoMotor`), para a
 * venda (`orcamento_venda:<id>`, do `OrcamentoParadoFonte`) e para cada OS do PCP dela (`op:<id>`, do
 * `OsAtrasadaFonte`).
 *
 * Empresas 1 e 2 apenas (nunca a 4, que é produção). `transactions` e `pcp_ordens` sintéticas com as
 * colunas lidas; a empresa 2 tem uma OS no mesmo número de venda, de propósito (ADR 0093 Tier 0).
 * As tabelas do motor vêm das próprias migrations. Só roda no sqlite :memory:. Segunda, 14/12/2026.
 *
 * @covers-us US-SELL-083
 */
function cgvMigrations(): array
{
    return [
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_200000_motor_fase2_objetivos_e_resumo.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_300000_motor_fase3_execucao.php'),
    ];
}

function cgvDerrubar(): void
{
    foreach (array_reverse(cgvMigrations()) as $m) {
        $m->down();
    }
    foreach (['transactions', 'pcp_ordens'] as $t) {
        Schema::dropIfExists($t);
    }
}

function cgvMontar(): void
{
    cgvDerrubar();
    foreach (cgvMigrations() as $m) {
        $m->up();
    }
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type', 20);
        $t->unsignedInteger('created_by')->nullable();
        $t->unsignedInteger('commission_agent')->nullable();
    });
    Schema::create('pcp_ordens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id');
    });
    // Venda 70 da empresa 1 com as OP 5 e 6; venda 71 da empresa 2; a OP 9 é da empresa 2 no mesmo
    // número de venda 70.
    DB::table('transactions')->insert([
        ['id' => 70, 'business_id' => 1, 'type' => 'sell', 'created_by' => 7, 'commission_agent' => null],
        ['id' => 71, 'business_id' => 2, 'type' => 'sell', 'created_by' => 7, 'commission_agent' => null],
    ]);
    DB::table('pcp_ordens')->insert([
        ['id' => 5, 'business_id' => 1, 'transaction_id' => 70],
        ['id' => 6, 'business_id' => 1, 'transaction_id' => 70],
        ['id' => 9, 'business_id' => 2, 'transaction_id' => 70],
    ]);
}

/** @param  array<string, mixed>  $extra */
function cgvTarefa(int $biz, string $acao, string $chave, array $explicacao, array $extra = []): Tarefa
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
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 50.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

/** @param  array<string, mixed>  $extra */
function cgvAtrasoOp(int $biz, int $op, array $extra = []): Tarefa
{
    return cgvTarefa($biz, 'avisar_atraso_os', 'op:'.$op, [
        'os_tipo' => 'pcp_ordem', 'os_id' => $op, 'numero' => 'OP '.$op, 'cliente' => 'Ana Souza',
        'atraso' => 'atrasada', 'dias_atraso' => 3, 'etapa' => 'Impressão', 'valor' => 100.0,
    ], $extra);
}

/** @param  array<string, mixed>  $extra */
function cgvOrcamento(int $biz, int $venda, array $explicacao = [], array $extra = []): Tarefa
{
    return cgvTarefa($biz, 'lembrar_orcamento', 'orcamento_venda:'.$venda, array_merge([
        'origem' => 'venda', 'orcamento_id' => $venda, 'numero' => 'V-'.$venda, 'dias_parado' => 5, 'expira_em_dias' => 1,
    ], $explicacao), array_merge(['objetivo' => 'vendas'], $extra));
}

/**
 * Usuário de mentira (o Spatie não existe no sqlite deste teste): papéis do motor e permissões de venda.
 *
 * @param  list<string>  $papeis
 * @param  list<string>  $permissoes
 */
function cgvUsuario(array $papeis, array $permissoes = ['direct_sell.view'], bool $superadmin = false): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        /** @var list<string> */
        public array $permissoes = [];

        public bool $superadmin = false;

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return $abilities === 'superadmin' ? $this->superadmin : in_array($abilities, $this->permissoes, true);
        }
    };
    $u->papeis = $papeis;
    $u->permissoes = $permissoes;
    $u->superadmin = $superadmin;
    $u->setAttribute('id', 7);

    return $u;
}

/** Chama o endpoint de verdade (controller da gaveta + contratos resolvidos no container). */
function cgvPedir(int $biz, Autenticavel $user, int $venda): JsonResponse
{
    $req = Request::create('/sells/'.$venda.'/cartoes-do-gerente', 'GET');
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $user);

    return app(ProducaoDaVendaController::class)->cartoes($req, $venda, app(ProducaoDaVenda::class), app(CartoesDoTrabalho::class));
}

/** @return list<array<string, mixed>> */
function cgvCartoes(int $biz, int $venda, ?Autenticavel $user = null): array
{
    $r = cgvPedir($biz, $user ?? cgvUsuario(['Admin#'.$biz]), $venda);
    expect($r->getStatusCode())->toBe(200);

    return (array) $r->getData(true)['cartoes'];
}

/** Código HTTP do abort, ou 200 se respondeu. */
function cgvStatus(int $biz, int $venda, Autenticavel $user): int
{
    try {
        return cgvPedir($biz, $user, $venda)->getStatusCode();
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    cgvMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        cgvDerrubar();
    }
});

it('UC-MOTOR-280 · na gaveta da venda vêm o lembrete do orçamento e o atraso de cada OS, proposta antes de aprovada, com o link do cartão', function () {
    $orc = cgvOrcamento(1, 70, [], ['pontuacao' => 10.0]);
    $atraso = cgvAtrasoOp(1, 6, ['pontuacao' => 90.0]);
    $aprovada = cgvAtrasoOp(1, 5, ['status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-13 12:00:00', 'pontuacao' => 999.0]);
    // Fora: orçamento da gráfica antiga com o mesmo número (outra chave), OS da gráfica antiga com o
    // mesmo número, grupo de controle, recusada, aprovada já executada e aprovada há mais de 7 dias.
    cgvTarefa(1, 'lembrar_orcamento', 'orcamento:70', ['origem' => 'grafica', 'orcamento_id' => 70, 'dias_parado' => 4]);
    cgvTarefa(1, 'avisar_atraso_os', 'os:5', ['os_tipo' => 'comvis_os', 'os_id' => 5, 'atraso' => 'atrasada', 'dias_atraso' => 2]);
    cgvOrcamento(1, 70, [], ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    cgvOrcamento(1, 70, [], ['status' => Tarefa::RECUSADA, 'decidida_em' => '2026-12-13 12:00:00']);
    cgvAtrasoOp(1, 5, ['status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-13 12:00:00', 'executada_em' => '2026-12-13 13:00:00']);
    cgvAtrasoOp(1, 6, ['status' => Tarefa::APROVADA, 'decidida_em' => '2026-11-30 12:00:00']);

    $c = cgvCartoes(1, 70);

    expect(array_column($c, 'id'))->toBe([$orc->id, $atraso->id, $aprovada->id])
        ->and($c[0]['origem'])->toBe('venda')
        ->and($c[0]['ref_id'])->toBe(70)
        ->and($c[0]['proposta'])->toBe('Lembrar o cliente do orçamento')
        ->and($c[0]['motivo'])->toBe('Sem resposta do cliente há 5 dias, a validade acaba amanhã')
        ->and($c[0]['estado_rotulo'])->toBe('Esperando a decisão do dono')
        ->and($c[0]['url'])->toBe('/forja/motor?ver=tudo&cartao='.$orc->id)
        ->and($c[1]['origem'])->toBe('op')
        ->and($c[1]['ref_id'])->toBe(6)
        ->and($c[1]['proposta'])->toBe('Avisar o cliente do atraso')
        ->and($c[1]['motivo'])->toBe('Atrasada há 3 dias, parada em Impressão')
        ->and($c[2]['estado'])->toBe('aprovada')
        ->and($c[2]['estado_rotulo'])->toBe('Aprovado, o gerente ainda vai fazer');
});

it('UC-MOTOR-281 · ver o cartão na gaveta não decide nada: a tarefa fica como estava', function () {
    $t = cgvAtrasoOp(1, 5);
    $antes = DB::table('forja_motor_tarefas')->where('id', $t->id)->first();

    cgvCartoes(1, 70);
    cgvCartoes(1, 70, cgvUsuario([], ['direct_sell.view'], true));

    $depois = DB::table('forja_motor_tarefas')->where('id', $t->id)->first();
    expect((array) $depois)->toBe((array) $antes)
        ->and(DB::table('forja_motor_tarefas')->count())->toBe(1)
        ->and(DB::table('forja_motor_tarefas')->where('id', $t->id)->value('status'))->toBe(Tarefa::PROPOSTA);

    // O contrato só tem a leitura.
    $metodos = array_map(fn (ReflectionMethod $m) => $m->getName(), (new ReflectionClass(CartoesDoTrabalho::class))->getMethods());
    expect($metodos)->toBe(['cartoes']);
});

it('UC-MOTOR-282 · cada empresa só vê os cartões dela, mesmo com o mesmo número de venda e de OS', function () {
    $da1 = cgvAtrasoOp(1, 5);
    $da2 = cgvAtrasoOp(2, 5);
    cgvAtrasoOp(2, 9);
    cgvOrcamento(2, 70);
    // chave da OP 5, mas a explicação fala de outra OS (ou da OS da gráfica antiga): a conferência derruba
    cgvTarefa(1, 'avisar_atraso_os', 'op:5', ['os_tipo' => 'pcp_ordem', 'os_id' => 6, 'atraso' => 'atrasada', 'dias_atraso' => 1]);
    cgvTarefa(1, 'avisar_atraso_os', 'op:5', ['os_tipo' => 'comvis_os', 'os_id' => 5, 'atraso' => 'atrasada', 'dias_atraso' => 1]);
    cgvTarefa(1, 'lembrar_orcamento', 'orcamento_venda:70', ['origem' => 'grafica', 'orcamento_id' => 70]);

    expect(array_column(cgvCartoes(1, 70), 'id'))->toBe([$da1->id]);

    // venda de outra empresa ou inexistente: 404, sem confirmar que o id existe
    expect(cgvStatus(1, 71, cgvUsuario(['Admin#1'])))->toBe(404)
        ->and(cgvStatus(1, 999, cgvUsuario(['Admin#1'])))->toBe(404);

    // o contrato direto, com a empresa 2: só o da empresa 2
    $motor = app(CartoesDoTrabalhoDoMotor::class);
    expect(array_column($motor->cartoes(2, cgvUsuario(['Admin#2']), 'op', 5), 'id'))->toBe([$da2->id])
        ->and($motor->cartoes(0, cgvUsuario(['Admin#0']), 'op', 5))->toBe([])
        ->and($motor->cartoes(1, cgvUsuario(['Admin#1']), 'os', 5))->toBe([])
        ->and($motor->cartoes(1, cgvUsuario(['Admin#1']), 'orcamento', 70))->toBe([]);
});

it('UC-MOTOR-283 · só o dono vê o cartão; quem não vê a venda recebe 403; sem a Forja, nada', function () {
    $t = cgvAtrasoOp(1, 5);

    // vendedor que vê a venda, mas não é o dono: lista vazia, a gaveta não mostra nada
    expect(cgvCartoes(1, 70, cgvUsuario([])))->toBe([])
        // dono de OUTRA empresa com a sessão nesta: não vê
        ->and(cgvCartoes(1, 70, cgvUsuario(['Admin#2'])))->toBe([])
        // superadmin vê, como na tela do motor
        ->and(array_column(cgvCartoes(1, 70, cgvUsuario([], ['direct_sell.view'], true)), 'id'))->toBe([$t->id]);

    // quem não vê a venda: 403 (mesmo sendo dono)
    expect(cgvStatus(1, 70, cgvUsuario(['Admin#1'], [])))->toBe(403);

    // com a Forja, o container entrega o motor; o núcleo tem o padrão vazio por bindIf
    expect(app(CartoesDoTrabalho::class))->toBeInstanceOf(CartoesDoTrabalhoDoMotor::class);
    expect((string) file_get_contents(base_path('app/Providers/AppServiceProvider.php')))
        ->toContain('bindIf(\App\Contracts\Motor\CartoesDoTrabalho::class, \App\Contracts\Motor\Nulo\SemCartoesDoTrabalho::class)');

    // sem a Forja (padrão vazio do núcleo): o dono também não vê cartão, e a gaveta segue de pé
    app()->instance(CartoesDoTrabalho::class, new SemCartoesDoTrabalho());
    expect(cgvCartoes(1, 70))->toBe([])
        ->and((new SemCartoesDoTrabalho())->cartoes(1, cgvUsuario(['Admin#1']), 'venda', 70))->toBe([]);
});
