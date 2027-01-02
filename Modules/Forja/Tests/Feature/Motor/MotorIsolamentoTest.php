<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Peso;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\Fontes\VendasAbaixoDaMetaFonte;

uses(Tests\TestCase::class);

/**
 * Isolamento por empresa do motor de decisão (ADR 0093 Tier 0 + ADR 0496).
 *
 * Duas empresas (1 e 2 — nunca a 4, que é produção) com títulos vencidos em
 * `fin_titulos`. O ciclo de uma não pode criar, ler, decidir nem medir nada da
 * outra. Era-sqlite: tabelas de origem sintéticas, as do motor pela própria
 * migration; só roda no sqlite :memory:.
 */
function motorMigration(): object
{
    return require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php');
}

function motorMontarTabelas(): void
{
    motorMigration()->down();
    foreach (['fin_titulos', 'transactions', 'contacts'] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('status');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date');
    });
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    motorMigration()->up();
}

function motorTitulo(int $biz, int $clienteId, float $valor, string $vencimento, string $status = 'aberto'): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'tipo' => 'receber', 'status' => $status, 'cliente_id' => $clienteId,
        'valor_aberto' => $valor, 'vencimento' => $vencimento,
    ]);
}

function motorRodar(int $biz, string $data): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(CicloDoMotor::class)->rodar($biz, CarbonImmutable::parse($data)));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 05:30:00'));
    motorMontarTabelas();

    // Sem o módulo de produção no sqlite: ninguém bloqueado, a não ser que o teste diga.
    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
        public array $bloqueados = [];

        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return $this->bloqueados[$businessId] ?? [];
        }
    });

    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Gráfica Alfa'],
        ['id' => 11, 'business_id' => 1, 'name' => 'Loja Beta'],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra'],
    ]);
    motorTitulo(1, 10, 3000.00, '2026-11-20');
    motorTitulo(1, 10, 500.00, '2026-12-01');
    motorTitulo(1, 11, 800.00, '2026-10-01');
    motorTitulo(1, 11, 999.00, '2026-12-30'); // a vencer: fora
    motorTitulo(2, 20, 7000.00, '2026-11-01');
    DB::table('transactions')->insert([
        ['business_id' => 1, 'type' => 'sell', 'status' => 'final', 'final_total' => 100000, 'transaction_date' => '2026-12-01 10:00:00'],
        ['business_id' => 2, 'type' => 'sell', 'status' => 'final', 'final_total' => 900000, 'transaction_date' => '2026-12-01 10:00:00'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    motorMigration()->down();
    foreach (['fin_titulos', 'transactions', 'contacts'] as $t) {
        Schema::dropIfExists($t);
    }
});

it('o ciclo da empresa 1 só olha títulos e vendas da empresa 1', function () {
    $r = motorRodar(1, '2026-12-12');

    expect($r['inadimplencia'])->toBe(4300.0);
    expect($r['limiar'])->toBe(3000.0); // 3% de 100 mil, não dos 900 mil da empresa 2
    $tarefas = Tarefa::query()->where('business_id', 1)->get();
    expect($tarefas)->toHaveCount(2);
    expect($tarefas->pluck('chave')->sort()->values()->all())->toBe(['cliente:10', 'cliente:11']);
    expect(Tarefa::query()->where('business_id', 2)->count())->toBe(0);
    expect($tarefas->pluck('titulo')->implode(' '))->not->toContain('Cliente da Outra');
});

it('UC-MOTOR-01 · cada empresa só vê as próprias tarefas, e o nome do cliente vem da própria empresa', function () {
    motorRodar(1, '2026-12-12');
    motorRodar(2, '2026-12-12');

    $daDois = Tarefa::query()->where('business_id', 2)->get();
    expect($daDois)->toHaveCount(1);
    expect($daDois->first()->titulo)->toContain('Cliente da Outra');
    expect(Tarefa::query()->where('business_id', 1)->pluck('titulo')->implode(' '))->toContain('Gráfica Alfa');
});

it('UC-MOTOR-02 · rodar duas vezes no mesmo dia não duplica tarefa nem sinal', function () {
    motorRodar(1, '2026-12-12');
    $tarefasDepoisDaPrimeira = Tarefa::query()->where('business_id', 1)->count();
    $sinaisDepoisDaPrimeira = DB::table('forja_motor_sinais')->where('business_id', 1)->count();
    $segunda = motorRodar(1, '2026-12-12');

    expect($segunda['criadas'])->toBe(0);
    expect(Tarefa::query()->where('business_id', 1)->count())->toBe($tarefasDepoisDaPrimeira);
    expect($tarefasDepoisDaPrimeira)->toBe(2);
    expect(DB::table('forja_motor_sinais')->where('business_id', 1)->count())->toBe($sinaisDepoisDaPrimeira);
    expect($sinaisDepoisDaPrimeira)->toBeGreaterThan(0);
});

it('UC-MOTOR-03 · o dono de uma empresa não decide tarefa de outra', function () {
    motorRodar(2, '2026-12-12');
    $alheia = Tarefa::query()->where('business_id', 2)->firstOrFail();

    expect(fn () => app(DecisaoDoDono::class)->decidir(1, $alheia->id, 'aprovar', 99))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect($alheia->refresh()->status)->not->toBe(Tarefa::APROVADA);
});

it('UC-MOTOR-04 · recusar sem motivo é barrado; com motivo fica guardado', function () {
    motorRodar(1, '2026-12-12');
    $t = Tarefa::query()->where('business_id', 1)->where('status', Tarefa::PROPOSTA)->firstOrFail();

    expect(fn () => app(DecisaoDoDono::class)->decidir(1, $t->id, 'recusar', 7))->toThrow(InvalidArgumentException::class);
    app(DecisaoDoDono::class)->decidir(1, $t->id, 'recusar', 7, 'cliente já pagou por pix');
    expect($t->refresh()->status)->toBe(Tarefa::RECUSADA);
    expect($t->motivo)->toBe('cliente já pagou por pix');
});

it('UC-MOTOR-05 · cliente com OS atrasada não recebe proposta de cobrança', function () {
    app(OsAtrasadaBloqueio::class)->bloqueados = [1 => [OsAtrasadaBloqueio::normalizar('Gráfica Alfa') => true]];

    $r = motorRodar(1, '2026-12-12');

    expect($r['bloqueadas'])->toBe(1);
    expect(Tarefa::query()->where('business_id', 1)->pluck('chave')->all())->toBe(['cliente:11']);
});

it('UC-MOTOR-06 · resultado e peso ficam na empresa da tarefa', function () {
    motorRodar(1, '2026-12-12');
    motorRodar(2, '2026-12-12');
    foreach ([1, 2] as $biz) {
        Tarefa::query()->where('business_id', $biz)->where('status', Tarefa::PROPOSTA)
            ->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7]);
    }
    // Empresa 1 recebe tudo; empresa 2 nada.
    DB::table('fin_titulos')->where('business_id', 1)->whereDate('vencimento', '<', '2026-12-12')->update(['status' => 'quitado', 'valor_aberto' => 0]);

    motorRodar(1, '2026-12-26');

    $tratadas1 = Tarefa::query()->where('business_id', 1)->where('grupo', 'tratado')->count();
    expect(Resultado::query()->where('business_id', 1)->count())->toBe(Tarefa::query()->where('business_id', 1)->whereDate('ciclo_data', '2026-12-12')->count());
    expect(Resultado::query()->where('business_id', 2)->count())->toBe(0);
    expect((int) Peso::query()->where('business_id', 1)->sum('tentativas'))->toBe($tratadas1);
    expect((int) Peso::query()->where('business_id', 1)->sum('sucessos'))->toBe($tratadas1);
    expect(Peso::query()->where('business_id', 2)->count())->toBe(0);
});

it('UC-MOTOR-07 · caso do grupo de controle é gravado como controle e nunca como proposta', function () {
    foreach (range(100, 160) as $id) {
        motorTitulo(1, $id, 100.0 + $id, '2026-11-15');
    }
    motorRodar(1, '2026-12-12');

    $controle = Tarefa::query()->where('business_id', 1)->where('grupo', Tarefa::GRUPO_CONTROLE)->get();
    expect($controle->count())->toBeGreaterThan(0);
    expect($controle->every(fn (Tarefa $t) => $t->status === Tarefa::CONTROLE && $t->aviso === null))->toBeTrue();
});

it('UC-MOTOR-528 · aviso fora do sorteio aparece mesmo com caso de controle antigo aberto, e não se repete', function () {
    foreach ([98, 99] as $biz) {
        foreach (['2026-09-05', '2026-10-05', '2026-11-05'] as $dia) {
            DB::table('transactions')->insert(['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'final_total' => 9000, 'transaction_date' => $dia.' 10:00:00']);
        }
    }
    config(['projectmgmt.motor.controle_percent' => 100]); // todo caso sorteado cairia no controle
    $antigo = Tarefa::query()->create([
        'business_id' => 98, 'ciclo_data' => '2026-12-11', 'objetivo' => 'vendas', 'acao_tipo' => VendasAbaixoDaMetaFonte::ACAO,
        'acao_chave' => VendasAbaixoDaMetaFonte::ACAO, 'chave' => 'empresa', 'titulo' => 'x', 'explicacao' => [], 'rs_em_jogo' => 1, 'chance' => 0.5,
        'urgencia' => 1, 'minutos_dono' => 10, 'risco' => 0, 'pontuacao' => 1, 'grupo' => Tarefa::GRUPO_CONTROLE, 'aviso' => null, 'status' => Tarefa::CONTROLE,
    ]);
    $rodar = fn (int $biz, string $data) => app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(CicloDoMotor::class)->rodar($biz, CarbonImmutable::parse($data), [VendasAbaixoDaMetaFonte::ACAO]));

    expect($rodar(98, '2026-12-12')['criadas'])->toBe(1);
    $nova = Tarefa::query()->where('business_id', 98)->where('id', '!=', $antigo->id)->sole();
    expect($nova->grupo)->toBe(Tarefa::GRUPO_TRATADO)
        ->and($nova->status)->toBe(Tarefa::PROPOSTA)
        ->and($antigo->fresh()->status)->toBe(Tarefa::CONTROLE);

    // No mesmo dia e no seguinte, a proposta viva segura a repetição, com o controle antigo ainda lá.
    expect($rodar(98, '2026-12-12')['criadas'])->toBe(0)
        ->and($rodar(98, '2026-12-13')['criadas'])->toBe(0);

    // Controle gravado no próprio dia continua segurando: só cabe um caso por dia, ação e chave.
    Tarefa::query()->create(array_merge($antigo->only(['objetivo', 'acao_tipo', 'acao_chave', 'chave', 'titulo', 'explicacao', 'rs_em_jogo', 'chance', 'urgencia', 'minutos_dono', 'risco', 'pontuacao', 'grupo', 'aviso', 'status']), ['business_id' => 99, 'ciclo_data' => '2026-12-12']));
    expect($rodar(99, '2026-12-12')['criadas'])->toBe(0);
});

it('UC-MOTOR-538 · caso sorteado que o dono não aprovou também é medido, sem mexer no peso', function () {
    motorRodar(1, '2026-12-12');
    $dela = Tarefa::query()->where('business_id', 1)->get();
    expect($dela)->toHaveCount(2)
        ->and($dela->every(fn (Tarefa $t) => ($t->explicacao['comparavel'] ?? null) === 14))->toBeTrue();
    Tarefa::query()->where('business_id', 1)->update(['status' => Tarefa::RECUSADA, 'decidida_em' => now()]);
    // Recusada de antes da regra, sem a marca: segue sem medição.
    $antiga = $dela->first()->replicate()->fill(['ciclo_data' => '2026-12-11', 'chave' => 'cliente:antigo', 'status' => Tarefa::RECUSADA, 'explicacao' => ['titulos' => [1 => 3000.0]]]);
    $antiga->save();

    motorRodar(1, '2026-12-26');

    $medidos = Resultado::query()->where('business_id', 1)->get();
    expect($medidos->pluck('tarefa_id')->sort()->values()->all())->toBe($dela->pluck('id')->sort()->values()->all())
        ->and($medidos->every(fn (Resultado $r) => $r->contou_para_peso === false))->toBeTrue()
        ->and(Peso::query()->where('business_id', 1)->count())->toBe(0);
});

/** Uma instalação atrasada e um caso que mudou de valor, como as fontes de entrega devolvem a cada dia. */
class FonteDeAtrasoDeTeste implements \Modules\Forja\Services\Motor\Fontes\FonteDeTarefas
{
    public function objetivo(): string { return 'entrega'; }

    public function acaoTipo(): string { return 'confirmar_instalacao'; }

    public function janelaDias(): int { return 7; }

    public function candidatas(\Modules\Forja\Services\Motor\ContextoDoCiclo $ctx): array
    {
        $dias = (int) CarbonImmutable::parse('2026-12-24')->diffInDays($ctx->hoje->startOfDay());
        $nova = fn (string $chave, string $titulo) => new \Modules\Forja\Services\Motor\Candidata('entrega', 'confirmar_instalacao', 'confirmar_instalacao:atrasada', $chave, $titulo, 500.0, 2.0, 5, 0.1,
            explicacao: ['dias_atraso' => $dias, 'motivo' => 'atrasada'], semControle: true);
        $ha = 'há '.$dias.($dias === 1 ? ' dia' : ' dias');

        return [$nova('instalacao:1', "Confirmar a instalação: era para 24/12, atrasada {$ha}, R$ 500,00"), $nova('instalacao:2', "Confirmar outra: atrasada {$ha}, R$ ".(500 + $dias).',00')];
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array { return null; }
}

it('UC-MOTOR-554 · o cartão que espera o dono diz há quantos dias hoje, e só o número de dias muda', function () {
    config(['projectmgmt.motor.fontes' => [FonteDeAtrasoDeTeste::class]]);
    $um = fn (string $chave, int $biz = 98): ?Tarefa => Tarefa::query()->where('business_id', $biz)->where('chave', $chave)->first();
    motorRodar(98, '2026-12-25');
    motorRodar(99, '2026-12-25');
    expect($um('instalacao:1')->titulo)->toContain('atrasada há 1 dia,');

    motorRodar(98, '2026-12-28');
    expect($um('instalacao:1')->titulo)->toBe('Confirmar a instalação: era para 24/12, atrasada há 4 dias, R$ 500,00')
        ->and($um('instalacao:1')->explicacao)->toMatchArray(['dias_atraso' => 4, 'motivo' => 'atrasada'])
        ->and(Tarefa::query()->where('business_id', 98)->count())->toBe(2)
        // O valor também mudou: a mensagem do cartão foi montada com o de antes, e ele fica como estava.
        ->and($um('instalacao:2')->titulo)->toBe('Confirmar outra: atrasada há 1 dia, R$ 501,00')
        // A outra empresa não rodou hoje.
        ->and($um('instalacao:1', 99)->titulo)->toContain('atrasada há 1 dia,');

    // Decidido, o cartão é registro do que o dono leu.
    $um('instalacao:1')->update(['status' => Tarefa::APROVADA, 'decidida_em' => now()]);
    motorRodar(98, '2026-12-30');
    expect($um('instalacao:1')->titulo)->toContain('atrasada há 4 dias,');
});

/** Casos de teste por empresa: `valor` move a nota, `resolvidos` é o que a medição acha no banco, `quebrada` derruba a leitura. */
class FonteDeFilaDeTeste implements \Modules\Forja\Services\Motor\Fontes\FonteDeTarefas
{
    /** @var array<int, array<string, array{valor?: float, pressa?: bool, ha?: string}>> */
    public static array $casos = [];

    /** @var array<int, list<string>> */
    public static array $resolvidos = [];

    public static bool $quebrada = false;

    public function objetivo(): string { return 'entrega'; }

    public function acaoTipo(): string { return 'confirmar_instalacao'; }

    public function janelaDias(): int { return 7; }

    public function candidatas(\Modules\Forja\Services\Motor\ContextoDoCiclo $ctx): array
    {
        if (self::$quebrada) {
            throw new RuntimeException('módulo fora do ar');
        }
        $saida = [];
        foreach (self::$casos[$ctx->businessId] ?? [] as $chave => $c) {
            $saida[] = new \Modules\Forja\Services\Motor\Candidata('entrega', 'confirmar_instalacao', 'confirmar_instalacao:atrasada', $chave, 'Responder '.$chave.': sem resposta há '.($c['ha'] ?? '5 horas'),
                (float) ($c['valor'] ?? 100), 1.0, 5, 0.0, prazoCurto: $c['pressa'] ?? false, explicacao: ['horas_sem_resposta' => (int) ($c['ha'] ?? 5)], semControle: true);
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        return ['sucesso' => in_array($tarefa->chave, self::$resolvidos[$businessId] ?? [], true), 'rs_recuperado' => 0.0, 'dados' => []];
    }
}

/** @return array<string, ?string> chave => aviso dos cartões que esperam o dono */
function motorAvisos(int $biz): array
{
    return Tarefa::query()->where('business_id', $biz)->where('status', Tarefa::PROPOSTA)->orderBy('chave')->pluck('aviso', 'chave')->all();
}

function motorFilaDeTeste(): void
{
    config(['projectmgmt.motor.fontes' => [FonteDeFilaDeTeste::class], 'projectmgmt.motor.top_resumo' => 3, 'projectmgmt.motor.max_imediatos_dia' => 2, 'projectmgmt.motor.limiar_minimo' => 2000]);
    FonteDeFilaDeTeste::$casos = FonteDeFilaDeTeste::$resolvidos = [];
    FonteDeFilaDeTeste::$quebrada = false;
}

it('UC-MOTOR-555 · "para hoje" é refeito a cada dia: no máximo três, mais o urgente que continua urgente', function () {
    motorFilaDeTeste();
    $dia1 = ['a' => ['valor' => 500], 'b' => ['valor' => 400], 'c' => ['valor' => 300], 'd' => ['valor' => 200], 'u' => ['valor' => 5000, 'pressa' => true]];
    FonteDeFilaDeTeste::$casos = [98 => $dia1, 99 => $dia1];
    motorRodar(98, '2026-12-25');
    motorRodar(99, '2026-12-25');
    $primeiro = ['a' => 'resumo', 'b' => 'resumo', 'c' => 'resumo', 'd' => 'lista', 'u' => 'imediato'];
    expect(motorAvisos(98))->toBe($primeiro);

    // No dia seguinte entram dois maiores: só cabem três, e quem perdeu a vaga pode esperar.
    FonteDeFilaDeTeste::$casos[98] += ['e' => ['valor' => 900], 'f' => ['valor' => 800]];
    motorRodar(98, '2026-12-26');
    $segundo = ['a' => 'resumo', 'b' => 'lista', 'c' => 'lista', 'd' => 'lista', 'e' => 'resumo', 'f' => 'resumo', 'u' => 'imediato'];
    expect(motorAvisos(98))->toBe($segundo)
        ->and(motorAvisos(99))->toBe($primeiro); // a outra empresa não rodou

    // De novo no mesmo dia, e no ciclo de 15 minutos: nada muda.
    motorRodar(98, '2026-12-26');
    app(ContextoEmpresa::class)->comEmpresa(98, fn () => app(CicloDoMotor::class)->rodar(98, CarbonImmutable::parse('2026-12-26'), ['confirmar_instalacao']));
    expect(motorAvisos(98))->toBe($segundo);

    // O urgente que perdeu a pressa disputa vaga como os outros (e ganha pela nota).
    FonteDeFilaDeTeste::$casos[98]['u']['pressa'] = false;
    motorRodar(98, '2026-12-27');
    expect(motorAvisos(98))->toBe(['a' => 'lista', 'b' => 'lista', 'c' => 'lista', 'd' => 'lista', 'e' => 'resumo', 'f' => 'resumo', 'u' => 'resumo']);
});

it('UC-MOTOR-555 · cartão pedido pelo dono e fonte que não leu hoje ficam com o aviso que tinham', function () {
    motorFilaDeTeste();
    FonteDeFilaDeTeste::$casos = [98 => ['a' => [], 'b' => []]];
    motorRodar(98, '2026-12-25');
    $b = Tarefa::query()->where('business_id', 98)->where('chave', 'b')->sole();
    $b->update(['explicacao' => array_merge($b->explicacao, ['pedido_do_dono' => true])]);

    FonteDeFilaDeTeste::$quebrada = true;
    FonteDeFilaDeTeste::$resolvidos = [98 => ['a', 'b']];
    motorRodar(98, '2026-12-26');
    expect(motorAvisos(98))->toBe(['a' => 'resumo', 'b' => 'resumo']);

    // Leu, mas não trouxe os casos nem há prova de que se resolveram: o do motor espera, o do dono não muda.
    FonteDeFilaDeTeste::$quebrada = false;
    FonteDeFilaDeTeste::$casos = FonteDeFilaDeTeste::$resolvidos = [];
    motorRodar(98, '2026-12-27');
    expect(motorAvisos(98))->toBe(['a' => 'lista', 'b' => 'resumo']);
});

it('UC-MOTOR-556 · o caso que se resolveu sozinho sai da fila só com as duas provas, e só na empresa dele', function () {
    motorFilaDeTeste();
    $casos = ['pago' => [], 'sumiu' => [], 'pedido' => [], 'continua' => []];
    FonteDeFilaDeTeste::$casos = [98 => $casos, 99 => $casos];
    motorRodar(98, '2026-12-25');
    motorRodar(99, '2026-12-25');
    $um = fn (string $chave, int $biz = 98): Tarefa => Tarefa::query()->where('business_id', $biz)->where('chave', $chave)->sole();
    $um('pedido')->update(['explicacao' => ['pedido_do_dono' => true]]);

    FonteDeFilaDeTeste::$casos[98] = ['continua' => []];
    FonteDeFilaDeTeste::$resolvidos = [98 => ['pago', 'pedido', 'continua'], 99 => ['pago']];
    // Fonte fora do ar não prova nada.
    FonteDeFilaDeTeste::$quebrada = true;
    expect(motorRodar(98, '2026-12-26')['resolvidas'])->toBe(0);
    FonteDeFilaDeTeste::$quebrada = false;

    expect(motorRodar(98, '2026-12-26')['resolvidas'])->toBe(1)
        ->and($um('pago')->status)->toBe(Tarefa::EXPIRADA)
        ->and($um('pago')->motivo)->toBe(CicloDoMotor::MOTIVO_RESOLVIDO)
        ->and($um('sumiu')->status)->toBe(Tarefa::PROPOSTA)     // sumiu da fonte, sem prova no banco
        ->and($um('continua')->status)->toBe(Tarefa::PROPOSTA)  // a fonte ainda traz o caso
        ->and($um('pedido')->status)->toBe(Tarefa::PROPOSTA)    // o dono pediu
        ->and($um('pago', 99)->status)->toBe(Tarefa::PROPOSTA);
});

it('UC-MOTOR-556 · o caso que volta no mesmo dia reabre o cartão, sem duplicar; decisão do dono não reabre', function () {
    motorFilaDeTeste();
    FonteDeFilaDeTeste::$casos = [98 => ['a' => [], 'b' => []]];
    motorRodar(98, '2026-12-25');
    Tarefa::query()->where('business_id', 98)->where('chave', 'b')->update(['status' => Tarefa::RECUSADA, 'motivo' => 'não quero', 'decidida_em' => now()]);

    FonteDeFilaDeTeste::$casos = [];
    FonteDeFilaDeTeste::$resolvidos = [98 => ['a', 'b']];
    motorRodar(98, '2026-12-25');
    FonteDeFilaDeTeste::$resolvidos = [];
    FonteDeFilaDeTeste::$casos = [98 => ['a' => ['ha' => '4 horas'], 'b' => []]];
    motorRodar(98, '2026-12-25');

    $a = Tarefa::query()->where('business_id', 98)->where('chave', 'a')->sole();
    expect($a->status)->toBe(Tarefa::PROPOSTA)
        ->and($a->motivo)->toBeNull()
        ->and($a->decidida_em)->toBeNull()
        ->and($a->titulo)->toContain('há 4 horas')
        ->and(Tarefa::query()->where('business_id', 98)->where('chave', 'b')->sole()->status)->toBe(Tarefa::RECUSADA);
});

it('UC-MOTOR-554 · o tempo parado em horas vira dias no mesmo cartão', function () {
    motorFilaDeTeste();
    FonteDeFilaDeTeste::$casos = [98 => ['a' => ['ha' => '5 horas']]];
    motorRodar(98, '2026-12-25');
    FonteDeFilaDeTeste::$casos = [98 => ['a' => ['ha' => '3 dias']]];
    motorRodar(98, '2026-12-28');
    expect(Tarefa::query()->where('business_id', 98)->sole()->titulo)->toBe('Responder a: sem resposta há 3 dias');
});
