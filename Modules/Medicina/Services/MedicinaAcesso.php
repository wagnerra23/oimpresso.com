<?php

namespace Modules\Medicina\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\Medicina\Entities\Medico;

/**
 * Regra única de acesso do Medicina (ADR 0461 D4 · US-MED-005). Usada pelo middleware, pelo menu
 * e por toda consulta das telas, para que menu, rota e prontuário nunca discordem.
 *
 *  1. pacote `medicina_module` E `linhacuidado_module` da empresa (o Medicina vive sobre o plano
 *     do LinhaCuidado); superadmin dispensa só a permissão, nunca o pacote;
 *  2. permissão `medicina.access`;
 *  3. alcance do plano: o do LinhaCuidado (carteira × equipe), pela porta que ele oferece
 *     ({@see LinhaCuidadoAcesso::planoOuFalha()} e {@see LinhaCuidadoAcesso::membroDoUsuario()});
 *  4. LER o prontuário: médico com perfil ativo, ou quem tem `medicina.ler` (ex.: direção técnica);
 *  5. LER nota de psiquiatria: SÓ médico com perfil ativo — `medicina.ler` não basta;
 *  6. ESCREVER: só médico com perfil ativo E que está na equipe do plano no papel `medico` (CRM),
 *     com o CRM conferido na consulta pública ({@see ConferenciaDoConselho}, ADR 0472).
 *
 * O ModuleUtil vem do container: os testes trocam o pacote por empresa.
 */
class MedicinaAcesso
{
    public const PACOTE = 'medicina_module';

    public const PERMISSAO = 'medicina.access';

    public const PERMISSAO_GERIR = 'medicina.gerir';

    public const PERMISSAO_LER = 'medicina.ler';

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
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }

    /** Perfil de médico ATIVO do usuário na empresa dele; null se não é médico. */
    public function medicoAtivo(Authenticatable $user): ?Medico
    {
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        return Medico::query()->ativos()
            ->where('business_id', (int) session('user.business_id'))
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->first();
    }

    public function podeGerir(Authenticatable $user): bool
    {
        return $user->can(self::PERMISSAO_GERIR) || $user->can('superadmin');
    }

    public function podeLer(Authenticatable $user): bool
    {
        return $this->medicoAtivo($user) !== null || $user->can(self::PERMISSAO_LER);
    }

    /** Nota de psiquiatria: só médico (ADR 0461 D4). Nem `medicina.ler` nem superadmin leem. */
    public function podeLerPsiquiatria(Authenticatable $user): bool
    {
        return $this->medicoAtivo($user) !== null;
    }

    /**
     * Plano no alcance do usuário (regra do LinhaCuidado: outra empresa ou fora da equipe → 404)
     * e com direito de ler o prontuário (senão 403).
     */
    public function planoParaLer(int $planoId, Authenticatable $user): Plano
    {
        $plano = $this->linha->planoOuFalha($planoId, $user);
        abort_unless($this->podeLer($user), 403, 'O prontuário médico é lido só por médicos e por quem tem a permissão de leitura.');

        return $plano;
    }

    /** Médico ativo que está na equipe deste plano no papel `medico`; null se não pode escrever. */
    public function medicoQueEscreve(Plano $plano, Authenticatable $user): ?Medico
    {
        $medico = $this->medicoAtivo($user);
        if ($medico === null) {
            return null;
        }
        $membro = $this->linha->membroDoUsuario($plano, $user);
        if ($membro === null || $membro->papel !== 'medico') {
            return null;
        }

        // CRM conferido na consulta pública (ADR 0472 · US-LC-017): sem isso, lê e não escreve.
        // O CRM carimbado é o do perfil Medico: tem de ser o mesmo conferido.
        return app(ConferenciaDoConselho::class)->podeEscreverNaProfissao($user, 'medicina', (int) $plano->business_id, (string) $medico->crm_numero, (string) $medico->crm_uf) ? $medico : null;
    }

    public function medicoQueEscreveOuFalha(Plano $plano, Authenticatable $user): Medico
    {
        $medico = $this->medicoQueEscreve($plano, $user);
        abort_if($medico === null, 403, 'Só o médico da equipe deste plano, com CRM cadastrado, escreve no prontuário.');

        return $medico;
    }
}
