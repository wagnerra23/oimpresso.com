<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\Cnab\Inter\InterLoteRemessa;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Arquivo de envio do Inter com o lote (a tela é a do retorno, que mostra o que espera ir ao banco):
 *
 *   POST /settings/payment-gateways/{credentialId}/remessa         → gera um arquivo com tudo o que espera
 *   GET  /settings/payment-gateways/{credentialId}/remessa/{nome}  → baixa um arquivo já gerado
 *
 * Gerar não envia nada: a pessoa sobe o arquivo no Internet Banking do Inter.
 *
 * Tier 0 (ADR 0093): credencial da empresa da sessão, senão 404. Permissão `business_settings.access`, do grupo de rotas.
 */
class InterRemessaController extends Controller
{
    public function __construct(private readonly InterLoteRemessa $lote)
    {
        $this->middleware('auth');
    }

    public function gerar(Request $request, int $credentialId): RedirectResponse
    {
        $cred = $this->credencial($request, $credentialId);
        try {
            $r = $this->lote->gerar($cred);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('status', ['success' => 0, 'msg' => 'O arquivo não foi gerado, e nenhum boleto mudou. Confira a conta e o CNPJ no cadastro e tente de novo.']);
        }
        if ($r === null) {
            return back()->with('status', ['success' => 0, 'msg' => 'Nenhum boleto esperando para ir ao banco.']);
        }
        Log::info('[paymentgateway.inter_remessa.gerada]', [
            'business_id' => $cred->business_id, 'credential_id' => $cred->id, 'arquivo' => $r['nome'], 'boletos' => $r['boletos'], 'baixas' => $r['baixas'],
        ]);

        return back()->with('status', ['success' => 1, 'msg' => "Arquivo {$r['nome']} gerado. Baixe e envie no Internet Banking do Inter."]);
    }

    public function baixar(Request $request, int $credentialId, string $nome): StreamedResponse
    {
        $path = $this->lote->caminho($this->credencial($request, $credentialId), $nome);
        abort_if($path === null, 404);

        return Storage::disk('local')->download($path, $nome, ['Content-Type' => 'text/plain']);
    }

    private function credencial(Request $request, int $credentialId): PaymentGatewayCredential
    {
        $businessId = (int) ($request->session()->get('user.business_id') ?? $request->session()->get('business.id') ?? 0);

        return PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->where('gateway_key', BoletoInterPorArquivo::GATEWAY)
            ->findOrFail($credentialId);
    }
}
