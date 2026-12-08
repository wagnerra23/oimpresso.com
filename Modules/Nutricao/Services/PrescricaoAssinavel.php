<?php

declare(strict_types=1);

namespace Modules\Nutricao\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;
use Modules\Nutricao\Entities\PrescricaoSuplemento;

/**
 * Prescrição de suplementos como documento assinável (`nutricao-suplemento` · US-NUT-006 ·
 * ADR 0472). Alcance pela regra de sempre (só o nutricionista do plano, fora → 404); assina só
 * o autor. O documento traz o que a Res. CFN 656/2020 pede e o CRN carimbado.
 */
class PrescricaoAssinavel implements DocumentoAssinavel
{
    public const ALVO = 'nutricao-suplemento';

    public function __construct(private readonly NutricaoAcesso $acesso) {}

    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico
    {
        $p = $this->carregar($id, $user);
        abort_unless((int) $p->autor_id === (int) $user->getAuthIdentifier(), 403, 'Só quem prescreveu assina.');

        return $this->documentoDe($p);
    }

    public function atual(int $id, Authenticatable $user): DocumentoClinico
    {
        return $this->documentoDe($this->carregar($id, $user));
    }

    private function carregar(int $id, Authenticatable $user): PrescricaoSuplemento
    {
        abort_unless($this->acesso->liberado($user, session('user.business_id')), 403);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $p = PrescricaoSuplemento::query()->where('business_id', (int) session('user.business_id'))->whereKey($id)->firstOrFail();
        $this->acesso->planoOuFalha((int) $p->plano_id, $user);

        return $p;
    }

    public function documentoDe(PrescricaoSuplemento $p): DocumentoClinico
    {
        return new DocumentoClinico((int) $p->business_id, DocumentoClinico::json([
            'documento' => 'nutricao.prescricao_suplementos',
            'norma' => 'Resolução CFN 656/2020',
            'prescricao' => (int) $p->id,
            'paciente' => (int) $p->paciente_id,
            'prescrito_em' => $p->prescrito_em->toDateString(),
            'itens' => $p->itens,
            'orientacao' => $p->orientacao,
            'crn' => ['registro' => (string) $p->crn_registro, 'uf' => (string) $p->crn_uf],
        ]), 'nutricao', ['conselho' => 'CRN', 'registro' => (string) $p->crn_registro, 'uf' => (string) $p->crn_uf]);
    }
}
