<?php

declare(strict_types=1);

use App\Contracts\Motor\ConversaDoMotor;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Http\Controllers\Motor\GerenteController;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaDoMotorParaJana;
use Modules\Forja\Services\Motor\Gerente\Agenda;
use Modules\Forja\Services\Motor\Gerente\PaginaDasTarefas;
use Modules\Forja\Services\Motor\Gerente\RodadaDoGerente;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * Tarefas do próprio gerente (US-FORJA-014, onda B): trabalho de vários passos que nasce do
 * pedido do dono na conversa ou de um cartão aprovado, com quatro estados (trabalhando, precisa
 * de você, parado com motivo, feito com resultado). O que sai da empresa é cartão que o dono
 * aprova do jeito de sempre: nenhuma mensagem é enviada aqui.
 *
 * Duas empresas (1 e 2, nunca a 4). Donos: 7 na empresa 1 e 8 na 2. Só roda no sqlite :memory:
 * (tabelas de origem sintéticas). Relógio: segunda, 14/12/2026, 10h em Brasília.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-190 a 194) e, da página
 * "Tarefas" (/forja/motor/tarefas), em Resources/js/Pages/Forja/Motor/Tarefas.casos.md (UC-MOTOR-211 a 214).
 *
 * @covers-us US-FORJA-014
 */
function trabAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo');
}

/** @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>} */
function trabPedir(int $biz, ?int $userId, string $frase, bool $criaParaODono = true): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ConversaComDono::class)->responder($biz, $frase, null, $userId, $criaParaODono));
}

/** Empresa 1: Gráfica Alfa (45 dias, o maior), Loja Beta (40 dias), Papelaria Gama (10 dias). Empresa 2: Cliente da Outra (60 dias). */
function trabVencidos(): array
{
    $hoje = '2026-12-14';
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    $beta = gerenteCliente(1, 'Loja Beta');
    $gama = gerenteCliente(1, 'Papelaria Gama');
    $outra = gerenteCliente(2, 'Cliente da Outra');
    gerenteTitulo(1, $alfa, 900, 45, $hoje);
    gerenteTitulo(1, $beta, 300, 40, $hoje);
    gerenteTitulo(1, $gama, 200, 10, $hoje);
    gerenteTitulo(2, $outra, 700, 60, $hoje);

    return compact('alfa', 'beta', 'gama', 'outra');
}

/** @return list<int> ids dos cartões do passo "aprovar" */
function trabCartoes(Trabalho $t): array
{
    foreach ((array) $t->fresh()->passos as $p) {
        if ($p['chave'] === 'aprovar') {
            return $p['cartoes'];
        }
    }

    return [];
}

/**
 * Os props da página "Tarefas", como o controller entrega ao Inertia (cabeçalho X-Inertia = resposta
 * JSON, sem passar pela pilha HTTP).
 *
 * @param  array<string, mixed>  $dados
 * @return array<string, mixed>
 */
function trabPagina(int $biz, object $usuario, array $dados = []): array
{
    $req = gerenteRequest($biz, $usuario, $dados);
    $req->headers->set('X-Inertia', 'true');
    $resposta = app(GerenteController::class)->tarefas($req, app(PaginaDasTarefas::class));

    return $resposta->toResponse($req)->getData(true)['props'] ?? [];
}

/** @param  array<string, mixed>  $props */
function trabNaPagina(array $props, int $id): ?array
{
    foreach ($props['secoes'] ?? [] as $secao) {
        foreach ($secao['tarefas'] as $t) {
            if ((int) $t['id'] === $id) {
                return $t;
            }
        }
    }

    return null;
}

/**
 * Uma tarefa em cada estado na empresa 1, uma feita há 30 dias (fora da página) e uma na empresa 2.
 *
 * @return array{cobrar: Trabalho, repor: Trabalho, parada: Trabalho, feita: Trabalho, velha: Trabalho, outra: Trabalho}
 */
function trabUmaDeCada(): array
{
    trabVencidos();
    trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias');
    trabPedir(1, 7, 'cobra todos os vencidos acima de 90 dias');
    $cobrar = Trabalho::query()->where('business_id', 1)->where('estado', Trabalho::PRECISA_DE_VOCE)->sole();
    $feita = Trabalho::query()->where('business_id', 1)->where('estado', Trabalho::FEITO)->sole();

    $servico = app(TrabalhosDoGerente::class);
    $lona = gerenteProduto(1, 'Lona 3m', 2, 10);
    $repor = $servico->doCartaoAprovado(gerenteCartao(1, 'repor_estoque', 'Repor estoque: lona', [
        'explicacao' => ['itens' => [['vld_id' => $lona['vld']]]], 'status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7,
    ]), trabAgora());
    $tinta = gerenteProduto(1, 'Tinta azul', 1, 5);
    $parada = $servico->doCartaoAprovado(gerenteCartao(1, 'repor_estoque', 'Repor estoque: tinta', [
        'explicacao' => ['itens' => [['vld_id' => $tinta['vld']]]], 'status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7,
    ]), trabAgora());
    $servico->parar(1, (int) $parada->id, 7, trabAgora());

    $velha = Trabalho::query()->create([
        'business_id' => 1, 'user_id' => 7, 'chave' => 'conversa:velha', 'origem' => Trabalho::ORIGEM_CONVERSA, 'tipo' => 'cobrar_vencidos',
        'titulo' => 'Tarefa feita há um mês', 'estado' => Trabalho::FEITO, 'resultado' => 'Feito.', 'proxima_acao' => '',
        'passos' => [], 'concluido_em' => trabAgora()->subDays(30),
    ]);
    $outra = Trabalho::query()->create([
        'business_id' => 2, 'user_id' => 8, 'chave' => 'conversa:outra', 'origem' => Trabalho::ORIGEM_CONVERSA, 'tipo' => 'cobrar_vencidos',
        'titulo' => 'Tarefa da outra empresa', 'estado' => Trabalho::PRECISA_DE_VOCE, 'proxima_acao' => 'Decidir', 'passos' => [],
    ]);

    return ['cobrar' => $cobrar, 'repor' => $repor, 'parada' => $parada->fresh(), 'feita' => $feita, 'velha' => $velha, 'outra' => $outra];
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(trabAgora());
    config(['projectmgmt.motor.conversa_ia' => false]);
    gerenteMontar();
    foreach ([7, 8, 99] as $userId) {
        RateLimiter::clear(ConversaComDono::chaveDoLimite($userId));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        gerenteDerrubar();
    }
});

it('UC-MOTOR-190 · "cobra todos os vencidos acima de 30 dias" vira tarefa do gerente que monta um cartão por cliente e não envia nada', function () {
    $c = trabVencidos();

    $r = trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias');

    $t = Trabalho::query()->where('business_id', 1)->sole();
    $cartoes = Tarefa::query()->where('business_id', 1)->orderByDesc('rs_em_jogo')->get();
    expect($t->tipo)->toBe('cobrar_vencidos')
        ->and($t->origem)->toBe(Trabalho::ORIGEM_CONVERSA)
        ->and($t->user_id)->toBe(7)
        ->and($t->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and($t->titulo)->toBe('Cobrar quem está devendo há mais de 30 dias')
        ->and($t->proxima_acao)->toContain('Aprovar ou recusar os cartões de cobrança')
        // Só quem deve há mais de 30 dias, da própria empresa; Papelaria Gama (10 dias) fica de fora.
        ->and($cartoes->pluck('chave')->all())->toBe(['cliente:'.$c['alfa'], 'cliente:'.$c['beta']])
        ->and($cartoes->every(fn (Tarefa $x) => $x->status === Tarefa::PROPOSTA && $x->executada_em === null && $x->execucao === null))->toBeTrue()
        ->and($cartoes->every(fn (Tarefa $x) => (int) $x->explicacao['trabalho_id'] === (int) $t->id))->toBeTrue()
        ->and(trabCartoes($t))->toEqualCanonicalizing($cartoes->pluck('id')->all())
        ->and(Tarefa::query()->where('business_id', 2)->count())->toBe(0)
        ->and(Trabalho::query()->where('business_id', 2)->count())->toBe(0)
        ->and($r['resposta'])->toContain('Agora é com você')
        ->and($r['resposta'])->toContain('Nada sai para o cliente sem a sua aprovação')
        ->and($r['fontes'][0])->toBe(['tipo' => 'trabalho', 'id' => (int) $t->id])
        ->and(collect($r['acoes'])->where('tipo', 'ver_cartao')->count())->toBe(2);

    // Pedir de novo não monta cartões em dobro.
    $de_novo = trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias');
    expect($de_novo['resposta'])->toContain('Já estou nessa tarefa')
        ->and(Trabalho::query()->where('business_id', 1)->count())->toBe(1)
        ->and(Tarefa::query()->where('business_id', 1)->count())->toBe(2);
});

it('UC-MOTOR-191 · a tarefa anda pelos estados: precisa de você, parado com o motivo, feito com o resultado', function () {
    $c = trabVencidos();
    trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias');
    $t = Trabalho::query()->where('business_id', 1)->sole();
    [$um, $dois] = trabCartoes($t);
    $servico = app(TrabalhosDoGerente::class);

    // O dono aprova um e recusa o outro (no cartão, do jeito de sempre); a tarefa anda na hora.
    Tarefa::query()->whereKey($um)->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7]);
    Tarefa::query()->whereKey($dois)->update(['status' => Tarefa::RECUSADA, 'decidida_em' => now(), 'decidida_por' => 7, 'motivo' => 'já falei']);
    $servico->aposDecisao(1, [$um, $dois], trabAgora());

    // Envio ao cliente desligado na empresa: a cobrança aprovada não sai, e a tarefa para com o motivo.
    $t->refresh();
    expect($t->estado)->toBe(Trabalho::PARADO)
        ->and($t->motivo)->toContain('envio ao cliente está desligado')
        ->and($t->passos[2]['resultado'])->toBe('1 aprovado, 1 recusado, 0 deixados para depois.');

    // A mensagem saiu e o cliente pagou depois: a tarefa termina com o resultado.
    $titulo = (int) DB::table('fin_titulos')->where('business_id', 1)->where('cliente_id', Tarefa::query()->find($um)->explicacao['cliente_id'])->value('id');
    Tarefa::query()->whereKey($um)->update([
        'executada_em' => now(),
        'execucao'     => json_encode(['status' => 'enviada']),
        'preparado'    => json_encode(['campos' => ['titulos' => [['id' => $titulo, 'valor_aberto' => 900]]]]),
    ]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => 1, 'titulo_id' => $titulo, 'valor_baixa' => 900, 'data_baixa' => '2026-12-14']);
    app(RodadaDoGerente::class)->rodar(1, trabAgora()->addMinutes(15));

    $t->refresh();
    expect($t->estado)->toBe(Trabalho::FEITO)
        ->and($t->resultado)->toStartWith('Todos pagaram')
        ->and($t->concluido_em)->not->toBeNull();
});

it('UC-MOTOR-191 · sem ninguém para cobrar, ou com todos os cartões recusados, a tarefa termina dizendo por quê', function () {
    trabVencidos();
    trabPedir(1, 7, 'cobra todos os vencidos acima de 90 dias');
    $nada = Trabalho::query()->where('business_id', 1)->sole();
    expect($nada->estado)->toBe(Trabalho::FEITO)
        ->and($nada->resultado)->toBe('Ninguém deve há mais de 90 dias: nada a cobrar.')
        ->and(Tarefa::query()->where('business_id', 1)->count())->toBe(0);

    trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias');
    $t = Trabalho::query()->where('business_id', 1)->where('estado', '!=', Trabalho::FEITO)->sole();
    $ids = trabCartoes($t);
    Tarefa::query()->whereIn('id', $ids)->update(['status' => Tarefa::RECUSADA, 'decidida_em' => now()]);
    app(TrabalhosDoGerente::class)->aposDecisao(1, $ids, trabAgora());

    expect($t->fresh()->estado)->toBe(Trabalho::FEITO)
        ->and($t->fresh()->resultado)->toBe('Nenhum cartão aprovado: nada saiu para o cliente.');
});

it('UC-MOTOR-192 · cartão de reposição aprovado vira tarefa de vários passos até o estoque voltar', function () {
    $lona = gerenteProduto(1, 'Lona 3m', 2, 10);
    $cartao = gerenteCartao(1, 'repor_estoque', 'Repor estoque: 1 item abaixo do mínimo, R$ [valor] em vendas em risco', [
        'explicacao' => ['itens' => [['vld_id' => $lona['vld'], 'produto' => 'Lona 3m', 'saldo' => 2, 'minimo' => 10]]],
        'status'     => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7,
    ]);
    $servico = app(TrabalhosDoGerente::class);

    $servico->aposDecisao(1, [(int) $cartao->id], trabAgora());
    $t = Trabalho::query()->where('business_id', 1)->sole();
    expect($t->chave)->toBe('cartao:'.$cartao->id)
        ->and($t->titulo)->toBe('Repor estoque: 1 item abaixo do mínimo')
        ->and($t->estado)->toBe(Trabalho::TRABALHANDO)
        ->and($t->passos[0]['resultado'])->toBe('Você aprovou o cartão.')
        ->and($t->proxima_acao)->toContain('criar o rascunho de compra');

    // O executor criou o rascunho: agora é com o dono mandar o pedido ao fornecedor.
    $cartao->forceFill(['executada_em' => now(), 'execucao' => ['status' => 'rascunho_criado']])->save();
    $servico->avancarAbertos(1, trabAgora());
    expect($t->fresh()->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and($t->fresh()->proxima_acao)->toBe('Conferir o rascunho em Compras e mandar o pedido ao fornecedor');

    $feito = $servico->marcarFeito(1, (int) $t->id, 7, trabAgora());
    expect($feito['ok'])->toBeTrue()
        ->and($t->fresh()->estado)->toBe(Trabalho::TRABALHANDO)
        ->and($t->fresh()->passos[3]['detalhe'])->toBe('0 de 1 item já voltou');

    gerenteSaldo($lona['vld'], 12);
    $servico->avancarAbertos(1, trabAgora()->addDay());
    expect($t->fresh()->estado)->toBe(Trabalho::FEITO)
        ->and($t->fresh()->resultado)->toBe('O item voltou ao mínimo.');

    // A mesma aprovação de novo (ou a rodada) não cria a tarefa duas vezes.
    $servico->aposDecisao(1, [(int) $cartao->id], trabAgora());
    $servico->recuperarCartoesAprovados(1, trabAgora());
    expect(Trabalho::query()->where('business_id', 1)->count())->toBe(1);
});

it('UC-MOTOR-192 · reposição aprovada por regra (sem passar pela tela) vira tarefa na rodada', function () {
    $lona = gerenteProduto(1, 'Lona 3m', 2, 10);
    gerenteCartao(1, 'repor_estoque', 'Repor estoque', [
        'explicacao' => ['itens' => [['vld_id' => $lona['vld']]]],
        'status'     => Tarefa::APROVADA, 'decidida_em' => now(),
    ]);
    gerenteCartao(2, 'repor_estoque', 'Repor estoque da outra', ['status' => Tarefa::APROVADA, 'decidida_em' => now()]);

    expect(RodadaDoGerente::empresasComTrabalho(trabAgora()))->toBe([1, 2]);
    app(RodadaDoGerente::class)->rodar(1, trabAgora());

    expect(Trabalho::query()->where('business_id', 1)->count())->toBe(1)
        ->and(Trabalho::query()->where('business_id', 2)->count())->toBe(0);
});

it('UC-MOTOR-193 · na tela, o dono marca o passo dele como feito, para e retoma; quem não é dono não mexe', function () {
    $lona = gerenteProduto(1, 'Lona 3m', 2, 10);
    $cartao = gerenteCartao(1, 'repor_estoque', 'Repor estoque', [
        'explicacao' => ['itens' => [['vld_id' => $lona['vld']]]],
        'status'     => Tarefa::APROVADA, 'decidida_em' => now(), 'executada_em' => now(), 'execucao' => ['status' => 'rascunho_criado'],
    ]);
    $servico = app(TrabalhosDoGerente::class);
    $t = $servico->doCartaoAprovado($cartao, trabAgora());
    $controller = app(GerenteController::class);

    $tela = collect($servico->lista(1, trabAgora()))->firstWhere('id', $t->id);
    expect($tela['estado'])->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and($tela['pode_marcar_feito'])->toBeTrue()
        ->and($tela['passos'])->toHaveCount(4)
        ->and($servico->quantosPrecisamDeVoce(1))->toBe(1)
        ->and($servico->lista(2, trabAgora()))->toBe([]);

    // Quem não é dono: 403. Dono da outra empresa: a tarefa não existe para ele.
    expect(fn () => $controller->trabalhoFeito(gerenteRequest(1, gerenteUsuario(99, false)), (int) $t->id, $servico))->toThrow(HttpException::class);
    $controller->trabalhoParar(gerenteRequest(2, gerenteUsuario(8, true)), (int) $t->id, $servico);
    expect($t->fresh()->estado)->toBe(Trabalho::PRECISA_DE_VOCE);

    $controller->trabalhoParar(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, $servico);
    expect($t->fresh()->estado)->toBe(Trabalho::PARADO)
        ->and($t->fresh()->motivo)->toBe('Você parou esta tarefa.');
    // Parada pelo dono, a rodada não mexe nela.
    $servico->avancarAbertos(1, trabAgora());
    expect($t->fresh()->estado)->toBe(Trabalho::PARADO);

    $controller->trabalhoRetomar(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, $servico);
    expect($t->fresh()->estado)->toBe(Trabalho::PRECISA_DE_VOCE);

    $controller->trabalhoFeito(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, $servico);
    expect($t->fresh()->estado)->toBe(Trabalho::TRABALHANDO);
});

it('UC-MOTOR-193 · passo que espera cartões não se marca como feito: decide-se nos cartões', function () {
    trabVencidos();
    trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias');
    $t = Trabalho::query()->where('business_id', 1)->sole();

    $r = app(TrabalhosDoGerente::class)->marcarFeito(1, (int) $t->id, 7, trabAgora());

    expect($r['ok'])->toBeFalse()
        ->and($r['mensagem'])->toContain('Decida nos cartões')
        ->and(collect(app(TrabalhosDoGerente::class)->lista(1, trabAgora()))->firstWhere('id', $t->id)['pode_marcar_feito'])->toBeFalse()
        ->and($t->fresh()->estado)->toBe(Trabalho::PRECISA_DE_VOCE);
});

it('UC-MOTOR-194 · só o dono pede ao gerente, e só pelos canais que criam; a Jana cria, o MCP de leitura não', function () {
    trabVencidos();

    $estranho = trabPedir(1, 99, 'cobra todos os vencidos acima de 30 dias');
    $outroDono = trabPedir(1, 8, 'cobra todos os vencidos acima de 30 dias');
    $leitura = trabPedir(1, 7, 'cobra todos os vencidos acima de 30 dias', false);
    expect($estranho['resposta'])->toContain('Só o dono')
        ->and($outroDono['resposta'])->toContain('Só o dono')
        ->and($leitura['resposta'])->toContain('só leio')
        ->and(Trabalho::query()->count())->toBe(0)
        ->and(Tarefa::query()->count())->toBe(0);

    // Pela Jana (contrato do núcleo): pedido ao gerente é atendido.
    $jana = app(ConversaDoMotorParaJana::class);
    expect($jana)->toBeInstanceOf(ConversaDoMotor::class);
    $r = $jana->perguntar(1, 7, 'cobra todos os vencidos acima de 30 dias');
    expect($r['atendida'])->toBeTrue()
        ->and($r['resposta'])->toContain('Agora é com você')
        ->and(Trabalho::query()->where('business_id', 1)->count())->toBe(1);
});

it('UC-MOTOR-416 · "cobra a Gráfica Alfa" pela Jana monta um cartão só, à espera do dono e só na empresa dele', function () {
    $v = trabVencidos();
    $jana = app(ConversaDoMotorParaJana::class);

    $estranho = $jana->perguntar(1, 99, 'cobra a Gráfica Alfa');
    expect($estranho['atendida'])->toBeFalse()
        ->and($estranho['cartoes'])->toBe([])
        ->and(Tarefa::query()->count())->toBe(0);

    $r = $jana->perguntar(1, 7, 'cobra a Gráfica Alfa');
    $cartao = Tarefa::query()->sole();
    expect($r['atendida'])->toBeTrue()
        ->and($r['cartoes'])->toBe([(int) $cartao->id])
        ->and((int) $cartao->business_id)->toBe(1)
        ->and($cartao->status)->toBe(Tarefa::PROPOSTA)
        ->and($cartao->explicacao['cliente_id'])->toBe($v['alfa']);

    // Pedir de novo aponta para o mesmo cartão; cliente de outra empresa não é achado.
    expect($jana->perguntar(1, 7, 'cobra a Gráfica Alfa')['cartoes'])->toBe([(int) $cartao->id])
        ->and($jana->perguntar(1, 7, 'cobra o Cliente da Outra')['cartoes'])->toBe([])
        ->and(Tarefa::query()->count())->toBe(1);
});

it('UC-JUNICA-29 · a resposta do motor à Jana cita o cliente, o título e a OS de que fala, só da empresa', function () {
    $v = trabVencidos();
    $jana = app(ConversaDoMotorParaJana::class);
    $tituloAlfa = (int) DB::table('fin_titulos')->where('business_id', 1)->where('cliente_id', $v['alfa'])->value('id');
    $tituloBeta = (int) DB::table('fin_titulos')->where('business_id', 1)->where('cliente_id', $v['beta'])->value('id');
    $tituloOutra = (int) DB::table('fin_titulos')->where('business_id', 2)->value('id');

    // A lista dos maiores vencidos cita cada cliente e os títulos dele; nada da outra empresa.
    $lista = $jana->perguntar(1, 7, 'quais os 2 maiores vencidos?');
    expect($lista['registros'])->toBe([
        ['tipo' => 'cliente', 'id' => $v['alfa']], ['tipo' => 'titulo', 'id' => $tituloAlfa],
        ['tipo' => 'cliente', 'id' => $v['beta']], ['tipo' => 'titulo', 'id' => $tituloBeta],
    ])->and($lista['registros'])
        // Um registro por assert, com o tipo: com os dois ids no mesmo `not->toContain`, só falhava se os
        // dois vazassem juntos; e só o id confunde cliente com título (no SQLite os dois valem 4).
        ->not->toContain(['tipo' => 'cliente', 'id' => $v['outra']])
        ->not->toContain(['tipo' => 'titulo', 'id' => $tituloOutra]);

    // O cartão da cobrança traz o cliente e o título que ele usou.
    $cobra = $jana->perguntar(1, 7, 'cobra a Gráfica Alfa');
    expect($cobra['registros'])->toContain(['tipo' => 'cliente', 'id' => $v['alfa']], ['tipo' => 'titulo', 'id' => $tituloAlfa]);

    // O cartão da OS atrasada traz a OS (e a venda); o caixa previsto não tem ficha e fica de fora.
    Tarefa::query()->create([
        'business_id' => 1, 'ciclo_data' => '2026-12-14', 'objetivo' => 'entrega', 'acao_tipo' => 'avisar_atraso_os',
        'acao_chave' => 'avisar_atraso_os', 'chave' => 'os:44', 'titulo' => 'Avisar o atraso da OS 44',
        'explicacao' => ['os_tipo' => 'comvis_os', 'os_id' => 44, 'numero' => 'OS 44', 'venda_id' => 55, 'dias' => 7],
        'rs_em_jogo' => 500, 'chance' => 0.5, 'urgencia' => 1.0, 'minutos_dono' => 2, 'risco' => 0.1, 'pontuacao' => 999,
        'grupo' => Tarefa::GRUPO_TRATADO, 'aviso' => 'lista', 'status' => Tarefa::PROPOSTA,
    ]);
    $hoje = $jana->perguntar(1, 7, 'o que faço hoje?');
    expect($hoje['registros'])->toContain(['tipo' => 'os_grafica', 'id' => 44], ['tipo' => 'venda', 'id' => 55])
        ->and(array_column($hoje['registros'], 'tipo'))->not->toContain('caixa');

    // Quem não é dono não recebe registro nenhum.
    expect($jana->perguntar(1, 99, 'quais os 2 maiores vencidos?')['registros'])->toBe([]);
});

it('UC-MOTOR-211 · a página Tarefas traz as seções na ordem, "Precisa de você" com contador e só as feitas recentes', function () {
    $t = trabUmaDeCada();

    $p = trabPagina(1, gerenteUsuario(7, true));

    expect(array_column($p['secoes'], 'chave'))->toBe([Trabalho::PRECISA_DE_VOCE, Trabalho::TRABALHANDO, Trabalho::PARADO, Trabalho::FEITO])
        ->and(array_column($p['secoes'], 'rotulo'))->toBe(['Precisa de você', 'Trabalhando', 'Parado', 'Feito'])
        ->and(array_column($p['secoes'], 'total'))->toBe([1, 1, 1, 1])
        ->and($p['precisam_de_voce'])->toBe(1)
        ->and($p['total'])->toBe(4)
        ->and($p['feito_dias'])->toBe(7)
        ->and($p['abrir'])->toBeNull()
        ->and(array_column($p['secoes'][0]['tarefas'], 'id'))->toBe([(int) $t['cobrar']->id])
        ->and(array_column($p['secoes'][1]['tarefas'], 'id'))->toBe([(int) $t['repor']->id])
        ->and(array_column($p['secoes'][2]['tarefas'], 'id'))->toBe([(int) $t['parada']->id])
        // A feita há 30 dias não aparece (só as dos últimos 7 dias).
        ->and(array_column($p['secoes'][3]['tarefas'], 'id'))->toBe([(int) $t['feita']->id])
        ->and(trabNaPagina($p, (int) $t['velha']->id))->toBeNull();

    // Cada linha: título, próximo passo (ou a pergunta ao dono), selo, quando mudou e o projeto (tipo da tarefa).
    $cobrar = trabNaPagina($p, (int) $t['cobrar']->id);
    $repor = trabNaPagina($p, (int) $t['repor']->id);
    expect($cobrar['linha'])->toStartWith('Aprovar ou recusar os cartões de cobrança')
        ->and($cobrar['rotulo_estado'])->toBe('Precisa de você')
        ->and($cobrar['mudou_em'])->toStartWith('2026-12-14T')
        ->and($cobrar['projeto'])->toBe(['chave' => 'cobrar_vencidos', 'rotulo' => 'Cobrança de vencidos'])
        ->and($repor['linha'])->toStartWith('O gerente vai criar o rascunho de compra')
        ->and($repor['projeto'])->toBe(['chave' => 'repor_estoque', 'rotulo' => 'Reposição de estoque'])
        ->and(trabNaPagina($p, (int) $t['parada']->id)['linha'])->toBe('Você parou esta tarefa.')
        ->and(trabNaPagina($p, (int) $t['feita']->id)['linha'])->toBe('Ninguém deve há mais de 90 dias: nada a cobrar.');
});

it('UC-MOTOR-212 · o detalhe mostra os passos com ✓ ✱ ○, a pergunta que espera o dono e só os cartões ainda a decidir', function () {
    $t = trabUmaDeCada();
    [$um, $dois] = trabCartoes($t['cobrar']);

    $cobrar = trabNaPagina(trabPagina(1, gerenteUsuario(7, true)), (int) $t['cobrar']->id);
    expect(array_column($cobrar['passos'], 'marca'))->toBe(['✓', '✓', '✱', '○'])
        ->and(array_column($cobrar['passos'], 'atual'))->toBe([false, false, true, false])
        ->and($cobrar['passos'][1]['resultado'])->toBe('2 cartões montados.')
        ->and($cobrar['passos'][1]['feito_em'])->toStartWith(Agenda::noFusoDoApp(trabAgora())->format('Y-m-d\\TH:i'))
        ->and($cobrar['passos'][3]['feito_em'])->toBeNull()
        ->and($cobrar['passos_feitos'])->toBe(2)
        ->and($cobrar['resumo'])->toBe('Você pediu na conversa: "cobra todos os vencidos acima de 30 dias". Agora espera você: '.$t['cobrar']->proxima_acao.'.')
        ->and($cobrar['espera_o_dono']['pergunta'])->toBe($t['cobrar']->proxima_acao)
        ->and($cobrar['espera_o_dono']['cartoes'])->toEqualCanonicalizing([$um, $dois])
        // Passo que espera cartões não se marca: decide-se nos cartões, em /forja/motor.
        ->and($cobrar['espera_o_dono']['pode_marcar_feito'])->toBeFalse();

    // Decidido um cartão, o detalhe só aponta o que ainda falta decidir.
    Tarefa::query()->whereKey($um)->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7]);
    app(TrabalhosDoGerente::class)->aposDecisao(1, [$um], trabAgora());
    $cobrar = trabNaPagina(trabPagina(1, gerenteUsuario(7, true)), (int) $t['cobrar']->id);
    expect($cobrar['espera_o_dono']['cartoes'])->toBe([$dois])
        ->and($cobrar['espera_o_dono']['pergunta'])->toContain('faltam 1 de 2');

    // Reposição no passo do dono: dá para marcar "Já fiz", sem cartão a decidir.
    Tarefa::query()->whereKey($t['repor']->origem_id)->update(['executada_em' => now(), 'execucao' => json_encode(['status' => 'rascunho_criado'])]);
    app(TrabalhosDoGerente::class)->avancarAbertos(1, trabAgora());
    $repor = trabNaPagina(trabPagina(1, gerenteUsuario(7, true)), (int) $t['repor']->id);
    expect(array_column($repor['passos'], 'marca'))->toBe(['✓', '✓', '✱', '○'])
        ->and($repor['passos'][0]['resultado'])->toBe('Você aprovou o cartão.')
        ->and($repor['passos'][2]['quem'])->toBe('dono')
        ->and($repor['resumo'])->toBe('Nasceu do cartão que você aprovou. Agora espera você: Conferir o rascunho em Compras e mandar o pedido ao fornecedor.')
        ->and($repor['espera_o_dono'])->toBe(['pergunta' => 'Conferir o rascunho em Compras e mandar o pedido ao fornecedor', 'cartoes' => [], 'pode_marcar_feito' => true]);

    // Parada pelo dono ou feita: nada espera o dono; a feita tem tudo ✓.
    $p = trabPagina(1, gerenteUsuario(7, true));
    $parada = trabNaPagina($p, (int) $t['parada']->id);
    $feita = trabNaPagina($p, (int) $t['feita']->id);
    expect($parada['espera_o_dono'])->toBeNull()
        ->and($parada['pode_retomar'])->toBeTrue()
        ->and($parada['resumo'])->toContain('Você parou esta tarefa: o gerente não mexe nela até você retomar.')
        ->and($feita['espera_o_dono'])->toBeNull()
        ->and(array_unique(array_column($feita['passos'], 'marca')))->toBe(['✓'])
        ->and($feita['resumo'])->toBe('Você pediu na conversa: "cobra todos os vencidos acima de 90 dias". Terminou: Ninguém deve há mais de 90 dias: nada a cobrar.');
});

it('UC-MOTOR-213 · o histórico sai do que a tarefa já guarda: criada, cada passo feito, quando passou a esperar o dono, parou ou terminou', function () {
    $t = trabUmaDeCada();
    $p = trabPagina(1, gerenteUsuario(7, true));

    $cobrar = array_column(trabNaPagina($p, (int) $t['cobrar']->id)['historico'], 'texto');
    expect($cobrar[0])->toBe('Passou a esperar você: '.$t['cobrar']->proxima_acao.'.')
        ->and($cobrar)->toContain('Montar um cartão de cobrança para cada cliente: 2 cartões montados.')
        ->and(end($cobrar))->toBe('Tarefa criada a partir do seu pedido na conversa.');

    // Um passo feito mais tarde fica no topo, com a data dele.
    $servico = app(TrabalhosDoGerente::class);
    Tarefa::query()->whereKey($t['repor']->origem_id)->update(['executada_em' => now(), 'execucao' => json_encode(['status' => 'rascunho_criado'])]);
    $servico->avancarAbertos(1, trabAgora()->addHour());
    $servico->marcarFeito(1, (int) $t['repor']->id, 7, trabAgora()->addHours(2));
    $repor = trabNaPagina(trabPagina(1, gerenteUsuario(7, true)), (int) $t['repor']->id)['historico'];
    expect($repor[0]['texto'])->toBe('Conferir o rascunho em Compras e mandar o pedido ao fornecedor: Feito por você.')
        ->and($repor[0]['quando'])->toStartWith(Agenda::noFusoDoApp(trabAgora()->addHours(2))->format('Y-m-d\\TH:i'))
        ->and(array_column($repor, 'texto'))->toContain('Criar o rascunho de compra: Rascunho criado em Compras.')
        ->and(end($repor)['texto'])->toBe('Tarefa criada a partir do cartão que você aprovou.');

    expect(trabNaPagina($p, (int) $t['parada']->id)['historico'][0]['texto'])->toBe('Você parou a tarefa.')
        ->and(trabNaPagina($p, (int) $t['feita']->id)['historico'][0]['texto'])->toBe('Tarefa concluída: Ninguém deve há mais de 90 dias: nada a cobrar.');
});

it('UC-MOTOR-214 · a página Tarefas é só do dono, da empresa da sessão; ?tarefa= abre o detalhe', function () {
    $t = trabUmaDeCada();

    // Quem não é dono: 403. Dono da empresa 2 não vê nenhuma tarefa da 1, nem pelo ?tarefa=.
    expect(fn () => trabPagina(1, gerenteUsuario(99, false)))->toThrow(HttpException::class);
    $outra = trabPagina(2, gerenteUsuario(8, true), ['tarefa' => (int) $t['cobrar']->id]);
    expect($outra['total'])->toBe(1)
        ->and(array_column($outra['secoes'][0]['tarefas'], 'id'))->toBe([(int) $t['outra']->id])
        ->and(trabNaPagina($outra, (int) $t['cobrar']->id))->toBeNull()
        ->and(trabNaPagina(trabPagina(1, gerenteUsuario(7, true)), (int) $t['outra']->id))->toBeNull();

    expect(trabPagina(1, gerenteUsuario(7, true), ['tarefa' => (int) $t['repor']->id])['abrir'])->toBe((int) $t['repor']->id);

    // A rota existe no grupo do motor, com login, e aponta para o controller do gerente.
    $rota = Route::getRoutes()->getByName('forja.motor.gerente.tarefas');
    expect($rota)->not->toBeNull()
        ->and($rota->uri())->toBe('forja/motor/tarefas')
        ->and($rota->methods())->toContain('GET')
        ->and($rota->getActionName())->toBe(GerenteController::class.'@tarefas')
        ->and($rota->gatherMiddleware())->toContain('auth');
});
