<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `nota_recebida_sem_manifestacao`: NF-e recebida (destinatário) ainda sem manifestação
 * conclusiva, com o prazo perto do fim.
 *
 * Fonte: `nfe_dfe_recebidos` (US-NFE-049, DistribuicaoDfeService). "Pendente" = `pendente` ou
 * `ciencia`: dar ciência não encerra a obrigação, a nota ainda pede confirmação, desconhecimento
 * ou operação não realizada (o mesmo predicado de `NfeDfeRecebido::isPendenteManifestacao`).
 * Entra a nota com `prazo_confirmacao_em` até hoje + `dias` (padrão 15), vencida inclusive.
 *
 * Só leitura. Nada aqui manifesta, transmite ou fala com a SEFAZ: o dono decide na tela de notas
 * recebidas. `business_id` em toda consulta.
 */
final class NotaRecebidaSemManifestacaoSinal implements SinaisDoModulo
{
    public const SINAL = 'nota_recebida_sem_manifestacao';

    public const PENDENTES = ['pendente', 'ciencia'];

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('nfe_dfe_recebidos')) {
            return [];
        }
        $dias = max(0, (int) ($parametros['dias'] ?? 15));

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $notas = DB::table('nfe_dfe_recebidos')
            ->where('business_id', $businessId)
            ->whereIn('status_manifestacao', self::PENDENTES)
            ->whereNotNull('prazo_confirmacao_em')
            ->where('prazo_confirmacao_em', '<', $hoje->startOfDay()->addDays($dias + 1)->toDateTimeString()) // até o fim do dia hoje + N
            ->orderBy('id')
            ->get(['id', 'nome_emitente', 'valor_total', 'data_emissao', 'prazo_confirmacao_em', 'status_manifestacao']);

        $saida = [];
        foreach ($notas as $n) {
            $prazo = substr((string) $n->prazo_confirmacao_em, 0, 10);
            $saida['dfe:'.(int) $n->id] = [
                'referencia' => 'dfe:'.(int) $n->id,
                'dados'      => [
                    'dfe_id'          => (int) $n->id,
                    'emitente'        => $n->nome_emitente !== null && trim((string) $n->nome_emitente) !== '' ? trim((string) $n->nome_emitente) : 'Fornecedor sem nome',
                    'valor'           => round((float) $n->valor_total, 2),
                    'emitida_em'      => substr((string) $n->data_emissao, 0, 10),
                    'prazo'           => $prazo,
                    'dias_para_prazo' => (int) $hoje->startOfDay()->diffInDays(CarbonImmutable::parse($prazo)->startOfDay(), false),
                    'status'          => (string) $n->status_manifestacao,
                ],
            ];
        }
        ksort($saida, SORT_STRING);

        return array_values($saida);
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'dfe:') ? (int) substr($referencia, 4) : 0;
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('nfe_dfe_recebidos')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $n = DB::table('nfe_dfe_recebidos')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->first(['status_manifestacao', 'manifestado_em']);
        if ($n === null) {
            return null;
        }

        return [
            'status'         => (string) $n->status_manifestacao,
            'pendente'       => in_array($n->status_manifestacao, self::PENDENTES, true),
            'manifestado_em' => $n->manifestado_em !== null ? substr((string) $n->manifestado_em, 0, 10) : null,
        ];
    }
}
