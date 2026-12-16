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
     * Dos registros dados, os que têm rascunho aberto desta pessoa nesta empresa (UC-JUNICA-34: trocar de
     * conversa ou fechar a aba com rascunho aberto pergunta antes). Só diz o tipo e o id que já vieram.
     *
     * @param  list<array{tipo: string, id: int}>  $registros
     * @return list<array{tipo: string, id: int}>
     */
    public function abertosEntre(int $businessId, int $userId, array $registros): array
    {
        if ($businessId <= 0 || $userId <= 0 || $registros === []) {
            return [];
        }
        $achados = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('estado', 'aberto')
            ->where(function ($q) use ($registros) {
                foreach ($registros as $r) {
                    $q->orWhere(fn ($w) => $w->where('tipo', $r['tipo'])->where('registro_id', $r['id']));
                }
            })
            ->get(['tipo', 'registro_id'])
            ->map(fn ($r) => $r->tipo.'-'.$r->registro_id)
            ->all();

        return array_values(array_filter($registros, fn (array $r) => in_array($r['tipo'].'-'.$r['id'], $achados, true)));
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
     *
     * `$volta` (só com `salvo`): o que o módulo precisa para desfazer o que foi salvo (UC-JUNICA-38). Nulo
     * quando não há volta.
     *
     * @param  array<string, mixed>|null  $volta
     */
    public function fechar(int $businessId, int $userId, int $id, string $estado, ?string $tipo = null, ?int $registroId = null, ?array $volta = null): bool
    {
        if (! in_array($estado, ['salvo', 'descartado'], true)) {
            throw new \InvalidArgumentException("Estado de rascunho desconhecido: {$estado}");
        }
        $mudanca = ['estado' => $estado, 'updated_at' => now()];
        if ($estado === 'salvo' && $volta !== null) {
            $mudanca['volta'] = json_encode($volta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return DB::table(self::TABELA)
            ->where('id', $id)
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('estado', 'aberto')
            ->when($tipo !== null, fn ($q) => $q->where('tipo', $tipo))
            ->when($registroId !== null, fn ($q) => $q->where('registro_id', $registroId))
            ->update($mudanca) === 1;
    }

    /**
     * O que desfazer de um rascunho que esta pessoa salvou há menos de {@see self::MINUTOS_PARA_DESFAZER}
     * minutos, ou `null` (não era dela, de outra empresa ou registro, sem volta, já desfeito ou passou o tempo).
     *
     * @return array<string, mixed>|null
     */
    public function paraDesfazer(int $businessId, int $userId, int $id, string $tipo, int $registroId): ?array
    {
        $r = $this->salvosRecentes($businessId, $userId, $id, $tipo, $registroId)->first(['volta']);
        $volta = $r === null ? null : json_decode((string) $r->volta, true);

        return is_array($volta) ? $volta : null;
    }

    /**
     * O último rascunho que esta pessoa salvou neste registro e que ainda dá para desfazer, para o "Desfazer"
     * aparecer também na conversa (UC-JUNICA-38): `{id, volta, ate}`, ou `null`.
     *
     * @return array{id: int, volta: array<string, mixed>, ate: string}|null
     */
    public function ultimoParaDesfazer(int $businessId, int $userId, string $tipo, int $registroId): ?array
    {
        $r = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('tipo', $tipo)
            ->where('registro_id', $registroId)
            ->where('estado', 'salvo')
            ->whereNotNull('volta')
            ->where('updated_at', '>=', now()->subMinutes(self::MINUTOS_PARA_DESFAZER))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->first(['id', 'volta', 'updated_at']);
        $volta = $r === null ? null : json_decode((string) $r->volta, true);
        if (! is_array($volta)) {
            return null;
        }

        return [
            'id' => (int) $r->id,
            'volta' => $volta,
            'ate' => \Illuminate\Support\Carbon::parse($r->updated_at)->addMinutes(self::MINUTOS_PARA_DESFAZER)->toIso8601String(),
        ];
    }

    /** Marca o rascunho salvo como `desfeito`. Falso se ele já não podia ser desfeito (ver {@see self::paraDesfazer}). */
    public function desfeito(int $businessId, int $userId, int $id, string $tipo, int $registroId): bool
    {
        return $this->salvosRecentes($businessId, $userId, $id, $tipo, $registroId)
            ->update(['estado' => 'desfeito', 'updated_at' => now()]) === 1;
    }

    /** Quanto tempo depois de salvar a pessoa ainda pode desfazer (o mesmo da mensagem, UC-JUNICA-38). */
    public const MINUTOS_PARA_DESFAZER = 5;

    private function salvosRecentes(int $businessId, int $userId, int $id, string $tipo, int $registroId): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::TABELA)
            ->where('id', $id)
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('tipo', $tipo)
            ->where('registro_id', $registroId)
            ->where('estado', 'salvo')
            ->whereNotNull('volta')
            ->where('updated_at', '>=', now()->subMinutes(self::MINUTOS_PARA_DESFAZER));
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
