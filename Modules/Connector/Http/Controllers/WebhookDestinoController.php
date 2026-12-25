<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Controllers;

use App\Business;
use App\Utils\Util;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Http\Requests\StoreWebhookDestinoRequest;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Modules\Connector\Services\WebhookSaida\PainelWebhooks;
use Throwable;

/**
 * Cadastro de destino de webhook, na aba Webhooks do painel /connector/client (US-CONN-021).
 * A lista sai no ClientController::index. Não há edição nem rotação de segredo: quem perdeu o
 * segredo desativa o destino e cadastra outro.
 */
class WebhookDestinoController extends Controller
{
    /** A mesma aba, para o administrador da empresa: só os destinos dela. */
    public function index(PainelWebhooks $painel): Response
    {
        $empresa = (int) request()->session()->get('user.business_id');
        abort_unless(config('app.env') !== 'demo' && WebhookDestino::podeGerir(auth()->user(), $empresa), 403, 'Unauthorized action.');

        return Inertia::render('Api/Avisos', [
            'webhooks' => $painel->daEmpresa($empresa, ...PainelWebhooks::pedido(request())),
            'webhook_eventos' => $painel->eventos(),
            'empresa' => ['id' => $empresa, 'nome' => (string) Business::whereKey($empresa)->value('name')],
            // Mesma regra do painel da plataforma: só gasta quando a tela pede.
            'webhook_segredo' => fn () => session()->pull('connector_webhook_segredo'),
        ]);
    }

    public function store(StoreWebhookDestinoRequest $request): RedirectResponse
    {
        $segredo = Str::random(40);
        $destino = WebhookDestino::create([
            'business_id' => $request->empresaDaSessao(),
            'url' => $request->validated('url'),
            'segredo' => $segredo,
            'eventos' => $request->eventos(),
            'ativo' => true,
            'created_by' => $request->user()->id,
        ]);
        $this->auditar($destino, 'connector_webhook_created');

        // Única vez que o segredo sai: o painel tira da sessão ao mostrar. Nunca no log nem na auditoria.
        session()->put('connector_webhook_segredo', ['empresa' => (string) $destino->empresa?->name, 'url' => $destino->url, 'segredo' => $segredo]);

        return redirect()->back()
            ->with('status', ['success' => true, 'msg' => 'Destino cadastrado.']);
    }

    /** Desativa, não apaga: o histórico de avisos fica. */
    public function destroy(int $id): RedirectResponse
    {
        abort_unless(config('app.env') !== 'demo' && WebhookDestino::podeGerir(auth()->user(), (int) request()->session()->get('user.business_id')), 403, 'Unauthorized action.');

        // Tier 0: só encontra destino da empresa da sessão.
        $destino = WebhookDestino::query()
            ->where('business_id', (int) request()->session()->get('user.business_id'))->find($id);
        if ($destino === null) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => 'Destino não encontrado nesta empresa.']);
        }
        if ($destino->ativo) {
            $destino->update(['ativo' => false]);
            $this->auditar($destino, 'connector_webhook_disabled');
        }

        return redirect()->back()->with('status', ['success' => true, 'msg' => 'Destino desativado.']);
    }

    /** Envia de novo o aviso que não foi entregue (UC-CONN-50). */
    public function reenviar(int $id, DisparadorWebhookSaida $disparador): RedirectResponse
    {
        $empresa = (int) request()->session()->get('user.business_id');
        abort_unless(config('app.env') !== 'demo' && WebhookDestino::podeGerir(auth()->user(), $empresa), 403, 'Unauthorized action.');
        $motivo = $disparador->reenviar($empresa, $id);

        return redirect()->back()->with('status', ['success' => $motivo === null, 'msg' => $motivo ?? 'Aviso na fila de envio.']);
    }

    /** Só o domínio: o caminho e a query do endereço podem carregar token do outro sistema. */
    private function auditar(WebhookDestino $destino, string $acao): void
    {
        try {
            app(Util::class)->activityLog($destino, $acao, null, [
                'destino_id' => $destino->id, 'dominio' => parse_url($destino->url, PHP_URL_HOST),
            ], false, $destino->business_id);
        } catch (Throwable $e) {
            Log::warning('Connector: auditoria do destino '.$destino->id.' falhou: '.class_basename($e));
        }
    }
}
