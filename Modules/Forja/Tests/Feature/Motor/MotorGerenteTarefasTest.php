<?php

declare(strict_types=1);

use App\Contracts\Motor\ConversaDoMotor;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Http\Controllers\Motor\GerenteController;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaDoMotorParaJana;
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
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-190 a 194).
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
        ->and($t->passos[2]['resultado'])->toBe('1 aprovado, 1 recusado, 0 parqueados.');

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
    $cartao = gerenteCartao(1, 'repor_estoque', 'Repor estoque: 1 item abaixo do mínimo, [valor] em vendas em risco', [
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

    // Pela Jana (contrato do núcleo): pedido ao gerente é atendido; "cobra o João" segue barrado.
    $jana = app(ConversaDoMotorParaJana::class);
    expect($jana)->toBeInstanceOf(ConversaDoMotor::class);
    $r = $jana->perguntar(1, 7, 'cobra todos os vencidos acima de 30 dias');
    expect($r['atendida'])->toBeTrue()
        ->and($r['resposta'])->toContain('Agora é com você')
        ->and(Trabalho::query()->where('business_id', 1)->count())->toBe(1)
        ->and($jana->perguntar(1, 7, 'cobra a Gráfica Alfa')['atendida'])->toBeFalse();
});
