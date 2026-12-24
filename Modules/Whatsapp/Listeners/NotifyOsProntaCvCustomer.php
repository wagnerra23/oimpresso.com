<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\ComunicacaoVisual\Events\OsPronta;
use Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp;

/**
 * Listener — OS da gráfica pronta → avisa o cliente (US-COMVIS-031).
 *
 * Mesmas travas do `NotifyInstalacaoConcluidaCvCustomer`: canal de saída padrão da empresa, cliente achado por
 * OS → orçamento → contato da MESMA empresa, e o notificador só envia com opt-in (LGPD) e celular. OS com
 * instalação marcada não recebe este aviso: o cliente já recebe o do agendamento.
 * O evento só sai com a função "aviso_pronto" ligada na empresa. Tier 0 (ADR 0093): toda leitura filtra a empresa.
 */
class NotifyOsProntaCvCustomer
{
    public function handle(OsPronta $event): void
    {
        $biz = $event->businessId;
        $os = DB::table('comvis_os as o')
            ->join('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'o.orcamento_id')->where('orc.business_id', $biz))
            ->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->where('c.business_id', $biz))
            ->where('o.business_id', $biz)->where('o.id', $event->osId)
            ->first(['o.numero', 'orc.contato_id', 'c.name']);
        $temInstalacao = DB::table('cv_instalacoes')->where('business_id', $biz)->where('os_id', $event->osId)
            ->whereNull('deleted_at')->where('status', '!=', 'cancelada')->exists();
        if ($os === null || $temInstalacao) {
            Log::info('[whatsapp.notify_os_pronta_cv] sem cliente identificado ou com instalação — skip', ['business_id' => $biz, 'os_id' => $event->osId]);

            return;
        }
        $nome = trim(explode(' ', trim((string) $os->name))[0]);
        $texto = ($nome !== '' ? "Olá, {$nome}!" : 'Olá!')." O seu pedido {$os->numero} está pronto. Pode combinar a retirada ou a entrega por aqui.";

        app(NotificadorClienteWhatsapp::class)->notificar($biz, (int) $os->contato_id, 'outbound_default', $texto);
    }
}
