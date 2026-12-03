<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Modules\Associacoes\Entities\Associada;
use Modules\NucleoPaciente\Contracts\FonteDoPaciente;

/**
 * O Associacoes entrega ao NucleoPaciente o que o associado pode liberar ao profissional dele
 * (ADR 0474 D4): as 6 etapas do pedido da carteirinha/laudo e a lista de documentos, em FHIR R4.
 * Lê só a própria empresa do associado (a de origem, dada pelo núcleo) e só etapa, data e título:
 * nada de laudo, texto de seção, CID ou nota privada (ADR 0463 D3).
 */
final class FonteDoAssociado implements FonteDoPaciente
{
    public function __construct(private readonly PedidoDeCarteirinha $pedidos) {}

    public function etapas(int $businessId, int $contactId): array
    {
        $associada = $this->associada($businessId, $contactId);
        $pedido = $associada === null ? null : $this->pedidos->daAssociada($businessId, (int) $associada->id);
        if ($pedido === null) {
            return [];
        }
        $saida = [];
        foreach ($pedido['etapas'] as $e) {
            $saida[] = [
                'resourceType' => 'Task',
                'id' => 'assoc-etapa-'.$e['n'],
                'status' => $e['n'] < $pedido['etapa'] ? 'completed' : ($e['n'] === $pedido['etapa'] ? 'in-progress' : 'requested'),
                'intent' => 'order',
                'description' => $e['titulo'],
                'executionPeriod' => $e['data'] !== null ? ['start' => $e['data']] : null,
            ];
        }

        return $saida;
    }

    public function documentos(int $businessId, int $contactId): array
    {
        $associada = $this->associada($businessId, $contactId);
        if ($associada === null) {
            return [];
        }
        $pedido = $this->pedidos->daAssociada($businessId, (int) $associada->id);
        $saida = [];
        foreach (PedidoDeCarteirinha::documentos($pedido['etapa'] ?? null) as $d) {
            $saida[] = [
                'resourceType' => 'DocumentReference',
                'id' => 'assoc-doc-'.$d['chave'],
                'status' => 'current',
                'docStatus' => $d['entregue'] ? 'final' : 'preliminary',
                'description' => $d['titulo'],
            ];
        }

        return $saida;
    }

    private function associada(int $businessId, int $contactId): ?Associada
    {
        return Associada::withoutGlobalScopes() // SUPERADMIN: chamado pelo núcleo com a empresa do paciente explícita (ADR 0474 D4).
            ->where('business_id', $businessId)->where('contact_id', $contactId)->first();
    }
}