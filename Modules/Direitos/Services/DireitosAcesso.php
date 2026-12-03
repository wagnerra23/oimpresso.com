<?php

namespace Modules\Direitos\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;

/**
 * Regra única de acesso do Direitos (ADR 0461 · US-DIREITOS-001/003). Usada pelo middleware, pelo menu e
 * por toda consulta, para que menu, rota e lista nunca discordem.
 *
 *  - GRATUITO (guia + checklist, /meus-direitos/guia): aberto a todos, sem login e sem pacote. Nada pessoal
 *    é guardado ali.
 *  - PREMIUM (dossiê, gerador, simulador, prazos): pacote `direitos_module` e o do LinhaCuidado (o dossiê é
 *    do plano de cuidado), mais a permissão `direitos.access` (superadmin dispensa só a permissão, nunca o
 *    pacote). O alcance de planos é o MESMO do LinhaCuidado ({@see LinhaCuidadoAcesso::restringir()}):
 *    fora do alcance ou outra empresa dá 404.
 *
 * O ModuleUtil vem do container: os testes trocam o pacote por empresa.
 */
class DireitosAcesso
{
    public const PACOTE = 'direitos_module';

    public const PERMISSAO = 'direitos.access';

    /** Pacotes da rede da fibromialgia em que o menu mostra o guia gratuito mesmo sem o premium. */
    public const PACOTES_DA_REDE = ['linhacuidado_module', 'associacoes_module'];

    public function __construct(private readonly LinhaCuidadoAcesso $linha) {}

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }
        if (! $this->pacoteAtivo((int) $businessId) || ! $this->linha->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return $this->temPacote($businessId, self::PACOTE);
    }

    /** A empresa é da rede da fibromialgia (LinhaCuidado ou Associações)? Então o menu leva ao guia gratuito. */
    public function daRede($businessId): bool
    {
        if (empty($businessId)) {
            return false;
        }
        foreach (self::PACOTES_DA_REDE as $pacote) {
            if ($this->temPacote((int) $businessId, $pacote)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Planos no alcance do usuário, pela regra do LinhaCuidado. O escopo de empresa já vem do Model do dono.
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

    private function temPacote(int $businessId, string $pacote): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, $pacote, 'superadmin_package');
    }
}
