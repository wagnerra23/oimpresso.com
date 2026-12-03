<?php

declare(strict_types=1);

namespace Modules\Medicina\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Entities\Registro;

/**
 * Consulta (ou adendo) do prontuário médico como documento assinável (`medicina-registro` ·
 * ADR 0472 · US-LC-018 · Res. CFM 1.821/2007). Alcance e sigilo pela regra do MedicinaAcesso:
 * nota de psiquiatria só para médico (senão 404, como se não existisse). Assina só o médico autor.
 */
class RegistroAssinavel implements DocumentoAssinavel
{
    public function __construct(private readonly MedicinaAcesso $acesso) {}

    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico
    {
        $registro = $this->carregar($id, $user);
        abort_unless((int) $registro->user_id === (int) $user->getAuthIdentifier(), 403, 'Só o médico que escreveu a consulta a assina.');

        return $this->documento($registro);
    }

    public function atual(int $id, Authenticatable $user): DocumentoClinico
    {
        return $this->documento($this->carregar($id, $user));
    }

    private function carregar(int $id, Authenticatable $user): Registro
    {
        // A rota de assinatura é da linha de cuidado: o pacote e a permissão da Medicina valem aqui também.
        abort_unless($this->acesso->liberado($user, session('user.business_id')), 403);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $registro = Registro::query()->where('business_id', (int) session('user.business_id'))->whereKey($id)->firstOrFail();
        $this->acesso->planoParaLer((int) $registro->plano_id, $user);
        abort_if($registro->psiquiatria && ! $this->acesso->podeLerPsiquiatria($user), 404);

        return $registro;
    }

    private function documento(Registro $r): DocumentoClinico
    {
        $medico = Medico::query()->where('business_id', (int) $r->business_id)->whereKey((int) $r->medico_id)->first();

        return new DocumentoClinico((int) $r->business_id, DocumentoClinico::json([
            'documento' => 'medicina.registro',
            'registro' => (int) $r->id,
            'paciente' => (int) $r->paciente_id,
            'tipo' => (string) $r->tipo,
            'registro_pai' => $r->registro_pai_id,
            'subjetivo' => $r->subjetivo,
            'objetivo' => $r->objetivo,
            'avaliacao' => $r->avaliacao,
            'conduta' => $r->conduta,
            'adendo' => $r->adendo,
            'cid_principal' => $r->cid_principal,
            'cids_secundarios' => $r->cids_secundarios,
            'psiquiatria' => (bool) $r->psiquiatria,
            'medico' => ['crm' => $medico?->crm_numero, 'uf' => $medico?->crm_uf],
            'criado_em' => $r->created_at?->toIso8601String(),
        ]), 'medicina', ['conselho' => 'CRM', 'registro' => $medico?->crm_numero, 'uf' => $medico?->crm_uf]);
    }
}