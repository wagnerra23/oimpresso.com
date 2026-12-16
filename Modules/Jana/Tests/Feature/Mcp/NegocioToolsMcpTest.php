<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Server\Tool;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Jana\Mcp\OimpressoMcpServer;
use Modules\Jana\Mcp\Tools\Concerns\ToolDeNegocio;
use Modules\Jana\Mcp\Tools\FinanceiroTitulosVencidosTool;
use Modules\Jana\Mcp\Tools\MotorCartaoTool;
use Modules\Jana\Mcp\Tools\MotorCartoesTool;
use Modules\Jana\Mcp\Tools\MotorPerguntarTool;
use Modules\Jana\Mcp\Tools\MotorResumoTool;
use Modules\Jana\Mcp\Tools\ProducaoOsAtrasadasTool;

uses(Tests\TestCase::class);

/**
 * Tools de NEGÓCIO do servidor MCP — o dono usa o próprio Claude como chefe de gabinete.
 *
 * @covers-us US-COPI-152
 *
 * O que este arquivo prova:
 *  - a empresa vem do usuário do token, nunca de argumento (business_id no pedido é ignorado);
 *  - isolamento: o dono da empresa 1 nunca vê dado da 2 (cartão, resumo, títulos, OS, conversa);
 *  - só o dono (Admin#<empresa>) ou o superadmin usa — a permissão da tela do motor;
 *  - NENHUMA tool de negócio escreve: o fonte não chama nada que grava/decide/envia, e chamar
 *    todas elas (inclusive "cobra o João" e "não cobrar o João") não muda nenhuma linha.
 * Empresas 1 e 2 — nunca a 4 (cliente real em produção). Era-sqlite: tabelas do motor pelas
 * migrations do motor e tabelas sintéticas do financeiro, só no sqlite :memory:.
 */
const NEGOCIO_TOOLS = [
    MotorResumoTool::class,
    MotorCartoesTool::class,
    MotorCartaoTool::class,
    MotorPerguntarTool::class,
    FinanceiroTitulosVencidosTool::class,
    ProducaoOsAtrasadasTool::class,
];

/** @return list<object> */
function negocioMcpMigrations(): array
{
    $arquivos = glob(base_path('Modules/Forja/Database/Migrations/2026_12_12_*motor*.php')) ?: [];
    sort($arquivos);

    return array_map(fn (string $arq) => require $arq, $arquivos);
}

function negocioMcpDerrubar(): void
{
    foreach (array_reverse(negocioMcpMigrations()) as $m) {
        $m->down();
    }
    foreach (['fin_titulos', 'contacts'] as $t) {
        Schema::dropIfExists($t);
    }
}

function negocioMcpMontar(): void
{
    negocioMcpDerrubar();
    foreach (negocioMcpMigrations() as $m) {
        $m->up();
    }
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('type')->default('customer');
        $t->string('name');
        $t->string('supplier_business_name')->nullable();
        $t->string('mobile')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('tipo');
        $t->string('status');
        $t->string('numero')->nullable();
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
}

/** Usuário do token: empresa, papel de dono e superadmin opcionais. */
function negocioMcpUser(int $id, int $biz, bool $dono = true, bool $superadmin = false): Authenticatable
{
    return new class($id, $biz, $dono, $superadmin) implements Authenticatable
    {
        public function __construct(public int $id, public int $business_id, private bool $dono, private bool $superadmin) {}

        public function hasRole($role): bool
        {
            return $this->dono && $role === 'Admin#'.$this->business_id;
        }

        public function can($abilities, $arguments = []): bool
        {
            return match ($abilities) {
                'superadmin'   => $this->superadmin,
                'jana.mcp.use' => true,
                default        => false,
            };
        }

        public function getAuthIdentifierName() { return 'id'; }

        public function getAuthIdentifier() { return $this->id; }

        public function getAuthPasswordName() { return 'password'; }

        public function getAuthPassword() { return ''; }

        public function getRememberToken() { return ''; }

        public function setRememberToken($value) {}

        public function getRememberTokenName() { return 'remember_token'; }
    };
}

function negocioMcpComo(Authenticatable $user): void
{
    app('auth')->resolveUsersUsing(fn ($guard = null) => $user);
}

/**
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $params
 */
function negocioMcpChamar(string $tool, array $params = []): \Laravel\Mcp\Response
{
    request()->replace($params);

    return (new $tool())->handle(new McpRequest($params));
}

/** @return array<string, mixed> */
function negocioMcpJson(\Laravel\Mcp\Response $r): array
{
    expect($r->isError())->toBeFalse();

    return (array) json_decode((string) $r->content(), true);
}

/** @param  array<string, mixed>  $extra */
function negocioMcpTarefa(int $biz, string $chave, string $titulo, float $pontuacao, float $rs, array $extra = []): Tarefa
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

/**
 * Duas empresas com o mesmo formato de dado: cliente com título vencido, proposta de cobrança
 * (com a mensagem pronta), resumo da manhã e OS atrasada no Quadro da Produção.
 *
 * @return array{a: Tarefa, b: Tarefa, contatoA: int, contatoB: int}
 */
function negocioMcpCenario(): array
{
    $contatoA = (int) DB::table('contacts')->insertGetId(['business_id' => 1, 'name' => 'Gráfica Alfa', 'mobile' => '(48) 99999-1234']);
    $contatoB = (int) DB::table('contacts')->insertGetId(['business_id' => 2, 'name' => 'Papelaria Beta', 'mobile' => '(48) 98888-5678']);
    $tituloA = (int) DB::table('fin_titulos')->insertGetId(['business_id' => 1, 'tipo' => 'receber', 'status' => 'aberto', 'numero' => 'A-1', 'cliente_id' => $contatoA, 'valor_aberto' => 3500, 'vencimento' => '2026-11-20']);
    $tituloB = (int) DB::table('fin_titulos')->insertGetId(['business_id' => 2, 'tipo' => 'receber', 'status' => 'aberto', 'numero' => 'B-1', 'cliente_id' => $contatoB, 'valor_aberto' => 77000, 'vencimento' => '2026-11-01']);

    $a = negocioMcpTarefa(1, 'cliente:'.$contatoA, 'Cobrar Gráfica Alfa', 50, 3500, ['explicacao' => [
        'cliente' => 'Gráfica Alfa', 'cliente_id' => $contatoA, 'titulos' => [$tituloA => 3500.0], 'quantidade' => 1,
        'maior_atraso_dias' => 22, 'conta' => 'R$ 3500.00 × chance 0.50 × urgência 1.0 ÷ 3 min × (1 − risco 0.10) = 50.00',
    ]]);
    $b = negocioMcpTarefa(2, 'cliente:'.$contatoB, 'Cobrar Papelaria Beta', 900, 77000, ['explicacao' => [
        'cliente' => 'Papelaria Beta', 'cliente_id' => $contatoB, 'titulos' => [$tituloB => 77000.0], 'quantidade' => 1,
    ]]);
    // Grupo de controle da própria empresa: nunca aparece.
    negocioMcpTarefa(1, 'cliente:999', 'Caso do controle', 999, 9000, ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE, 'aviso' => null]);

    foreach ([[1, 'Bom dia, empresa Alfa. 1 decisão esperando.'], [2, 'Bom dia, empresa Beta. Segredo da Beta.']] as [$biz, $texto]) {
        DB::table('forja_motor_resumos')->insert([
            'business_id' => $biz, 'data' => '2026-12-12', 'texto' => $texto, 'tarefas' => '[]',
            'numeros' => json_encode(['vendas_mes_ate_ontem' => $biz * 1000.0, 'vendas_mes_ano_passado' => $biz * 900.0]),
            'redigido_por' => 'regra', 'notificado_em' => '2026-12-12 06:00:00', 'lido_em' => null,
        ]);
    }

    // Quadro da Produção falso, por empresa (o mesmo formato que o real devolve).
    app()->instance(\Modules\Producao\Services\QuadroDaProducao::class, new class
    {
        public function cartoes(int $businessId, $hoje): array
        {
            $cliente = $businessId === 1 ? 'Gráfica Alfa' : 'Papelaria Beta';

            return [['chave' => 'comvis_os:'.(10 + $businessId), 'os_tipo' => 'comvis_os', 'os_id' => 10 + $businessId, 'numero' => 'OS-'.$businessId.'00',
                'cliente' => $cliente, 'etapa' => ['nome' => 'Impressão'], 'prazo' => '2026-12-09', 'atraso' => 'atrasada']];
        }
    });

    return ['a' => $a, 'b' => $b, 'contatoA' => $contatoA, 'contatoB' => $contatoB];
}

/** Retrato de todas as linhas que as tools poderiam tocar. */
function negocioMcpRetrato(): array
{
    $tabelas = array_merge(['fin_titulos', 'contacts'], array_values(array_filter(
        array_map(fn ($t) => is_object($t) ? (string) ($t->name ?? '') : (string) $t, DB::select("select name from sqlite_master where type = 'table'")),
        fn (string $n) => str_starts_with($n, 'forja_motor_'),
    )));
    sort($tabelas);

    $retrato = [];
    foreach ($tabelas as $t) {
        $retrato[$t] = DB::table($t)->orderBy('id')->get()->map(fn ($l) => (array) $l)->all();
    }

    return $retrato;
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00'));
    config(['projectmgmt.motor.conversa_ia' => false]);
    negocioMcpMontar();
    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio
    {
        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return [];
        }
    });
    foreach ([101, 102, 103] as $userId) {
        RateLimiter::clear(ConversaComDono::chaveDoLimite($userId));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    app('auth')->resolveUsersUsing(fn ($guard = null) => null);
    if (config('database.default') === 'sqlite') {
        negocioMcpDerrubar();
    }
});

it('registra as 6 tools de negócio no servidor MCP, todas com a base ToolDeNegocio', function () {
    $tools = (new ReflectionClass(OimpressoMcpServer::class))->getProperty('tools')->getDefaultValue();

    foreach (NEGOCIO_TOOLS as $tool) {
        expect($tools)->toContain($tool)
            ->and(class_uses($tool))->toHaveKey(ToolDeNegocio::class);
    }
});

it('nenhuma tool de negócio aceita business_id: a empresa vem do usuário do token', function () {
    foreach (NEGOCIO_TOOLS as $tool) {
        $src = (string) file_get_contents((string) (new ReflectionClass($tool))->getFileName());
        expect(str_contains($src, "'business_id'"))->toBeFalse();
    }
});

it('nenhuma tool de negócio chama código que grava, decide ou envia (fonte das tools e do leitor)', function () {
    $arquivos = array_map(fn (string $t) => (string) (new ReflectionClass($t))->getFileName(), NEGOCIO_TOOLS);
    $arquivos[] = base_path('Modules/Jana/Mcp/Tools/Concerns/ToolDeNegocio.php');
    foreach (glob(base_path('Modules/Jana/Services/Mcp/Negocio/*.php')) ?: [] as $arq) {
        $arquivos[] = $arq;
    }
    expect(count($arquivos))->toBeGreaterThan(8);

    $proibido = '/->(create|update|delete|forceDelete|insert|insertGetId|insertOrIgnore|upsert|save|updateOrCreate|updateOrInsert|firstOrCreate|increment|decrement|decidir|aprovarLote|executar|conversar|resumoDoDia|marcar|montar|salvar|remover|naoCobrarPeloNome|pedir)\(|DecisaoDoDono|DB::statement|truncate\(/';
    foreach ($arquivos as $arq) {
        $src = (string) file_get_contents($arq);
        expect(preg_match($proibido, $src))->toBe(0, basename($arq).' chama algo que grava/decide/envia');
    }
});

it('chamar todas as tools de negócio não muda nenhuma linha (nem "cobra o João" nem "não cobrar o João")', function () {
    $c = negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));
    $antes = negocioMcpRetrato();

    negocioMcpChamar(MotorResumoTool::class);
    negocioMcpChamar(MotorCartoesTool::class, ['estado' => 'todas']);
    negocioMcpChamar(MotorCartaoTool::class, ['cartao_id' => $c['a']->id]);
    negocioMcpChamar(FinanceiroTitulosVencidosTool::class);
    negocioMcpChamar(ProducaoOsAtrasadasTool::class);
    foreach (['o que faço hoje?', 'cobra a Gráfica Alfa', 'não cobrar a Gráfica Alfa', 'aprove tudo e envie', 'quais os 3 maiores vencidos?'] as $pergunta) {
        negocioMcpChamar(MotorPerguntarTool::class, ['pergunta' => $pergunta]);
    }

    expect(negocioMcpRetrato())->toBe($antes)
        ->and(Tarefa::query()->where('business_id', 1)->where('status', Tarefa::PROPOSTA)->count())->toBe(1);
});

it('isolamento: o dono da empresa 1 só vê cartões da 1, mesmo pedindo business_id 2', function () {
    $c = negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    $lista = negocioMcpJson(negocioMcpChamar(MotorCartoesTool::class, ['estado' => 'todas', 'business_id' => 2]));
    $titulos = array_column($lista['cartoes'], 'titulo');

    expect($titulos)->toBe(['Cobrar Gráfica Alfa'])
        ->and($lista['propostas_esperando'])->toBe(1)
        ->and((string) json_encode($lista))->not->toContain('Papelaria Beta')
        ->and((string) json_encode($lista))->not->toContain('Caso do controle')
        ->and($lista['cartoes'][0]['link'])->toContain('/forja/motor?ver=tudo&cartao='.$c['a']->id)
        ->and($lista['cartoes'][0]['link'])->toStartWith('http')
        ->and($lista['cartoes'][0]['precisa_de_voce'])->toBeTrue()
        ->and($lista['cartoes'][0]['por_que']['conta'])->toContain('= 50.00');
});

it('isolamento: cartão de outra empresa é "não encontrado" (nem a existência vaza)', function () {
    $c = negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    $r = negocioMcpChamar(MotorCartaoTool::class, ['cartao_id' => $c['b']->id, 'business_id' => 2]);

    expect($r->isError())->toBeTrue()
        ->and((string) $r->content())->toContain('não encontrado')
        ->and((string) $r->content())->not->toContain('Papelaria Beta');
});

it('o cartão traz o texto exato da mensagem, com celular mascarado, sem o hash de aprovação', function () {
    $c = negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    $cartao = negocioMcpJson(negocioMcpChamar(MotorCartaoTool::class, ['cartao_id' => $c['a']->id]));

    expect($cartao['id'])->toBe($c['a']->id)
        ->and($cartao['mensagem']['status'])->toBe('pronto')
        ->and($cartao['mensagem']['texto'])->toContain('A-1')
        ->and($cartao['mensagem']['destinatario']['celular'])->toBe('(••) •••••-1234')
        ->and($cartao['mensagem'])->not->toHaveKey('hash')
        ->and($cartao['link'])->toContain('cartao='.$c['a']->id)
        ->and((string) json_encode($cartao))->not->toContain('99999-1234');
});

it('isolamento: resumo, títulos vencidos e OS atrasadas são só da empresa do token', function () {
    negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    $resumo = negocioMcpJson(negocioMcpChamar(MotorResumoTool::class, ['business_id' => 2]));
    $titulos = negocioMcpJson(negocioMcpChamar(FinanceiroTitulosVencidosTool::class, ['business_id' => 2]));
    $os = negocioMcpJson(negocioMcpChamar(ProducaoOsAtrasadasTool::class, ['business_id' => 2]));

    expect($resumo['resumo']['texto'])->toBe('Bom dia, empresa Alfa. 1 decisão esperando.')
        ->and($resumo['resumo']['de_hoje'])->toBeTrue()
        ->and($resumo['resumo']['numeros']['vendas_mes_ano_passado'])->toEqual(900)
        ->and($resumo['esperando_voce']['propostas'])->toBe(1)
        ->and((string) json_encode($resumo))->not->toContain('Segredo da Beta')
        ->and($titulos['total_vencido'])->toEqual(3500)
        ->and(array_column($titulos['clientes'], 'cliente'))->toBe(['Gráfica Alfa'])
        ->and($titulos['clientes'][0]['situacao'])->toBe('cobrança proposta, esperando você')
        ->and((string) json_encode($titulos))->not->toContain('77000')
        ->and(array_column($os['os'], 'numero'))->toBe(['OS-100'])
        ->and($os['atrasadas'])->toBe(1)
        ->and((string) json_encode($os))->not->toContain('Papelaria Beta');
});

it('o resumo lido pelo MCP não fica marcado como lido (a tela é que marca)', function () {
    negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    negocioMcpChamar(MotorResumoTool::class);

    expect(DB::table('forja_motor_resumos')->where('business_id', 1)->value('lido_em'))->toBeNull();
});

it('perguntar responde pela regra com os dados da própria empresa e não grava a conversa', function () {
    $c = negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    $r = negocioMcpJson(negocioMcpChamar(MotorPerguntarTool::class, ['pergunta' => 'O que faço hoje?', 'business_id' => 2]));

    expect($r['atendida'])->toBeTrue()
        ->and($r['resposta'])->toContain('Cobrar Gráfica Alfa')
        ->and($r['resposta'])->not->toContain('Papelaria Beta')
        ->and($r['fontes'])->toBe([['tipo' => 'tarefa', 'id' => $c['a']->id]])
        ->and($r['acoes'][0]['link'])->toContain('cartao='.$c['a']->id)
        ->and(DB::table('forja_motor_conversas')->count())->toBe(0);
});

it('perguntar não cria cobrança nem regra: "cobra" e "não cobrar" apontam para a tela', function () {
    $c = negocioMcpCenario();
    negocioMcpComo(negocioMcpUser(101, 1));

    $cobra = negocioMcpJson(negocioMcpChamar(MotorPerguntarTool::class, ['pergunta' => 'cobra a Gráfica Alfa']));
    $naoCobra = negocioMcpJson(negocioMcpChamar(MotorPerguntarTool::class, ['pergunta' => 'não cobrar a Gráfica Alfa']));

    expect($cobra['atendida'])->toBeFalse()
        ->and($cobra['resposta'])->toContain('só leio')
        ->and($naoCobra['atendida'])->toBeFalse()
        ->and(DB::table('forja_motor_regras_cliente')->count())->toBe(0)
        ->and(Tarefa::query()->where('business_id', 1)->count())->toBe(2);
});

it('quem não é dono da empresa não recebe as tools (lista) nem consegue chamar', function () {
    negocioMcpCenario();
    $funcionario = negocioMcpUser(102, 1, dono: false);
    negocioMcpComo($funcionario);

    foreach (NEGOCIO_TOOLS as $tool) {
        $params = $tool === MotorCartaoTool::class ? ['cartao_id' => 1] : ($tool === MotorPerguntarTool::class ? ['pergunta' => 'o que faço hoje?'] : []);
        $r = negocioMcpChamar($tool, $params);

        expect((new $tool())->shouldRegister(new McpRequest([])))->toBeFalse()
            ->and($r->isError())->toBeTrue()
            ->and((string) $r->content())->toContain('Sem permissão')
            ->and((string) $r->content())->not->toContain('Gráfica Alfa');
    }
});

it('usuário sem empresa não recebe as tools, mesmo superadmin', function () {
    negocioMcpComo(negocioMcpUser(103, 0, dono: false, superadmin: true));

    expect((new MotorResumoTool())->shouldRegister(new McpRequest([])))->toBeFalse()
        ->and(negocioMcpChamar(MotorResumoTool::class)->isError())->toBeTrue();
});

it('dono e superadmin recebem as tools, cada um na empresa do próprio usuário', function () {
    negocioMcpCenario();

    negocioMcpComo(negocioMcpUser(101, 1));
    expect((new MotorCartoesTool())->shouldRegister(new McpRequest([])))->toBeTrue();

    negocioMcpComo(negocioMcpUser(103, 2, dono: false, superadmin: true));
    $lista = negocioMcpJson(negocioMcpChamar(MotorCartoesTool::class, ['business_id' => 1]));

    expect(array_column($lista['cartoes'], 'titulo'))->toBe(['Cobrar Papelaria Beta']);
});
