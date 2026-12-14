<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Portal;

use Illuminate\Http\Request;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * Portões da tela "Meu advogado" no app do paciente (US-JURIDICO-011). São os do app do NucleoPaciente
 * (ADR 0485 D4), lidos pelos serviços do dono: link válido (o business vem assinado no token) e PIN aceito ou
 * aparelho lembrado. Além deles, os do Jurídico: pacotes do Jurídico e do LinhaCuidado ativos, empresa fora do
 * modo escritório (ali o histórico vai pelo NucleoPaciente, ADR 0468) e um plano de cuidado aberto do paciente.
 *
 * Sem sessão de usuário: toda leitura filtra o business do token explicitamente (ADR 0093).
 */
class PortalDoAssociado
{
    public function __construct(
        private readonly AcessoDoPortal $acesso,
        private readonly SessaoDoPortal $sessao,
        private readonly JuridicoAcesso $juridico,
        private readonly LinhaCuidadoAcesso $linha,
    ) {}

    /**
     * @return array{erro: string|null, paciente: Paciente|null, plano: Plano|null}
     *                                                                            erro: link_invalido | pin_pendente | indisponivel
     */
    public function abrir(Request $request, string $token): array
    {
        $nada = ['paciente' => null, 'plano' => null];
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return ['erro' => 'link_invalido'] + $nada;
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return ['erro' => 'pin_pendente'] + $nada;
        }
        $paciente = $linha->getRelation('paciente');
        if (! $paciente instanceof Paciente) {
            return ['erro' => 'link_invalido'] + $nada;
        }
        $plano = $this->plano($paciente);

        return $plano === null ? ['erro' => 'indisponivel'] + $nada : ['erro' => null, 'paciente' => $paciente, 'plano' => $plano];
    }

    /** Plano de cuidado aberto mais recente do paciente, se o Jurídico da associação vale para a empresa; senão null. */
    public function plano(Paciente $paciente): ?Plano
    {
        $biz = (int) $paciente->business_id;
        if (! $this->juridico->pacoteAtivo($biz) || ! $this->linha->pacoteAtivo($biz) || $this->juridico->escritorioAtivo($biz)) {
            return null;
        }
        // SUPERADMIN: app do paciente sem sessão — filtro explícito pelo business do token (ADR 0093).
        $q = Plano::withoutGlobalScopes();

        return $q->where($q->qualifyColumn('business_id'), $biz)
            ->where($q->qualifyColumn('paciente_id'), (int) $paciente->id)
            ->whereIn($q->qualifyColumn('situacao'), Plano::ABERTAS)
            ->orderByDesc($q->qualifyColumn('id'))
            ->first();
    }

    /**
     * Advogados ativos da associação em ordem alfabética, só nome e OAB (OAB: nada de nota, destaque ou preço).
     *
     * @return list<array{id: int, nome: string, oab: string}>
     */
    public function advogados(int $businessId): array
    {
        // SUPERADMIN: idem — só os advogados da empresa do token.
        return Advogado::withoutGlobalScopes()->ativos()->where('business_id', $businessId)->with('usuario')->get()
            ->map(fn (Advogado $a) => ['id' => (int) $a->id, 'nome' => $a->nome(), 'oab' => $a->oab()])
            ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** Autorização deste plano, ou 404 (de outro plano, de outra empresa). */
    public function autorizacaoOuFalha(Plano $plano, int $id): Autorizacao
    {
        // SUPERADMIN: idem — empresa e plano do token.
        return Autorizacao::withoutGlobalScopes()->with(['advogado' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('business_id', (int) $plano->business_id)->where('plano_id', (int) $plano->id)->findOrFail($id);
    }

    /** Advogado ativo da mesma empresa, ou 404. */
    public function advogadoOuFalha(int $businessId, int $id): Advogado
    {
        // SUPERADMIN: idem.
        return Advogado::withoutGlobalScopes()->ativos()->where('business_id', $businessId)->findOrFail($id);
    }
}
