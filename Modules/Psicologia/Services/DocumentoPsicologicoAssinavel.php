<?php

declare(strict_types=1);

namespace Modules\Psicologia\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel as Contrato;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;
use Modules\Psicologia\Entities\Documento;

/**
 * Documento da Res. CFP 06/2019 como documento assinável (`psicologia-documento` · US-PSI-005 ·
 * ADR 0472): mesmo caminho ICP-Brasil dos documentos do Fisio e do Nutricao. Só o AUTOR abre e
 * assina — nenhum papel, nem o administrador, passa (fora → 404). O CRP carimbado na emissão é o
 * que o serviço único confere contra o conselho na hora de assinar.
 */
class DocumentoPsicologicoAssinavel implements Contrato
{
    public const ALVO = 'psicologia-documento';

    public function __construct(private readonly PsicologiaAcesso $acesso) {}

    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico
    {
        return $this->documentoDe($this->carregar($id, $user));
    }

    public function atual(int $id, Authenticatable $user): DocumentoClinico
    {
        return $this->documentoDe($this->carregar($id, $user));
    }

    private function carregar(int $id, Authenticatable $user): Documento
    {
        abort_unless($this->acesso->liberado($user, session('user.business_id')), 403);
        $psi = $this->acesso->psicologo($user);
        abort_if($psi === null, 404);

        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093); só o autor.
        return Documento::query()->where('business_id', (int) session('user.business_id'))
            ->where('autor_id', $psi->id)->whereKey($id)->firstOrFail();
    }

    /** O texto exato que o assinador A1/A3 recebe; também usado para conferir o hash na tela. */
    public function documentoDe(Documento $d): DocumentoClinico
    {
        $corpo = $d->corpo();

        return new DocumentoClinico((int) $d->business_id, DocumentoClinico::json([
            'documento' => 'psicologia.'.$d->tipo,
            'modelo' => (string) (config('psicologia.tipos_documento')[$d->tipo] ?? $d->tipo),
            'norma' => 'Resolução CFP 06/2019',
            'id' => (int) $d->id,
            'paciente' => (int) $d->paciente_id,
            'emitido_em' => $d->emitido_em->toDateString(),
            'finalidade' => $corpo['finalidade'],
            'texto' => $corpo['texto'],
            'crp' => ['registro' => (string) $d->crp, 'uf' => (string) $d->uf],
        ]), 'psicologia', ['conselho' => 'CRP', 'registro' => (string) $d->crp, 'uf' => (string) $d->uf]);
    }
}
