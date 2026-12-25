<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Selo da auditoria: cada fechamento assina as linhas novas junto com o selo anterior. Linha mudada,
 * apagada ou enfiada no meio aparece na conferência, com o trecho. A lista dos selos fica também em arquivo
 * ({@see TestemunhoDoSelo}): trecho que sumiu do banco inteiro, com o selo, aparece por ela.
 */
final class SeloDaAuditoria
{
    public const APAGADO = '{"apagado":true}';

    /** Sela até o fim do dia anterior. Null quando não havia linha nova. */
    public function selar(): ?string
    {
        $ultimo = DB::table('acesso_selos')->orderByDesc('id')->first();
        $de = (int) ($ultimo->ate_id ?? 0) + 1;
        $ate = (int) DB::table('activity_log')->where('id', '>=', $de)->where('created_at', '<', now()->startOfDay()->toDateTimeString())->max('id');
        if ($ate < $de) {
            // Sem linha nova, ainda assim anota o selo que na noite dele não coube na lista. Lista que sumiu não é refeita aqui: fica o aviso.
            if ($ultimo !== null && ! TestemunhoDoSelo::estado()['sumiu']) {
                TestemunhoDoSelo::anotar();
            }

            return null;
        }
        [$selo, $linhas] = $this->calcular($de, $ate, self::paraOProximo($ultimo));
        DB::table('acesso_selos')->insert(['de_id' => $de, 'ate_id' => $ate, 'linhas' => $linhas, 'selo' => $selo, 'created_at' => now()]);
        TestemunhoDoSelo::anotar();

        return $selo;
    }

    /**
     * Apaga a pedido o conteúdo destas linhas (quem mexeu e quando continuam) sem parecer adulteração: cada trecho selado é
     * conferido antes e só o que fecha a conta é selado de novo. O que já não fechava continua acusando.
     *
     * @param  \Closure(Builder): mixed  $quais  filtra as linhas de `activity_log`
     * @param  array<int, string>  $novos  id => o conteúdo que fica, quando só uma parte sai
     */
    public function apagarConteudo(\Closure $quais, array $novos = []): int
    {
        $linhas = function () use ($quais): Builder {
            $q = DB::table('activity_log')->where(fn (Builder $w) => $w->whereNull('properties')->orWhere('properties', '!=', self::APAGADO));
            $quais($q);

            return $q;
        };

        return DB::transaction(function () use ($linhas, $novos): int {
            $trechos = [];
            if (Schema::hasColumn('acesso_selos', 'selo_original')) {
                $anterior = '';
                foreach (DB::table('acesso_selos')->orderBy('id')->lockForUpdate()->get() as $s) {
                    if ($s->arquivado_em === null && $linhas()->whereBetween('id', [$s->de_id, $s->ate_id])->exists()
                        && hash_equals((string) $s->selo, $this->calcular((int) $s->de_id, (int) $s->ate_id, $anterior, $s->selo_original)[0])) {
                        $trechos[] = [$s, $anterior];
                    }
                    $anterior = self::paraOProximo($s);
                }
            }
            $n = 0;
            foreach ($novos as $id => $fica) {
                $n += $linhas()->where('id', $id)->update(['properties' => $fica]);
            }
            $n += $novos === [] ? $linhas()->update(['properties' => self::APAGADO]) : 0;
            foreach ($trechos as [$s, $anterior]) {
                $novo = $this->calcular((int) $s->de_id, (int) $s->ate_id, $anterior, self::paraOProximo($s))[0];
                DB::table('acesso_selos')->where('id', $s->id)->update(['selo' => $novo, 'selo_original' => self::paraOProximo($s), 'refeito_em' => now()]);
                TestemunhoDoSelo::refeito((int) $s->id, $novo);
            }

            return $n;
        });
    }

    /** O selo que o trecho seguinte assinou: o de antes, quando este foi refeito. */
    public static function paraOProximo(?\stdClass $s): string
    {
        return (string) ($s->selo_original ?? $s->selo ?? '');
    }

    /**
     * Refaz a conta: do trecho que está no banco, pelo banco; do já arquivado, pelo arquivo. Arquivo que sumiu é problema.
     *
     * Compara com a lista guardada fora do banco: selo que falta, foi trocado, cobre outra quantidade de linhas ou diz que foi
     * refeito sem o sistema ter refeito também é problema. Lista que sumiu é aviso à parte.
     *
     * @return array{ok: bool, trechos: int, testemunhados: int, lista: string|null, voltas: list<array{quando: string, motivo: string}>, problemas: array<int, array{de: int, ate: int, quando: string, linhas: int, achadas: int}>}
     */
    public function conferir(): array
    {
        $anterior = '';
        $problemas = [];
        $trechos = $vistos = 0;
        $proximo = 1;
        $fora = TestemunhoDoSelo::estado();
        $testemunho = $fora['selos'];
        foreach (DB::table('acesso_selos')->orderBy('id')->cursor() as $s) {
            $trechos++;
            $guardado = $testemunho[(int) $s->id] ?? null;
            [$selo, $linhas] = $s->arquivado_em === null ? $this->calcular((int) $s->de_id, (int) $s->ate_id, $anterior, $s->selo_original ?? null)
                : $this->conta(ArquivoDaAuditoria::linhas($s), $anterior, $s->selo_original ?? null);
            if ($guardado !== null && hash_equals($guardado['selo'], self::paraOProximo($s)) && $guardado['linhas'] === $linhas
                && (($s->selo_original ?? null) === null || in_array((string) $s->selo, $guardado['refeitos'], true))) {
                unset($testemunho[(int) $s->id]);
                $vistos++;
            }
            // Cada trecho começa onde o de antes acabou.
            if ((int) $s->de_id !== $proximo || ! hash_equals((string) $s->selo, $selo)) {
                $problemas[] = ['de' => (int) $s->de_id, 'ate' => (int) $s->ate_id, 'quando' => (string) $s->created_at, 'linhas' => (int) $s->linhas, 'achadas' => $linhas];
            }
            $anterior = self::paraOProximo($s);
            $proximo = (int) $s->ate_id + 1;
        }
        foreach ($testemunho as $t) {
            if (! in_array($t['de'], array_column($problemas, 'de'), true)) {
                $problemas[] = ['de' => $t['de'], 'ate' => $t['ate'], 'quando' => $t['quando'], 'linhas' => $t['linhas'], 'achadas' => 0];
            }
        }

        $lista = match (true) {
            $fora['sumiu'] => 'O arquivo com a lista dos selos sumiu.',
            $fora['recomecou'] !== null => "A lista dos selos sumiu e foi refeita em {$fora['recomecou']} com o que havia no banco.",
            default => null,
        };

        return ['ok' => $problemas === [] && $lista === null, 'trechos' => $trechos, 'testemunhados' => $vistos, 'lista' => $lista, 'voltas' => $fora['voltas'], 'problemas' => $problemas];
    }

    /** @return array{0: string, 1: int} */
    private function calcular(int $de, int $ate, string $anterior, ?string $original = null): array
    {
        return $this->conta(DB::table('activity_log')->whereBetween('id', [$de, $ate])->orderBy('id')->lazyById(2000), $anterior, $original);
    }

    /**
     * @param  iterable<\stdClass>  $linhas
     * @param  string|null  $original  o selo de antes, quando o trecho foi refeito: entra na conta, e não se troca sem a chave
     * @return array{0: string, 1: int}
     */
    private function conta(iterable $linhas, string $anterior, ?string $original = null): array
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

        if ($original !== null) {
            hash_update($h, 'refeito '.$original);
        }

        return [hash_final($h), $n];
    }
}
