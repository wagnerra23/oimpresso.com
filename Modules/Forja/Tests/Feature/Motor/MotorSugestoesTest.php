<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Acoes\RascunhoDeCompraAcao;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\RegrasDoDono;
use Modules\Forja\Services\Motor\SugestoesDoDono;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

/**
 * O dono não precisa saber pedir: perguntas prontas (SugestoesDoDono), botões nas respostas da
 * conversa (`acoes`), o próximo passo em cada cartão e o filtro "Só o que precisa de mim".
 *
 * Duas empresas (1 e 2, nunca a 4, que é produção), com o mesmo id de cliente nas duas de
 * propósito. As sugestões saem por regra dos dados da empresa; nenhum botão decide, aprova ou
 * envia nada (ADR 0496 item 3). Era-sqlite: tabelas do motor pelas migrations do motor e as de
 * origem sintéticas; só roda no sqlite :memory:. Hoje fixo: 2026-12-12.
 *
 * @covers-us US-FORJA-012
 */
function sugMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');
    $arquivos = [];
    foreach ([
        '2026_12_12_100000_create_forja_motor_tables.php',
        '2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        '2026_12_12_300000_motor_fase3_execucao.php',
        '2026_12_12_310000_motor_fase3_pesos_globais_e_relatorio.php',
        '2026_12_12_320000_motor_fase3_conversa.php',
        '2026_12_12_330000_motor_fase4_regras_do_dono.php',
        '2026_12_12_400000_motor_fase4_conferencia.php',
    ] as $arq) {
        $arquivos[] = require $dir.$arq;
    }

    return $arquivos;
}

function sugDerrubar(): void
{
    foreach (array_reverse(sugMigrations()) as $m) {
        $m->down();
    }
    foreach (['fin_titulo_baixas', 'fin_titulos', 'contacts'] as $t) {
        Schema::dropIfExists($t);
    }
}

function sugMontar(): void
{
    sugDerrubar();
    foreach (sugMigrations() as $m) {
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
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_total', 14, 2)->default(0);
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('emissao')->nullable();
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
}

function sugHoje(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-12');
}

function sugContato(int $biz, string $nome, ?string $celular = '48999991234', ?int $id = null): int
{
    $linha = ['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => $celular];
    if ($id !== null) {
        $linha['id'] = $id;
    }

    return (int) DB::table('contacts')->insertGetId($linha);
}

function sugTitulo(int $biz, ?int $cliente, float $valor, string $venc): int
{
    $id = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $cliente,
        'valor_total' => $valor, 'valor_aberto' => $valor,
        'emissao' => CarbonImmutable::parse($venc)->subDays(30)->toDateString(), 'vencimento' => $venc,
    ]);
    DB::table('fin_titulos')->where('id', $id)->update(['numero' => 'R-'.$id]);

    return $id;
}

/** @param  array<string, mixed>  $extra */
function sugTarefa(int $biz, string $chave, string $titulo, float $pontuacao, array $extra = []): Tarefa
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
        'rs_em_jogo'   => 1000,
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

/** Proposta de lembrete antes do vencimento, como a AtrasoPrevistoFonte grava. */
function sugLembrete(int $biz, int $clienteId, string $cliente, float $valor, string $venc, float $pontuacao = 20, string $grupo = Tarefa::GRUPO_TRATADO): Tarefa
{
    return sugTarefa($biz, 'cliente:'.$clienteId, 'Lembrar '.$cliente.' antes do vencimento', $pontuacao, [
        'acao_tipo'  => 'lembrar_antes_vencimento',
        'acao_chave' => 'lembrar_antes_vencimento',
        'grupo'      => $grupo,
        'status'     => $grupo === Tarefa::GRUPO_TRATADO ? Tarefa::PROPOSTA : Tarefa::CONTROLE,
        'explicacao' => [
            'cliente' => $cliente, 'cliente_id' => $clienteId, 'valor_aberto' => $valor,
            'vencimentos' => [99 => $venc],
            'previsao' => ['frase' => 'costuma pagar com 12 dias de atraso (8 de 10 títulos)'],
        ],
    ]);
}

/** @return list<array{chave: string, rotulo: string, pergunta: string, detalhe: string}> */
function sugSugestoes(int $biz): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(SugestoesDoDono::class)->sugestoes($biz, sugHoje()));
}

/** @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>} */
function sugPerguntar(int $biz, string $pergunta): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ConversaComDono::class)->responder($biz, $pergunta, sugHoje()));
}

function sugRetratoTarefas(): array
{
    return DB::table('forja_motor_tarefas')->orderBy('id')->get()->map(fn ($l) => (array) $l)->all();
}

/** Usuário de mentira para chamar o controller sem banco de usuários. */
function sugUsuario(int $id, bool $dono): object
{
    return new class($id, $dono)
    {
        public function __construct(public int $id, private bool $dono) {}

        public function hasRole(string $papel): bool
        {
            return $this->dono && str_starts_with($papel, 'Admin#');
        }

        public function can(string $habilidade): bool
        {
            return false;
        }
    };
}

function sugRequest(int $biz, object $usuario, array $dados = []): Request
{
    $req = Request::create('/forja/motor/conversa', 'POST', $dados);
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $usuario);

    return $req;
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00'));
    config(['projectmgmt.motor.conversa_ia' => false]);
    sugMontar();
    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return [];
        }
    });
    foreach ([201, 202] as $userId) {
        RateLimiter::clear(ConversaComDono::chaveDoLimite($userId));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    sugDerrubar();
});

it('UC-MOTOR-160 · empresa sem dados recebe uma sugestão só, segura, que a conversa responde com a ajuda', function () {
    $s = sugSugestoes(1);

    expect($s)->toHaveCount(1)
        ->and($s[0]['chave'])->toBe('ajuda')
        ->and($s[0]['rotulo'])->toBe('O que você sabe responder?')
        ->and(app(ConversaComDono::class)->intencao($s[0]['pergunta']))->toBe('ajuda');

    $r = sugPerguntar(1, $s[0]['pergunta']);
    expect($r['resposta'])->toBe(ConversaComDono::ajuda())
        ->and($r['acoes'])->toBe([]);
});

it('UC-MOTOR-161 · com vencidos, a primeira sugestão é cobrar os maiores vencidos, e a resposta lista sem criar nada', function () {
    $alfa = sugContato(1, 'Gráfica Alfa');
    $beta = sugContato(1, 'Loja Beta');
    $gama = sugContato(1, 'Papelaria Gama');
    $delta = sugContato(1, 'Copiadora Delta');
    sugTitulo(1, $alfa, 3500, '2026-11-01');
    sugTitulo(1, $beta, 800, '2026-11-20');
    sugTitulo(1, $beta, 400, '2026-11-25');
    sugTitulo(1, $gama, 600, '2026-12-01');
    sugTitulo(1, $delta, 100, '2026-12-05');
    sugTitulo(1, $alfa, 9000, '2026-12-30'); // a vencer: fora
    $viva = sugTarefa(1, 'cliente:'.$alfa, 'Cobrar Gráfica Alfa', 50);

    $s = sugSugestoes(1);
    expect($s[0]['chave'])->toBe('maiores_vencidos')
        ->and($s[0]['rotulo'])->toBe('Cobrar os 3 maiores vencidos')
        ->and($s[0]['pergunta'])->toBe('Quais são os 3 maiores vencidos?')
        ->and($s[0]['detalhe'])->toBe('R$ 5.400,00 vencido a receber, de 4 clientes.')
        ->and(app(ConversaComDono::class)->intencao($s[0]['pergunta']))->toBe('maiores_vencidos');

    $antes = sugRetratoTarefas();
    $r = sugPerguntar(1, $s[0]['pergunta']);

    expect($r['resposta'])->toContain('Os 3 maiores vencidos a receber (de 4 clientes com vencido, R$ 5.400,00 no total):')
        ->and($r['resposta'])->toContain('1. Gráfica Alfa: R$ 3.500,00 em 1 título, o mais antigo com 41 dias de atraso. Já está nas suas decisões (tarefa #'.$viva->id.').')
        ->and($r['resposta'])->toContain('2. Loja Beta: R$ 1.200,00 em 2 títulos')
        ->and($r['resposta'])->toContain('3. Papelaria Gama: R$ 600,00')
        ->and($r['resposta'])->not->toContain('Copiadora Delta')
        ->and($r['fontes'])->toContain(['tipo' => 'tarefa', 'id' => $viva->id])
        ->and(sugRetratoTarefas())->toBe($antes); // listar não cria nem decide nada

    // Botões: montar a cobrança de quem não tem (vai para a conversa) e abrir o cartão de quem tem.
    expect($r['acoes'])->toContain(['tipo' => 'perguntar', 'rotulo' => 'Montar cobrança de Loja Beta', 'pergunta' => 'cobra o Loja Beta'])
        ->and($r['acoes'])->toContain(['tipo' => 'perguntar', 'rotulo' => 'Montar cobrança de Papelaria Gama', 'pergunta' => 'cobra o Papelaria Gama'])
        ->and($r['acoes'])->toContain(['tipo' => 'ver_cartao', 'rotulo' => 'Abrir o cartão para aprovar', 'tarefa' => $viva->id]);

    // Um cliente só: o singular.
    DB::table('fin_titulos')->where('business_id', 1)->where('cliente_id', '!=', $alfa)->delete();
    expect(sugSugestoes(1)[0]['rotulo'])->toBe('Cobrar o maior vencido');
});

it('UC-MOTOR-162 · o botão "Montar cobrança" só cria a proposta; regra de não cobrar e cliente sem cadastro não ganham botão', function () {
    $beta = sugContato(1, 'Loja Beta');
    $gama = sugContato(1, 'Papelaria Gama');
    sugTitulo(1, $beta, 800, '2026-11-20');
    sugTitulo(1, $gama, 600, '2026-11-25');
    DB::table('fin_titulos')->insert([
        'business_id' => 1, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => null, 'cliente_descricao' => 'Balcão',
        'valor_total' => 300, 'valor_aberto' => 300, 'vencimento' => '2026-11-30', 'numero' => 'R-AV',
    ]);
    app(RegrasDoDono::class)->salvar(1, $gama, 'nao_cobrar', null, 201);

    $r = sugPerguntar(1, 'quais os maiores vencidos?');
    $perguntas = collect($r['acoes'])->where('tipo', 'perguntar')->pluck('pergunta')->all();

    expect($perguntas)->toBe(['cobra o Loja Beta'])
        ->and($r['resposta'])->toContain('Você tem a regra de não cobrar este cliente.')
        ->and($r['resposta'])->toContain('Sem cadastro de cliente');

    // O dono toca no botão: a pergunta vai para a conversa e vira PROPOSTA, nunca aprovada.
    $criou = sugPerguntar(1, $perguntas[0]);
    $tarefa = Tarefa::query()->where('business_id', 1)->sole();
    expect($tarefa->status)->toBe(Tarefa::PROPOSTA)
        ->and($tarefa->decidida_em)->toBeNull()
        ->and($tarefa->aprovacao_id)->toBeNull()
        ->and($criou['acoes'])->toBe([['tipo' => 'ver_cartao', 'rotulo' => 'Abrir o cartão para aprovar', 'tarefa' => $tarefa->id]]);
});

it('UC-MOTOR-163 · com títulos suspeitos, a sugestão leva à conferência e a resposta tem o botão para abrir a tela', function () {
    $alfa = sugContato(1, 'Gráfica Alfa');
    $semCel = sugContato(1, 'Papelaria Gama', '');
    sugTitulo(1, $alfa, 500, '2026-12-20');            // em dia, sem suspeita
    sugTitulo(1, $semCel, 250, '2026-12-22');          // sem celular
    sugTitulo(1, $alfa, 120, '2025-06-01');            // vencido há mais de um ano

    $s = collect(sugSugestoes(1))->keyBy('chave');
    expect($s->has('conferencia'))->toBeTrue()
        ->and($s['conferencia']['rotulo'])->toBe('Conferir 2 títulos suspeitos')
        ->and($s['conferencia']['detalhe'])->toBe('R$ 370,00 em aberto que o motor não cobra até você conferir.')
        ->and(app(ConversaComDono::class)->intencao($s['conferencia']['pergunta']))->toBe('conferencia');

    $r = sugPerguntar(1, $s['conferencia']['pergunta']);
    expect($r['resposta'])->toContain('2 títulos para conferir, somando R$ 370,00 em aberto.')
        ->and($r['resposta'])->toContain('- Vencido há mais de um ano: 1 (R$ 120,00).')
        ->and($r['resposta'])->toContain('- Cliente sem celular: 1 (R$ 250,00).')
        ->and($r['fontes'])->toBe([['tipo' => 'conferencia', 'id' => 'titulos_suspeitos']])
        ->and($r['acoes'])->toBe([['tipo' => 'abrir', 'rotulo' => 'Abrir a conferência', 'href' => '/forja/motor/conferencia']]);

    // O maior vencido com título suspeito não ganha "Montar cobrança": vai para a conferência.
    $m = sugPerguntar(1, 'quais os maiores vencidos?');
    expect($m['resposta'])->toContain('Tem título na conferência: confira antes de cobrar.')
        ->and(collect($m['acoes'])->where('tipo', 'perguntar')->all())->toBe([])
        ->and($m['acoes'])->toContain(['tipo' => 'abrir', 'rotulo' => 'Abrir a conferência', 'href' => '/forja/motor/conferencia']);
});

it('UC-MOTOR-164 · "quem vai atrasar esta semana" sai das propostas de lembrete, com o cartão de cada uma; controle não conta', function () {
    $a = sugLembrete(1, 10, 'Gráfica Alfa', 1800, '2026-12-15', 30);
    $b = sugLembrete(1, 11, 'Loja Beta', 600, '2026-12-13', 20);
    sugLembrete(1, 12, 'Caso do controle', 999, '2026-12-14', 99, Tarefa::GRUPO_CONTROLE);

    $s = collect(sugSugestoes(1))->keyBy('chave');
    expect($s['vai_atrasar']['rotulo'])->toBe('Quem vai atrasar esta semana?')
        ->and($s['vai_atrasar']['detalhe'])->toBe('2 clientes que costumam pagar atrasado têm conta vencendo.')
        ->and(app(ConversaComDono::class)->intencao($s['vai_atrasar']['pergunta']))->toBe('vai_atrasar');

    $r = sugPerguntar(1, $s['vai_atrasar']['pergunta']);
    expect($r['resposta'])->toContain('(2 de 2, pela nota)')
        ->and($r['resposta'])->toContain('1. Gráfica Alfa: R$ 1.800,00 vence em 3 dias (15/12); costuma pagar com 12 dias de atraso (8 de 10 títulos) (tarefa #'.$a->id.').')
        ->and($r['resposta'])->toContain('2. Loja Beta: R$ 600,00 vence amanhã')
        ->and($r['resposta'])->not->toContain('Caso do controle')
        ->and($r['fontes'])->toBe([['tipo' => 'tarefa', 'id' => $a->id], ['tipo' => 'tarefa', 'id' => $b->id]])
        ->and(collect($r['acoes'])->pluck('tarefa')->all())->toBe([$a->id, $b->id])
        ->and($r['acoes'][0]['rotulo'])->toStartWith('Abrir #'.$a->id.' ');
});

it('UC-MOTOR-165 · no máximo 4, na ordem fixa, rótulo de até 40 caracteres e a mesma resposta para o mesmo banco', function () {
    $alfa = sugContato(1, 'Gráfica Alfa');
    sugTitulo(1, $alfa, 3500, '2026-11-01');
    sugTitulo(1, sugContato(1, 'Sem Celular', null), 50, '2026-12-20');
    sugLembrete(1, 11, 'Loja Beta', 600, '2026-12-13');
    sugTarefa(1, 'cliente:'.$alfa, 'Cobrar Gráfica Alfa', 50);
    DB::table('forja_motor_sinais')->insert([
        'business_id' => 1, 'ciclo_data' => '2026-12-12', 'objetivo' => 'caixa', 'tipo' => 'furo_caixa_30d',
        'chave' => 'empresa', 'valor' => 4200, 'dados' => null,
    ]);
    Resultado::query()->create([
        'business_id' => 1, 'tarefa_id' => 1, 'acao_chave' => 'cobrar_cliente:31-60', 'grupo' => Tarefa::GRUPO_TRATADO,
        'contou_para_peso' => true, 'sucesso' => true, 'rs_em_jogo' => 1000, 'rs_recuperado' => 900, 'medido_em' => '2026-12-10', 'dados' => null,
    ]);

    $s = sugSugestoes(1);
    expect(array_column($s, 'chave'))->toBe(['maiores_vencidos', 'conferencia', 'vai_atrasar', 'decisoes'])
        ->and(sugSugestoes(1))->toBe($s);
    foreach ($s as $item) {
        expect(mb_strlen($item['rotulo']))->toBeLessThanOrEqual(SugestoesDoDono::LIMITE_ROTULO)
            ->and(mb_strlen($item['pergunta']))->toBeLessThanOrEqual(ConversaComDono::LIMITE_CARACTERES)
            ->and($item['detalhe'])->not->toBe('');
    }

    // Sem vencidos, suspeitos nem lembrete: aparecem o furo e o resultado, com a conversa certa.
    DB::table('fin_titulos')->delete();
    Tarefa::query()->where('acao_tipo', 'lembrar_antes_vencimento')->delete();
    $s2 = collect(sugSugestoes(1))->keyBy('chave');
    expect($s2->keys()->all())->toBe(['decisoes', 'furo_caixa', 'resultado'])
        ->and($s2['furo_caixa']['detalhe'])->toBe('Furo de R$ 4.200,00 previsto em 30 dias.')
        ->and(app(ConversaComDono::class)->intencao($s2['furo_caixa']['pergunta']))->toBe('sinais')
        ->and(app(ConversaComDono::class)->intencao($s2['resultado']['pergunta']))->toBe('resultado')
        ->and(app(ConversaComDono::class)->intencao($s2['decisoes']['pergunta']))->toBe('prioridades');
    foreach ($s2 as $item) {
        expect(mb_strlen($item['rotulo']))->toBeLessThanOrEqual(SugestoesDoDono::LIMITE_ROTULO);
    }
});

it('UC-MOTOR-166 · isolamento: os dados da outra empresa, mesmo com o mesmo id de cliente, não viram sugestão nem botão', function () {
    $daDois = sugContato(2, 'Cliente da Outra', '48977776666', 10);
    sugTitulo(2, $daDois, 7777, '2026-11-01');
    sugTitulo(2, null, 50, '2026-12-20'); // suspeito na 2
    sugLembrete(2, 10, 'Cliente da Outra', 999, '2026-12-14');
    $tarefaDois = sugTarefa(2, 'cliente:10', 'Cobrar Cliente da Outra', 90);

    expect(array_column(sugSugestoes(1), 'chave'))->toBe(['ajuda']);

    $r = sugPerguntar(1, 'quais os maiores vencidos?');
    expect($r['resposta'])->toBe('Nenhum título vencido em aberto. Não há o que cobrar agora.')
        ->and($r['acoes'])->toBe([]);

    // O número de uma tarefa da outra empresa nunca vira botão, nem no histórico.
    expect(app(ConversaComDono::class)->acoesDasFontes(1, [[['tipo' => 'tarefa', 'id' => $tarefaDois->id]]]))->toBe([[]]);

    $s2 = collect(sugSugestoes(2))->keyBy('chave');
    expect($s2->keys()->all())->toBe(['maiores_vencidos', 'conferencia', 'vai_atrasar', 'decisoes'])
        ->and($s2['maiores_vencidos']['detalhe'])->toBe('R$ 7.777,00 vencido a receber, de 1 cliente.');
});

it('UC-MOTOR-167 · campo de ações da conversa: contrato antigo intacto, cartões só da empresa e do grupo tratado, e nada decidido', function () {
    $a = sugTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50);
    $b = sugTarefa(1, 'cliente:11', 'Cobrar Loja Beta', 40);
    sugTarefa(1, 'cliente:15', 'Caso do controle', 999, ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE, 'aviso' => null]);

    $antes = sugRetratoTarefas();
    $r = sugPerguntar(1, 'O que faço hoje?');

    expect(array_keys($r))->toBe(['resposta', 'fontes', 'redigido_por', 'acoes'])
        ->and($r['fontes'])->toBe([['tipo' => 'tarefa', 'id' => $a->id], ['tipo' => 'tarefa', 'id' => $b->id]])
        ->and($r['acoes'])->toBe([
            ['tipo' => 'ver_cartao', 'rotulo' => 'Abrir #'.$a->id.' Cobrar Gráfica Alfa', 'tarefa' => $a->id],
            ['tipo' => 'ver_cartao', 'rotulo' => 'Abrir #'.$b->id.' Cobrar Loja Beta', 'tarefa' => $b->id],
        ]);
    foreach ($r['acoes'] as $acao) {
        expect(mb_strlen((string) $acao['rotulo']))->toBeLessThanOrEqual(40);
    }

    // Pedido para decidir: sem botão, sem mudança.
    $d = sugPerguntar(1, 'aprove os 3 maiores vencidos');
    expect(app(ConversaComDono::class)->intencao('aprove os 3 maiores vencidos'))->toBe('decidir')
        ->and($d['acoes'])->toBe([])
        ->and(sugRetratoTarefas())->toBe($antes);

    // Histórico: decidida nesta semana vira "Ver o cartão"; decidida há mais de 7 dias, nada.
    Tarefa::query()->whereKey($a->id)->update(['status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-11 09:00:00']);
    Tarefa::query()->whereKey($b->id)->update(['status' => Tarefa::RECUSADA, 'decidida_em' => '2026-11-20 09:00:00']);
    $hist = app(ConversaComDono::class)->acoesDasFontes(1, [
        [['tipo' => 'tarefa', 'id' => $a->id]],
        [['tipo' => 'tarefa', 'id' => $b->id]],
        [['tipo' => 'sinal', 'id' => 'vendas_mes']],
    ]);
    expect($hist)->toBe([
        [['tipo' => 'ver_cartao', 'rotulo' => 'Ver o cartão', 'tarefa' => $a->id]],
        [],
        [],
    ]);
});

it('UC-MOTOR-168 · próximo passo em cada cartão e quem precisa do dono, derivados do estado', function () {
    $estado = app(EstadoDoCartao::class);
    $p = sugTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50);

    $pronta = ['status' => 'pronto', 'na_lista' => true];
    expect($estado->estadoDaProposta($p, $pronta, true)['proximo'])->toBe('Aprovar ou editar o texto. Aprovada, a mensagem sai na próxima rodada, em horário comercial.')
        ->and($estado->estadoDaProposta($p, $pronta, false)['proximo'])->toContain('nada vai para o cliente')
        ->and($estado->estadoDaProposta($p, ['status' => 'erro'], true)['proximo'])->toStartWith('Conferir: a mensagem não ficou pronta.')
        ->and($estado->estadoDaProposta($p, null, true)['proximo'])->toStartWith('Aprovar, deixar para depois ou recusar com motivo.')
        ->and($estado->estadoDaProposta($p, $pronta, true)['precisa_de_voce'])->toBeTrue()
        ->and($estado->estadoDaProposta($p, $pronta, true)['chave'])->toBe('para_decidir');

    // Enviada e esperando: até quando o motor espera (data da proposta + janela da fonte, 14 dias).
    $enviada = sugTarefa(1, 'cliente:11', 'Cobrar Loja Beta', 40, [
        'status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-12 09:00:00',
        'executada_em' => '2026-12-12 09:30:00', 'execucao' => ['status' => 'enviada', 'em' => '2026-12-12T12:30:00Z'],
    ]);
    // Aprovada, sem envio porque o envio da empresa está desligado: o próximo passo é do dono.
    $parada = sugTarefa(1, 'cliente:12', 'Cobrar Papelaria Gama', 30, ['status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-12 09:00:00']);
    // Rascunho de compra na fila: o motor acompanha.
    $fila = sugTarefa(1, 'produto:5', 'Repor papel A4', 20, [
        'acao_tipo' => RascunhoDeCompraAcao::ACAO, 'acao_chave' => RascunhoDeCompraAcao::ACAO,
        'status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-12 09:00:00',
    ]);
    $parqueada = sugTarefa(1, 'cliente:13', 'Cobrar Copiadora Delta', 10, ['status' => Tarefa::PARQUEADA, 'decidida_em' => '2026-12-12 09:00:00']);

    $e = $estado->estados(1, [$enviada, $parada, $fila, $parqueada]);
    expect($e[$enviada->id]['chave'])->toBe('esperando')
        ->and($e[$enviada->id]['proximo'])->toStartWith('Esperar o cliente até 26/12/2026')
        ->and($e[$enviada->id]['precisa_de_voce'])->toBeFalse()
        ->and($e[$parada->id]['chave'])->toBe('parado')
        ->and($e[$parada->id]['proximo'])->toStartWith('Ligue o envio ao cliente')
        ->and($e[$parada->id]['precisa_de_voce'])->toBeTrue()
        ->and($e[$fila->id]['chave'])->toBe('na_fila')
        ->and($e[$fila->id]['proximo'])->not->toBe('')
        ->and($e[$fila->id]['precisa_de_voce'])->toBeFalse()
        ->and($e[$parqueada->id]['precisa_de_voce'])->toBeFalse();
    foreach ($e as $um) {
        expect($um['proximo'])->toBeString()->not->toBe('');
    }

    // Tarefa de outra empresa não tem estado aqui.
    $daDois = sugTarefa(2, 'cliente:10', 'Cobrar da Outra', 90, ['status' => Tarefa::PARQUEADA, 'decidida_em' => '2026-12-12 09:00:00']);
    expect($estado->estados(1, [$daDois]))->toBe([]);
});

it('UC-MOTOR-169 · só o dono pergunta e vê as sugestões; a resposta da rota traz as ações e a tela recebe as sugestões', function () {
    $controller = app(MotorController::class);

    // Quem não é dono da empresa: 403 na conversa e na tela.
    $estranho = sugUsuario(202, false);
    expect(fn () => $controller->conversar(sugRequest(1, $estranho, ['pergunta' => 'O que faço hoje?']), app(ConversaComDono::class)))
        ->toThrow(HttpException::class);
    try {
        $controller->index(sugRequest(1, $estranho));
        $this->fail('a tela deveria recusar quem não é dono');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(403);
    }

    // Onde a troca é guardada é do histórico (UC-MOTOR-417); aqui só a resposta importa.
    app()->instance(\App\Contracts\Motor\HistoricoDaConversa::class, new \App\Contracts\Motor\Nulo\SemHistoricoDaConversa());

    // O dono: JSON com o campo de ações, além do contrato de sempre.
    $t = sugTarefa(1, 'cliente:10', 'Cobrar Gráfica Alfa', 50);
    $resposta = app(ContextoEmpresa::class)->comEmpresa(1, fn () => $controller->conversar(
        sugRequest(1, sugUsuario(201, true), ['pergunta' => 'por que a Gráfica Alfa?']),
        app(ConversaComDono::class),
    ));
    expect($resposta)->toBeInstanceOf(JsonResponse::class);
    $dados = $resposta->getData(true);
    expect($dados)->toHaveKeys(['id', 'pergunta', 'resposta', 'fontes', 'redigido_por', 'acoes', 'criada_em'])
        ->and($dados['acoes'])->toBe([['tipo' => 'ver_cartao', 'rotulo' => 'Abrir o cartão para aprovar', 'tarefa' => $t->id]]);

    // A tela entrega as sugestões ao lado da conversa, e as trocas antigas com os botões refeitos.
    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    expect($src)->toContain("'sugestoes'     => app(SugestoesDoDono::class)->sugestoes(\$businessId)")
        ->and($src)->toContain("'acoes'        => \$acoes[\$i] ?? []")
        ->and($src)->toContain('estadoDaProposta($t, $mensagem, $envioLigado)');
});
