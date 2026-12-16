<?php

declare(strict_types=1);

namespace App\Services\Jana;

use Illuminate\Support\Facades\DB;

/**
 * Os rascunhos da Jana guardados no servidor, que a tela ao lado lê e destaca (UC-JUNICA-34).
 *
 * Toda consulta filtra por empresa E por pessoa (Tier 0): um rascunho só aparece para quem pediu,
 * na empresa em que pediu. Esta classe não muda o registro; só guarda e fecha a proposta.
 */
final class RascunhosAoLado
{
    private const TABELA = 'jana_rascunhos';

    /**
     * Guarda a proposta e fecha as abertas anteriores da mesma pessoa para o mesmo registro.
     *
     * @param  list<array<string, mixed>>  $campos
     */
    public function guardar(int $businessId, int $userId, string $tipo, int $registroId, array $campos, ?string $motivo): int
    {
        return DB::transaction(function () use ($businessId, $userId, $tipo, $registroId, $campos, $motivo) {
            $this->abertos($businessId, $userId, $tipo, $registroId)->update(['estado' => 'substituido', 'updated_at' => now()]);

            return (int) DB::table(self::TABELA)->insertGetId([
                'business_id' => $businessId,
                'user_id' => $userId,
                'tipo' => $tipo,
                'registro_id' => $registroId,
                'campos' => json_encode($campos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'motivo' => $motivo !== null ? mb_substr($motivo, 0, 280) : null,
                'estado' => 'aberto',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * O rascunho aberto desta pessoa para este registro, ou `null`.
     *
     * @return array{id: int, campos: list<array<string, mixed>>, motivo: string|null}|null
     */
    public function aberto(int $businessId, int $userId, string $tipo, int $registroId): ?array
    {
        $r = $this->abertos($businessId, $userId, $tipo, $registroId)->orderByDesc('id')->first(['id', 'campos', 'motivo']);
        if ($r === null) {
            return null;
        }
        $campos = json_decode((string) $r->campos, true);

        return ['id' => (int) $r->id, 'campos' => is_array($campos) ? array_values($campos) : [], 'motivo' => $r->motivo];
    }

    /**
     * Um rascunho aberto pelo id, se for desta pessoa, desta empresa e deste registro (UC-JUNICA-37: o Salvar
     * confere o valor de antes contra o registro de agora antes de gravar).
     *
     * @return array{id: int, campos: list<array<string, mixed>>, motivo: string|null}|null
     */
    public function abertoPorId(int $businessId, int $userId, int $id, string $tipo, int $registroId): ?array
    {
        $r = $this->abertos($businessId, $userId, $tipo, $registroId)->where('id', $id)->first(['id', 'campos', 'motivo']);
        if ($r === null) {
            return null;
        }
        $campos = json_decode((string) $r->campos, true);

        return ['id' => (int) $r->id, 'campos' => is_array($campos) ? array_values($campos) : [], 'motivo' => $r->motivo];
    }

    /**
     * Fecha um rascunho aberto desta pessoa: `salvo` ou `descartado`. Falso se não era dela,
     * de outra empresa, de outro registro ou já estava fechado.
     */
    public function fechar(int $businessId, int $userId, int $id, string $estado, ?string $tipo = null, ?int $registroId = null): bool
    {
        if (! in_array($estado, ['salvo', 'descartado'], true)) {
            throw new \InvalidArgumentException("Estado de rascunho desconhecido: {$estado}");
        }

        return DB::table(self::TABELA)
            ->where('id', $id)
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('estado', 'aberto')
            ->when($tipo !== null, fn ($q) => $q->where('tipo', $tipo))
            ->when($registroId !== null, fn ($q) => $q->where('registro_id', $registroId))
            ->update(['estado' => $estado, 'updated_at' => now()]) === 1;
    }

    private function abertos(int $businessId, int $userId, string $tipo, int $registroId): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('tipo', $tipo)
            ->where('registro_id', $registroId)
            ->where('estado', 'aberto');
    }
}
