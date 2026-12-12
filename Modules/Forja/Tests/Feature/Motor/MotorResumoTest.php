<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resumo;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\FonteDeTarefas;
use Modules\Forja\Services\Motor\PainelDoDono;
use Modules\Forja\Services\Motor\RedatorDoResumo;
use Modules\Forja\Services\Motor\RegistroDeFontes;
use Modules\Forja\Services\Motor\ResumoDaManha;

uses(Tests\TestCase::class);

/**
 * Resumo da manhã e ciclo de eventos do motor (ADR 0496 itens 3 e 6; ADR 0497).
 *
 * Duas empresas (1 e 2 — nunca a 4, que é produção). O resumo é montado por regra
 * com as 3 propostas do topo da própria empresa e os números do caixa do dia; a IA
 * só reescreve se ligada e não pode trazer número que a regra não tem. O ciclo de
 * eventos só chama as fontes de `acoes_eventos`. Era-sqlite: tabelas do motor pelas
 * duas migrations; só roda no sqlite :memory:.
 */
function resumoMotorMigrations(): array
{
    return [
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_200000_motor_fase2_objetivos_e_resumo.php'),
    ];
}

function resumoMotorDerrubar(): void
{
    [$fase1, $fase2] = resumoMotorMigrations();
    $fase2->down();
    $fase1->down();
}

/** @param  array<string, mixed>  $extra */
function resumoMotorTarefa(int $biz, string $chave, string $titulo, float $pontuacao, float $rs, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-12',
        'objetivo'     => 'caixa',
        'acao_tipo'    => 'cobrar_cliente',
        'acao_chave'   => 'cobrar_cliente:31-60',
        'chave'        => $chave,
        'titulo'       => $titulo,
        'explicacao'   => [],
        'rs_em_jogo'   => $rs,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => $pontuacao,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

function resumoMotorSinal(int $biz, string $tipo, float $valor, string $data = '2026-12-12'): void
{
    DB::table('forja_motor_sinais')->insert([
        'business_id' => $biz, 'ciclo_data' => $data, 'objetivo' => 'caixa', 'tipo' => $tipo,
        'chave' => 'empresa', 'valor' => $valor, 'dados' => null,
    ]);
}

function resumoMotorMontar(int $biz, string $data = '2026-12-12'): ?Resumo
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ResumoDaManha::class)->montar($biz, CarbonImmutable::parse($data)));
}

/** Fonte de mentira: propõe uma candidata e conta quantas vezes foi chamada. */
function resumoMotorFonte(string $objetivo, string $acao): FonteDeTarefas
{
    return new class($objetivo, $acao) implements FonteDeTarefas {
        public int $chamadas = 0;

        public function __construct(private string $obj, private string $acao) {}

        public function objetivo(): string
        {
            return $this->obj;
        }

        public function acaoTipo(): string
        {
            return $this->acao;
        }

        public function janelaDias(): int
        {
            return 7;
        }

        public function candidatas(ContextoDoCiclo $ctx): array
        {
            $this->chamadas++;

            return [new Candidata($this->obj, $this->acao, $this->acao.':padrao', 'teste:'.$ctx->businessId, 'Teste '.$this->acao, 1000.0, 1.0, 5, 0.1, true)];
        }

        public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
        {
            return null;
        }
    };
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 06:00:00'));
    resumoMotorDerrubar();
    foreach (resumoMotorMigrations() as $m) {
        $m->up();
    }

    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return [];
        }
    });
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    resumoMotorDerrubar();
});

it('UC-MOTOR-40 · o resumo traz as 3 propostas tratadas de maior nota, só da própria empresa', function () {
    $a = resumoMotorTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50, 3500);
    $b = resumoMotorTarefa(1, 'cliente:11', 'Cobrar Loja Beta', 40, 800);
    $c = resumoMotorTarefa(1, 'cliente:12', 'Cobrar Papelaria Gama', 30, 600);
    resumoMotorTarefa(1, 'cliente:13', 'Cobrar Copiadora Delta', 20, 400);
    resumoMotorTarefa(1, 'cliente:14', 'Cobrar Bazar Épsilon', 10, 300);
    resumoMotorTarefa(1, 'cliente:15', 'Caso do controle', 999, 9000, ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE, 'aviso' => null]);
    resumoMotorTarefa(1, 'cliente:16', 'Já aprovada', 500, 5000, ['status' => Tarefa::APROVADA]);
    resumoMotorTarefa(2, 'cliente:20', 'Cobrar Cliente da Outra', 1000, 7000);

    $r = resumoMotorMontar(1);

    expect($r)->not->toBeNull();
    expect($r->business_id)->toBe(1);
    expect(array_column($r->tarefas, 'id'))->toBe([$a->id, $b->id, $c->id]);
    expect($r->texto)->toContain('1. Cobrar Gráfica Alfa (R$ 3.500,00 em jogo, chance 50%)');
    expect($r->texto)->toContain('3. Cobrar Papelaria Gama');
    expect($r->texto)->toContain('Mais 2 para decidir');
    expect($r->texto)->not->toContain('Cliente da Outra');
    expect($r->texto)->not->toContain('Caso do controle');
    expect($r->texto)->not->toContain('Já aprovada');
    expect($r->redigido_por)->toBe(Resumo::REGRA);
    expect(Resumo::query()->where('business_id', 2)->count())->toBe(0);
});

it('UC-MOTOR-41 · o resumo traz os números do caixa da empresa e não inventa sinal ausente', function () {
    resumoMotorSinal(1, 'inadimplencia_total', 4300);
    resumoMotorSinal(1, 'vendas_mes', 100000);
    resumoMotorSinal(1, 'furo_caixa_30d', 2500);
    resumoMotorSinal(1, 'inadimplencia_total', 1111, '2026-12-11'); // dia anterior: fora
    resumoMotorSinal(2, 'inadimplencia_total', 7000);

    $r = resumoMotorMontar(1);
    expect($r->texto)->toContain('vencido a receber R$ 4.300,00');
    expect($r->texto)->toContain('vendas do mês R$ 100.000,00');
    expect($r->texto)->toContain('furo de caixa previsto em 30 dias R$ 2.500,00');
    expect($r->texto)->not->toContain('7.000');
    expect($r->texto)->not->toContain('1.111');
    expect(array_map('floatval', $r->numeros))->toBe(['inadimplencia_total' => 4300.0, 'vendas_mes' => 100000.0, 'furo_caixa_30d' => 2500.0]);

    $r2 = resumoMotorMontar(2);
    expect($r2->texto)->toContain('vencido a receber R$ 7.000,00');
    expect($r2->texto)->not->toContain('vendas do mês');
    expect($r2->texto)->toContain('Nada para decidir hoje.');
});

it('UC-MOTOR-42 · montar de novo no mesmo dia atualiza a mesma linha, sem reavisar nem apagar o lido', function () {
    resumoMotorTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50, 3500);
    $primeiro = resumoMotorMontar(1);
    $avisadoEm = $primeiro->notificado_em?->toIso8601String();
    expect($avisadoEm)->not->toBeNull();
    $primeiro->update(['lido_em' => now()]);

    Carbon::setTestNow(Carbon::parse('2026-12-12 09:00:00'));
    resumoMotorTarefa(1, 'cliente:11', 'Cobrar Loja Beta', 60, 900);
    $segundo = resumoMotorMontar(1);

    expect(Resumo::query()->where('business_id', 1)->count())->toBe(1);
    expect($segundo->id)->toBe($primeiro->id);
    expect($segundo->notificado_em?->toIso8601String())->toBe($avisadoEm);
    expect($segundo->lido_em)->not->toBeNull();
    expect($segundo->texto)->toContain('1. Cobrar Loja Beta');

    resumoMotorMontar(1, '2026-12-13');
    expect(Resumo::query()->where('business_id', 1)->count())->toBe(2);
});

it('UC-MOTOR-43 · texto da IA com número fora da regra é descartado e fica o da regra', function () {
    config(['projectmgmt.motor.resumo_ia' => true]);
    resumoMotorTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50, 3500);
    resumoMotorSinal(1, 'inadimplencia_total', 4300);
    app()->instance(RedatorDoResumo::class, new class extends RedatorDoResumo {
        public function reescrever(int $businessId, string $textoDaRegra): ?string
        {
            return 'Bom dia! Cobre a Gráfica Alfa hoje: são R$ 9.999,00 parados.';
        }
    });

    $r = resumoMotorMontar(1);

    expect($r->redigido_por)->toBe(Resumo::REGRA);
    expect($r->texto)->not->toContain('9.999');
    expect($r->texto)->toBe(ResumoDaManha::textoDaRegra(CarbonImmutable::parse('2026-12-12'), ['inadimplencia_total' => 4300.0], Tarefa::query()->where('business_id', 1)->get()->all(), 1));
});

it('UC-MOTOR-43 · texto da IA com os mesmos números da regra é aceito', function () {
    config(['projectmgmt.motor.resumo_ia' => true]);
    resumoMotorTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50, 3500);
    app()->instance(RedatorDoResumo::class, new class extends RedatorDoResumo {
        public function reescrever(int $businessId, string $textoDaRegra): ?string
        {
            return 'Bom dia, chefe! '.str_replace('Bom dia. ', '', $textoDaRegra);
        }
    });

    $r = resumoMotorMontar(1);

    expect($r->redigido_por)->toBe(Resumo::IA);
    expect($r->texto)->toStartWith('Bom dia, chefe!');
});

it('UC-MOTOR-43 · com a IA desligada (padrão) o redator nem é chamado', function () {
    config(['projectmgmt.motor.resumo_ia' => false]);
    $redator = new class extends RedatorDoResumo {
        public int $chamadas = 0;

        public function reescrever(int $businessId, string $textoDaRegra): ?string
        {
            $this->chamadas++;

            return 'qualquer coisa';
        }
    };
    app()->instance(RedatorDoResumo::class, $redator);

    $r = resumoMotorMontar(1);

    expect($redator->chamadas)->toBe(0);
    expect($r->redigido_por)->toBe(Resumo::REGRA);
});

it('UC-MOTOR-44 · o resumo avisa só dentro do sistema (notificado_em), sem lido ainda', function () {
    $r = resumoMotorMontar(1);

    expect($r->notificado_em)->not->toBeNull();
    expect($r->lido_em)->toBeNull();
    expect($r->texto)->toContain('Aprovar não envia nada ao cliente.');
});

it('UC-MOTOR-48 · motor desligado para a empresa não monta resumo', function () {
    Politica::query()->create(['business_id' => 1, 'ligado' => false]);
    resumoMotorTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50, 3500);

    expect(resumoMotorMontar(1))->toBeNull();
    expect(Resumo::query()->where('business_id', 1)->count())->toBe(0);
});

it('UC-MOTOR-47 · o ciclo de eventos só chama as fontes de acoes_eventos e não expira nada', function () {
    config(['projectmgmt.motor.controle_percent' => 0, 'projectmgmt.motor.acoes_eventos' => ['avisar_atraso_os']]);
    $cobrar = resumoMotorFonte('caixa', 'cobrar_cliente');
    $atraso = resumoMotorFonte('entrega', 'avisar_atraso_os');
    app()->instance(RegistroDeFontes::class, new class([$cobrar, $atraso]) extends RegistroDeFontes {
        public function __construct(private array $lista) {}

        public function todas(): array
        {
            return $this->lista;
        }
    });
    $velha = resumoMotorTarefa(1, 'cliente:99', 'Proposta velha', 10, 100, ['ciclo_data' => '2026-12-01']);

    $this->artisan('forja:motor:ciclo', ['--business' => '1', '--data' => '2026-12-12', '--eventos' => true])->assertExitCode(0);

    expect($cobrar->chamadas)->toBe(0);
    expect($atraso->chamadas)->toBe(1);
    $novas = Tarefa::query()->where('business_id', 1)->whereDate('ciclo_data', '2026-12-12')->get();
    expect($novas->pluck('acao_tipo')->unique()->values()->all())->toBe(['avisar_atraso_os']);
    expect($novas->first()->chave)->toBe('teste:1');
    expect($velha->refresh()->status)->toBe(Tarefa::PROPOSTA); // eventos não expira
    expect(Tarefa::query()->where('business_id', 2)->count())->toBe(0);
});

it('UC-MOTOR-45 · o dono abrir a tela marca o resumo como lido; o superadmin olhando não marca', function () {
    resumoMotorTarefa(1, 'cliente:1', 'Cobrar Ana', 9.0, 1000.0);
    resumoMotorTarefa(2, 'cliente:9', 'Cobrar Zé', 9.0, 1000.0);
    resumoMotorMontar(1);
    resumoMotorMontar(2);
    $hoje = CarbonImmutable::parse('2026-12-12');
    $painel = app(PainelDoDono::class);

    $visto = $painel->resumoDoDia(1, false, $hoje);
    expect($visto)->not->toBeNull()
        ->and($visto['novo'])->toBeTrue()
        ->and($visto['lido_em'])->toBeNull();

    $aberto = $painel->resumoDoDia(1, true, $hoje);
    expect($aberto['novo'])->toBeTrue()
        ->and($aberto['lido_em'])->not->toBeNull()
        ->and($painel->resumoDoDia(1, true, $hoje)['novo'])->toBeFalse()
        ->and(Resumo::query()->where('business_id', 2)->value('lido_em'))->toBeNull()
        ->and($painel->resumoDoDia(1, true, CarbonImmutable::parse('2026-12-13')))->toBeNull();
});

it('UC-MOTOR-46 · as contagens por objetivo trazem os 5, só propostas tratadas da própria empresa', function () {
    resumoMotorTarefa(1, 'cliente:1', 'Cobrar Ana', 9.0, 1000.0);
    resumoMotorTarefa(1, 'orcamento:5', 'Lembrar orçamento 5', 5.0, 300.0, ['objetivo' => 'vendas', 'acao_tipo' => 'lembrar_orcamento', 'acao_chave' => 'lembrar_orcamento:padrao']);
    resumoMotorTarefa(1, 'cliente:2', 'Cobrar Bia', 4.0, 700.0, ['grupo' => Tarefa::GRUPO_CONTROLE]);
    resumoMotorTarefa(1, 'cliente:3', 'Cobrar Cris', 4.0, 900.0, ['status' => Tarefa::APROVADA]);
    resumoMotorTarefa(2, 'cliente:9', 'Cobrar Zé', 9.0, 5000.0);

    $objetivos = collect(app(PainelDoDono::class)->objetivos(1))->keyBy('chave');

    expect($objetivos->keys()->all())->toBe(['caixa', 'vendas', 'entrega', 'margem', 'fiscal'])
        ->and($objetivos['caixa']['total'])->toBe(1)
        ->and($objetivos['caixa']['rs_em_jogo'])->toBe(1000.0)
        ->and($objetivos['vendas']['total'])->toBe(1)
        ->and($objetivos['entrega']['total'])->toBe(0)
        ->and($objetivos['caixa']['rotulo'])->toBe('Caixa');
});

