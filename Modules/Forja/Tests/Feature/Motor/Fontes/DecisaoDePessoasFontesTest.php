<?php

declare(strict_types=1);

use App\Contracts\Motor\LeitorDeSinais;
use App\Contracts\Motor\SinaisDoModulo;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Services\Motor\LicencaPendenteSinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Fontes\DecisaoDePessoasFonte;
use Modules\Forja\Services\Motor\Fontes\IntercorrenciaPendenteFonte;
use Modules\Forja\Services\Motor\Fontes\LicencaPendenteFonte;
use Modules\Forja\Services\Motor\Fontes\MarcacaoForaDoLocalFonte;
use Modules\Forja\Services\Motor\RegistroDeFontes;
use Modules\Forja\Services\Motor\Regras;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Modules\Forja\Services\Motor\ResponsaveisDoMotor;
use Modules\Forja\Services\Motor\TelaDoCartao;
use Modules\Ponto\Services\Motor\IntercorrenciaPendenteSinal;
use Modules\Ponto\Services\Motor\MarcacaoForaDoLocalSinal;

uses(Tests\TestCase::class);

/**
 * Pedidos de pessoas esperando decisão viram cartão que só avisa (US-FORJA-014): intercorrência e
 * marcação do celular (Ponto) e licença (Essentials). Prova o caso certo, o que fica fora, que dado
 * de saúde não chega ao cartão, a medida e o isolamento por empresa.
 *
 * Empresas fictícias 98 e 99. Tabelas sintéticas, só no sqlite :memory:.
 */
const DPF_TABELAS = ['users', 'ponto_colaborador_config', 'ponto_intercorrencias', 'ponto_marcacoes', 'activity_log', 'essentials_leaves', 'forja_motor_politicas'];

function dpfDerrubar(): void
{
    foreach (array_reverse(DPF_TABELAS) as $t) {
        Schema::dropIfExists($t);
    }
}

function dpfMontar(): void
{
    dpfDerrubar();
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('first_name');
        $t->string('last_name')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('ponto_colaborador_config', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('ponto_intercorrencias', function ($t) {
        $t->string('id', 36)->primary();
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('colaborador_config_id');
        $t->string('tipo')->default('CONSULTA_MEDICA');
        $t->date('data');
        $t->text('justificativa')->nullable();
        $t->string('estado');
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('ponto_marcacoes', function ($t) {
        $t->string('id', 36)->primary();
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('colaborador_config_id');
        $t->dateTime('momento');
        $t->string('origem');
        $t->string('dispositivo_id')->nullable();
        $t->decimal('latitude', 10, 7)->nullable();
        $t->decimal('longitude', 10, 7)->nullable();
        $t->string('marcacao_anulada_id', 36)->nullable();
    });
    Schema::create('activity_log', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('log_name')->nullable();
        $t->string('event')->nullable();
        $t->text('description')->nullable();
        $t->text('properties')->nullable();
        $t->timestamp('reverted_at')->nullable();
        $t->timestamps();
    });
    Schema::create('essentials_leaves', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->date('start_date');
        $t->date('end_date');
        $t->string('status')->nullable();
        $t->text('reason')->nullable();
        $t->timestamps();
    });
    // O estado do cartão pergunta se o motor está em pausa.
    Schema::create('forja_motor_politicas', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->boolean('ligado')->default(true);
        $t->timestamps();
    });

    foreach ([[1, 98, 'Ana', 'Souza'], [2, 98, 'Bruno', 'Lima'], [3, 98, 'Carla', 'Dias'], [9, 99, 'Outro', 'Funcionário']] as [$id, $biz, $nome, $sobrenome]) {
        DB::table('users')->insert(['id' => $id, 'business_id' => $biz, 'first_name' => $nome, 'last_name' => $sobrenome]);
        DB::table('ponto_colaborador_config')->insert(['id' => $id, 'business_id' => $biz, 'user_id' => $id]);
    }
}

function dpfIntercorrencia(int $biz, string $id, int $colab, string $data, string $enviada, string $estado = 'PENDENTE', ?string $apagada = null): void
{
    DB::table('ponto_intercorrencias')->insert([
        'id' => $id, 'business_id' => $biz, 'colaborador_config_id' => $colab, 'data' => $data,
        'justificativa' => 'segredo de saúde', 'estado' => $estado, 'created_at' => $enviada.' 09:00:00', 'deleted_at' => $apagada,
    ]);
}

/** Fora do local por padrão (o centro da empresa fica em 0,0 com raio de 100 m). */
function dpfMarcacao(int $biz, string $id, int $colab, string $momento, float $lat = 1.0, array $extra = []): void
{
    DB::table('ponto_marcacoes')->insert(array_merge([
        'id' => $id, 'business_id' => $biz, 'colaborador_config_id' => $colab, 'momento' => $momento,
        'origem' => 'REP_P', 'dispositivo_id' => 'mobile:aparelho-secreto', 'latitude' => $lat, 'longitude' => 0.0, 'marcacao_anulada_id' => null,
    ], $extra));
}

function dpfValidar(int $biz, string $marcacao, string $quando): void
{
    DB::table('activity_log')->insert([
        'business_id' => $biz, 'log_name' => 'ponto.repp', 'event' => 'validada', 'description' => 'x',
        'properties' => json_encode(['marcacao_id' => $marcacao]), 'created_at' => $quando,
    ]);
}

function dpfLicenca(int $biz, int $id, int $user, string $de, string $ate, ?string $pedida, string $status = 'pending'): void
{
    DB::table('essentials_leaves')->insert([
        'id' => $id, 'business_id' => $biz, 'user_id' => $user, 'start_date' => $de, 'end_date' => $ate,
        'status' => $status, 'reason' => 'segredo de saúde', 'created_at' => $pedida === null ? null : $pedida.' 09:00:00',
    ]);
}

/** @return list<Candidata> */
function dpfCandidatas(string $fonte, int $biz = 98): array
{
    return app($fonte)->candidatas(new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-14'), (array) config('projectmgmt.motor', []), null, 100000.0));
}

function dpfTarefa(string $fonte, array $explicacao): Tarefa
{
    return new Tarefa(['business_id' => 98, 'ciclo_data' => '2026-12-14', 'acao_tipo' => $fonte::ACAO, 'explicacao' => $explicacao, 'rs_em_jogo' => 0.0]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 05:30:00'));
    dpfMontar();
    foreach ([98, 99] as $biz) {
        config(["pontowr2.geofence.business_{$biz}" => ['lat' => 0.0, 'lng' => 0.0, 'raio_metros' => 100]]);
    }
    app()->tag([IntercorrenciaPendenteSinal::class, MarcacaoForaDoLocalSinal::class, LicencaPendenteSinal::class], SinaisDoModulo::TAG);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        dpfDerrubar();
    }
});

it('UC-MOTOR-520 · intercorrência esperando o gestor vira um cartão só, quem espera há mais tempo primeiro', function () {
    dpfIntercorrencia(98, 'int-1', 1, '2026-12-12', '2026-12-13');
    dpfIntercorrencia(98, 'int-2', 2, '2026-12-05', '2026-12-06');
    dpfIntercorrencia(98, 'int-3', 3, '2026-12-12', '2026-12-13', 'APROVADA');
    dpfIntercorrencia(98, 'int-4', 3, '2026-12-12', '2026-12-13', 'PENDENTE', '2026-12-13 10:00:00'); // apagada
    dpfIntercorrencia(98, 'int-5', 3, '2026-09-01', '2026-09-01'); // velha demais
    dpfIntercorrencia(99, 'int-9', 9, '2026-12-12', '2026-12-13');

    $c = dpfCandidatas(IntercorrenciaPendenteFonte::class);

    expect($c)->toHaveCount(1)
        ->and($c[0]->chave)->toBe('empresa')
        ->and($c[0]->titulo)->toBe('Decidir 2 intercorrências do ponto de Bruno Lima e Ana Souza: a mais antiga espera há 8 dias')
        ->and($c[0]->urgencia)->toBe(2.0)
        ->and($c[0]->rsEmJogo)->toBe(0.0)
        ->and(array_column($c[0]->explicacao['pedidos'], 'referencia'))->toBe(['intercorrencia:int-2', 'intercorrencia:int-1']);

    $daOutra = dpfCandidatas(IntercorrenciaPendenteFonte::class, 99);
    expect($daOutra[0]->titulo)->toBe('Decidir 1 intercorrência do ponto de Outro Funcionário: espera há 1 dia');
});

it('UC-MOTOR-521 · marcação do celular fora do local e sem decisão vira cartão, com a mesma fila da tela do Ponto', function () {
    dpfMarcacao(98, 'mar-1', 1, '2026-12-13 08:00:00');
    dpfMarcacao(98, 'mar-2', 2, '2026-12-08 08:00:00'); // sai da fila amanhã
    dpfMarcacao(98, 'mar-3', 3, '2026-12-13 08:00:00', 0.0); // dentro do local
    dpfMarcacao(98, 'mar-4', 3, '2026-12-12 08:00:00'); // validada
    dpfValidar(98, 'mar-4', '2026-12-13 09:00:00');
    dpfMarcacao(98, 'mar-5', 3, '2026-12-11 08:00:00'); // recusada
    dpfMarcacao(98, 'mar-6', 3, '2026-12-11 08:00:00', 0.0, ['origem' => 'ANULACAO', 'dispositivo_id' => null, 'marcacao_anulada_id' => 'mar-5']);
    dpfMarcacao(98, 'mar-7', 3, '2026-12-01 08:00:00'); // já saiu da fila
    dpfMarcacao(99, 'mar-9', 9, '2026-12-13 08:00:00');
    dpfValidar(99, 'mar-1', '2026-12-13 09:00:00'); // validação de outra empresa não vale

    $c = dpfCandidatas(MarcacaoForaDoLocalFonte::class);

    expect($c)->toHaveCount(1)
        ->and(array_column($c[0]->explicacao['pedidos'], 'referencia'))->toBe(['marcacao:mar-2', 'marcacao:mar-1'])
        ->and($c[0]->titulo)->toBe('Decidir 2 marcações feitas fora do local de Bruno Lima e Ana Souza: a mais antiga espera há 6 dias')
        ->and($c[0]->prazoCurto)->toBeTrue()
        ->and($c[0]->urgencia)->toBe(2.5);
    expect(array_column(dpfCandidatas(MarcacaoForaDoLocalFonte::class, 99)[0]->explicacao['pedidos'], 'referencia'))->toBe(['marcacao:mar-9']);
});

it('UC-MOTOR-522 · licença esperando decisão vira cartão, a que começa antes primeiro', function () {
    dpfLicenca(98, 1, 1, '2027-01-20', '2027-01-25', '2026-12-10');
    dpfLicenca(98, 2, 2, '2026-12-15', '2026-12-16', '2026-12-13');
    dpfLicenca(98, 3, 3, '2026-12-15', '2026-12-16', '2026-12-13', 'approved');
    dpfLicenca(98, 4, 3, '2026-08-01', '2026-08-05', '2026-07-20'); // acabou há mais de 60 dias
    dpfLicenca(99, 9, 9, '2027-02-01', '2027-02-02', null);

    $c = dpfCandidatas(LicencaPendenteFonte::class);

    expect($c)->toHaveCount(1)
        ->and(array_column($c[0]->explicacao['pedidos'], 'referencia'))->toBe(['licenca:2', 'licenca:1'])
        ->and($c[0]->titulo)->toBe('Decidir 2 licenças de Bruno Lima e Ana Souza: a mais antiga espera há 4 dias')
        ->and($c[0]->prazoCurto)->toBeTrue();
    expect(dpfCandidatas(LicencaPendenteFonte::class, 99)[0]->titulo)->toBe('Decidir 1 licença de Outro Funcionário: espera desde hoje');
});

it('UC-MOTOR-523 · o cartão leva só nome e datas: tipo, motivo, coordenada e aparelho nunca saem do módulo', function () {
    dpfIntercorrencia(98, 'int-1', 1, '2026-12-12', '2026-12-13');
    dpfMarcacao(98, 'mar-1', 1, '2026-12-13 08:00:00');
    dpfLicenca(98, 1, 1, '2026-12-20', '2026-12-21', '2026-12-13');

    foreach ([IntercorrenciaPendenteFonte::class, MarcacaoForaDoLocalFonte::class, LicencaPendenteFonte::class] as $fonte) {
        $c = dpfCandidatas($fonte)[0];
        expect(array_keys($c->explicacao['pedidos'][0]))->toBe(['referencia', 'nome', 'de', 'ate', 'espera', 'faltam']);
        $tudo = $c->titulo.json_encode($c->explicacao, JSON_UNESCAPED_UNICODE);
        foreach (['segredo', 'CONSULTA_MEDICA', 'aparelho-secreto', 'latitude'] as $proibido) {
            expect(str_contains($tudo, $proibido))->toBeFalse("{$proibido} vazou em {$fonte}");
        }
    }
});

it('UC-MOTOR-524 · rendeu quando todos foram decididos, aprovados ou recusados; outra empresa não mede', function () {
    dpfIntercorrencia(98, 'int-1', 1, '2026-12-12', '2026-12-13');
    dpfIntercorrencia(98, 'int-2', 2, '2026-12-12', '2026-12-13');
    dpfMarcacao(98, 'mar-1', 1, '2026-12-13 08:00:00');
    dpfLicenca(98, 1, 1, '2026-12-20', '2026-12-21', '2026-12-13');
    $tarefas = [];
    foreach ([IntercorrenciaPendenteFonte::class, MarcacaoForaDoLocalFonte::class, LicencaPendenteFonte::class] as $fonte) {
        $tarefas[$fonte] = dpfTarefa($fonte, dpfCandidatas($fonte)[0]->explicacao);
        expect(app($fonte)->medir(98, $tarefas[$fonte], CarbonImmutable::parse('2026-12-14'))['sucesso'])->toBeFalse()
            ->and(app($fonte)->medir(99, $tarefas[$fonte], CarbonImmutable::parse('2026-12-14')))->toBeNull();
    }

    DB::table('ponto_intercorrencias')->where('id', 'int-1')->update(['estado' => 'APROVADA']);
    expect(app(IntercorrenciaPendenteFonte::class)->medir(98, $tarefas[IntercorrenciaPendenteFonte::class], CarbonImmutable::parse('2026-12-15')))
        ->toBe(['sucesso' => false, 'rs_recuperado' => 0.0, 'dados' => ['listadas' => 2, 'medidas' => 2, 'decididas' => 1]]);
    DB::table('ponto_intercorrencias')->where('id', 'int-2')->update(['estado' => 'REJEITADA']);
    DB::table('essentials_leaves')->where('id', 1)->update(['status' => 'cancelled']);
    dpfValidar(98, 'mar-1', '2026-12-14 09:00:00');

    // 12 dias depois a marcação já saiu da fila de 7 dias; a validação ainda conta.
    Carbon::setTestNow(Carbon::parse('2026-12-26 05:30:00'));
    foreach ($tarefas as $fonte => $tarefa) {
        expect(app($fonte)->medir(98, $tarefa, CarbonImmutable::parse('2026-12-26'))['sucesso'])->toBeTrue($fonte);
    }
});

it('UC-MOTOR-525 · o cartão só avisa: leva à tela do módulo, diz isso no próximo passo e não executa nada', function () {
    dpfLicenca(98, 1, 1, '2026-12-20', '2026-12-21', '2026-12-13');
    $telas = [
        IntercorrenciaPendenteFonte::class => '/ponto/aprovacoes',
        MarcacaoForaDoLocalFonte::class    => '/ponto/aprovacoes',
        LicencaPendenteFonte::class        => '/hrm/leave?status=pending',
    ];
    foreach ($telas as $fonte => $href) {
        expect(app(RegistroDeFontes::class)->porAcao($fonte::ACAO))->toBeInstanceOf($fonte)
            ->and(app(LeitorDeSinais::class)->porNome($fonte::SINAL))->not->toBeNull()
            ->and(TelaDoCartao::para($fonte::ACAO, [])['href'])->toBe($href)
            ->and(ResponsaveisDoMotor::area($fonte::ACAO))->toBe('pessoas')
            ->and(array_key_exists($fonte::ACAO, RelatorioMensal::ROTULOS))->toBeTrue()
            ->and(array_key_exists($fonte::ACAO, ExecutorDeAcoes::ACOES))->toBeFalse();
    }

    $tarefa = dpfTarefa(LicencaPendenteFonte::class, dpfCandidatas(LicencaPendenteFonte::class)[0]->explicacao);
    expect(app(EstadoDoCartao::class)->estadoDaProposta($tarefa, null, true)['proximo'])
        ->toBe('Este cartão só avisa: aprovar ou recusar o pedido é na tela do módulo.');

    // Depois do sim, na janela de desfazer e fora dela, ninguém lê que a licença foi aprovada sozinha.
    $tarefa->forceFill(['id' => 1, 'status' => Tarefa::APROVADA, 'desfazer_ate' => Carbon::now()->addMinutes(5)]);
    $naJanela = app(EstadoDoCartao::class)->estados(98, [$tarefa])[1];
    expect($naJanela['chave'])->toBe('na_janela')
        ->and($naJanela['proximo'])->toEndWith('É com você: aprovar ou recusar o pedido é na tela do módulo.');
    $tarefa->forceFill(['desfazer_ate' => null]);
    expect(app(EstadoDoCartao::class)->estados(98, [$tarefa])[1]['proximo'])
        ->toBe('É com você: aprovar ou recusar o pedido é na tela do módulo.');
});

it('UC-MOTOR-526 · sem a tabela do módulo, a fonte fica vazia e não mede; a urgência segue o prazo e a espera', function () {
    dpfDerrubar();
    $referencias = [
        IntercorrenciaPendenteFonte::class => 'intercorrencia:int-1',
        MarcacaoForaDoLocalFonte::class    => 'marcacao:mar-1',
        LicencaPendenteFonte::class        => 'licenca:1',
    ];
    foreach ($referencias as $fonte => $referencia) {
        expect(dpfCandidatas($fonte))->toBe([])
            ->and(app($fonte)->medir(98, dpfTarefa($fonte, ['pedidos' => [['referencia' => $referencia]]]), CarbonImmutable::parse('2026-12-20')))->toBeNull();
    }
    expect(DecisaoDePessoasFonte::urgencia(0, null))->toBe(1.2)
        ->and(DecisaoDePessoasFonte::urgencia(3, 10))->toBe(1.6)
        ->and(DecisaoDePessoasFonte::urgencia(7, null))->toBe(2.0)
        ->and(DecisaoDePessoasFonte::urgencia(0, 2))->toBe(2.5);
});

it('UC-MOTOR-527 · o ciclo nunca manda o cartão de pessoas para o grupo de controle, que o dono não vê', function () {
    // O ciclo grava nas tabelas do motor, criadas pela própria migration.
    Schema::dropIfExists('forja_motor_politicas');
    $migration = require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php');
    $migration->down();
    $migration->up();
    Schema::dropIfExists('transactions');
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('status');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date');
    });

    try {
        dpfIntercorrencia(99, 'int-9', 9, '2026-12-12', '2026-12-13');
        dpfMarcacao(99, 'mar-9', 9, '2026-12-13 08:00:00');
        dpfLicenca(99, 9, 9, '2026-12-20', '2026-12-21', '2026-12-13');
        config(['projectmgmt.motor.controle_percent' => 100]); // todo caso sorteado cairia no controle
        $acoes = [IntercorrenciaPendenteFonte::ACAO, LicencaPendenteFonte::ACAO, MarcacaoForaDoLocalFonte::ACAO];
        foreach ($acoes as $acao) {
            expect(Regras::grupo(99, $acao.'|empresa', 100))->toBe(Tarefa::GRUPO_CONTROLE);
        }

        app(ContextoEmpresa::class)->comEmpresa(99, fn () => app(CicloDoMotor::class)->rodar(99, CarbonImmutable::parse('2026-12-14'), $acoes));

        $tarefas = Tarefa::query()->where('business_id', 99)->orderBy('acao_tipo')->get();
        expect($tarefas->pluck('acao_tipo')->all())->toBe($acoes)
            ->and($tarefas->pluck('grupo')->unique()->values()->all())->toBe([Tarefa::GRUPO_TRATADO])
            ->and($tarefas->pluck('status')->unique()->values()->all())->toBe([Tarefa::PROPOSTA]);
    } finally {
        $migration->down();
        Schema::dropIfExists('transactions');
    }
});
