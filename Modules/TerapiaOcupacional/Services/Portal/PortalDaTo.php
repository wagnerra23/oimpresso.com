<?php

namespace Modules\TerapiaOcupacional\Services\Portal;

use Illuminate\Http\Request;
use Modules\Fisio\Entities\Patient;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\SessaoDoPortal;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso;

/**
 * Portões da tela da TO no app do paciente (US-TO-004/005), os MESMOS do portal do Fisio, lidos pelos
 * serviços do dono (ADR 0461 D5): link válido (o business vem assinado no token), PIN aceito ou aparelho
 * lembrado, e consentimento de teleatendimento vigente. Além deles, os do TerapiaOcupacional: pacotes da
 * TO e do LinhaCuidado ativos na empresa e um plano ATIVO do paciente com terapeuta ocupacional na equipe.
 */
class PortalDaTo
{
    public function __construct(
        private readonly PortalTokenService $tokens,
        private readonly SessaoDoPortal $sessao,
        private readonly Consentimentos $consentimentos,
    ) {}

    /**
     * @return array{erro: string|null, paciente: Patient|null, plano: Plano|null}
     *                                                                             erro: link_invalido | pin_pendente | consentimento_pendente | indisponivel
     */
    public function abrir(Request $request, string $token): array
    {
        $nada = ['paciente' => null, 'plano' => null];
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return ['erro' => 'link_invalido'] + $nada;
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return ['erro' => 'pin_pendente'] + $nada;
        }
        $paciente = $linha->getRelation('patient');
        if (! $paciente instanceof Patient) {
            return ['erro' => 'link_invalido'] + $nada;
        }
        if (! $this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO)) {
            return ['erro' => 'consentimento_pendente'] + $nada;
        }
        $plano = $this->planoDaTo($paciente);

        return $plano === null ? ['erro' => 'indisponivel'] + $nada : ['erro' => null, 'paciente' => $paciente, 'plano' => $plano];
    }

    /** Plano ativo mais recente do paciente com TO ativa na equipe, se os pacotes estão ligados; senão null. */
    /** Aceita o paciente do núcleo ou a ficha do Fisio: os dois têm o mesmo id (ADR 0466 item 3). */
    public function planoDaTo(Paciente|Patient $paciente): ?Plano
    {
        $biz = (int) $paciente->business_id;
        if (! app(TerapiaOcupacionalAcesso::class)->pacoteAtivo($biz) || ! app(LinhaCuidadoAcesso::class)->pacoteAtivo($biz)) {
            return null;
        }
        // SUPERADMIN: app do paciente sem sessão — filtro explícito pelo business do token (ADR 0093).
        $query = Plano::withoutGlobalScopes();

        return $query->where($query->qualifyColumn('business_id'), $biz)
            ->where($query->qualifyColumn('paciente_id'), (int) $paciente->id)
            ->where($query->qualifyColumn('situacao'), 'ativo')
            // SUPERADMIN: idem — a equipe do mesmo business.
            ->whereIn($query->qualifyColumn('id'), Membro::withoutGlobalScopes()->ativos()
                ->where('business_id', $biz)->where('tipo', 'profissional')
                ->where('papel', (string) config('terapiaocupacional.papel'))
                ->select('plano_id'))
            ->orderByDesc($query->qualifyColumn('id'))
            ->first();
    }
}