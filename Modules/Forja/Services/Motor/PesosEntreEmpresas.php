<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aprendizado entre empresas, só em contagem agregada (ADR 0496 item 5).
 *
 * Soma sucessos e tentativas de `forja_motor_pesos` por tipo de ação (acao_chave),
 * só das empresas que deixam compartilhar (`forja_motor_politicas.compartilha_aprendizado`,
 * padrão sim; empresa sem política conta como sim) e só quando ao menos
 * `projectmgmt.motor.pesos_globais_min_empresas` (padrão 5) empresas diferentes
 * contribuem (k-anonimato). O resultado vai para `forja_motor_pesos_globais`: uma linha
 * por acao_chave com as somas e o número de empresas — nenhum id de empresa, cliente,
 * valor ou nome. Ação que caiu abaixo do mínimo perde a linha na recontagem.
 *
 * SUPERADMIN: esta é a única leitura do motor que atravessa empresas. Ela usa o query
 * builder direto (sem model, logo sem o escopo por empresa) porque precisa somar as
 * contagens de todas as empresas que compartilham; o que sai daqui é só a soma por
 * acao_chave, e o business_id é usado apenas para contar empresas distintas e para
 * aplicar a escolha de cada uma (compartilha_aprendizado), nunca é gravado.
 */
final class PesosEntreEmpresas
{
    public const TABELA = 'forja_motor_pesos_globais';

    /**
     * Recalcula a tabela global inteira (idempotente).
     *
     * @return array{acoes: int, removidas: int, abaixo_do_minimo: int, min_empresas: int}
     */
    public function recalcular(CarbonImmutable $hoje): array
    {
        $min = max(1, (int) config('projectmgmt.motor.pesos_globais_min_empresas', 5));

        // SUPERADMIN: soma entre empresas, filtrada pela escolha de cada business_id (ver docblock).
        $somas = DB::table('forja_motor_pesos as p')
            ->leftJoin('forja_motor_politicas as pol', 'pol.business_id', '=', 'p.business_id')
            ->where(function ($q): void {
                $q->whereNull('pol.id')->orWhere('pol.compartilha_aprendizado', true);
            })
            ->where('p.tentativas', '>', 0)
            ->groupBy('p.acao_chave')
            ->selectRaw('p.acao_chave as acao_chave, SUM(p.sucessos) as sucessos, SUM(p.tentativas) as tentativas, COUNT(DISTINCT p.business_id) as empresas')
            ->get();

        $validas = [];
        $abaixo = 0;
        foreach ($somas as $linha) {
            if ((int) $linha->empresas < $min) {
                $abaixo++;

                continue;
            }
            $t = (int) $linha->tentativas;
            $validas[(string) $linha->acao_chave] = [
                'sucessos'   => min($t, (int) $linha->sucessos),
                'tentativas' => $t,
                'empresas'   => (int) $linha->empresas,
            ];
        }

        $removidas = 0;
        DB::transaction(function () use ($validas, $hoje, &$removidas): void {
            $removidas = DB::table(self::TABELA)
                ->when($validas !== [], fn ($q) => $q->whereNotIn('acao_chave', array_keys($validas)))
                ->delete();

            foreach ($validas as $acaoChave => $v) {
                DB::table(self::TABELA)->updateOrInsert(
                    ['acao_chave' => $acaoChave],
                    $v + ['atualizado_em' => $hoje->toDateString()],
                );
            }
        });

        return ['acoes' => count($validas), 'removidas' => $removidas, 'abaixo_do_minimo' => $abaixo, 'min_empresas' => $min];
    }

    /**
     * Taxas globais para o ciclo, por acao_chave. Vazio se a tabela ainda não existe
     * (fase 3 não migrada) — aí o ciclo usa só o histórico da empresa.
     *
     * @return array<string, array{sucessos: int, tentativas: int}>
     */
    public static function globais(): array
    {
        if (! Schema::hasTable(self::TABELA)) {
            return [];
        }

        $saida = [];
        foreach (DB::table(self::TABELA)->get(['acao_chave', 'sucessos', 'tentativas']) as $g) {
            $saida[(string) $g->acao_chave] = ['sucessos' => (int) $g->sucessos, 'tentativas' => (int) $g->tentativas];
        }

        return $saida;
    }
}
