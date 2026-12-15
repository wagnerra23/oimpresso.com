<?php

declare(strict_types=1);

use App\Contracts\Motor\ConversaDoMotor;
use App\Contracts\Motor\Nulo\SemConversaDoMotor;
use Laravel\Ai\Responses\Data\ToolCall;
use Modules\Forja\Services\Motor\ConversaDoMotorParaJana;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Entities\CacheSemantico;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Ai\LaravelAiSdkDriver;
use Modules\Jana\Services\Cache\RegraDaRespostaGuardada;
use Modules\Jana\Services\Cache\SemanticCacheService;

uses(Tests\TestCase::class);

/**
 * UC-JCHAT-18 — pedido e pergunta de decisão nunca recebem resposta guardada.
 *
 * O dublê do cache devolve sempre uma resposta velha e anota o que tentaram guardar: se a regra
 * falhar, a resposta velha aparece na conversa. Sem banco e sem provedor de IA. Empresa fictícia 98.
 */
const RESPOSTA_VELHA = 'resposta velha';

const RESPOSTA_DE_AGORA = 'resposta de agora';

beforeEach(function () {
    config([
        'copiloto.dry_run' => false,
        'copiloto.cache.enabled' => true,
        'copiloto.chat_motor.enabled' => false,
        'copiloto.chat_tools.enabled' => false,
        'copiloto.memoria.recall_enabled' => false,
        'copiloto.memoria.write_enabled' => false,
        'copiloto.clarify.enabled' => false,
    ]);
    app()->bind(ConversaDoMotor::class, ConversaDoMotorParaJana::class);
    ChatCopilotoAgent::fake([RESPOSTA_DE_AGORA]);

    $this->cache = new class extends SemanticCacheService {
        /** @var list<string> */
        public array $guardadas = [];

        public function buscar(Conversa $conv, string $mensagem): ?CacheSemantico
        {
            return (new CacheSemantico())->forceFill(['id' => 1, 'resposta' => RESPOSTA_VELHA, 'hits' => 1]);
        }

        public function gravar(Conversa $conv, string $mensagem, string $resposta, ?int $tokensIn = null, ?int $tokensOut = null, array $metadata = []): CacheSemantico
        {
            $this->guardadas[] = $mensagem;

            return new CacheSemantico();
        }
    };
    app()->instance(SemanticCacheService::class, $this->cache);
});

function respostaGuardadaConversa(): Conversa
{
    return (new Conversa())->forceFill(['id' => 1, 'business_id' => 98, 'user_id' => 10]);
}

dataset('pedidos e decisoes', [
    'lembrete'            => 'me lembra sexta de ligar pro fornecedor',
    'cobranca'            => 'cobra o João Silva',
    'decidir'             => 'o que preciso aprovar hoje?',
    'prioridades'         => 'o que eu faço hoje?',
    'maiores vencidos'    => 'quem mais deve?',
    'sim solto'           => 'sim',
    'confirmacao'         => 'pode mandar',
]);

it('UC-JCHAT-18 — pedido ou decisão: responde de agora e não guarda (conversa em tempo real)', function (string $frase) {
    $texto = implode('', iterator_to_array(app(LaravelAiSdkDriver::class)->responderChatStream(respostaGuardadaConversa(), $frase), false));

    expect($texto)->toBe(RESPOSTA_DE_AGORA)
        ->and($this->cache->guardadas)->toBe([]);
})->with('pedidos e decisoes');

it('UC-JCHAT-18 — pedido ou decisão: responde de agora e não guarda (resposta inteira)', function (string $frase) {
    expect(app(LaravelAiSdkDriver::class)->responderChat(respostaGuardadaConversa(), $frase))->toBe(RESPOSTA_DE_AGORA)
        ->and($this->cache->guardadas)->toBe([]);
})->with('pedidos e decisoes');

it('UC-JCHAT-18 — pergunta comum continua aproveitando a resposta guardada', function () {
    $frase = 'qual o faturamento do mês?';

    expect(app(LaravelAiSdkDriver::class)->responderChat(respostaGuardadaConversa(), $frase))->toBe(RESPOSTA_VELHA)
        ->and(implode('', iterator_to_array(app(LaravelAiSdkDriver::class)->responderChatStream(respostaGuardadaConversa(), $frase), false)))->toBe(RESPOSTA_VELHA);
});

it('UC-JCHAT-18 — resposta montada com o motor não é guardada, qualquer que seja a frase', function () {
    $regra = app(RegraDaRespostaGuardada::class);
    $frase = 'qual o faturamento do mês?';

    expect($regra->podeGuardar($frase, []))->toBeTrue()
        ->and($regra->podeGuardar($frase, [new ToolCall('1', 'OutraFerramenta', [])]))->toBeTrue()
        ->and($regra->podeGuardar($frase, [new ToolCall('1', 'MotorPerguntarChatTool', [])]))->toBeFalse();
});

it('UC-JCHAT-18 — sem a Forja a regra segue valendo para a confirmação; falha no motor não libera resposta velha', function () {
    app()->instance(ConversaDoMotor::class, new SemConversaDoMotor());
    $regra = app(RegraDaRespostaGuardada::class);
    expect($regra->podeUsar('o que preciso decidir hoje?'))->toBeTrue()
        ->and($regra->podeUsar('Sim, pode'))->toBeFalse();

    app()->bind(ConversaDoMotor::class, fn () => throw new RuntimeException('fora do ar'));
    expect($regra->podeUsar('qual o faturamento do mês?'))->toBeFalse();
});
