<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Contacts;

use App\Contact;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\CustomerMemory;
use Throwable;

/**
 * Registra, na memória do cliente, a quem a conversa pertence depois que ela foi ligada a
 * um contato: grava `customer_memory.contact_id` e, quando o contato veio do sistema antigo
 * (Delphi/OfficeImpresso, coluna `officeimpresso_codigo`), uma entrada em
 * `external_sources` com o código do cliente no Delphi.
 *
 * Os clientes do Delphi já foram importados como contatos do business (com
 * `officeimpresso_codigo`), então o vínculo com o Delphi sai do próprio contato — não
 * depende do arquivo exportado do Firebird que o `OfficeimpressoEnrichService` lê.
 *
 * Tier 0 (ADR 0093): contato e memória são buscados no business da conversa.
 * Fail-open: erro aqui não desfaz o vínculo da conversa. Log só com ids.
 */
class VinculoClienteDaConversa
{
    public const FONTE_DELPHI = 'officeimpresso';

    public const METODO_TELEFONE = 'telefone_ddd8';

    public const METODO_MANUAL = 'manual';

    public function registrar(Conversation $conversation, string $metodo = self::METODO_TELEFONE): void
    {
        if ($conversation->contact_id === null) {
            return;
        }

        try {
            $businessId = (int) $conversation->business_id;

            /** @var Contact|null $contato */
            $contato = Contact::query()
                ->withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('id', $conversation->contact_id)
                ->first(['id', 'name', 'business_id', 'officeimpresso_codigo']);
            if ($contato === null) {
                return;
            }

            $memoria = CustomerMemory::query()
                ->withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('customer_external_id', (string) $conversation->customer_external_id)
                ->first();
            if ($memoria === null) {
                return;
            }

            // Vínculo manual troca o contato da memória; o automático só preenche o vazio.
            if ($memoria->contact_id === null || $metodo === self::METODO_MANUAL) {
                $memoria->contact_id = $contato->id;
                $memoria->identity_match_method = $metodo;
                $memoria->identity_match_confidence = 1.0;
                $memoria->identity_match_at = now();
            }

            $codigo = $contato->officeimpresso_codigo;
            if ($codigo !== null && $codigo !== '') {
                $fontes = array_values(array_filter(
                    (array) ($memoria->external_sources ?? []),
                    fn ($f) => ! (is_array($f) && ($f['source'] ?? null) === self::FONTE_DELPHI
                        && ($f['via'] ?? null) !== null),
                ));
                $fontes[] = [
                    'source' => self::FONTE_DELPHI,
                    'cliente_id' => (string) $codigo,
                    'contact_id' => (int) $contato->id,
                    'nome' => $contato->name,
                    'via' => $metodo,
                ];
                $memoria->external_sources = $fontes;
                $memoria->external_sources_enriched_at = now();
            }

            if ($memoria->isDirty()) {
                $memoria->saveQuietly();
            }
        } catch (Throwable $e) {
            Log::warning('[whatsapp.vinculo_cliente.falhou]', [
                'conversation_id' => $conversation->id,
                'business_id' => $conversation->business_id,
                'erro' => $e->getMessage(),
            ]);
        }
    }
}
