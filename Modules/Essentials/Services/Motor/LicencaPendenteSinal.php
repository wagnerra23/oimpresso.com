<?php

declare(strict_types=1);

namespace Modules\Essentials\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Services\LeaveRequestService;

/**
 * Sinal `licenca_pendente`: licença pedida no RH e ainda sem decisão.
 *
 * Fonte: `essentials_leaves` com status `pending`, que ainda não terminou ou terminou nos últimos
 * `dias` (padrão 60).
 *
 * Dado de funcionário: o fato leva só o nome, o período e há quantos dias espera. Nunca o tipo da
 * licença, o motivo ou a observação (podem ser dado de saúde, LGPD art. 11). Só leitura, com
 * `business_id` em toda consulta. Quem decide é a tela de Licenças, que confere o saldo.
 */
final class LicencaPendenteSinal implements SinaisDoModulo
{
    public const SINAL = 'licenca_pendente';

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('essentials_leaves')) {
            return [];
        }
        $dias = max(1, (int) ($parametros['dias'] ?? 60));

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $linhas = DB::table('essentials_leaves as l')
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'l.user_id')->where('u.business_id', '=', $businessId))
            ->where('l.business_id', $businessId)
            ->where('l.status', LeaveRequestService::STATUS_PENDING)
            ->where('l.end_date', '>=', $hoje->startOfDay()->subDays($dias)->toDateString())
            ->orderBy('l.id')
            ->get(['l.id', 'l.start_date', 'l.end_date', 'l.created_at', 'u.first_name', 'u.last_name']);

        $saida = [];
        foreach ($linhas as $l) {
            $nome = trim(((string) ($l->first_name ?? '')).' '.((string) ($l->last_name ?? '')));
            $inicio = substr((string) $l->start_date, 0, 10);
            $saida[] = [
                'referencia' => 'licenca:'.(int) $l->id,
                'dados'      => [
                    'nome'   => $nome !== '' ? $nome : 'Funcionário sem nome',
                    'de'     => $inicio,
                    'ate'    => substr((string) $l->end_date, 0, 10),
                    // Sem a data do pedido (linha antiga), a espera conta de hoje: não inventa atraso.
                    'desde'  => $l->created_at !== null ? substr((string) $l->created_at, 0, 10) : $hoje->toDateString(),
                    'limite' => $inicio,
                ],
            ];
        }

        return $saida;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'licenca:') ? (int) substr($referencia, 8) : 0;
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('essentials_leaves')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $licenca = DB::table('essentials_leaves')->where('business_id', $businessId)->where('id', $id)->first(['status']);

        return $licenca === null ? null : ['decidida' => $licenca->status !== LeaveRequestService::STATUS_PENDING];
    }
}
