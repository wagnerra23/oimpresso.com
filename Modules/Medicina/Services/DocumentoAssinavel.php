<?php

declare(strict_types=1);

namespace Modules\Medicina\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel as Contrato;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;
use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Medico;

/**
 * Documento médico (laudo, exames, encaminhamento, atestado) como documento assinável
 * (`medicina-documento` · ADR 0472 · US-MED-004/006/007). Lê quem lê o prontuário; assina só o
 * médico que emitiu. Fora do alcance → 404.
 */
class DocumentoAssinavel implements Contrato
{
    public function __construct(private readonly MedicinaAcesso $acesso) {}

    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico
    {
        $d = $this->carregar($id, $user);
        abort_unless((int) $d->user_id === (int) $user->getAuthIdentifier(), 403, 'Só o médico que emitiu o documento o assina.');

        return $this->documento($d);
    }

    public function atual(int $id, Authenticatable $user): DocumentoClinico
    {
        return $this->documento($this->carregar($id, $user));
    }

    private function carregar(int $id, Authenticatable $user): Documento
    {
        abort_unless($this->acesso->liberado($user, session('user.business_id')), 403);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $d = Documento::query()->where('business_id', (int) session('user.business_id'))->whereKey($id)->firstOrFail();
        $this->acesso->planoParaLer((int) $d->plano_id, $user);

        return $d;
    }

    private function documento(Documento $d): DocumentoClinico
    {
        $medico = Medico::query()->where('business_id', (int) $d->business_id)->whereKey((int) $d->medico_id)->first();

        return new DocumentoClinico((int) $d->business_id, DocumentoClinico::json([
            'documento' => 'medicina.'.$d->tipo,
            'id' => (int) $d->id,
            'paciente' => (int) $d->paciente_id,
            'conteudo' => $d->conteudo,
            'codigo_verificacao' => $d->codigo_verificacao,
            'medico' => ['crm' => $medico?->crm_numero, 'uf' => $medico?->crm_uf],
            'emitido_em' => $d->created_at?->toIso8601String(),
        ]), 'medicina', ['conselho' => 'CRM', 'registro' => $medico?->crm_numero, 'uf' => $medico?->crm_uf]);
    }
}
