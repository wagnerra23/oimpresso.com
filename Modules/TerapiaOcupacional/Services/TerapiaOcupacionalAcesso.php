<?php

namespace Modules\TerapiaOcupacional\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;

/**
 * Regra única de acesso do TerapiaOcupacional (ADR 0461 D4 · US-TO-001). Usada pelo middleware, pelo menu
 * e por toda consulta, para que menu, rota e lista nunca discordem.
 *
 *  1. pacote `terapiaocupacional_module` e o do LinhaCuidado (de que depende), ambos da empresa;
 *  2. permissão `terapiaocupacional.access` (superadmin dispensa só a permissão, nunca o pacote);
 *  3. sigilo do conselho: o prontuário só abre para quem é TERAPEUTA OCUPACIONAL ATIVO na equipe do plano.
 *     Nem a carteira do LinhaCuidado nem outro profissional da equipe (o fisioterapeuta inclusive, que
 *     também é CREFITO) leem (fora → 404);
 *  4. escrever e aplicar instrumento: além de estar na equipe, o perfil CREFITO tem de estar completo
 *     (conselho, registro e UF). Sem isso → 403. O registro é assinado com esse CREFITO.
 *
 * Plano e equipe são do LinhaCuidado e são lidos SÓ pelos Models dele (Plano, Membro) e pelo
 * LinhaCuidadoAcesso — nunca por tabela (SCOPE.md). O ModuleUtil vem do container: os testes trocam o
 * pacote por empresa.
 */
class TerapiaOcupacionalAcesso
{
    public const PACOTE = 'terapiaocupacional_module';

    public const PERMISSAO = 'terapiaocupacional.access';

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }
        if (! $this->pacoteAtivo((int) $businessId) || ! app(LinhaCuidadoAcesso::class)->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }

    /**
     * Planos em que o usuário é terapeuta ocupacional ativo. O escopo de empresa já vem do Model do dono.
     *
     * @return Builder<Plano>
     */
    public function planos(Authenticatable $user): Builder
    {
        $query = Plano::query();

        return $query->whereIn($query->qualifyColumn('id'), Membro::query()->ativos()
            ->where('tipo', 'profissional')
            ->where('papel', (string) config('terapiaocupacional.papel'))
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->select('plano_id'));
    }

    /** Plano cujo prontuário o usuário abre, ou 404 (outra empresa, fora da equipe ou outra profissão). */
    public function planoOuFalha(int $id, Authenticatable $user): Plano
    {
        return $this->planos($user)->whereKey($id)->firstOrFail();
    }

    /** O vínculo do usuário como terapeuta ocupacional ativo no plano; null se não for. */
    public function membro(Plano $plano, Authenticatable $user): ?Membro
    {
        return Membro::query()->ativos()
            ->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')
            ->where('papel', (string) config('terapiaocupacional.papel'))
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->first();
    }

    /** Perfil CREFITO completo: conselho CREFITO, número de registro e UF. */
    public function temCrefito(?Membro $membro): bool
    {
        return $membro !== null
            && $membro->conselho === (string) config('terapiaocupacional.conselho')
            && trim((string) $membro->registro) !== ''
            && strlen(trim((string) $membro->uf)) === 2;
    }

    /** Só terapeuta ocupacional da equipe com CREFITO escreve no prontuário e aplica instrumento. */
    public function podeEscrever(Plano $plano, Authenticatable $user): bool
    {
        // CREFITO conferido na consulta pública (ADR 0472 · US-LC-017): sem isso, lê e não escreve.
        $membro = $this->membro($plano, $user);

        return $this->temCrefito($membro)
            && app(ConferenciaDoConselho::class)->podeEscreverNaProfissao($user, 'terapiaocupacional', (int) $plano->business_id, (string) $membro?->registro, (string) $membro?->uf);
    }
}