<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use Illuminate\Database\Eloquent\Builder;
use Modules\OficinaAuto\Entities\ServiceOrder;

/**
 * A aba Aprovações: orçamentos que dependem da resposta do cliente e OS em diagnóstico que ainda
 * não tiveram o orçamento enviado. Só leitura: enviar e mudar de etapa são de outras rotas.
 *
 * A resposta do cliente é a de ServiceOrder::approval_state e a conferência é a do
 * SituacaoNoPatio, para a aba, o cartão do Pátio e a gaveta não discordarem.
 *
 * Tier 0 (ADR 0093): a OS passa pelo escopo da empresa da sessão; as etapas recebem o business_id.
 */
final class AprovacoesDaOficina
{
    /** Etapas em que o orçamento ainda pode estar esperando o cliente. O sinal da Jana usa a mesma lista. */
    public const ETAPAS = ['recepcao', 'em_diagnostico', 'aguardando_aprovacao'];

    public function __construct(private SituacaoNoPatio $situacao)
    {
    }

    /**
     * @return array{esperando: list<array<string, mixed>>, a_enviar: list<array<string, mixed>>, parado: float}
     *         parado = soma dos orçamentos enviados e ainda sem resposta
     */
    public function listar(int $businessId): array
    {
        $etapas = SaleProcessStage::query()
            ->whereHas('process', fn ($p) => $p->withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: troca o escopo pelo business_id explícito
                ->where('business_id', $businessId)->where('key', 'oficina_mecanica_os'))
            ->whereIn('key', self::ETAPAS)
            ->pluck('key', 'id');

        $ordens = ServiceOrder::query()
            ->with([
                'vehicle', 'contact:id,name,mobile,landline',
                // Conferência da etapa: carregados em lote, sem consulta por OS.
                'items', 'arquivos', 'dviInspectionItems', 'dviInspectionItems.arquivos',
            ])
            ->where(fn (Builder $w) => $w
                ->whereIn('current_stage_id', $etapas->keys())
                // Fora do fluxo só entra quem teve o orçamento enviado e segue nessa fase.
                ->orWhere(fn (Builder $s) => $s->whereNull('current_stage_id')
                    ->whereNotNull('approval_requested_at')
                    ->whereIn('status', ['orcamento', 'aprovada'])))
            ->whereNotIn('status', ['concluida', 'cancelada', 'entregue'])
            // Quem espera há mais tempo primeiro; sem envio registrado vem antes (o MySQL põe null no início).
            ->orderBy('approval_requested_at')
            ->orderBy('id')
            ->get();

        $esperando = [];
        $aEnviar = [];
        $parado = 0.0;
        foreach ($ordens as $os) {
            $etapa = $etapas->get($os->getAttribute('current_stage_id'));
            $resposta = $os->approval_state;
            if ($etapa === 'aguardando_aprovacao' || $resposta !== 'none') {
                $linha = $this->linha($os, $etapa);
                $esperando[] = $linha;
                $parado += $resposta === 'pending' ? $linha['total'] : 0;
            } elseif ($etapa === 'em_diagnostico') {
                $aEnviar[] = $this->linha($os, $etapa);
            }
        }

        return ['esperando' => $esperando, 'a_enviar' => $aEnviar, 'parado' => round($parado, 2)];
    }

    /** @return array<string, mixed> */
    private function linha(ServiceOrder $os, ?string $etapa): array
    {
        $enviado = $os->approval_requested_at;
        $resposta = $os->approval_state;

        return [
            'id'           => (int) $os->id,
            'placa'        => $os->vehicle?->getAttribute('plate'),
            'veiculo'      => SituacaoNoPatio::nomeDoVeiculo($os->vehicle),
            'servico'      => $os->notes,
            'cliente'      => $os->contact?->getAttribute('name'),
            'etapa'        => $etapa,
            'resposta'     => $resposta,
            'pedido_em'    => $enviado?->toIso8601String(),
            'enviado_em'   => $os->approval_link_sent_at?->toIso8601String(),
            // Passado o prazo do token, o cliente abre o link e não consegue mais responder.
            'link_vencido' => $resposta === 'pending' && $enviado !== null
                && $enviado->copy()->addDays(AprovacaoOsService::TOKEN_TTL_DAYS)->isPast(),
            // Sem telefone o WhatsApp nunca sai (EnviarLinkAprovacaoWhatsappJob::diagnosticar), mas o
            // pedido fica gravado: sem este aviso a tela diria só "enviado".
            'sem_telefone' => trim($os->contact?->getAttribute('mobile') . $os->contact?->getAttribute('landline')) === '',
            'falta'        => $etapa === null ? []
                : ($this->situacao->da($os, $etapa, true, null)['conferencia']['falta'] ?? []),
            // Mesma soma de ServiceOrder::total_items, sobre os itens já carregados.
            'total'        => round((float) $os->items->sum('valor_total'), 2),
            'tem_itens'    => $os->items->isNotEmpty(),
        ];
    }
}
