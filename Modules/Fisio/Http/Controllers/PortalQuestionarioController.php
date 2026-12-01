<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\Questionarios\PedidosDeQuestionario;
use Modules\Fisio\Services\Questionarios\RespostaInvalidaException;
use Modules\Fisio\Services\SessaoDoPortal;

/**
 * Resposta do questionário pedido pela clínica, no portal do paciente (US-FISIO-011; protótipo
 * `PacienteQuestionario.dc.html`).
 *
 * Portões, nesta ordem (os mesmos do check-in): link válido (o business vem assinado no token),
 * PIN aceito (ou aparelho lembrado) e consentimento de teleatendimento vigente. O pedido precisa
 * ser do PRÓPRIO paciente e estar pendente. A pontuação é calculada no servidor e NÃO volta para
 * o paciente: a resposta só diz que foi recebida (o software não interpreta o número, ADR 0437 §5).
 */
class PortalQuestionarioController extends Controller
{
    public function __construct(
        private readonly PortalTokenService $tokens,
        private readonly Consentimentos $consentimentos,
        private readonly PedidosDeQuestionario $pedidos,
    ) {}

    public function store(Request $request, string $token, int $pedido): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return response()->json(['erro' => 'link_invalido'], 404);
        }
        if (! app(SessaoDoPortal::class)->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $linha->getRelation('patient');
        abort_unless($paciente instanceof Patient, 404);
        if (! $this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'consentimento_pendente'], 403);
        }

        $dados = $request->validate(['respostas' => ['required', 'array']]);

        try {
            $q = $this->pedidos->responder($paciente, $pedido, $dados['respostas']);
        } catch (RespostaInvalidaException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => [$e->campo => [$e->getMessage()]]], 422);
        }

        if ($q === null) {
            return response()->json(['erro' => 'pedido_indisponivel'], 409);
        }

        // Sem `score`: o paciente não vê a pontuação (protótipo: "O resultado aparece só para você").
        return response()->json(['ok' => true], 201);
    }
}
