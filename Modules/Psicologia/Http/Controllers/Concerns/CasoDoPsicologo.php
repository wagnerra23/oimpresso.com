<?php

namespace Modules\Psicologia\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\Psicologia\Entities\Psicologo;
use Modules\Psicologia\Services\PsicologiaAcesso;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Resolve "quem pede" e "qual caso" do mesmo jeito em todas as telas do Psicologia.
 * Sem perfil CRP, fora da equipe e sem autorização, ou outra empresa → 404 e `acesso_negado` no log.
 * O 404 é o mesmo nos três casos: a resposta não conta se o caso existe.
 */
trait CasoDoPsicologo
{
    /** @return array{0: Psicologo, 1: Plano} */
    protected function caso(Request $request, int $planoId): array
    {
        $user = $request->user();
        $psi = app(PsicologiaAcesso::class)->psicologo($user);
        $plano = $psi !== null ? app(PsicologiaAcesso::class)->plano($planoId, $user, $psi) : null;

        if ($psi === null || $plano === null) {
            app(RegistroDeAcesso::class)->registrar($this->empresa($request), $user, 'acesso_negado', null, [
                'rota' => $request->route()?->getName(),
                'plano_id' => $planoId,
                'motivo' => $psi === null ? 'sem_perfil_crp' : 'fora_do_caso',
            ]);
            abort(404);
        }

        return [$psi, $plano];
    }

    /** Escrever no caso (registro e evolução) exige estar na equipe como psicólogo, com o CRP conferido (ADR 0472). */
    protected function exigirEquipe(Request $request, Plano $plano): void
    {
        abort_unless(app(PsicologiaAcesso::class)->podeEscrever($plano, $request->user()), 403, 'Só o psicólogo da equipe deste plano, com o CRP conferido, escreve no prontuário.');
    }

    protected function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }
}