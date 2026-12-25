<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Contacts;

use App\Contracts\Privacidade\ApagaDadosDaPessoa;
use App\Contracts\Privacidade\ApagaPessoasDaEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pedido de apagar feito na ficha do cliente: nas conversas ligadas a ela somem o nome, o telefone e o texto; ficam a data e
 * a quantidade. O arquivo de mídia no disco fica com a retenção. Conversa sem ligação com a ficha não é tocada.
 */
final class ApagaConversasDaPessoa implements ApagaDadosDaPessoa, ApagaPessoasDaEmpresa
{
    public const TEXTO = '[apagado a pedido da pessoa]';

    public function apagar(int $businessId, int $contactId, ?string $documento): array
    {
        return ['Conversas no WhatsApp' => $this->limpar($businessId, $contactId)];
    }

    /** Aqui entra também a conversa de quem nunca virou ficha. */
    public function apagarDaEmpresa(int $businessId): int
    {
        return $this->limpar($businessId, null);
    }

    private function limpar(int $businessId, ?int $contactId): int
    {
        $da = fn (string $tabela) => DB::table($tabela)->where('business_id', $businessId)->when($contactId !== null, fn ($q) => $q->where('contact_id', $contactId));
        $conversas = Schema::hasTable('conversations') ? $da('conversations')->pluck('id')->all() : [];
        foreach (array_chunk($conversas, 200) as $ids) {
            DB::table('messages')->where('business_id', $businessId)->whereIn('conversation_id', $ids)->update(['subject' => null, 'body' => self::TEXTO, 'payload' => null,
                'media_url' => null, 'media_thumbnail_url' => null, 'media_transcription' => null, 'media_filename' => null]);
            if (Schema::hasTable('whatsapp_mensagens_agendadas')) {
                DB::table('whatsapp_mensagens_agendadas')->where('business_id', $businessId)->whereIn('conversation_id', $ids)->delete();
            }
            if (Schema::hasTable('whatsapp_csat_responses')) {
                DB::table('whatsapp_csat_responses')->where('business_id', $businessId)->whereIn('conversation_id', $ids)->update(['comment' => null]);
            }
        }
        foreach ($conversas as $id) {
            DB::table('conversations')->where('business_id', $businessId)->where('id', $id)->update(['customer_external_id' => "apagado-{$id}", 'phone_e164' => null, 'lid' => null, 'bsuid' => null,
                'contact_name' => null, 'last_message_preview' => null]);
        }
        if (Schema::hasTable('customer_memory')) {
            foreach ($da('customer_memory')->pluck('id') as $id) {
                DB::table('customer_memory')->where('business_id', $businessId)->where('id', $id)->update(['customer_external_id' => "apagado-{$id}", 'phone_normalized' => null, 'display_name' => null,
                    'temas_recorrentes' => null, 'comunicacao_preferida' => null, 'notas_jana' => null, 'reclamacoes_recentes' => null, 'external_sources' => null,
                    'consent_status' => 'withdrawn', 'erasure_requested_at' => now()]);
            }
        }
        if (Schema::hasTable('whatsapp_conversations')) {
            $antigas = $da('whatsapp_conversations')->pluck('id')->all();
            foreach (Schema::hasTable('whatsapp_messages') ? array_chunk($antigas, 200) : [] as $ids) {
                DB::table('whatsapp_messages')->where('business_id', $businessId)->whereIn('conversation_id', $ids)->update(['body' => self::TEXTO, 'payload' => null, 'failed_reason' => null,
                    'media_url' => null, 'media_thumbnail_url' => null, 'media_transcription' => null, 'media_filename' => null]);
            }
            foreach ($antigas as $id) {
                DB::table('whatsapp_conversations')->where('business_id', $businessId)->where('id', $id)->update(['customer_phone' => "apagado-{$id}", 'phone_e164' => null, 'lid' => null, 'bsuid' => null]);
            }
        }

        return count($conversas) + count($antigas ?? []);
    }
}
