<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Acesso\Alcance;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Spatie\Permission\Models\Permission;

/**
 * As duas pessoas que só veem parte das contas (US-FIN-102): a da outra loja, com `por_loja` ligada, e a que tem centro de
 * custo marcado em Segurança e todas as lojas. Uso: `->with(PessoaLimitada::TIPOS)`.
 */
final class PessoaLimitada
{
    public const TIPOS = ['loja', 'centro'];

    /** Limita a pessoa. Devolve ela de novo, sem o que já estava lido. */
    public static function limitar(User $u, string $tipo): User
    {
        $biz = (int) $u->business_id;
        if ($tipo === 'loja') {
            app(RecursosDoFinanceiro::class)->definir($biz, 'por_loja', true, (int) $u->id);
            $loja = Permission::findOrCreate('location.'.EstoqueFixture::locationId($biz, '-PL-'.uniqid()), 'web');
            Permission::findOrCreate('access_all_locations', 'web');
            $u->revokePermissionTo('access_all_locations');
            $u->givePermissionTo($loja);
        } else {
            $u->givePermissionTo(Permission::findOrCreate('access_all_locations', 'web'));
            app(Alcance::class)->salvar($u, [], [self::centro($biz)]);
        }

        return User::query()->findOrFail($u->id);
    }

    /** Só `$loja` tem movimento na empresa: o das outras, também o que sobrou de outros testes no banco, vai para ela. */
    public static function movimentoSoEm(int $biz, int $loja): void
    {
        $outras = DB::table('business_locations')->where('business_id', $biz)->where('id', '!=', $loja)->pluck('id');
        foreach (['transactions' => 'location_id', 'cash_registers' => 'location_id', 'repair_job_sheets' => 'location_id', 'oficina_os_fichas' => 'location_id', 'comvis_os' => 'producao_location_id'] as $tabela => $coluna) {
            Schema::hasTable($tabela) && DB::table($tabela)->whereIn($coluna, $outras)->update([$coluna => $loja]);
        }
        DB::table('variation_location_details')->whereIn('location_id', $outras)->delete();
    }

    public static function centro(int $biz): int
    {
        return (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $biz, 'codigo' => 'PL'.substr(uniqid(), -5), 'nome' => 'Centro PL', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
}
