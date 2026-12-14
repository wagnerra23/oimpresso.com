<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Illuminate\Support\Facades\Log;

/**
 * IA que reescreve a resposta da conversa com o dono (ADR 0496 item 3: a IA só escreve).
 *
 * Só é chamada com `projectmgmt.motor.conversa_ia` ligada. Ela:
 * - recebe só a resposta já montada por regra e o nome da intenção, nunca a pergunta do dono
 *   (texto livre é dado, e não deve chegar ao modelo como instrução);
 * - não tem ferramentas nem acesso ao banco ({@see AgenteRedatorDaConversa});
 * - registra uso por `business_id` no log;
 * - devolve texto ou null. Null quando não há chave do provedor de IA configurada, quando
 *   a IA está em modo de ensaio (`copiloto.dry_run`) ou quando a chamada falha: nesses casos
 *   fica a resposta da regra (`redigido_por = regra`) e nada de erro chega ao dono.
 * Mesmo com texto devolvido, a ConversaComDono confere cada número contra o da regra.
 * Para trocar o provedor, troque esta classe no container (`app()->instance(...)`).
 */
class RedatorDaConversa
{
    public function reescrever(int $businessId, string $intencao, string $respostaDaRegra): ?string
    {
        if (! self::provedorConfigurado()) {
            return null;
        }

        try {
            $agente = new AgenteRedatorDaConversa($businessId, $intencao);
            $resposta = $agente->prompt($agente->montarPrompt($respostaDaRegra));
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] IA da conversa indisponível; fica a resposta da regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return null;
        }

        Log::info('[forja-motor] IA da conversa reescreveu a resposta', [
            'business_id' => $businessId,
            'intencao'    => $intencao,
            'tokens_in'   => data_get($resposta, 'usage.promptTokens'),
            'tokens_out'  => data_get($resposta, 'usage.completionTokens'),
        ]);

        $texto = trim((string) $resposta);

        return $texto !== '' ? $texto : null;
    }

    /**
     * Reescreve o miolo de um rascunho a fornecedor, funcionário ou parceiro, no tom do tipo (onda B).
     * Mesmas regras: recebe só o texto já montado por regra, sem ferramentas, uso registrado por
     * empresa, null quando não há provedor ou a chamada falha. Quem chama confere os números.
     * `estilo` (onda C): o jeito de escrever do dono, aprendido POR REGRA das edições dele, como instrução
     * de estilo ({@see Escrita\JeitoDoDono::instrucao}); as regras de não mudar número continuam valendo.
     */
    public function reescreverMensagem(int $businessId, string $tipoDestinatario, string $textoDaRegra, ?string $estilo = null): ?string
    {
        if (! self::provedorConfigurado()) {
            return null;
        }

        try {
            $agente = new AgenteRedatorDaConversa($businessId, 'mensagem ao '.$tipoDestinatario, $tipoDestinatario, $estilo);
            $resposta = $agente->prompt($agente->montarPrompt($textoDaRegra));
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] IA do rascunho indisponível; fica o texto da regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return null;
        }

        Log::info('[forja-motor] IA reescreveu o rascunho', [
            'business_id' => $businessId,
            'para'        => $tipoDestinatario,
            'tokens_in'   => data_get($resposta, 'usage.promptTokens'),
            'tokens_out'  => data_get($resposta, 'usage.completionTokens'),
        ]);

        $texto = trim((string) $resposta);

        return $texto !== '' ? $texto : null;
    }

    /** Há chave do provedor da IA e ela não está em modo de ensaio. */
    public static function provedorConfigurado(): bool
    {
        if ((bool) config('copiloto.dry_run', false)) {
            return false;
        }

        return trim((string) config('ai.providers.openai.key', '')) !== '';
    }
}
