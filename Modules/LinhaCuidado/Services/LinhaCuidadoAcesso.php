<?php

namespace Modules\LinhaCuidado\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Regra única de acesso do LinhaCuidado (ADR 0461 D4 · US-LC-002). Usada pelo middleware, pelo
 * menu e por toda consulta das telas, para que menu, rota e lista nunca discordem.
 *
 *  1. pacote `linhacuidado_module` da empresa (superadmin dispensa só a permissão, nunca o pacote);
 *  2. permissão `linhacuidado.access`;
 *  3. alcance: com `linhacuidado.carteira` (ou superadmin) vê todos os planos da empresa; sem ela,
 *     só os planos em que é profissional ativo da equipe.
 *
 * Quem escreve o quê dentro do plano:
 *  - equipe e coordenador: `linhacuidado.editar` ou o coordenador do caso;
 *  - meta nova: `linhacuidado.editar`, o coordenador ou o próprio profissional (meta dele);
 *  - situação da meta: o responsável por ela, o coordenador ou `linhacuidado.editar`.
 *
 * O prontuário de cada profissão decide no seu módulo quem escreve; ele consulta o papel por
 * {@see self::membroDoUsuario()}. O ModuleUtil vem do container: os testes trocam o pacote por empresa.
 */
class LinhaCuidadoAcesso
{
    public const PACOTE = 'linhacuidado_module';

    public const PERMISSAO = 'linhacuidado.access';

    public const PERMISSAO_EDITAR = 'linhacuidado.editar';

    public const PERMISSAO_CARTEIRA = 'linhacuidado.carteira';

    /** Convidar profissional de outra associação e conferir registro de conselho (ADR 0472). */
    public const PERMISSAO_PROFISSIONAIS = 'linhacuidado.profissionais';

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }
        if (! $this->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }

    public function veCarteira(Authenticatable $user): bool
    {
        return $user->can(self::PERMISSAO_CARTEIRA) || $user->can('superadmin');
    }

    public function podeEditar(Authenticatable $user): bool
    {
        return $user->can(self::PERMISSAO_EDITAR) || $user->can('superadmin');
    }

    /**
     * Restringe a consulta de planos ao alcance do usuário. O escopo de empresa já vem do Model.
     *
     * @param  Builder<Plano>  $query
     * @return Builder<Plano>
     */
    public function restringir(Builder $query, Authenticatable $user): Builder
    {
        if ($this->veCarteira($user)) {
            return $query;
        }
        $uid = (int) $user->getAuthIdentifier();

        return $query->whereIn($query->qualifyColumn('id'), Membro::query()->ativos()
            ->where('tipo', 'profissional')->where('user_id', $uid)->select('plano_id'));
    }

    /** Plano no alcance do usuário, ou 404 (outra empresa ou fora da equipe dá o mesmo 404). */
    public function planoOuFalha(int $id, Authenticatable $user): Plano
    {
        return $this->restringir(Plano::query(), $user)->whereKey($id)->firstOrFail();
    }

    /** Membro profissional ativo do usuário no plano; null se não faz parte da equipe. */
    public function membroDoUsuario(Plano $plano, Authenticatable $user): ?Membro
    {
        return Membro::query()->ativos()
            ->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->first();
    }

    public function ehCoordenador(Plano $plano, Authenticatable $user): bool
    {
        return (bool) $this->membroDoUsuario($plano, $user)?->coordenador;
    }

    public function podeGerirEquipe(Plano $plano, Authenticatable $user): bool
    {
        return $this->podeEditar($user) || $this->ehCoordenador($plano, $user);
    }

    /** Pode criar meta para o responsável dado? O profissional cria só as dele. */
    public function podeCriarMeta(Plano $plano, Authenticatable $user, Membro $responsavel): bool
    {
        if ($this->podeGerirEquipe($plano, $user)) {
            return true;
        }

        return $responsavel->user_id !== null && $responsavel->user_id === (int) $user->getAuthIdentifier();
    }

    public function podeAlterarMeta(Meta $meta, Plano $plano, Authenticatable $user): bool
    {
        if ($this->podeGerirEquipe($plano, $user)) {
            return true;
        }
        $membro = $this->membroDoUsuario($plano, $user);

        return $membro !== null && $membro->id === $meta->responsavel_id;
    }
}
