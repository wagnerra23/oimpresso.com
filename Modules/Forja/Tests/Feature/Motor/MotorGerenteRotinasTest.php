<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Rotina;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Http\Controllers\Motor\GerenteController;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Gerente\RodadaDoGerente;
use Modules\Forja\Services\Motor\Gerente\RotinasDoDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * Lembretes, rotinas e vigias criados pelo dono na conversa (US-FORJA-014, onda B).
 *
 * - Lembrete: uma vez, na hora de Brasília. Rotina: repete, com a descrição legível. Vigia:
 *   condição sobre as fontes do motor, que só avisa quando MUDA para verdadeira.
 * - Disparo pela rodada do gerente (agendador de 15 em 15 min): o aviso vira tarefa "precisa de
 *   você" na tela e uma mensagem no WhatsApp do dono pelo canal de aviso que já existe. O canal é
 *   FALSO aqui: nenhuma mensagem sai.
 * - Só o dono cria, pausa e apaga; cada empresa só vê e dispara o que é dela.
 *
 * Duas empresas (1 e 2, nunca a 4). Donos: 7 na empresa 1 e 8 na 2. Só roda no sqlite :memory:
 * (tabelas de origem sintéticas). Relógio inicial: segunda, 14/12/2026, 10h em Brasília.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-196 a 199).
 *
 * @covers-us US-FORJA-014
 */
function rotEm(string $quando): CarbonImmutable
{
    return CarbonImmutable::parse($quando, 'America/Sao_Paulo');
}

/** @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>} */
function rotPedir(int $biz, ?int $userId, string $frase): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ConversaComDono::class)->responder($biz, $frase, null, $userId, true));
}

/** Rodada do gerente na hora pedida (o relógio do teste vai junto). */
function rotRodar(int $biz, string $quando): array
{
    Carbon::setTestNow(rotEm($quando));

    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(RodadaDoGerente::class)->rodar($biz, rotEm($quando)));
}

/** "Avisos no meu WhatsApp" ligado na empresa e o canal falso no lugar do WhatsApp. */
function rotCelularLigado(int $biz): object
{
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '07:30']);
    $canal = gerenteCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);

    return $canal;
}

/** @return list<Trabalho> avisos do gerente da empresa, do mais velho ao mais novo */
function rotAvisos(int $biz): array
{
    return Trabalho::query()->where('business_id', $biz)->where('tipo', 'aviso')->orderBy('id')->get()->all();
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(rotEm('2026-12-14 10:00'));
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

it('UC-MOTOR-196 · "me lembra sexta de ligar pro fornecedor" dispara na sexta às 9h, uma vez, na tela e no WhatsApp do dono', function () {
    $canal = rotCelularLigado(1);

    $r = rotPedir(1, 7, 'me lembra sexta de ligar pro fornecedor');
    $lembrete = Rotina::query()->where('business_id', 1)->sole();
    expect($r['resposta'])->toStartWith('Combinado: sexta, 18/12 às 9h eu te lembro de ligar pro fornecedor.')
        ->and($r['resposta'])->toContain('Escolhi a hora porque você não disse.')
        ->and($r['fontes'])->toBe([['tipo' => 'rotina', 'id' => (int) $lembrete->id]])
        ->and($lembrete->tipo)->toBe(Rotina::LEMBRETE)
        ->and($lembrete->user_id)->toBe(7)
        ->and(CarbonImmutable::parse((string) $lembrete->proximo_em)->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-18 09:00');

    // Antes da hora, nada.
    rotRodar(1, '2026-12-18 08:45');
    expect(rotAvisos(1))->toBe([])->and($canal->chamadas)->toBe([]);

    // Na hora: vira tarefa "precisa de você" e uma mensagem só para o dono.
    rotRodar(1, '2026-12-18 09:00');
    $avisos = rotAvisos(1);
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]->titulo)->toBe('Lembrete: ligar pro fornecedor')
        ->and($avisos[0]->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and($avisos[0]->proxima_acao)->toBe('Ligar pro fornecedor')
        ->and($lembrete->fresh()->estado)->toBe(Rotina::CONCLUIDA)
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['user_id'])->toBe(7)
        ->and($canal->chamadas[0]['texto'])->toContain('Lembrete: ligar pro fornecedor');

    // Não repete.
    rotRodar(1, '2026-12-18 09:15');
    rotRodar(1, '2026-12-19 09:00');
    expect(rotAvisos(1))->toHaveCount(1)->and($canal->chamadas)->toHaveCount(1);

    // O dono diz que ligou.
    app(TrabalhosDoGerente::class)->marcarFeito(1, (int) $avisos[0]->id, 7, rotEm('2026-12-19 10:00'));
    expect($avisos[0]->fresh()->estado)->toBe(Trabalho::FEITO);
});

it('UC-MOTOR-196 · motor desligado na empresa: nada dispara; sem "Avisos no meu WhatsApp", só a tela avisa', function () {
    rotPedir(1, 7, 'me lembra amanhã às 14h de mandar o orçamento');
    Politica::query()->updateOrCreate(['business_id' => 1], ['ligado' => false]);
    $canal = gerenteCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);

    expect(rotRodar(1, '2026-12-15 14:00')['status'])->toBe('motor_desligado')
        ->and(rotAvisos(1))->toBe([]);

    Politica::query()->where('business_id', 1)->update(['ligado' => true, 'resumo_whatsapp' => false]);
    $r = rotRodar(1, '2026-12-15 14:15');
    expect($r['avisos'])->toBe(1)
        ->and($r['celular'])->toBe('desligado_empresa')
        ->and(rotAvisos(1))->toHaveCount(1)
        ->and($canal->chamadas)->toBe([]);
});

it('UC-MOTOR-197 · "todo dia 5 me mostra quem está devendo" repete todo mês, com a resposta do dia; pausar, retomar e apagar', function () {
    rotCelularLigado(1);
    gerenteTitulo(1, gerenteCliente(1, 'Gráfica Alfa'), 900, 20, '2027-01-05');

    $r = rotPedir(1, 7, 'todo dia 5 me mostra quem está devendo');
    $rotina = Rotina::query()->where('business_id', 1)->sole();
    expect($r['resposta'])->toStartWith('Combinado: todo dia 5 às 8h eu te mostro quem está devendo.')
        ->and($rotina->descricao)->toBe('todo dia 5 às 8h')
        ->and($rotina->pergunta)->toBe('quem está devendo');

    rotRodar(1, '2027-01-05 08:00');
    $aviso = rotAvisos(1)[0];
    expect($aviso->passos[0]['resultado'])->toContain('Gráfica Alfa')
        ->and($aviso->proxima_acao)->toBe('Ver quem está devendo')
        ->and(CarbonImmutable::parse((string) $rotina->fresh()->proximo_em)->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2027-02-05 08:00');

    // Pausada, a hora passa sem aviso; retomada, conta de novo a partir de agora.
    $servico = app(RotinasDoDono::class);
    expect($servico->pausar(1, (int) $rotina->id)['ok'])->toBeTrue();
    rotRodar(1, '2027-02-05 08:00');
    expect(rotAvisos(1))->toHaveCount(1);
    expect($servico->retomar(1, (int) $rotina->id, rotEm('2027-02-05 09:00'))['ok'])->toBeTrue()
        ->and(CarbonImmutable::parse((string) $rotina->fresh()->proximo_em)->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2027-03-05 08:00');

    expect($servico->apagar(1, (int) $rotina->id)['ok'])->toBeTrue()
        ->and(Rotina::query()->where('business_id', 1)->count())->toBe(0);
});

it('UC-MOTOR-197 · rotina diária: o aviso de hoje fecha o de ontem que ninguém marcou; pedido repetido não duplica', function () {
    rotPedir(1, 7, 'todo dia às 18h me lembra de fechar o caixa');
    expect(rotPedir(1, 7, 'todo dia às 18h me lembra de fechar o caixa')['resposta'])->toContain('Já tenho esse aviso')
        ->and(Rotina::query()->where('business_id', 1)->count())->toBe(1);

    rotRodar(1, '2026-12-14 18:00');
    rotRodar(1, '2026-12-15 18:00');

    [$ontem, $hoje] = rotAvisos(1);
    expect($ontem->estado)->toBe(Trabalho::FEITO)
        ->and($ontem->resultado)->toBe('Veio um aviso novo desta rotina.')
        ->and($hoje->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and($hoje->proxima_acao)->toBe('Fechar o caixa');
});

it('UC-MOTOR-198 · "avisa se a lona baixar de 10 rolos" só avisa quando a condição muda, e rearma quando volta ao normal', function () {
    $canal = rotCelularLigado(1);
    $lona = gerenteProduto(1, 'Lona 3m', 14);

    $r = rotPedir(1, 7, 'avisa se a lona baixar de 10 rolos');
    $vigia = Rotina::query()->where('business_id', 1)->sole();
    expect($r['resposta'])->toContain('quando Lona 3m ficar abaixo de 10 rolos')
        ->and($r['resposta'])->toContain('Agora: 14 rolos.')
        ->and($vigia->estado)->toBe(Rotina::ATIVA)
        ->and($vigia->condicao['alvo_id'])->toBe($lona['produto'])
        ->and($vigia->vigia_ativo)->toBeFalse();

    rotRodar(1, '2026-12-14 10:15');
    expect(rotAvisos(1))->toBe([]);

    gerenteSaldo($lona['vld'], 8);
    rotRodar(1, '2026-12-14 10:30');
    expect(rotAvisos(1))->toHaveCount(1)
        ->and(rotAvisos(1)[0]->passos[0]['resultado'])->toContain('Agora: 8 rolos.')
        ->and(rotAvisos(1)[0]->proxima_acao)->toBe('Ver o estoque de Lona 3m')
        ->and($canal->chamadas)->toHaveCount(1);

    // Continua baixo: não repete.
    gerenteSaldo($lona['vld'], 7);
    rotRodar(1, '2026-12-14 10:45');
    rotRodar(1, '2026-12-14 11:00');
    expect(rotAvisos(1))->toHaveCount(1)->and($canal->chamadas)->toHaveCount(1);

    // Voltou ao normal: rearma em silêncio. Baixou de novo: avisa de novo.
    gerenteSaldo($lona['vld'], 12);
    rotRodar(1, '2026-12-14 11:15');
    expect(rotAvisos(1))->toHaveCount(1)->and($vigia->fresh()->vigia_ativo)->toBeFalse();
    gerenteSaldo($lona['vld'], 5);
    rotRodar(1, '2026-12-14 11:30');
    expect(rotAvisos(1))->toHaveCount(2)->and($canal->chamadas)->toHaveCount(2);

    // Fora da janela do dia (7h às 22h), o vigia nem mede.
    gerenteSaldo($lona['vld'], 20);
    rotRodar(1, '2026-12-14 23:00');
    expect($vigia->fresh()->vigia_ativo)->toBeTrue();
});

it('UC-MOTOR-198 · nome com mais de um produto: o vigia espera o dono escolher no cartão; nome que não existe não cria nada', function () {
    gerenteProduto(1, 'Lona 3m', 14);
    $cinco = gerenteProduto(1, 'Lona 5m', 6);
    gerenteProduto(2, 'Lona da Outra', 1);

    $r = rotPedir(1, 7, 'avisa se a lona baixar de 10');
    $vigia = Rotina::query()->where('business_id', 1)->sole();
    expect($r['resposta'])->toContain('Achei 2 produtos com esse nome: Lona 3m; Lona 5m.')
        ->and($vigia->estado)->toBe(Rotina::CONFIRMAR)
        ->and(collect($vigia->candidatos)->pluck('nome')->all())->toBe(['Lona 3m', 'Lona 5m']);

    // Esperando escolha, não mede nem avisa.
    rotRodar(1, '2026-12-14 10:15');
    expect(rotAvisos(1))->toBe([]);

    $controller = app(GerenteController::class);
    $servico = app(RotinasDoDono::class);
    $controller->rotinaConfirmar(gerenteRequest(1, gerenteUsuario(7, true), ['escolha' => 999999]), (int) $vigia->id, $servico);
    expect($vigia->fresh()->estado)->toBe(Rotina::CONFIRMAR);

    $controller->rotinaConfirmar(gerenteRequest(1, gerenteUsuario(7, true), ['escolha' => $cinco['produto']]), (int) $vigia->id, $servico);
    $vigia->refresh();
    expect($vigia->estado)->toBe(Rotina::ATIVA)
        ->and($vigia->descricao)->toBe('Quando Lona 5m ficar abaixo de 10')
        ->and($vigia->vigia_ativo)->toBeTrue(); // já está abaixo: o dono soube na hora, não vira aviso

    rotRodar(1, '2026-12-14 10:30');
    expect(rotAvisos(1))->toBe([]);

    $nada = rotPedir(1, 7, 'avisa se o papel couché zerar');
    expect($nada['resposta'])->toContain('Não achei produto com controle de estoque chamado “papel couché”')
        ->and(Rotina::query()->where('business_id', 1)->count())->toBe(1);
});

it('UC-MOTOR-198 · vigia de cliente: avisa quando o cliente fica com conta vencida', function () {
    $joao = gerenteCliente(1, 'João Silva');
    rotPedir(1, 7, 'avisa se o João Silva atrasar');
    $vigia = Rotina::query()->where('business_id', 1)->sole();
    expect($vigia->descricao)->toBe('Quando João Silva tiver conta vencida')
        ->and($vigia->vigia_ativo)->toBeFalse();

    gerenteTitulo(1, $joao, 300, 3, '2026-12-14');
    rotRodar(1, '2026-12-14 10:15');

    expect(rotAvisos(1))->toHaveCount(1)
        ->and(rotAvisos(1)[0]->proxima_acao)->toBe('Ver a conta vencida de João Silva');
});

it('UC-MOTOR-199 · cada empresa só vê e dispara o que é dela, e só o dono cria, pausa e apaga', function () {
    rotPedir(1, 7, 'me lembra amanhã às 14h de mandar o orçamento');
    rotPedir(2, 8, 'me lembra amanhã às 14h de pagar o aluguel');
    $da1 = Rotina::query()->where('business_id', 1)->sole();
    $da2 = Rotina::query()->where('business_id', 2)->sole();
    $servico = app(RotinasDoDono::class);

    expect(collect($servico->lista(1, rotEm('2026-12-14 10:00')))->pluck('id')->all())->toBe([(int) $da1->id])
        ->and(collect($servico->lista(2, rotEm('2026-12-14 10:00')))->pluck('texto')->all())->toBe(['pagar o aluguel']);

    // A rodada da empresa 2 dispara só o lembrete da 2.
    rotRodar(2, '2026-12-15 14:00');
    expect(rotAvisos(2))->toHaveCount(1)
        ->and(rotAvisos(1))->toBe([])
        ->and($da1->fresh()->estado)->toBe(Rotina::ATIVA);

    // Quem não é dono não cria; o dono da 2 não cria na 1.
    expect(rotPedir(1, 99, 'me lembra sexta de ligar pro contador')['resposta'])->toContain('Só o dono')
        ->and(rotPedir(1, 8, 'avisa se a lona baixar de 10 rolos')['resposta'])->toContain('Só o dono')
        ->and(Rotina::query()->where('business_id', 1)->count())->toBe(1);

    // Quem não é dono não pausa (403); o dono da 2 não acha a rotina da 1.
    $controller = app(GerenteController::class);
    expect(fn () => $controller->rotinaPausar(gerenteRequest(1, gerenteUsuario(99, false)), (int) $da1->id, $servico))->toThrow(HttpException::class);
    $controller->rotinaApagar(gerenteRequest(2, gerenteUsuario(8, true)), (int) $da1->id, $servico);
    expect($da1->fresh())->not->toBeNull();

    $controller->rotinaPausar(gerenteRequest(1, gerenteUsuario(7, true)), (int) $da1->id, $servico);
    expect($da1->fresh()->estado)->toBe(Rotina::PAUSADA);
    $controller->rotinaApagar(gerenteRequest(1, gerenteUsuario(7, true)), (int) $da1->id, $servico);
    expect(Rotina::query()->where('business_id', 1)->count())->toBe(0)
        ->and(Rotina::query()->where('business_id', 2)->count())->toBe(1);
});

it('UC-MOTOR-199 · limite de lembretes, rotinas e vigias por empresa', function () {
    config(['projectmgmt.motor.gerente_max_rotinas' => 1]);
    rotPedir(1, 7, 'me lembra sexta de ligar pro fornecedor');

    expect(rotPedir(1, 7, 'me lembra amanhã de mandar o orçamento')['resposta'])->toContain('Você já tem 1')
        ->and(Rotina::query()->where('business_id', 1)->count())->toBe(1)
        // A empresa 2 tem o próprio limite.
        ->and(rotPedir(2, 8, 'me lembra amanhã de mandar o orçamento')['resposta'])->toStartWith('Combinado');
});
