<?php

declare(strict_types=1);

// @covers-us US-COPI-141 — tool use READ-ONLY no chat: contrato de que o
// ChatCopilotoAgent declara as 5 tools do BriefDiarioAgent com o business_id
// vindo da conversa (Tier 0 mecânico), que a flag OFF mantém o pipeline
// byte-idêntico ao legado, e que o prompt nunca promete ferramenta que o SDK
// não mandou.
// @covers-uc UC-MOTOR-179 — a Jana pergunta ao motor de decisão da Forja, só leitura e só para o
// dono (contrato App\Contracts\Motor\ConversaDoMotor + MotorPerguntarChatTool).
// @covers-us US-COPI-142 — o flip da flag: o caso "flag ON → 5 tools" é
// exatamente o comportamento que o flip ativa em prod (a flag OFF↔ON é o único
// grau de liberdade do flip). O smoke real prod/homolog fecha o resto do DoD.

use App\Contracts\Motor\ConversaDoMotor;
use App\Contracts\Motor\Nulo\SemConversaDoMotor;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Tools\Request as ToolRequest;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaDoMotorParaJana;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Ai\Tools\BriefDiario\VendasPeriodoTool;
use Modules\Jana\Ai\Tools\Motor\MotorPerguntarChatTool;
use Modules\Jana\Entities\Conversa;

uses(Tests\TestCase::class);

/**
 * R-COPI-141 — GUARD tests pro tool use READ-ONLY no chat (US-COPI-141, ADR 0141).
 *
 * O que estes testes defendem (contrato, não implementação):
 *  001. Flag OFF (default) → zero tools. O SDK omite a chave `tools` do request
 *       (BuildsTextRequests: `if (filled($tools))`) → pipeline byte-idêntico ao
 *       legado. É a promessa da ADR 0245 ("prod espera") virada teste.
 *  002. Flag ON + conversa com business → as 5 tools READ-ONLY do BriefDiarioAgent.
 *  003. Tier 0 FIAÇÃO — a tool recebe o business_id DA CONVERSA, não outro.
 *       (Que a tool respeita o próprio businessId já é provado por
 *       R-COPI-202-003; aqui o contrato é o repasse.)
 *  004. Tier 0 FAIL-SAFE — conversa sem business_id → zero tools. Sem tenant
 *       provado não existe consulta: tool com tenant chutado é vazamento.
 *  005. O prompt não promete ferramenta que o SDK não mandou (anti-mentira).
 *
 * Sem schema/DB de propósito: `tools()` é função pura de (flag, conversa). Os
 * testes que precisam de dado real vivem em BriefDiarioAgentTest.
 *
 * @see memory/decisions/0141-agents-tool-use-pattern-claude-code.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0245-jana-advisor-modo-consultor-clarify.md (flag env-driven)
 */

/** ADR 0101 — biz=1 (dogfooding), NUNCA biz=4 (ROTA LIVRE, cliente real). */
const R_COPI_141_BIZ = 1;

const R_COPI_141_BIZ_ALHEIO = 99;

function chatAgentComBusiness(?int $businessId): ChatCopilotoAgent
{
    return new ChatCopilotoAgent(new Conversa(['business_id' => $businessId]));
}

it('R-COPI-141-001 — flag OFF (default) → zero tools, pipeline idêntico ao legado', function () {
    // Não seta a flag: exercita o DEFAULT de verdade, que é o que roda em prod.
    $tools = iterator_to_array(chatAgentComBusiness(R_COPI_141_BIZ)->tools(), false);

    expect($tools)->toBe([]);
});

it('R-COPI-141-002 — flag ON → declara as 5 tools READ-ONLY', function () {
    config()->set('copiloto.chat_tools.enabled', true);

    $tools = iterator_to_array(chatAgentComBusiness(R_COPI_141_BIZ)->tools(), false);

    expect($tools)->toHaveCount(5)
        ->and(array_map(fn ($t) => class_basename($t), $tools))
        ->toEqualCanonicalizing([
            'VendasPeriodoTool',
            'InadimplenciaTool',
            'TicketsTopTool',
            'NfeStatusTool',
            'OportunidadesTool',
        ]);
});

it('R-COPI-141-003 — Tier 0: a tool recebe o business_id DA CONVERSA', function () {
    config()->set('copiloto.chat_tools.enabled', true);

    $tools = iterator_to_array(chatAgentComBusiness(R_COPI_141_BIZ)->tools(), false);

    // Reflection porque o businessId é readonly private de propósito (ADR 0141 —
    // o LLM não tem como injetar business). O contrato aqui é o REPASSE: se
    // alguém trocar a fonte por auth()/session()/param do LLM, isto quebra.
    foreach ($tools as $tool) {
        $prop = new ReflectionProperty($tool, 'businessId');
        $prop->setAccessible(true);

        expect($prop->getValue($tool))
            ->toBe(R_COPI_141_BIZ, class_basename($tool) . ' recebeu business errado');
    }
});

it('R-COPI-141-003b — Tier 0: conversa de outro business gera tool daquele business, nunca vazamento cruzado', function () {
    config()->set('copiloto.chat_tools.enabled', true);

    $tools = iterator_to_array(chatAgentComBusiness(R_COPI_141_BIZ_ALHEIO)->tools(), false);

    $prop = new ReflectionProperty($tools[0], 'businessId');
    $prop->setAccessible(true);

    expect($tools[0])->toBeInstanceOf(VendasPeriodoTool::class)
        ->and($prop->getValue($tools[0]))->toBe(R_COPI_141_BIZ_ALHEIO)
        ->and($prop->getValue($tools[0]))->not->toBe(R_COPI_141_BIZ);
});

it('R-COPI-141-004 — Tier 0 fail-safe: conversa sem business_id → zero tools', function () {
    config()->set('copiloto.chat_tools.enabled', true);

    $tools = iterator_to_array(chatAgentComBusiness(null)->tools(), false);

    // Sem tenant provado é melhor a Jana não consultar nada do que consultar
    // o business errado.
    expect($tools)->toBe([]);
});

it('R-COPI-141-005 — o prompt só promete ferramenta quando o SDK realmente vai mandar', function () {
    $semTools = chatAgentComBusiness(R_COPI_141_BIZ);
    expect((string) $semTools->instructions())->not->toContain('FERRAMENTAS DE CONSULTA');

    config()->set('copiloto.chat_tools.enabled', true);
    $comTools = chatAgentComBusiness(R_COPI_141_BIZ);
    expect((string) $comTools->instructions())->toContain('FERRAMENTAS DE CONSULTA');

    // Conversa sem business: flag ON mas tools() vazio → o prompt NÃO pode
    // prometer consulta que não existe.
    $semBusiness = chatAgentComBusiness(null);
    expect((string) $semBusiness->instructions())->not->toContain('FERRAMENTAS DE CONSULTA');
});

it('R-COPI-141-006 — ChatCopilotoAgent declara o contrato HasTools', function () {
    expect(chatAgentComBusiness(R_COPI_141_BIZ))->toBeInstanceOf(HasTools::class);
});

// ---------------------------------------------------------------------------
// UC-MOTOR-179 — a Jana responde pelo motor de decisão, só leitura e só para o dono.
//
// Sem banco, como o resto deste arquivo: o contrato é trocado por um dublê que diz quem é o dono
// e anota cada pergunta; a implementação da Forja roda com a conversa do motor e a conferência do
// dono em dublê (a lane sqlite não tem as tabelas de papéis). biz 1 e 2, nunca o 4.
// ---------------------------------------------------------------------------

const UC_MOTOR_179_DONO = 10;

const UC_MOTOR_179_OUTRO = 11;

/** Dublê do contrato: só o usuário 10 é dono (em qualquer empresa); guarda as perguntas recebidas. */
function ucMotor179Contrato(): ConversaDoMotor
{
    return new class implements ConversaDoMotor {
        /** @var list<array{0: int, 1: int, 2: string}> */
        public array $perguntas = [];

        public function disponivelPara(int $businessId, int $userId): bool
        {
            return $userId === UC_MOTOR_179_DONO;
        }

        public function precisaDeRespostaDeAgora(string $pergunta): bool
        {
            return true;
        }

        public function perguntar(int $businessId, int $userId, string $pergunta): array
        {
            $this->perguntas[] = [$businessId, $userId, $pergunta];

            return ['resposta' => 'Você tem 2 cobranças esperando, [total] em jogo.', 'acoes' => [], 'atendida' => true];
        }
    };
}

function ucMotor179Agente(?int $businessId, ?int $userId): ChatCopilotoAgent
{
    return new ChatCopilotoAgent(new Conversa(['business_id' => $businessId, 'user_id' => $userId]));
}

/** @return list<MotorPerguntarChatTool> */
function ucMotor179ToolsDoMotor(ChatCopilotoAgent $agente): array
{
    return array_values(array_filter(
        iterator_to_array($agente->tools(), false),
        static fn ($t): bool => $t instanceof MotorPerguntarChatTool,
    ));
}

function ucMotor179DonoConfere(bool $ehDono): DonoDaEmpresa
{
    return new class($ehDono) extends DonoDaEmpresa {
        public function __construct(private readonly bool $ehDono) {}

        public function confere(int $businessId, int $userId): bool
        {
            return $this->ehDono && $businessId > 0 && $userId > 0;
        }
    };
}

it('UC-MOTOR-179 — a tool do motor só aparece para o dono, com a flag ligada e a conversa com empresa', function () {
    app()->instance(ConversaDoMotor::class, ucMotor179Contrato());

    // Independe da flag das 5 tools do brief (aqui desligada, o default). As tools da tela única (abrir ao
    // lado, rascunho, caixa) valem para toda empresa desde 2026-12-17 e não entram nesta conta.
    $doBrief = fn ($agente): int => count(array_filter(
        iterator_to_array($agente->tools(), false),
        static fn ($t): bool => str_contains($t::class, '\\Tools\\BriefDiario\\'),
    ));
    $doDono = ucMotor179ToolsDoMotor(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO));
    expect($doDono)->toHaveCount(1)
        ->and($doBrief(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO)))->toBe(0);

    expect(ucMotor179ToolsDoMotor(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_OUTRO)))->toBe([])
        ->and(ucMotor179ToolsDoMotor(ucMotor179Agente(R_COPI_141_BIZ, null)))->toBe([])
        ->and(ucMotor179ToolsDoMotor(ucMotor179Agente(null, UC_MOTOR_179_DONO)))->toBe([]);

    // Com as tools do brief ligadas, o dono recebe as 5 + a do motor.
    config()->set('copiloto.chat_tools.enabled', true);
    expect($doBrief(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO)))->toBe(5)
        ->and(ucMotor179ToolsDoMotor(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO)))->toHaveCount(1);

    // Kill-switch próprio.
    config()->set('copiloto.chat_motor.enabled', false);
    expect(ucMotor179ToolsDoMotor(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO)))->toBe([]);
});

it('UC-MOTOR-179 — o prompt manda usar o motor e nunca dizer que aprovou, só quando a tool existe', function () {
    app()->instance(ConversaDoMotor::class, ucMotor179Contrato());

    $doDono = (string) ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO)->instructions();
    expect($doDono)->toContain('MOTOR DE DECISÃO')
        ->and($doDono)->toContain('NUNCA diga que você aprovou')
        ->and($doDono)->not->toContain('FERRAMENTAS DE CONSULTA');

    expect((string) ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_OUTRO)->instructions())->not->toContain('MOTOR DE DECISÃO');
});

it('UC-MOTOR-179 — Tier 0: empresa e usuário vêm da conversa; o que o LLM manda é ignorado', function () {
    $contrato = ucMotor179Contrato();
    app()->instance(ConversaDoMotor::class, $contrato);

    $tool = ucMotor179ToolsDoMotor(ucMotor179Agente(2, UC_MOTOR_179_DONO))[0];

    $json = (string) $tool->handle(new ToolRequest([
        'pergunta'    => 'o que preciso decidir hoje?',
        'business_id' => 1,
        'user_id'     => 99,
    ]));
    $r = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    expect($contrato->perguntas)->toBe([[2, UC_MOTOR_179_DONO, 'o que preciso decidir hoje?']])
        ->and($r['resposta'])->toContain('[total]')
        ->and($r['atendida'])->toBeTrue();

    // O LLM não tem campo para empresa nem usuário: só os do constructor existem.
    foreach (['businessId' => 2, 'userId' => UC_MOTOR_179_DONO] as $campo => $esperado) {
        $prop = new ReflectionProperty($tool, $campo);
        $prop->setAccessible(true);
        expect($prop->getValue($tool))->toBe($esperado);
    }
});

// O degrau deixou de ser recusado pela Jana em 2026-12-18 (UC-JUNICA-78, coberto em MotorEnvioTest).
it('UC-MOTOR-179 — pedido que cria a regra de não cobrar ou mexe na memória é recusado, com o link da tela do motor', function () {
    app()->instance(DonoDaEmpresa::class, ucMotor179DonoConfere(true));
    $conversa = Mockery::mock(ConversaComDono::class)->makePartial();
    $conversa->shouldNotReceive('responder');
    app()->instance(ConversaComDono::class, $conversa);

    $motor = new ConversaDoMotorParaJana();
    foreach (['não cobrar a Gráfica Alfa', 'lembra que gosto de café'] as $pedido) {
        $r = $motor->perguntar(1, UC_MOTOR_179_DONO, $pedido);

        expect($r['atendida'])->toBeFalse()
            ->and($r['resposta'])->toContain('Pergunte ao motor')
            ->and($r['acoes'])->toHaveCount(1)
            ->and($r['acoes'][0]['url'])->toEndWith('/forja/motor');
    }
});

it('UC-MOTOR-416 — "cobra o João" monta o cartão pela conversa e diz qual é; quem não é dono não monta nada', function () {
    RateLimiter::clear(ConversaComDono::chaveDoLimite(UC_MOTOR_179_DONO));
    $conversa = Mockery::mock(ConversaComDono::class)->makePartial();
    $conversa->shouldReceive('responder')->once()->andReturn([
        'resposta'     => 'Criei a proposta.',
        'fontes'       => [['tipo' => 'tarefa', 'id' => 7]],
        'redigido_por' => 'regra',
        'acoes'        => [],
    ]);
    app()->instance(ConversaComDono::class, $conversa);

    app()->instance(DonoDaEmpresa::class, ucMotor179DonoConfere(false));
    $negado = (new ConversaDoMotorParaJana())->perguntar(98, UC_MOTOR_179_OUTRO, 'cobra o João');
    expect($negado['atendida'])->toBeFalse()->and($negado['cartoes'])->toBe([]);

    app()->instance(DonoDaEmpresa::class, ucMotor179DonoConfere(true));
    app()->instance(ConversaDoMotor::class, new ConversaDoMotorParaJana());
    $json = (string) (new MotorPerguntarChatTool(98, UC_MOTOR_179_DONO))->handle(new ToolRequest(['pergunta' => 'cobra o João']));

    expect(MotorPerguntarChatTool::cartoesDoResultado('MotorPerguntarChatTool', $json))->toBe([7])
        // Outra ferramenta, ou texto que não é da ferramenta, nunca vira cartão.
        ->and(MotorPerguntarChatTool::cartoesDoResultado('VendasPeriodoTool', $json))->toBe([])
        ->and(MotorPerguntarChatTool::cartoesDoResultado('MotorPerguntarChatTool', 'cartoes: 7'))->toBe([]);
});

it('UC-MOTOR-179 — quem não é dono recebe a recusa; a resposta do dono vira links, nunca uma pergunta que cria', function () {
    RateLimiter::clear(ConversaComDono::chaveDoLimite(UC_MOTOR_179_DONO));
    $conversa = Mockery::mock(ConversaComDono::class)->makePartial();
    $conversa->shouldReceive('responder')->once()->andReturn([
        'resposta'     => 'Primeiro: cobrar a Gráfica Alfa, [valor].',
        'fontes'       => [['tipo' => 'tarefa', 'id' => 7]],
        'redigido_por' => 'regra',
        'acoes'        => [
            ['tipo' => 'ver_cartao', 'rotulo' => 'Ver o cartão', 'tarefa' => 7],
            ['tipo' => 'perguntar', 'rotulo' => 'Montar cobrança da Gráfica Beta', 'pergunta' => 'cobra a Gráfica Beta'],
            ['tipo' => 'abrir', 'rotulo' => 'Fora do motor', 'href' => '/home'],
        ],
    ]);
    app()->instance(ConversaComDono::class, $conversa);

    app()->instance(DonoDaEmpresa::class, ucMotor179DonoConfere(false));
    $motor = new ConversaDoMotorParaJana();
    $negado = $motor->perguntar(1, UC_MOTOR_179_OUTRO, 'o que faço hoje?');
    expect($negado['atendida'])->toBeFalse()
        ->and($negado['resposta'])->toContain('Só o dono')
        ->and($motor->disponivelPara(1, UC_MOTOR_179_OUTRO))->toBeFalse();

    app()->instance(DonoDaEmpresa::class, ucMotor179DonoConfere(true));
    $r = $motor->perguntar(1, UC_MOTOR_179_DONO, 'o que faço hoje?');

    expect($r['atendida'])->toBeTrue()
        ->and($r['resposta'])->toBe('Primeiro: cobrar a Gráfica Alfa, [valor].')
        ->and($r['acoes'])->toHaveCount(2)
        ->and($r['acoes'][0]['url'])->toContain('/forja/motor?ver=tudo&cartao=7')
        ->and($r['acoes'][1]['url'])->toEndWith('/forja/motor');
});

it('UC-MOTOR-179 — sem a Forja (padrão vazio): ninguém tem o motor e a Jana nem oferece a tool', function () {
    app()->instance(ConversaDoMotor::class, new SemConversaDoMotor());

    $r = (new SemConversaDoMotor())->perguntar(1, UC_MOTOR_179_DONO, 'o que preciso decidir?');

    expect($r['atendida'])->toBeFalse()
        ->and($r['acoes'])->toBe([])
        ->and($r['resposta'])->toContain('não está disponível')
        ->and(ucMotor179ToolsDoMotor(ucMotor179Agente(R_COPI_141_BIZ, UC_MOTOR_179_DONO)))->toBe([]);
});
