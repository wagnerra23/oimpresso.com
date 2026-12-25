<?php

declare(strict_types=1);

namespace App\Services\MigracaoDeEmpresa;

use Illuminate\Support\Facades\DB;

/**
 * Desfaz uma migração pela lista de volta, numa transação só. O que nasceu no destino depois dela e aponta para registro
 * que volta (a baixa do título, a mensagem da conversa) volta junto. Valor que alguém mudou depois é mantido e contado.
 */
final class Volta
{
    /** @return array{voltaram: int, acompanharam: int, mudados_depois: int} */
    public function desfazer(int $migracaoId, bool $gravar): array
    {
        $mapa = new Mapa((array) config('migracao_empresa'));

        DB::beginTransaction();
        try {
            $m = DB::table('empresa_migracoes')->where('id', $migracaoId)->lockForUpdate()->first();
            if ($m === null || $m->situacao !== 'feita') {
                throw new MigracaoRecusada(["A migração {$migracaoId} não existe ou já foi desfeita."]);
            }
            if (DB::table('empresa_migracoes')->where('id', '>', $migracaoId)->where('situacao', 'feita')
                ->where(fn ($q) => $q->whereIn('origem_id', [$m->origem_id, $m->destino_id])->orWhereIn('destino_id', [$m->origem_id, $m->destino_id]))->exists()) {
                throw new MigracaoRecusada(['Há uma migração mais nova destas empresas. Desfaça aquela antes.']);
            }
            $itens = fn (string $tipo) => DB::table('empresa_migracao_itens')->where('migracao_id', $migracaoId)->where('tipo', $tipo);

            $voltaram = $acompanharam = 0;
            foreach ($itens('empresa')->distinct()->pluck('tabela') as $t) {
                $pk = (string) $mapa->tabelas[$t];
                // O id é número ou texto conforme a tabela: comparar como texto usaria a tabela inteira.
                $itens('empresa')->where('tabela', $t)->orderBy('id')->select(['id', 'registro_id'])->chunkById(2000, function ($lote) use ($t, $pk, $m, $mapa, &$voltaram): void {
                    $voltaram += DB::table($t)->whereIn($pk, $lote->pluck('registro_id'))->where('business_id', $m->destino_id)
                        ->update(['business_id' => $m->origem_id] + $mapa->semMexerNaData($t));
                });
            }

            $mudados = 0;
            foreach ($itens('valor')->orderByDesc('id')->lazyByIdDesc(2000) as $i) {
                $pk = $mapa->tabelas[$i->tabela] ?? 'id';
                $q = DB::table($i->tabela)->where($pk, $i->registro_id);
                $agora = (clone $q)->value($i->coluna);
                if (! self::igual($agora === null ? null : (string) $agora, $i->depois)) {
                    $mudados++;

                    continue;
                }
                $q->update([$i->coluna => $i->antes] + $mapa->semMexerNaData($i->tabela));
            }
            foreach ($itens('criada')->get() as $i) {
                DB::table($i->tabela)->where((array) json_decode((string) $i->antes, true))->delete();
            }
            foreach ($itens('apagada')->get() as $i) {
                DB::table($i->tabela)->insertOrIgnore((array) json_decode((string) $i->antes, true));
            }

            // Quem nasceu depois segue o registro de origem, até não sobrar ninguém.
            do {
                $n = 0;
                foreach ($mapa->vinculos as ['tabela' => $t, 'coluna' => $c, 'pai' => $p]) {
                    if ($p === 'users' || ! isset($mapa->tabelas[$p], $mapa->tabelas[$t]) || $mapa->fica($t)) {
                        continue;
                    }
                    $pk = $mapa->tabelas[$t];
                    $ids = DB::table("{$t} as f")->join("{$p} as p", "p.{$mapa->tabelas[$p]}", '=', "f.{$c}")->where('f.business_id', $m->destino_id)->where('p.business_id', $m->origem_id)->pluck("f.{$pk}");
                    foreach ($ids->chunk(2000) as $lote) {
                        $n += DB::table($t)->whereIn($pk, $lote)->where('business_id', $m->destino_id)->update(['business_id' => $m->origem_id] + $mapa->semMexerNaData($t));
                    }
                }
                $acompanharam += $n;
            } while ($n > 0);

            DB::table('empresa_migracoes')->where('id', $migracaoId)->update(['situacao' => 'desfeita', 'desfeita_em' => now(), 'updated_at' => now()]);
            $gravar ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return ['voltaram' => $voltaram, 'acompanharam' => $acompanharam, 'mudados_depois' => $mudados];
    }

    /** O banco devolve JSON e número com outra escrita (espaço, casas); o valor é o mesmo. */
    private static function igual(?string $agora, ?string $gravado): bool
    {
        if ($agora === $gravado) {
            return true;
        }
        if ($agora === null || $gravado === null) {
            return false;
        }
        if (is_numeric($agora) && is_numeric($gravado)) {
            return (float) $agora === (float) $gravado;
        }
        $a = json_decode($agora, true);

        return is_array($a) && $a == json_decode($gravado, true);
    }
}
