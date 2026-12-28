<?php

declare(strict_types=1);

namespace Modules\Ponto\Services;

use App\Contracts\Ponto\PessoasNoPonto;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Modules\Ponto\Entities\Colaborador;

/** O Ponto visto pela Gestão (contrato do núcleo). Tier 0 (ADR 0093): business_id explícito. */
final class PessoasNoPontoService implements PessoasNoPonto
{
    public function __construct(private readonly FeriasService $ferias, private readonly JornadaDoDia $jornada)
    {
    }

    public function periodosDeFerias(int $businessId, int $userId, Carbon $hoje): array
    {
        $c = Colaborador::where('business_id', $businessId)->where('user_id', $userId)->first();

        return $c ? $this->ferias->periodos($c, $hoje) : [];
    }

    public function feriasVencendo(int $businessId, Carbon $hoje): array
    {
        $alertas = collect($this->ferias->alertas($businessId, $hoje));
        $donos = Colaborador::where('business_id', $businessId)->whereIn('id', $alertas->pluck('colaborador_id'))->pluck('user_id', 'id');

        return $alertas->map(fn ($a) => ['user_id' => (int) $donos[$a['colaborador_id']], 'vence' => $a['periodo']['concessivo_fim'], 'dias' => $a['periodo']['dias_para_vencer']])->values()->all();
    }

    public function marcacoesPorDia(int $businessId, array $escalas, CarbonInterface $inicio, CarbonInterface $fim): array
    {
        return $this->jornada->porPessoaEDia($businessId, $escalas, $inicio, $fim);
    }
}
