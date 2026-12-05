<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Illuminate\Http\Request;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * Porta única das telas da associada (ADR 0488 D2 · US-NP-018): as rotas `/associacoes/m/{token}` abrem com o
 * link do app do paciente (`fisio-portal|`, emitido pelo núcleo): `AcessoDoPortal` (linha viva, paciente,
 * pacote do app) e o PIN aceito no núcleo (`SessaoDoPortal`, sessão ou aparelho lembrado). A associada é a
 * ativa do MESMO contato na MESMA empresa do token, com o pacote da associação ligado.
 *
 * O link antigo da área (`associacoes-portal|`, com PIN próprio) saiu em 2026-12-05 por decisão [W] ("pode
 * remover o link antigo, ninguém vai usar mais"): um token dele cai no mesmo "link inválido" de qualquer
 * token desconhecido. A empresa vem sempre do token assinado. Toda falha devolve null.
 */
class PortaDaAssociada
{
    public function __construct(
        private readonly AcessoDoPortal $nucleo,
        private readonly SessaoDoPortal $sessao,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    public function abrir(Request $request, string $token): ?EntradaDaAssociada
    {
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

        return new EntradaDaAssociada($biz, $associada, $this->sessao->pinAceito($request, $doNucleo), true);
    }

    /** Associada com o PIN aceito, ou null (link inválido ou PIN pendente). */
    public function liberada(Request $request, string $token): ?EntradaDaAssociada
    {
        $e = $this->abrir($request, $token);

        return $e !== null && $e->liberado ? $e : null;
    }
}
