<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Support\Facades\DB;

/**
 * Selo da auditoria: cada fechamento assina as linhas novas junto com o selo anterior. Linha mudada,
 * apagada ou enfiada no meio aparece na conferência, com o trecho. Guarde o último selo fora do
 * servidor: ele prova que a corrente inteira é a mesma.
 */
final class SeloDaAuditoria
{
    /** Sela até o fim do dia anterior. Null quando não havia linha nova. */
    public function selar(): ?string
    {
        $ultimo = DB::table('acesso_selos')->orderByDesc('id')->first();
        $de = (int) ($ultimo->ate_id ?? 0) + 1;
        $ate = (int) DB::table('activity_log')->where('id', '>=', $de)->where('created_at', '<', now()->startOfDay()->toDateTimeString())->max('id');
        if ($ate < $de) {
            return null;
        }
        [$selo, $linhas] = $this->calcular($de, $ate, (string) ($ultimo->selo ?? ''));
        DB::table('acesso_selos')->insert(['de_id' => $de, 'ate_id' => $ate, 'linhas' => $linhas, 'selo' => $selo, 'created_at' => now()]);

        return $selo;
    }

    /**
     * Refaz a conta: do trecho que está no banco, pelo banco; do já arquivado, pelo arquivo. Arquivo que sumiu é problema.
     *
     * @return array{ok: bool, trechos: int, problemas: array<int, array{de: int, ate: int, quando: string, linhas: int, achadas: int}>}
     */
    public function conferir(): array
    {
        $anterior = '';
        $problemas = [];
        $trechos = 0;
        foreach (DB::table('acesso_selos')->orderBy('id')->cursor() as $s) {
            $trechos++;
            [$selo, $linhas] = $s->arquivado_em === null ? $this->calcular((int) $s->de_id, (int) $s->ate_id, $anterior)
                : $this->conta(ArquivoDaAuditoria::linhas($s), $anterior);
            if (! hash_equals((string) $s->selo, $selo)) {
                $problemas[] = ['de' => (int) $s->de_id, 'ate' => (int) $s->ate_id, 'quando' => (string) $s->created_at, 'linhas' => (int) $s->linhas, 'achadas' => $linhas];
            }
            $anterior = (string) $s->selo;
        }

        return ['ok' => $problemas === [], 'trechos' => $trechos, 'problemas' => $problemas];
    }

    /** @return array{0: string, 1: int} */
    private function calcular(int $de, int $ate, string $anterior): array
    {
        return $this->conta(DB::table('activity_log')->whereBetween('id', [$de, $ate])->orderBy('id')->lazyById(2000), $anterior);
    }

    /**
     * @param  iterable<\stdClass>  $linhas
     * @return array{0: string, 1: int}
     */
    private function conta(iterable $linhas, string $anterior): array
    {
        $h = hash_init('sha256', HASH_HMAC, (string) config('app.key'));
        hash_update($h, $anterior);
        $n = 0;
        // `business_id` e `reverted_*` ficam de fora: o sistema completa a empresa e marca o que foi desfeito.
        foreach ($linhas as $l) {
            $n++;
            hash_update($h, json_encode([(int) $l->id, $l->log_name, $l->description, $l->subject_type, $l->subject_id, $l->causer_type,
                $l->causer_id, $l->properties, (string) $l->created_at], JSON_INVALID_UTF8_SUBSTITUTE)."\n");
        }

        return [hash_final($h), $n];
    }
}
