<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resumo;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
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
 * duas migrations; só roda no sqlite :memory:. Onda B (UC-MOTOR-189): na segunda-feira, o
 * resultado da semana passada entra logo depois do bom-dia.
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
    Schema::dropIfExists('transactions');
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
    expect($r->numeros)->toEqual(['inadimplencia_total' => 4300.0, 'vendas_mes' => 100000.0, 'furo_caixa_30d' => 2500.0]);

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


it('UC-JUNICA-87 · [T0] cada objetivo diz quantas são para hoje, só da própria empresa', function () {
    resumoMotorTarefa(98, 'cliente:1', 'Cobrar Ana', 9.0, 1000.0, ['aviso' => 'imediato']);
    resumoMotorTarefa(98, 'cliente:2', 'Cobrar Bia', 8.0, 900.0, ['aviso' => 'resumo']);
    resumoMotorTarefa(98, 'cliente:3', 'Cobrar Cris', 4.0, 700.0, ['aviso' => 'lista']);
    resumoMotorTarefa(98, 'cliente:4', 'Cobrar Duda', 4.0, 600.0, ['aviso' => 'resumo', 'status' => Tarefa::APROVADA]);
    resumoMotorTarefa(99, 'cliente:9', 'Cobrar Zé', 9.0, 5000.0, ['aviso' => 'imediato']);

    $objetivos = collect(app(PainelDoDono::class)->objetivos(98))->keyBy('chave');

    expect($objetivos['caixa']['total'])->toBe(3)
        ->and($objetivos['caixa']['hoje'])->toBe(2)
        ->and($objetivos['vendas']['hoje'])->toBe(0);
});

it('UC-MOTOR-545 · [T0] com a fila maior que a tela, tudo que é para hoje chega, só da própria empresa', function () {
    foreach (range(1, 55) as $i) {
        resumoMotorTarefa(98, "cliente:{$i}", "Pode esperar {$i}", 100.0 + $i, 500.0);
    }
    // Nota menor que a de todas as outras: só pela nota, ficavam fora das 50.
    resumoMotorTarefa(98, 'cliente:101', 'Hoje B', 2.0, 100.0, ['aviso' => 'resumo']);
    resumoMotorTarefa(98, 'cliente:102', 'Hoje A', 3.0, 100.0, ['aviso' => 'imediato']);
    resumoMotorTarefa(98, 'cliente:103', 'Hoje já decidida', 9.0, 100.0, ['aviso' => 'resumo', 'status' => Tarefa::APROVADA]);
    resumoMotorTarefa(98, 'cliente:104', 'Hoje do controle', 9.0, 100.0, ['aviso' => 'resumo', 'grupo' => Tarefa::GRUPO_CONTROLE]);
    resumoMotorTarefa(98, 'pessoa:1', 'Recado pedido', 0.0, 0.0, ['acao_tipo' => MensagemAPessoaAcao::ACAO]);
    resumoMotorTarefa(99, 'cliente:9', 'Hoje da outra empresa', 999.0, 100.0, ['aviso' => 'imediato']);

    $painel = app(PainelDoDono::class);
    $propostas = $painel->propostas(98);
    $contadas = (int) collect($painel->objetivos(98))->sum('hoje');

    expect($propostas)->toHaveCount(PainelDoDono::LIMITE_PROPOSTAS)
        ->and($propostas->take(4)->pluck('titulo')->all())->toBe(['Recado pedido', 'Hoje A', 'Hoje B', 'Pode esperar 55'])
        ->and($propostas->pluck('business_id')->unique()->values()->all())->toBe([98])
        ->and($contadas)->toBe(2)
        ->and($propostas->whereIn('aviso', ['imediato', 'resumo'])->count())->toBe($contadas);
});

it('UC-MOTOR-545 · a tela usa a lista do painel, sem consulta própria', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    expect(preg_match('/public function dadosDaTela\(.*?\n    \}/s', $src, $m))->toBe(1);
    expect($m[0])->toContain('$painel->propostas($businessId, ')->not->toContain('Tarefa::PROPOSTA');
});

/** Vendas sintéticas (só o que o coletor de vendas lê). */
function resumoMotorTabelaVendas(): void
{
    Schema::dropIfExists('transactions');
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('status');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date');
    });
}

function resumoMotorVenda(int $biz, float $valor, string $quando, string $status = 'final'): void
{
    DB::table('transactions')->insert(['business_id' => $biz, 'type' => 'sell', 'status' => $status, 'final_total' => $valor, 'transaction_date' => $quando]);
}

it('UC-MOTOR-49 · o resumo compara as vendas do mês com a mesma época do ano passado e com a média de 3 meses', function () {
    resumoMotorTabelaVendas();
    // Mês corrente até ontem (dias 1 a 11): 112 mil. Hoje (dia 12) ainda não conta.
    resumoMotorVenda(1, 100000, '2026-12-03 10:00:00');
    resumoMotorVenda(1, 12000, '2026-12-11 18:00:00');
    resumoMotorVenda(1, 5000, '2026-12-12 05:00:00');
    resumoMotorVenda(1, 3000, '2026-12-05 10:00:00', 'draft'); // orçamento: não é venda
    // Mesmos dias de dezembro de 2025: 100 mil (o dia 20 fica fora).
    resumoMotorVenda(1, 100000, '2025-12-10 10:00:00');
    resumoMotorVenda(1, 40000, '2025-12-20 10:00:00');
    // Mesmos dias dos 3 meses anteriores: 120, 110 e 130 mil → média 120 mil.
    resumoMotorVenda(1, 120000, '2026-11-02 10:00:00');
    resumoMotorVenda(1, 110000, '2026-10-11 10:00:00');
    resumoMotorVenda(1, 130000, '2026-09-01 10:00:00');
    // Outra empresa: nunca entra.
    resumoMotorVenda(2, 999000, '2026-12-03 10:00:00');
    resumoMotorSinal(1, 'vendas_mes', 112000);

    $r = resumoMotorMontar(1);

    expect($r->texto)->toContain('Vendas do mês até ontem (11 dias): R$ 112.000,00, 12% acima de dezembro de 2025 nos mesmos dias (R$ 100.000,00) e 7% abaixo da média dos 3 meses anteriores nos mesmos dias (R$ 120.000,00).')
        ->and($r->texto)->not->toContain('Caixa: vendas do mês') // o número do mês sai uma vez só, na frase da época
        ->and($r->texto)->not->toContain('999.000')
        ->and($r->numeros)->toEqual([
            'vendas_mes'             => 112000.0,
            'vendas_mes_ate_ontem'   => 112000.0,
            'vendas_dias'            => 11.0,
            'vendas_mes_ano_passado' => 100000.0,
            'vendas_media_3_meses'   => 120000.0,
        ]);
    // A conferência da IA enxerga esses números no texto da regra.
    expect(ResumoDaManha::numerosConferem('Vendas 12% acima de dezembro de 2025 (R$ 100.000,00).', $r->texto))->toBeTrue()
        ->and(ResumoDaManha::numerosConferem('Vendas 15% acima do ano passado.', $r->texto))->toBeFalse();
});

it('UC-MOTOR-49 · sem venda na mesma época do ano passado, a frase da época some e nada é inventado', function () {
    resumoMotorTabelaVendas();
    resumoMotorVenda(1, 50000, '2026-12-03 10:00:00');
    resumoMotorVenda(1, 40000, '2026-11-03 10:00:00');
    resumoMotorVenda(2, 30000, '2025-12-03 10:00:00'); // ano passado só da outra empresa
    resumoMotorSinal(1, 'vendas_mes', 50000);

    $r = resumoMotorMontar(1);

    expect($r->texto)->not->toContain('Vendas do mês até ontem')
        ->and($r->texto)->toContain('vendas do mês R$ 50.000,00')
        ->and($r->numeros)->toEqual(['vendas_mes' => 50000.0]);

    // Objetivo Vendas desligado na política: nem consulta a época.
    resumoMotorVenda(1, 10000, '2025-12-03 10:00:00');
    Politica::query()->create(['business_id' => 1, 'ligado' => true, 'objetivos' => ['caixa']]);
    $r2 = resumoMotorMontar(1);
    expect($r2->numeros)->toEqual(['vendas_mes' => 50000.0]);
});

it('UC-MOTOR-49 · no primeiro dia do mês ainda não há dia completo para comparar', function () {
    resumoMotorTabelaVendas();
    resumoMotorVenda(1, 10000, '2025-12-01 10:00:00');

    $r = resumoMotorMontar(1, '2026-12-01');

    expect($r->texto)->not->toContain('Vendas do mês até ontem')
        ->and($r->numeros)->toEqual([]);
});

it('UC-MOTOR-189 · na segunda-feira o resumo traz o resultado da semana passada; nos outros dias, não', function () {
    resumoMotorTarefa(1, 'cliente:1', 'Cobrar Gráfica Alfa', 300, 4300);
    $controle = DB::table('forja_motor_tarefas')->insertGetId([
        'business_id' => 2, 'ciclo_data' => '2026-12-01', 'objetivo' => 'caixa', 'acao_tipo' => 'cobrar_cliente', 'acao_chave' => 'cobrar_cliente:x',
        'chave' => 'outra:1', 'titulo' => 'Da outra empresa', 'explicacao' => '{}', 'rs_em_jogo' => 1, 'chance' => 0.5, 'urgencia' => 1,
        'minutos_dono' => 3, 'risco' => 0.1, 'pontuacao' => 1, 'grupo' => Tarefa::GRUPO_TRATADO, 'aviso' => null, 'status' => Tarefa::APROVADA,
    ]);
    DB::table('forja_motor_resultados')->insert([
        'business_id' => 2, 'tarefa_id' => $controle, 'acao_chave' => 'cobrar_cliente:x', 'grupo' => Tarefa::GRUPO_TRATADO,
        'contou_para_peso' => true, 'sucesso' => true, 'rs_em_jogo' => 1, 'rs_recuperado' => 900, 'medido_em' => '2026-12-09',
    ]);

    // Segunda, 14/12: a linha vem logo depois do bom-dia, honesta (a empresa 1 não teve caso medido).
    $segunda = resumoMotorMontar(1, '2026-12-14');
    $linhas = explode("\n", $segunda->texto);
    expect($linhas[0])->toBe('Bom dia. Decisões de 14/12/2026.')
        ->and($linhas[1])->toBe('Na semana passada (07/12 a 13/12), nenhum caso sorteado para o motor teve o resultado medido ainda: sem número para comparar com o grupo de controle.')
        ->and($segunda->numeros)->not->toHaveKey('semana_a_mais');

    // Sábado: sem a linha da semana.
    expect(resumoMotorMontar(1, '2026-12-12')->texto)->not->toContain('Na semana passada');
});
