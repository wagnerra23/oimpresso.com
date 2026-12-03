<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Agenda\AgendaEmTresToques;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\SessaoDoPortal;

/**
 * Próximos horários com qualquer profissional da equipe (E1-06 · ADR 0478):
 * `GET /fisio/p/{token}/agenda/proximos?tipo=`. Mesmo portão do portal (link, PIN e
 * `teleatendimento`); o business vem só do token. Marcar continua pela rota de sempre
 * (`POST agenda`), com as mesmas regras.
 */
class PortalAgendaRapidaController extends Controller
{
    public function __construct(
        private readonly PortalTokenService $tokens,
        private readonly SessaoDoPortal $sessao,
        private readonly Consentimentos $consentimentos,
        private readonly AgendaEmTresToques $agenda,
    ) {}

    public function proximos(Request $request, string $token): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return response()->json(['erro' => 'link_invalido'], 404);
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $p = $linha->getRelation('patient');
        abort_unless($p instanceof Patient, 404);
        if (! $this->consentimentos->vigente($p, Consentimentos::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'consentimento_pendente'], 403);
        }
        $d = $request->validate(['tipo' => ['required', 'integer', 'min:1']]);

        return response()->json(['horarios' => $this->agenda->proximos($p, (int) $d['tipo'])]);
    }
}
