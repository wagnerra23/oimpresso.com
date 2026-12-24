<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Csat;

use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\CsatResponse;
use Modules\Whatsapp\Services\Atendimento\EnvioAutomatico;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Pesquisa de satisfação ao resolver a conversa: uma pergunta, nota de 1 a 5. A resposta é lida por
 * {@see CsatResponseParser}. Sai em qualquer canal que envia texto, só na empresa que ligou a função
 * `pesquisa` e com a trava de envio aberta para o número ({@see EnvioAutomatico}).
 *
 * Multi-tenant Tier 0 (ADR 0093): roda na fila, sem sessão; a empresa é a da conversa.
 */
class CsatDispatcher
{
    public const DEFAULT_TEMPLATE = "Como você avalia este atendimento? Responda com um número de 1 a 5.\n\n1 = Ruim\n2 = Regular\n3 = Bom\n4 = Ótimo\n5 = Excelente";

    public function __construct(private readonly RecursosDoAtendimento $recursos, private readonly EnvioAutomatico $automatico) {}

    /**
     * @param  bool  $daEntrega  pesquisa de depois da entrega, que tem chave própria na venda; no canal antigo ela basta
     * @return ?CsatResponse a pesquisa que espera nota, ou null se não saiu
     */
    public function dispatchOnResolve(Conversation $conv, int $resolvedBy, bool $daEntrega = false): ?CsatResponse
    {
        $biz = (int) $conv->business_id;
        // SUPERADMIN: fila sem sessão; empresa explícita em todas as consultas.
        $canalAntigo = Channel::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $biz)->where('id', $conv->channel_id)
            ->value('type') === Channel::TYPE_WHATSAPP_BAILEYS;
        if (! $this->recursos->ligado($biz, 'pesquisa') && ! ($daEntrega && $canalAntigo)) {
            return null;
        }

        // Registra antes de mandar, com a conversa travada: dois cliques ou dois trabalhos mandam uma pesquisa só.
        $csat = DB::transaction(function () use ($conv, $biz, $resolvedBy) {
            DB::table('conversations')->where('business_id', $biz)->where('id', $conv->id)->lockForUpdate()->value('id');
            $jaPerguntou = CsatResponse::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $biz)->where('conversation_id', $conv->id)
                ->whereNull('score')->where('asked_at', '>=', now()->subHours(CsatResponse::DISPATCH_DEDUP_HOURS))->exists();
            $mensagem = $jaPerguntou ? null : $this->automatico->preparar($conv, self::DEFAULT_TEMPLATE, 'whatsapp.csat');

            return $mensagem === null ? null : CsatResponse::query()->withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $biz, 'conversation_id' => $conv->id, 'resolved_message_id' => $mensagem->id,
                'resolved_by_user_id' => $resolvedBy ?: null, 'asked_at' => now(),
            ])->setRelation('pergunta', $mensagem);
        });
        if ($csat === null) {
            return null;
        }
        // O cliente não recebeu a pergunta: não há nota a esperar.
        if (! $this->automatico->entregar($csat->getRelation('pergunta'), $conv)) {
            $csat->delete();

            return null;
        }

        return $csat->unsetRelation('pergunta');
    }
}
