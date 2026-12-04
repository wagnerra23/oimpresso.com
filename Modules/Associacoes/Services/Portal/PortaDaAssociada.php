<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Illuminate\Http\Request;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * Porta única das telas da associada (ADR 0488 D2 · US-NP-017 passo b): as rotas `/associacoes/m/{token}`
 * aceitam os dois links.
 *
 *  - O link da área (`associacoes-portal|`): como sempre, `PortalAssociadaService` (linha viva, associada
 *    ativa, pacote, PIN da área ou aparelho lembrado).
 *  - O link do app do paciente (`fisio-portal|`, emitido pelo núcleo): `AcessoDoPortal` (linha viva,
 *    paciente, pacote do app) e o PIN aceito no núcleo (`SessaoDoPortal`, sessão ou aparelho lembrado).
 *    A associada é a ativa do MESMO contato na MESMA empresa do token, com o pacote da associação ligado.
 *
 * As duas assinaturas têm prefixos diferentes: um token nunca vale pelo outro caminho. A empresa vem sempre
 * do token assinado. Toda falha devolve null, e quem chama mostra o mesmo "link inválido".
 */
class PortaDaAssociada
{
    public function __construct(
        private readonly PortalAssociadaService $area,
        private readonly AcessoDoPortal $nucleo,
        private readonly SessaoDoPortal $sessao,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    public function abrir(Request $request, string $token): ?EntradaDaAssociada
    {
        $linha = $this->area->resolver($token);
        if ($linha !== null) {
            /** @var Associada $associada */
            $associada = $linha->getRelation('associada');

            return new EntradaDaAssociada((int) $linha->business_id, $associada, $this->area->acessoLiberado($request, $linha), false, $linha);
        }

        $doNucleo = $this->nucleo->resolver($token);
        $paciente = $doNucleo !== null && $doNucleo->relationLoaded('paciente') ? $doNucleo->getRelation('paciente') : null;
        if ($doNucleo === null || $paciente === null) {
            return null;
        }
        $biz = (int) $doNucleo->business_id;
        if (! $this->acesso->pacoteAtivo($biz)) {
            return null;
        }
        $associada = Associada::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa e contato vêm do token assinado do núcleo.
            ->where('business_id', $biz)
            ->where('contact_id', (int) $paciente->contact_id)
            ->where('situacao', 'ativa')
            ->first();
        if ($associada === null) {
            return null;
        }

        return new EntradaDaAssociada($biz, $associada, $this->sessao->pinAceito($request, $doNucleo), true, null);
    }

    /** Associada com o PIN aceito, ou null (link inválido ou PIN pendente). */
    public function liberada(Request $request, string $token): ?EntradaDaAssociada
    {
        $e = $this->abrir($request, $token);

        return $e !== null && $e->liberado ? $e : null;
    }
}
