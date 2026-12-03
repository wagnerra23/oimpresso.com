<?php

namespace Modules\ServicoSocial\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\ServicoSocial\Entities\Perfil;

/**
 * Regra única de acesso do ServicoSocial (ADR 0461 · US-SS-001/002/003). Usada pelo middleware,
 * pelo menu e por toda consulta das telas.
 *
 *  1. pacote `servicosocial_module` da empresa (superadmin dispensa só a permissão, nunca o pacote);
 *  2. permissão `servicosocial.access`;
 *  3. alcance do plano: o MESMO do LinhaCuidado, pela regra do módulo dono
 *     ({@see LinhaCuidadoAcesso::restringir()}) — fora do alcance ou outra empresa dá 404;
 *  4. papel na equipe: lido do Model do LinhaCuidado ({@see Membro}); cada profissão escreve só a sua seção;
 *  5. sigiloso (Res. CFESS 556/2009): só assistente social com perfil CRESS ativo nesta empresa.
 *     Nem superadmin nem `servicosocial.gerir` abrem — o gestor registra perfis e o desligamento
 *     sem ler o conteúdo.
 */
class ServicoSocialAcesso
{
    public const PACOTE = 'servicosocial_module';

    public const PERMISSAO = 'servicosocial.access';

    public const PERMISSAO_GERIR = 'servicosocial.gerir';

    public const PAPEL_AS = 'assistente_social';

    public function __construct(private readonly LinhaCuidadoAcesso $linha) {}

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

    public function podeGerir(Authenticatable $user): bool
    {
        return $user->can(self::PERMISSAO_GERIR) || $user->can('superadmin');
    }

    /**
     * Planos no alcance do usuário, pela regra do LinhaCuidado.
     *
     * @return Builder<Plano>
     */
    public function planos(Authenticatable $user): Builder
    {
        return $this->linha->restringir(Plano::query(), $user);
    }

    public function planoOuFalha(int $id, Authenticatable $user): Plano
    {
        return $this->linha->planoOuFalha($id, $user);
    }

    /** Membro profissional ativo do usuário no plano com o papel dado (Model do LinhaCuidado). */
    public function membroComPapel(Plano $plano, Authenticatable $user, string $papel): ?Membro
    {
        return Membro::query()->ativos()
            ->where('business_id', $plano->business_id)
            ->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')
            ->where('papel', $papel)
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->first();
    }

    public function perfilAtivo(Authenticatable $user, int $businessId): ?Perfil
    {
        return Perfil::query()->ativos()->where('business_id', $businessId)
            ->where('user_id', (int) $user->getAuthIdentifier())->first();
    }

    /** Assistente social do caso: perfil CRESS ativo e papel de assistente social na equipe do plano. */
    public function ehAssistenteSocialDoCaso(Plano $plano, Authenticatable $user): bool
    {
        return $this->perfilAtivo($user, (int) $plano->business_id) !== null
            && $this->membroComPapel($plano, $user, self::PAPEL_AS) !== null;
    }

    /**
     * Escreve no caso (compartimento sigiloso e documentos sociais): assistente social do caso com o
     * CRESS conferido na consulta pública (ADR 0472 · US-LC-017). Ler continua pela regra de sempre.
     */
    public function podeEscreverNoCaso(Plano $plano, Authenticatable $user): bool
    {
        return $this->ehAssistenteSocialDoCaso($plano, $user)
            && app(ConferenciaDoConselho::class)->podeEscreverNaProfissao($user, 'servicosocial', (int) $plano->business_id);
    }

    /** Pode iniciar o laudo conjunto: gestor do Serviço Social, assistente social ou coordenador do caso. */
    public function podeIniciarLaudo(Plano $plano, Authenticatable $user): bool
    {
        return $this->podeGerir($user)
            || $this->ehAssistenteSocialDoCaso($plano, $user)
            || $this->linha->ehCoordenador($plano, $user);
    }
}
