<?php

namespace Modules\Psicologia\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\Psicologia\Entities\Autorizacao;
use Modules\Psicologia\Entities\Escala;
use Modules\Psicologia\Entities\Psicologo;
use Modules\Psicologia\Entities\Registro;

/**
 * Regra única de acesso do Psicologia (ADR 0461 D4 · US-PSI-001/002). Usada pelo middleware,
 * pelo menu e por toda consulta das telas.
 *
 * Dois níveis de sigilo:
 *  1. Módulo: pacote `psicologia_module` da empresa + permissão `psicologia.access`. Abrir o
 *     módulo NÃO dá leitura de registro nenhum.
 *  2. Registro privado (Res. CFP 001/2009): lê só o AUTOR e o psicólogo a quem o autor liberou os
 *     registros daquele paciente. Não há papel, permissão, superadmin ou dono de empresa que pule
 *     esta regra — ela olha o perfil CRP de quem pede, nunca o papel.
 *
 * A equipe do LinhaCuidado vê só a evolução publicada ({@see \Modules\Psicologia\Entities\Evolucao}).
 * Dados de outro módulo só pelo Model do dono: `Plano` e `Membro` do LinhaCuidado.
 */
class PsicologiaAcesso
{
    public const PACOTE = 'psicologia_module';

    public const PERMISSAO = 'psicologia.access';

    /** Papel do LinhaCuidado que dá ao psicólogo o caso do paciente. */
    public const PAPEL_LC = 'psicologo';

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

    /** Perfil CRP ativo do usuário na empresa da sessão; null se ele não é psicólogo aqui. */
    public function psicologo(Authenticatable $user): ?Psicologo
    {
        return Psicologo::query()->with('usuario:id,first_name,last_name')
            ->where('user_id', (int) $user->getAuthIdentifier())->where('ativo', true)->first();
    }

    /**
     * Planos do LinhaCuidado em que o usuário é psicólogo ativo da equipe.
     *
     * @return Builder<Plano>
     */
    public function planosDaEquipe(Authenticatable $user): Builder
    {
        return Plano::query()->whereIn((new Plano)->qualifyColumn('id'), Membro::query()->ativos()
            ->where('tipo', 'profissional')->where('papel', self::PAPEL_LC)
            ->where('user_id', (int) $user->getAuthIdentifier())->select('plano_id'));
    }

    /** O usuário é psicólogo ativo na equipe do plano? Só ele escreve registro e evolução. */
    public function naEquipe(Plano $plano, Authenticatable $user): bool
    {
        return Membro::query()->ativos()->where('plano_id', $plano->id)
            ->where('tipo', 'profissional')->where('papel', self::PAPEL_LC)
            ->where('user_id', (int) $user->getAuthIdentifier())->exists();
    }

    /**
     * Escreve registro e evolução: psicólogo ativo da equipe E com o CRP conferido na consulta
     * pública (ADR 0472 · US-LC-017). Sem conferência, lê o que já podia e não escreve.
     */
    public function podeEscrever(Plano $plano, Authenticatable $user): bool
    {
        return $this->naEquipe($plano, $user)
            && app(ConferenciaDoConselho::class)->podeEscreverNaProfissao($user, 'psicologia', (int) $plano->business_id);
    }

    /** Algum autor liberou ao psicólogo os registros deste paciente? */
    public function autorizado(Psicologo $psi, int $pacienteId): bool
    {
        return Autorizacao::query()->vigentes()->where('psicologo_id', $psi->id)->where('paciente_id', $pacienteId)->exists();
    }

    /**
     * Plano que o psicólogo pode abrir no Psicologia: está na equipe como psicólogo ou recebeu
     * autorização de um autor para aquele paciente. Senão null (a tela responde 404).
     */
    public function plano(int $id, Authenticatable $user, Psicologo $psi): ?Plano
    {
        $plano = Plano::query()->whereKey($id)->first();
        if ($plano === null) {
            return null;
        }

        return $this->naEquipe($plano, $user) || $this->autorizado($psi, (int) $plano->paciente_id) ? $plano : null;
    }

    /**
     * ÚNICO caminho de leitura do registro privado: os do próprio psicólogo e os que outros
     * autores liberaram para ele, daquele paciente.
     *
     * @return Builder<Registro>
     */
    public function registrosVisiveis(Psicologo $psi, int $pacienteId): Builder
    {
        $autores = Autorizacao::query()->vigentes()->where('psicologo_id', $psi->id)
            ->where('paciente_id', $pacienteId)->select('autor_id');

        return Registro::query()->where('paciente_id', $pacienteId)
            ->where(static fn (Builder $w) => $w->where('autor_id', $psi->id)->orWhereIn('autor_id', $autores));
    }

    /**
     * Escalas (US-PSI-004) pelo mesmo caminho do registro privado: as do autor e as que outro
     * autor liberou. O alerta do item 9 o controller mostra só ao autor.
     *
     * @return Builder<Escala>
     */
    public function escalasVisiveis(Psicologo $psi, int $pacienteId): Builder
    {
        $autores = Autorizacao::query()->vigentes()->where('psicologo_id', $psi->id)
            ->where('paciente_id', $pacienteId)->select('autor_id');

        return Escala::query()->where('paciente_id', $pacienteId)
            ->where(static fn (Builder $w) => $w->where('autor_id', $psi->id)->orWhereIn('autor_id', $autores));
    }
}
