<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

use Illuminate\Support\Carbon;

/**
 * Parada marcada de uma máquina do PCP (manutenção), vista de fora do Modules/Producao.
 *
 * Quem implementa é `Modules\Producao\Services\ParadasDaMaquina`. Enquanto a parada existe, nenhuma etapa pode ser posta
 * na máquina naquele horário. Sem o módulo, a interface não está ligada: confira `app()->bound(ParadaDeMaquina::class)`.
 */
interface ParadaDeMaquina
{
    /** @return list<array{id: int, nome: string}> máquinas ativas da empresa */
    public function maquinas(int $businessId): array;

    /** @return list<array{id: int, maquina: string, inicio: string, fim: string, motivo: string}> paradas que ainda não acabaram */
    public function proximas(int $businessId): array;

    /**
     * @return int id da parada
     *
     * @throws \DomainException horário inválido ou com etapa já marcada (diz quais)
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException máquina de outra empresa
     */
    public function marcar(int $businessId, int $postoId, Carbon $inicio, Carbon $fim, string $motivo, ?int $userId): int;

    /** @throws \Illuminate\Database\Eloquent\ModelNotFoundException parada de outra empresa */
    public function desmarcar(int $businessId, int $id): void;
}
