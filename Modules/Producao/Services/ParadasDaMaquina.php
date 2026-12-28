<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Producao\ParadaDeMaquina;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Posto;
use Modules\Producao\Entities\Programacao;
use Modules\Producao\Exceptions\ApontamentoRecusado;

/**
 * Parada marcada da máquina (US-COMVIS-047). A parada ocupa o posto: `conferir` recusa a etapa que cairia nela (alocar e
 * reprogramar) e `depois` empurra a etapa que o roteiro programaria em cima dela. Marcar a parada sobre etapa que ainda
 * não começou é recusado, com o horário da etapa: primeiro se move a etapa. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class ParadasDaMaquina implements ParadaDeMaquina
{
    public function maquinas(int $businessId): array
    {
        return Posto::query()->where('business_id', $businessId)->where('ativo', true)->orderBy('nome')->get(['id', 'nome'])
            ->map(fn (Posto $p) => ['id' => (int) $p->id, 'nome' => (string) $p->nome])->values()->all();
    }

    public function proximas(int $businessId): array
    {
        return DB::table('pcp_paradas_maquina as p')->join('pcp_postos as m', fn ($j) => $j->on('m.id', '=', 'p.posto_id')->on('m.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->where('p.fim', '>', now())->orderBy('p.inicio')->limit(100)->get(['p.id', 'm.nome', 'p.inicio', 'p.fim', 'p.motivo'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'maquina' => (string) $p->nome, 'inicio' => Carbon::parse($p->inicio)->format('Y-m-d H:i'), 'fim' => Carbon::parse($p->fim)->format('Y-m-d H:i'), 'motivo' => (string) $p->motivo])->values()->all();
    }

    public function marcar(int $businessId, int $postoId, Carbon $inicio, Carbon $fim, string $motivo, ?int $userId): int
    {
        if ($fim->lessThanOrEqualTo($inicio)) {
            throw new \DomainException('O fim da parada vem depois do início.');
        }
        if (trim($motivo) === '') {
            throw new \DomainException('Diga o motivo da parada.');
        }

        return DB::transaction(function () use ($businessId, $postoId, $inicio, $fim, $motivo, $userId) {
            Posto::query()->where('business_id', $businessId)->lockForUpdate()->find($postoId) ?? throw (new ModelNotFoundException)->setModel(Posto::class, [$postoId]);
            $etapa = Programacao::query()->where('business_id', $businessId)->where('posto_id', $postoId)->whereIn('status', ['pendente', 'iniciada'])
                ->where('inicio_previsto', '<', $fim)->where('fim_previsto', '>', $inicio)->orderBy('inicio_previsto')->first();
            if ($etapa !== null) {
                throw new \DomainException("Há etapa nesta máquina em {$etapa->inicio_previsto->format('d/m H:i')} ({$etapa->nome}). Mova a etapa e marque a parada de novo.");
            }
            if (($outra = $this->conflito($businessId, $postoId, $inicio, $fim)) !== null) {
                throw new \DomainException('Já há parada marcada nesse horário: '.$outra->motivo.'.');
            }

            return (int) DB::table('pcp_paradas_maquina')->insertGetId(['business_id' => $businessId, 'posto_id' => $postoId, 'inicio' => $inicio, 'fim' => $fim,
                'motivo' => mb_substr(trim($motivo), 0, 150), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public function desmarcar(int $businessId, int $id): void
    {
        DB::table('pcp_paradas_maquina')->where('business_id', $businessId)->where('id', $id)->delete() || throw (new ModelNotFoundException)->setModel(Posto::class, [$id]);
    }

    /** @throws ApontamentoRecusado a máquina está parada naquele horário */
    public function conferir(int $businessId, ?int $postoId, Carbon $inicio, Carbon $fim): void
    {
        $p = $postoId === null ? null : $this->conflito($businessId, $postoId, $inicio, $fim);
        if ($p !== null) {
            $ate = Carbon::parse($p->fim)->format('d/m H:i');
            throw new ApontamentoRecusado(ApontamentoRecusado::MAQUINA_PARADA, "Máquina parada até {$ate}: {$p->motivo}. Escolha outro horário.", ['posto_id' => $postoId, 'ate' => $ate]);
        }
    }

    /** O primeiro início, a partir de `$inicio`, em que a etapa cabe sem cair em parada. */
    public function depois(int $businessId, ?int $postoId, Carbon $inicio, int $minutos): Carbon
    {
        while ($postoId !== null && ($p = $this->conflito($businessId, $postoId, $inicio, $inicio->copy()->addMinutes(max(1, $minutos)))) !== null) {
            $inicio = Carbon::parse($p->fim);
        }

        return $inicio;
    }

    private function conflito(int $businessId, int $postoId, Carbon $inicio, Carbon $fim): ?object
    {
        return DB::table('pcp_paradas_maquina')->where('business_id', $businessId)->where('posto_id', $postoId)->where('inicio', '<', $fim)->where('fim', '>', $inicio)->orderByDesc('fim')->first();
    }
}
