<?php

declare(strict_types=1);

namespace Modules\Ponto\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Intercorrencia;

/**
 * Sinal `intercorrencia_pendente`: intercorrência do ponto enviada e ainda sem decisão do gestor.
 *
 * Fonte: `ponto_intercorrencias` em estado PENDENTE, do dia do fato nos últimos `dias` (padrão 60).
 *
 * Dado de funcionário: o fato leva só o nome, o dia e há quantos dias espera. Nunca o tipo (consulta
 * ou atestado é dado de saúde, LGPD art. 11), a justificativa ou o anexo. Só leitura, com
 * `business_id` em toda consulta. Quem decide é o gestor, na tela de Aprovações do Ponto.
 */
final class IntercorrenciaPendenteSinal implements SinaisDoModulo
{
    public const SINAL = 'intercorrencia_pendente';

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('ponto_intercorrencias') || ! Schema::hasTable('ponto_colaborador_config')) {
            return [];
        }
        $dias = max(1, (int) ($parametros['dias'] ?? 60));

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $linhas = DB::table('ponto_intercorrencias as i')
            ->join('ponto_colaborador_config as c', fn ($j) => $j->on('c.id', '=', 'i.colaborador_config_id')->where('c.business_id', '=', $businessId))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'c.user_id')->where('u.business_id', '=', $businessId))
            ->where('i.business_id', $businessId)
            ->where('i.estado', Intercorrencia::ESTADO_PENDENTE)
            ->whereNull('i.deleted_at')
            ->where('i.data', '>=', $hoje->startOfDay()->subDays($dias)->toDateString())
            ->orderBy('i.id')
            ->get(['i.id', 'i.data', 'i.created_at', 'u.first_name', 'u.last_name']);

        $saida = [];
        foreach ($linhas as $l) {
            $nome = trim(((string) ($l->first_name ?? '')).' '.((string) ($l->last_name ?? '')));
            $saida[] = [
                'referencia' => 'intercorrencia:'.$l->id,
                'dados'      => [
                    'nome'  => $nome !== '' ? $nome : 'Funcionário sem nome',
                    'de'    => substr((string) $l->data, 0, 10),
                    'ate'   => substr((string) $l->data, 0, 10),
                    'desde' => substr((string) ($l->created_at ?? $l->data), 0, 10),
                ],
            ];
        }

        return $saida;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'intercorrencia:') ? substr($referencia, 15) : '';
        if ($businessId <= 0 || $id === '' || ! Schema::hasTable('ponto_intercorrencias')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $estado = DB::table('ponto_intercorrencias')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->value('estado');

        return $estado === null ? null : ['decidida' => $estado !== Intercorrencia::ESTADO_PENDENTE];
    }
}
