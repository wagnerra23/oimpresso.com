<?php

declare(strict_types=1);

namespace Modules\Connector\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;

/**
 * Manda a auditoria da empresa, em lotes, para o endereço que ela cadastrou e que assina `auditoria.lote`
 * (o sistema de segurança dela). Usa a mesma entrega assinada, com nova tentativa e histórico, dos outros
 * avisos. Vai quem fez, o quê, sobre qual registro e quais campos: nunca o conteúdo dos campos.
 */
final class AuditoriaEnviarCommand extends Command
{
    protected $signature = 'auditoria:enviar';

    protected $description = 'Entrega a auditoria nova às empresas que assinam auditoria.lote';

    private const LOTE = 200;

    public function handle(DisparadorWebhookSaida $aviso): int
    {
        $evento = DisparadorWebhookSaida::AUDITORIA_LOTE;
        // SUPERADMIN: rotina da plataforma; cada empresa é lida e entregue separada, com business_id explícito.
        $empresas = DB::table('connector_webhook_destinos')->where('ativo', true)->whereJsonContains('eventos', $evento)
            ->groupBy('business_id')->selectRaw('business_id, MIN(created_at) as desde')->get();
        foreach ($empresas as $e) {
            $biz = (int) $e->business_id;
            $ultima = (int) DB::table('connector_webhook_entregas')->where('business_id', $biz)->where('evento', $evento)->max('recurso_id');
            // Assinar não manda o passado: começa do dia em que o destino foi cadastrado.
            $linhas = DB::table('activity_log')->where('business_id', $biz)->where('id', '>', $ultima)
                ->when($ultima === 0, fn ($q) => $q->where('created_at', '>=', $e->desde))
                ->orderBy('id')->limit(self::LOTE)->get(['id', 'created_at', 'description', 'subject_type', 'subject_id', 'causer_id', 'causer_kind', 'properties']);
            if ($linhas->isEmpty()) {
                continue;
            }
            $aviso->disparar($biz, $evento, (int) $linhas->last()->id, ['registros' => $linhas->map(fn ($l) => [
                'id' => (int) $l->id, 'quando' => (string) $l->created_at, 'acao' => $l->description, 'sobre' => class_basename((string) $l->subject_type),
                'sobre_id' => $l->subject_id, 'quem_id' => $l->causer_id, 'por' => $l->causer_kind,
                'campos' => array_keys((array) (((array) json_decode((string) $l->properties, true))['attributes'] ?? [])),
            ])->all()], umaVezPorRecurso: true);
            $this->line("empresa {$biz}: {$linhas->count()} registros");
        }

        return self::SUCCESS;
    }
}
