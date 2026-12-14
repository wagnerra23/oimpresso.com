<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Entities\Deal;

/**
 * Sinal `negocio_parado`: negócio aberto do funil do CRM (`crm_deals`) que ninguém mexe há `dias`
 * dias ou mais (onda D do gerente, fonte `retomar_negocio` da Forja).
 *
 * Aberto = fora das etapas finais (`ganho`, `perdido`) e não apagado. "Mexer" = qualquer gravação
 * no negócio (`updated_at`: mudar de etapa, valor, data prevista ou responsável), a mesma data que a
 * tela do funil mostra como "atualizado em". A chance de fechar vem da etapa
 * ({@see Deal::PROBABILIDADES_DEFAULT}), para o motor pôr o valor em jogo ponderado.
 *
 * Só leitura, só a empresa pedida (`business_id` em toda consulta), tabela ausente = vazio.
 */
final class NegocioParadoSinal implements SinaisDoModulo
{
    public const SINAL = 'negocio_parado';

    private const DIAS_PADRAO = 14;

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('crm_deals')) {
            return [];
        }
        $dias = max(1, (int) ($parametros['dias'] ?? self::DIAS_PADRAO));
        $dia = $hoje->startOfDay();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('crm_deals')
            ->where('business_id', $businessId)
            ->whereNotIn('stage', [Deal::STAGE_GANHO, Deal::STAGE_PERDIDO])
            ->whereNull('deleted_at')
            ->whereNotNull('updated_at')
            ->whereDate('updated_at', '<=', $dia->subDays($dias)->toDateString())
            ->orderBy('id')
            ->get(['id', 'titulo', 'stage', 'contact_id', 'valor_estimado', 'data_fechamento_prevista', 'owner_user_id', 'updated_at']);

        $fatos = [];
        foreach ($linhas as $l) {
            $desde = CarbonImmutable::parse((string) $l->updated_at)->startOfDay();
            $fatos[] = [
                'referencia' => 'negocio:'.(int) $l->id,
                'dados'      => [
                    'negocio_id'               => (int) $l->id,
                    'titulo'                   => (string) $l->titulo,
                    'etapa'                    => (string) $l->stage,
                    'ordem_etapa'              => self::ordem((string) $l->stage),
                    'contato_id'               => $l->contact_id !== null ? (int) $l->contact_id : null,
                    'valor_estimado'           => round((float) $l->valor_estimado, 2),
                    'probabilidade'            => self::probabilidade((string) $l->stage),
                    'data_fechamento_prevista' => $l->data_fechamento_prevista !== null ? substr((string) $l->data_fechamento_prevista, 0, 10) : null,
                    'responsavel_id'           => (int) $l->owner_user_id,
                    'parado_desde'             => $desde->toDateString(),
                    'dias_parado'              => (int) $desde->diffInDays($dia),
                    'dias_minimo'              => $dias,
                ],
            ];
        }

        usort($fatos, static fn (array $a, array $b): int => strnatcmp($a['referencia'], $b['referencia']));

        return $fatos;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'negocio:') ? (int) substr($referencia, 8) : 0;
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('crm_deals')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $d = DB::table('crm_deals')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->first(['stage', 'valor_estimado', 'updated_at', 'deleted_at']);
        if ($d === null) {
            return null;
        }

        return [
            'etapa'          => (string) $d->stage,
            'ordem_etapa'    => self::ordem((string) $d->stage),
            'valor_estimado' => round((float) $d->valor_estimado, 2),
            'probabilidade'  => self::probabilidade((string) $d->stage),
            'atualizado_em'  => $d->updated_at !== null ? CarbonImmutable::parse((string) $d->updated_at)->toDateTimeString() : null,
            'apagado'        => $d->deleted_at !== null,
        ];
    }

    /** Posição da etapa no funil (lead = 0 … ganho = 4; perdido = -1), para dizer se o negócio andou. */
    public static function ordem(string $etapa): int
    {
        if ($etapa === Deal::STAGE_PERDIDO) {
            return -1;
        }
        $i = array_search($etapa, [Deal::STAGE_LEAD, Deal::STAGE_QUALIFICACAO, Deal::STAGE_PROPOSTA, Deal::STAGE_NEGOCIACAO, Deal::STAGE_GANHO], true);

        return $i === false ? 0 : (int) $i;
    }

    private static function probabilidade(string $etapa): float
    {
        return (float) (Deal::PROBABILIDADES_DEFAULT[$etapa] ?? 0.0);
    }
}
