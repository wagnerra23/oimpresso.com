<?php

namespace Modules\EducacaoFisica\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;

/**
 * Regra única de acesso do EducacaoFisica (ADR 0461 · US-EF-001). Usada pelo middleware, pelo menu e
 * por toda consulta, para que menu, rota e lista nunca discordem.
 *
 *  1. pacote `educacaofisica_module` e o do LinhaCuidado (de que depende), ambos da empresa;
 *  2. permissão `educacaofisica.access` (superadmin dispensa só a permissão, nunca o pacote);
 *  3. o acompanhamento só abre para quem é PROFISSIONAL ATIVO na equipe do plano num dos papéis da config
 *     (educador físico; fisioterapeuta, que prescreve só o pilates). Fora disso → 404;
 *  4. prescrever exige o perfil do conselho completo: o conselho do papel (CREF ou CREFITO), o número e
 *     a UF. Sem isso, lê e recebe 403 ao gravar. A modalidade ainda filtra o conselho (PlanoIndividual).
 *
 * Plano e equipe são do LinhaCuidado e são lidos SÓ pelos Models dele (Plano, Membro) e pelo
 * LinhaCuidadoAcesso — nunca por tabela (SCOPE.md). O ModuleUtil vem do container: os testes trocam
 * o pacote por empresa.
 */
class EducacaoFisicaAcesso
{
    public const PACOTE = 'educacaofisica_module';

    public const PERMISSAO = 'educacaofisica.access';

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

    /** @return list<string> */
    public function papeis(): array
    {
        return array_keys((array) config('educacaofisica.papeis', []));
    }

    /**
     * Planos em que o usuário é profissional ativo num dos papéis do módulo. O escopo de empresa já vem
     * do Model do dono.
     *
     * @return Builder<Plano>
     */
    public function planos(Authenticatable $user): Builder
    {
        $query = Plano::query();

        return $query->whereIn($query->qualifyColumn('id'), Membro::query()->ativos()
            ->where('tipo', 'profissional')
            ->whereIn('papel', $this->papeis())
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->select('plano_id'));
    }

    /** Plano que o usuário acompanha, ou 404 (outra empresa, fora da equipe ou outra profissão). */
    public function planoOuFalha(int $id, Authenticatable $user): Plano
    {
        return $this->planos($user)->whereKey($id)->firstOrFail();
    }

    /** O vínculo do usuário no plano num dos papéis do módulo (educador físico antes de fisioterapeuta). */
    public function membro(Plano $plano, Authenticatable $user): ?Membro
    {
        $membros = Membro::query()->ativos()
            ->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')
            ->whereIn('papel', $this->papeis())
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->get();

        foreach ($this->papeis() as $papel) {
            $m = $membros->firstWhere('papel', $papel);
            if ($m !== null) {
                return $m;
            }
        }

        return null;
    }

    /** Perfil do conselho completo: o conselho do papel (CREF/CREFITO), o número e a UF. */
    public function temConselho(?Membro $membro): bool
    {
        if ($membro === null) {
            return false;
        }
        $exigido = config("educacaofisica.papeis.{$membro->papel}");

        return is_string($exigido)
            && $membro->conselho === $exigido
            && trim((string) $membro->registro) !== ''
            && strlen(trim((string) $membro->uf)) === 2;
    }

    public function podePrescrever(Plano $plano, Authenticatable $user): bool
    {
        $membro = $this->membro($plano, $user);
        if (! $this->temConselho($membro)) {
            return false;
        }
        // Conselho do papel conferido na consulta pública (ADR 0472 · US-LC-017): CREF para o
        // educador físico; CREFITO para o fisioterapeuta no pilates. Sem isso, lê e não prescreve.
        $profissao = $membro->conselho === 'CREFITO' ? 'fisio' : 'educacaofisica';

        return app(ConferenciaDoConselho::class)->podeEscreverNaProfissao($user, $profissao, (int) $plano->business_id, (string) $membro->registro, (string) $membro->uf);
    }

    /** Modalidades que o conselho do usuário prescreve (CREFITO: só pilates). @return list<string> */
    public function modalidadesDo(?Membro $membro): array
    {
        if (! $this->temConselho($membro)) {
            return [];
        }

        $codigos = array_keys(array_filter(
            (array) config('educacaofisica.modalidades', []),
            static fn ($m) => in_array($membro->conselho, (array) ($m['conselhos'] ?? []), true),
        ));

        return array_map('strval', $codigos);
    }
}
