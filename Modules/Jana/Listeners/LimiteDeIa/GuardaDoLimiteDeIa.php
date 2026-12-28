<?php

declare(strict_types=1);

namespace Modules\Jana\Listeners\LimiteDeIa;

use App\Exceptions\LimiteDeIaAtingido;
use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\AgentStreamed;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\StreamingAgent;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Services\LimiteDeIa\LimiteDeIaDaJana;

/**
 * Ponto único por onde passa toda chamada do `laravel/ai` (o mesmo do Langfuse): guarda o gasto de cada uma por empresa
 * e, com a conversa parada no limite, segura também as funções que já existiam antes do limite (UC-IALIM-05).
 *
 * Agente que não guarda a empresa mas foi chamado por `LimiteDeIa::usar()` conta para a empresa de quem usou; sem isso o
 * gasto dele ficava fora do teto em reais (UC-IALIM-09). Sem empresa nenhuma (rotina da plataforma), passa direto.
 */
class GuardaDoLimiteDeIa
{
    public function __construct(private readonly LimiteDeIaDaJana $limite) {}

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            PromptingAgent::class => 'antes', StreamingAgent::class => 'antes',
            AgentPrompted::class => 'depois', AgentStreamed::class => 'depois',
        ];
    }

    public function antes(PromptingAgent $evento): void
    {
        $empresa = self::empresaDo($evento->prompt->agent);
        if ($empresa === null) {
            return;
        }
        $estado = rescue(fn () => $this->limite->estado($empresa));
        if ($estado !== null && $estado['conversa_parada']) {
            throw new LimiteDeIaAtingido($estado);
        }
    }

    public function depois(AgentPrompted $evento): void
    {
        $agente = $evento->prompt->agent;
        $empresa = self::empresaDo($agente);
        if ($empresa === null) {
            return;
        }
        $uso = $evento->response->usage;
        $this->limite->registrar($empresa, 'agente.'.class_basename($agente), LimiteDeIaDaJana::CHAMADA_INTERNA,
            (string) ($evento->response->meta->provider ?? 'openai'), (string) ($evento->response->meta->model ?? $evento->prompt->model),
            (int) $uso->promptTokens, (int) $uso->completionTokens);
    }

    private static function empresaDo(object $agente): ?int
    {
        $empresa = $agente instanceof ChatCopilotoAgent
            ? $agente->conversa->getAttribute('business_id')
            : (get_object_vars($agente)['businessId'] ?? get_object_vars($agente)['business_id'] ?? null);

        return is_numeric($empresa) && (int) $empresa > 0 ? (int) $empresa : LimiteDeIaDaJana::empresaEmUso();
    }
}
