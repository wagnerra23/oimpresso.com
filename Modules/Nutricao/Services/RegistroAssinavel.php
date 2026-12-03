<?php

declare(strict_types=1);

namespace Modules\Nutricao\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;
use Modules\Nutricao\Entities\Registro;

/**
 * Registro do prontuário nutricional como documento assinável (`nutricao-registro` · ADR 0472 ·
 * US-LC-018). Alcance pela regra de sempre (só o nutricionista do plano, fora → 404); assina só o
 * autor do registro. O documento é o registro inteiro com o CRN carimbado na gravação.
 */
class RegistroAssinavel implements DocumentoAssinavel
{
    public function __construct(private readonly NutricaoAcesso $acesso) {}

    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico
    {
        [$registro, $plano] = $this->carregar($id, $user);
        abort_unless((int) $registro->autor_id === (int) $user->getAuthIdentifier(), 403, 'Só quem escreveu o registro o assina.');

        return $this->documentoDe($registro, $plano);
    }

    public function atual(int $id, Authenticatable $user): DocumentoClinico
    {
        [$registro, $plano] = $this->carregar($id, $user);

        return $this->documentoDe($registro, $plano);
    }

    /** @return array{0: Registro, 1: Plano} */
    private function carregar(int $id, Authenticatable $user): array
    {
        // A rota de assinatura é da linha de cuidado: o pacote e a permissão do Nutricao valem aqui também.
        abort_unless($this->acesso->liberado($user, session('user.business_id')), 403);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $registro = Registro::query()->where('business_id', (int) session('user.business_id'))->whereKey($id)->firstOrFail();

        return [$registro, $this->acesso->planoOuFalha((int) $registro->plano_id, $user)];
    }

    /** O documento exato do registro (também usado pela tela para conferir o hash da assinatura). */
    public function documentoDe(Registro $r, Plano $plano): DocumentoClinico
    {
        return new DocumentoClinico((int) $r->business_id, DocumentoClinico::json([
            'documento' => 'nutricao.registro',
            'registro' => (int) $r->id,
            'plano' => (string) $plano->fhir_id,
            'paciente' => (int) $r->paciente_id,
            'tipo' => (string) $r->tipo,
            'texto' => (string) $r->texto,
            'retifica' => $r->retifica_id !== null ? (int) $r->retifica_id : null,
            'autor' => (int) $r->autor_id,
            'crn' => ['registro' => (string) $r->crn_registro, 'uf' => (string) $r->crn_uf],
            'criado_em' => $r->created_at?->toIso8601String(),
        ]), 'nutricao', ['conselho' => 'CRN', 'registro' => (string) $r->crn_registro, 'uf' => (string) $r->crn_uf]);
    }
}