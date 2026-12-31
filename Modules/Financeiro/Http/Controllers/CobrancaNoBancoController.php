<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\Contracts\Cobranca\FalhaCobranca;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\BoletoNoBanco;
use Modules\PaymentGateway\Services\CobrancaDoAppGateway;

/**
 * O que o detalhe da Cobrança faz direto no banco: 2ª via, consultar e cancelar (UC-COB-26 e 32..34).
 *
 * 2ª via e consultar só atendem os bancos de {@see BoletoNoBanco::GATEWAYS}; cancelar atende todos, também o cartão que
 * ficou sem resposta (UC-COB-26). Consultar usa a permissão da tela; cancelar exige
 * `financeiro.cobranca.cancelar` e motivo, como no aplicativo (UC-COB-15), e segue o mesmo caminho dele, que
 * pergunta ao banco antes e nunca cancela cobrança paga (UC-COB-27..29).
 *
 * Tier 0 (ADR 0093): cobrança buscada pela empresa da sessão; de outra empresa → 404.
 */
class CobrancaNoBancoController extends Controller
{
    public const PERMISSAO_CANCELAR = 'financeiro.cobranca.cancelar';

    private const MOTIVO_MIN = 5;

    private const SEM_RESPOSTA = 'O banco não respondeu. Tente de novo em instantes.';

    private const RESPOSTAS = [
        'aberta' => 'O boleto continua em aberto no banco.',
        'paga' => 'O banco confirmou o pagamento e a baixa foi feita.',
        'paga_sem_baixa' => 'O banco diz que o boleto foi pago. A baixa pela consulta está desligada: confira no extrato e dê a baixa no Financeiro.',
        'sem_valor' => 'O banco diz que o boleto foi pago, mas não informou o valor. Nada foi baixado: confira no extrato do banco.',
        'cancelada' => 'O boleto está cancelado no banco. A cobrança foi atualizada aqui.',
        'sem_mudanca' => 'Esta cobrança já tinha sido atualizada.',
    ];

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:financeiro.dashboard.view');
    }

    /** Chamado por {@see CobrancaController::boleto()}, que já conferiu a empresa. */
    public function pdf(Cobranca $cobranca): Response
    {
        try {
            $pdf = app(BoletoNoBanco::class)->pdf($cobranca);
        } catch (PaymentGatewayException | ConnectionException $e) {
            report($e);

            // Texto simples: a página de erro padrão diria que o oimpresso está em manutenção.
            return response('O banco não entregou o PDF agora. Feche esta aba e tente de novo em instantes.', 502)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }
        $numero = (string) preg_replace('/\D/', '', (string) $cobranca->getAttribute('nosso_numero'));
        $numero = $numero !== '' ? $numero : (string) $cobranca->getKey();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="boleto-'.$numero.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function consultar(Request $request, BoletoNoBanco $banco, int $id): JsonResponse
    {
        $cobranca = $this->daEmpresa($request, $id);
        if (! BoletoNoBanco::emAberto($cobranca)) {
            return $this->foraDoAberto();
        }
        try {
            // Dar baixa pela consulta mexe em dinheiro: só com a chave que o [W] liga.
            $resultado = $banco->conferir($cobranca, baixar: (bool) config('fiscal.c6_conferir_boletos', false));
        } catch (PaymentGatewayException | ConnectionException $e) {
            report($e);

            return response()->json(['message' => self::SEM_RESPOSTA], 503);
        }

        return response()->json([
            'resultado' => $resultado,
            'mudou' => in_array($resultado, ['paga', 'cancelada', 'sem_mudanca'], true),
            'message' => self::RESPOSTAS[$resultado],
        ]);
    }

    public function cancelar(Request $request, CobrancaDoAppGateway $cobrancas, int $id): JsonResponse
    {
        if (! $request->user()->can(self::PERMISSAO_CANCELAR)) {
            return response()->json(['message' => 'Seu usuário não pode cancelar cobranças. Peça ao administrador a permissão "Financeiro: cancelar cobrança no banco".'], 403);
        }
        $motivo = trim((string) $request->input('motivo', ''));
        if (mb_strlen($motivo) < self::MOTIVO_MIN) {
            return response()->json(['message' => 'Informe o motivo do cancelamento (pelo menos '.self::MOTIVO_MIN.' letras).'], 422);
        }
        $cobranca = $this->daEmpresa($request, $id);
        if (BoletoNoBanco::atende($cobranca) && ! BoletoNoBanco::emAberto($cobranca)) {
            return $this->foraDoAberto();
        }
        try {
            $cobrancas->cancelar((int) $cobranca->getAttribute('business_id'), $id, mb_substr($motivo, 0, 200), (int) $request->user()->id, 'tela');
        } catch (FalhaCobranca $e) {
            $causa = $e->getPrevious();
            $recusou = $causa instanceof GatewayUnavailableException && $causa->recusado();
            // Medido no C6 em 29 e 30/12/2026: no dia da emissão ele recusou, e no dia seguinte cancelou o mesmo boleto.
            $dica = $recusou && BoletoNoBanco::atende($cobranca) && $cobranca->created_at?->isToday() ? ' O C6 costuma recusar no dia da emissão: tente de novo amanhã.' : '';

            return response()->json(['message' => $e->getMessage().$dica], match (true) {
                $e->codigo === 'nao_encontrado' => 404,
                $e->codigo === 'nao_cancelavel' => 409,
                $recusou => 422,
                default => 503,
            });
        } catch (ConnectionException $e) {
            report($e);

            return response()->json(['message' => self::SEM_RESPOSTA], 503);
        }

        return response()->json(['message' => $cobranca->getAttribute('tipo') === 'boleto' ? 'Boleto cancelado no banco.' : 'Cobrança cancelada no banco.']);
    }

    private function daEmpresa(Request $request, int $id): Cobranca
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));
        $cobranca = Cobranca::query()->where('business_id', $businessId)->where('id', $id)->first();
        if ($businessId <= 0 || $cobranca === null) {
            abort(404);
        }

        return $cobranca;
    }

    private function foraDoAberto(): JsonResponse
    {
        return response()->json(['message' => 'Esta cobrança não está em aberto para consultar ou cancelar no banco.'], 422);
    }
}
