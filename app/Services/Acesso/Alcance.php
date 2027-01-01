<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * O que a pessoa alcança além da função (UC-SEGU-39). Sem nada marcado, vale só a função, como sempre foi.
 *
 * - equipe: quem só vê as próprias vendas vê também as de quem é da equipe dela;
 * - centro: no Financeiro, a pessoa vê só as contas dos centros de custo marcados e as que ela mesma lançou.
 */
final class Alcance
{
    /** Para as consultas de "só as próprias vendas": a pessoa e a equipe dela. @return non-empty-list<int> */
    public static function equipe(int|string|null $userId): array
    {
        return array_values(array_unique([(int) $userId, ...self::de((int) $userId, 'equipe')]));
    }

    /** O recorte da lista de vendas (`SellController@inertiaList`): sem `direct_sell.view`, só as vendas da pessoa e da equipe. Usar com `->tap()`. */
    public static function vendas(): \Closure
    {
        return static function ($consulta): void {
            $pessoa = auth()->user();
            if (! $pessoa instanceof User || $pessoa->can('direct_sell.view')) {
                return;
            }
            $consulta->where(static function ($q) use ($pessoa): void {
                if ($pessoa->hasAnyPermission(['view_own_sell_only', 'access_own_shipping'])) {
                    $q->whereIn('transactions.created_by', self::equipe($pessoa->id));
                }
                if ($pessoa->hasAnyPermission(['view_commission_agent_sell', 'access_commission_agent_shipping'])) {
                    $q->orWhereIn('transactions.commission_agent', self::equipe($pessoa->id));
                }
            });
        };
    }

    /** @return list<int> vazio = vê todos os centros */
    public static function centros(User $pessoa): array
    {
        $centros = self::de((int) $pessoa->id, 'centro');

        return $centros === [] || app(ProtecaoDeConta::class)->administra($pessoa, (int) $pessoa->business_id) ? [] : $centros;
    }

    /** @return array{equipe: array<int, list<int>>, centro: array<int, list<int>>, centros: list<array{id: int, nome: string}>} */
    public function daEmpresa(int $businessId): array
    {
        $por = ['equipe' => [], 'centro' => []];
        foreach (DB::table('acesso_alcances')->where('business_id', $businessId)->orderBy('alvo_id')->get(['user_id', 'tipo', 'alvo_id']) as $l) {
            $por[$l->tipo][(int) $l->user_id][] = (int) $l->alvo_id;
        }

        return $por + ['centros' => app()->bound(TitulosDaPessoa::class) ? app(TitulosDaPessoa::class)->centros($businessId) : []];
    }

    /** @param list<int> $equipe @param list<int> $centros */
    public function salvar(User $pessoa, array $equipe, array $centros): void
    {
        $biz = (int) $pessoa->business_id;
        $novos = ['equipe' => array_values(array_diff(array_unique(array_map(intval(...), $equipe)), [(int) $pessoa->id])), 'centro' => array_values(array_unique(array_map(intval(...), $centros)))];
        $antes = ['equipe' => implode(', ', self::de((int) $pessoa->id, 'equipe')), 'centro' => implode(', ', self::de((int) $pessoa->id, 'centro'))];
        DB::transaction(function () use ($pessoa, $biz, $novos): void {
            DB::table('acesso_alcances')->where('user_id', $pessoa->id)->delete();
            foreach ($novos as $tipo => $alvos) {
                DB::table('acesso_alcances')->insert(array_map(fn (int $a) => ['business_id' => $biz, 'user_id' => $pessoa->id, 'tipo' => $tipo, 'alvo_id' => $a, 'created_at' => now()], $alvos));
            }
        });
        app(RegistroDeAcesso::class)->mudou($pessoa, 'acesso_alterado', $antes, ['equipe' => implode(', ', $novos['equipe']), 'centro' => implode(', ', $novos['centro'])], $biz);
    }

    /** @return list<int> */
    private static function de(int $userId, string $tipo): array
    {
        try {
            return DB::table('acesso_alcances')->where('user_id', $userId)->where('tipo', $tipo)->orderBy('alvo_id')->pluck('alvo_id')->map(fn ($v) => (int) $v)->values()->all();
        } catch (QueryException) {
            return []; // tabela ainda não migrada: vale só a função
        }
    }
}
