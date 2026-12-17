<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Http\Controllers\Motor\GerenteController;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongos;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * Ao vivo, orientar e assumir uma tarefa do gerente (tela única da Jana, detalhe da tarefa em "Com a Jana").
 * Orientar acrescenta "Você orientou: …" nos passos, antes do que falta; assumir passa os passos
 * que faltam para o dono e o gerente para de tocar a tarefa até ele devolver. Nada é enviado.
 *
 * Duas empresas (1 e 2, nunca a 4). Donos: 7 na empresa 1 e 8 na 2. Só roda no sqlite :memory:
 * (tabelas de origem sintéticas). Casos em Resources/js/Pages/Forja/Motor/Index.casos.md
 * (UC-MOTOR-470 a 473).
 *
 * @covers-us US-FORJA-014
 */
function oaAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo');
}

/** Reposição aprovada com o rascunho ainda por sair: a tarefa está com o gerente (passo "rascunho"). */
function oaReposicao(int $biz = 1): array
{
    $lona = gerenteProduto($biz, 'Lona 3m', 2, 10);
    $cartao = gerenteCartao($biz, 'repor_estoque', 'Repor estoque: lona', [
        'explicacao' => ['itens' => [['vld_id' => $lona['vld']]]], 'status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7,
    ]);

    return [$cartao, app(TrabalhosDoGerente::class)->doCartaoAprovado($cartao, oaAgora())];
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(oaAgora());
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

it('UC-MOTOR-470 · a orientação do dono entra nos passos, antes do que falta, e a tarefa segue com o gerente', function () {
    [$cartao, $t] = oaReposicao();
    $servico = app(TrabalhosDoGerente::class);
    $controller = app(GerenteController::class);
    expect($t->estado)->toBe(Trabalho::TRABALHANDO)
        ->and($t->passos[1]['chave'])->toBe('rascunho')
        ->and($servico->paraTela($t)['pode_orientar'])->toBeTrue();

    $controller->trabalhoOrientar(gerenteRequest(1, gerenteUsuario(7, true), ['texto' => '  inclua   a tinta azul ']), (int) $t->id, $servico);

    $t->refresh();
    expect($t->passos)->toHaveCount(5)
        ->and($t->passos[1]['texto'])->toBe('Você orientou: inclua a tinta azul')
        ->and($t->passos[1]['quem'])->toBe('dono')
        ->and($t->passos[1]['estado'])->toBe('feito')
        ->and($t->passos[2]['chave'])->toBe('rascunho')
        ->and($t->estado)->toBe(Trabalho::TRABALHANDO)
        ->and($t->resultado)->toBeNull()
        ->and(Tarefa::query()->where('business_id', 1)->count())->toBe(1);

    // A receita continua achando o passo dela: o rascunho saiu, agora é com o dono conferir.
    $cartao->forceFill(['executada_em' => now(), 'execucao' => ['status' => 'rascunho_criado']])->save();
    $servico->avancarAbertos(1, oaAgora());
    expect($t->fresh()->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and($t->fresh()->proxima_acao)->toBe('Conferir o rascunho em Compras e mandar o pedido ao fornecedor');

    // Sem texto não grava; texto longo é recusado pela tela.
    expect($servico->orientar(1, (int) $t->id, '   ', oaAgora())['ok'])->toBeFalse()
        ->and(fn () => $controller->trabalhoOrientar(gerenteRequest(1, gerenteUsuario(7, true), ['texto' => str_repeat('a', 301)]), (int) $t->id, $servico))->toThrow(ValidationException::class)
        ->and($t->fresh()->passos)->toHaveCount(5);
});

it('UC-MOTOR-471 · assumida, a tarefa fica com o dono e o gerente não toca; devolvida, cada passo volta a quem fazia', function () {
    [$cartao, $t] = oaReposicao();
    $servico = app(TrabalhosDoGerente::class);
    $controller = app(GerenteController::class);

    $controller->trabalhoAssumir(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, $servico);

    $t->refresh();
    $tela = $servico->paraTela($t);
    expect($t->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and(collect($t->passos)->where('estado', '!=', 'feito')->pluck('quem')->unique()->all())->toBe(['dono'])
        ->and($tela['pode_marcar_feito'])->toBeTrue()
        ->and($tela['pode_assumir'])->toBeFalse()
        ->and($tela['pode_devolver'])->toBeTrue()
        ->and($servico->assumir(1, (int) $t->id, 7, oaAgora())['ok'])->toBeFalse();

    // O rascunho saiu, mas a tarefa é do dono agora: a rodada não anda com ela.
    $cartao->forceFill(['executada_em' => now(), 'execucao' => ['status' => 'rascunho_criado']])->save();
    $servico->avancarAbertos(1, oaAgora());
    expect($t->fresh()->passos[1]['estado'])->toBe('a_fazer')
        ->and($t->fresh()->estado)->toBe(Trabalho::PRECISA_DE_VOCE);

    // O dono faz o passo que era do gerente.
    $controller->trabalhoFeito(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, $servico);
    expect($t->fresh()->passos[1]['resultado'])->toBe('Feito por você.')
        ->and($t->fresh()->passos[2]['quem'])->toBe('dono');

    $controller->trabalhoDevolver(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, $servico);
    $t->refresh();
    expect($t->passos[2]['quem'])->toBe('dono')
        ->and($t->passos[3]['quem'])->toBe('gerente')
        ->and(collect($t->passos)->every(fn (array $p) => ! array_key_exists('quem_antes', $p)))->toBeTrue()
        ->and($servico->paraTela($t)['pode_devolver'])->toBeFalse()
        ->and($servico->paraTela($t)['pode_assumir'])->toBeTrue()
        ->and($servico->devolver(1, (int) $t->id, oaAgora())['ok'])->toBeFalse();
});

it('UC-MOTOR-472 · só o dono, só na empresa dele, só em tarefa aberta; trabalho longo não aceita', function () {
    [, $t] = oaReposicao();
    $servico = app(TrabalhosDoGerente::class);
    $controller = app(GerenteController::class);
    $antes = $t->passos;

    // Quem não é dono: 403. Dono da outra empresa: a tarefa não existe para ele.
    expect(fn () => $controller->trabalhoAssumir(gerenteRequest(1, gerenteUsuario(99, false)), (int) $t->id, $servico))->toThrow(HttpException::class)
        ->and(fn () => $controller->trabalhoOrientar(gerenteRequest(1, gerenteUsuario(99, false), ['texto' => 'x']), (int) $t->id, $servico))->toThrow(HttpException::class);
    $controller->trabalhoAssumir(gerenteRequest(2, gerenteUsuario(8, true)), (int) $t->id, $servico);
    $controller->trabalhoOrientar(gerenteRequest(2, gerenteUsuario(8, true), ['texto' => 'de fora']), (int) $t->id, $servico);
    expect($t->fresh()->passos)->toBe($antes)
        ->and(TrabalhosDoGerente::assumidoPeloDono($t->fresh()))->toBeFalse();

    // Parada pelo dono: orienta, mas não assume (retoma primeiro).
    $servico->parar(1, (int) $t->id, 7, oaAgora());
    expect($servico->assumir(1, (int) $t->id, 7, oaAgora())['ok'])->toBeFalse()
        ->and($servico->paraTela($t->fresh())['pode_assumir'])->toBeFalse()
        ->and($servico->orientar(1, (int) $t->id, 'espera o fornecedor', oaAgora())['ok'])->toBeTrue()
        ->and($t->fresh()->estado)->toBe(Trabalho::PARADO);

    // Feita: nada.
    $feita = Trabalho::query()->create([
        'business_id' => 1, 'user_id' => 7, 'chave' => 'conversa:feita', 'origem' => Trabalho::ORIGEM_CONVERSA, 'tipo' => 'cobrar_vencidos',
        'titulo' => 'Feita', 'estado' => Trabalho::FEITO, 'resultado' => 'Feito.', 'proxima_acao' => '', 'passos' => [], 'concluido_em' => now(),
    ]);
    expect($servico->orientar(1, (int) $feita->id, 'x', oaAgora())['ok'])->toBeFalse()
        ->and($servico->assumir(1, (int) $feita->id, 7, oaAgora())['ok'])->toBeFalse();

    // Trabalho longo: o job regrava os passos, a orientação se perderia.
    $longo = Trabalho::query()->create([
        'business_id' => 1, 'user_id' => 7, 'chave' => 'longo:1', 'origem' => Trabalho::ORIGEM_CONVERSA, 'tipo' => TrabalhoLongoReceita::TIPO,
        'titulo' => 'Levantar clientes parados', 'estado' => Trabalho::TRABALHANDO, 'proxima_acao' => '', 'passos' => [],
    ]);
    expect($servico->orientar(1, (int) $longo->id, 'x', oaAgora())['ok'])->toBeFalse()
        ->and($servico->assumir(1, (int) $longo->id, 7, oaAgora())['ok'])->toBeFalse()
        ->and($longo->fresh()->passos)->toBe([]);
});

it('UC-MOTOR-470 · orientar a cobrança enquanto ela acompanha os pagamentos não reinicia o prazo', function () {
    $hoje = '2026-12-14';
    gerenteTitulo(1, gerenteCliente(1, 'Gráfica Alfa'), 900, 45, $hoje);
    gerenteTitulo(1, gerenteCliente(1, 'Loja Beta'), 300, 40, $hoje);
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(ConversaComDono::class)->responder(1, 'cobra todos os vencidos acima de 30 dias', null, 7, true));
    $t = Trabalho::query()->where('business_id', 1)->sole();
    $servico = app(TrabalhosDoGerente::class);
    $ids = collect($t->passos)->firstWhere('chave', 'aprovar')['cartoes'];
    Tarefa::query()->whereKey($ids[0])->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7]);
    Tarefa::query()->whereKey($ids[1])->update(['status' => Tarefa::RECUSADA, 'decidida_em' => now(), 'decidida_por' => 7, 'motivo' => 'já falei']);
    $servico->aposDecisao(1, $ids, oaAgora());
    expect(collect($t->fresh()->passos)->firstWhere('chave', 'acompanhar')['estado'])->not->toBe('feito');

    // 14 dias depois do sim (o prazo), o dono orienta; o prazo conta do sim, não da orientação.
    $depois = oaAgora()->addDays(14);
    Carbon::setTestNow($depois);
    expect($servico->orientar(1, (int) $t->id, 'liga para a Alfa antes', $depois)['ok'])->toBeTrue();
    $servico->avancarAbertos(1, $depois);

    $t->refresh();
    expect($t->estado)->toBe(Trabalho::FEITO)
        ->and($t->resultado)->toBe('0 de 1 já pagaram em 14 dias.');
});

it('UC-MOTOR-473 · ao vivo: o detalhe mostra a última leitura do trabalho longo, com a linha de agora só enquanto ele trabalha', function () {
    $coleta = fn (string $passo, array $linhas) => ['ferramenta' => 'clientes_parados', 'argumentos' => [], 'passo' => $passo, 'resumo' => 'x', 'colunas' => ['Cliente', 'Última compra', 'Pedidos'], 'linhas' => $linhas, 'chaves' => [], 'de_onde' => 'Vendas'];
    $longo = Trabalho::query()->create([
        'business_id' => 1, 'user_id' => 7, 'chave' => 'longo:vivo', 'origem' => Trabalho::ORIGEM_CONVERSA, 'tipo' => TrabalhoLongoReceita::TIPO,
        'titulo' => 'Clientes sem comprar há mais de 90 dias', 'estado' => Trabalho::TRABALHANDO, 'proxima_acao' => '', 'passos' => [],
        'dados' => ['coletas' => [
            $coleta('Levantar as vendas do ano', [['Antiga', '01/01/2026', '1']]),
            $coleta('Levantar os clientes sem comprar há mais de 90 dias', [
                ['Farmácia Vida', '12/03/2026', '4'], ['Academia Força', '', '2'], ['Pet Amigo', '03/05/2026', '7'], ['Quarta linha', '01/06/2026', '1'],
            ]),
        ]],
    ]);

    $vivo = app(TrabalhosDoGerente::class)->paraTela($longo)['trabalho_longo']['ao_vivo'];
    expect($vivo)->toBe([
        'onde'   => 'Levantar os clientes sem comprar há mais de 90 dias',
        'linhas' => [['Farmácia Vida', '12/03/2026 · 4'], ['Academia Força', '2'], ['Pet Amigo', '03/05/2026 · 7']],
        'lendo'  => true,
    ])->and(app(TrabalhosDoGerente::class)->lista(2, oaAgora()))->toBe([]);

    // Parada pelo dono: a janela fica, sem a linha de agora.
    app(TrabalhosDoGerente::class)->parar(1, (int) $longo->id, 7, oaAgora());
    expect(TrabalhosLongos::aoVivo($longo->fresh())['lendo'])->toBeFalse();

    // Sem leitura ainda, ou feita: nada ao vivo. Tarefa que não é trabalho longo não tem a janela.
    $longo->forceFill(['dados' => ['parado_pelo_dono' => 7]])->save();
    expect(TrabalhosLongos::aoVivo($longo->fresh()))->toBeNull();
    $longo->forceFill(['estado' => Trabalho::FEITO, 'dados' => ['coletas' => [$coleta('x', [['a', 'b']])]]])->save();
    expect(TrabalhosLongos::aoVivo($longo->fresh()))->toBeNull();
    [, $repor] = oaReposicao();
    expect(app(TrabalhosDoGerente::class)->paraTela($repor)['trabalho_longo'])->toBeNull();
});
