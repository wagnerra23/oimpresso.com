<?php

declare(strict_types=1);

namespace Modules\Jana\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Acesso\AdicionaisDoPlano;
use App\Services\Acesso\ProtecaoDeConta;
use App\Support\Plataforma\PlanoDaJana;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * JANA Pro — paywall / upgrade cliente-facing (ADR 0140).
 *
 * Renderiza a tela de ativação do plano Pro (`/ia/pro`). É a tradução F3
 * (Cowork → Inertia/React) do design aprovado `Jana Pro - Paywall CC.html`
 * (gate F1.5 PASS 90 — `prototipos/jana-pro/critique-score.json`).
 *
 * Distinto de `Admin\JanaProController` (preview JSON do brief, superadmin).
 * Este é o upsell que QUALQUER usuário autenticado do business vê — auth já
 * garantida pelo grupo de rotas `/ia` (web + auth + SetSessionData + ...).
 *
 * Multi-tenant Tier 0 (ADR 0093): businessId sempre da sessão, nunca de input.
 *
 * A CTA "Ativar" registra o PEDIDO da empresa (UC-PRO-08): nada é cobrado nem ligado por ela. Quem liga é a
 * plataforma, em Assinaturas, depois de confirmar o pagamento. A cobrança automática (Asaas, trial→pago) é
 * Sprint JANA-B do roadmap (ADR 0140 §Roadmap, US-COPI-211/212).
 *
 * @see memory/decisions/0140-jana-pro-produto-comercial-saas.md
 * @see Modules/Jana/Services/BriefDiarioService.php (fonte real do card de prova — Onda B)
 */
class ProController extends Controller
{
    public function index(Request $request, PlanoDaJana $plano, AdicionaisDoPlano $adicionais, ProtecaoDeConta $contas): Response
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $pedido = $adicionais->situacao($businessId, AdicionaisDoPlano::JANA_PRO);
        $business   = $request->session()->get('business');

        return Inertia::render('Jana/Pro', [
            // O plano de verdade: a assinatura em vigor com a Jana Pro, ou o adicional ligado pela plataforma.
            'plan' => $plano->ehPro($businessId) ? 'pro' : 'free',
            'pedido' => $pedido,
            'pode_pedir' => $contas->administra($request->user(), $businessId),

            'pricing' => [
                'monthly'   => 49,   // R$/mês por empresa (ADR 0140 tier Pro entry)
                'trialDays' => 14,
            ],

            // Card de prova ("a Jana lendo seu ERP") — 3 ângulos de faturamento.
            // Valores representativos do protótipo aprovado. Onda B substitui por
            // BriefDiarioService::snapshot() (faturamento real do business, mês corrente)
            // — mesma estratégia de ondas do PainelController (mock A1 → query real B).
            'proof' => [
                'bruto'   => 84320,
                'liquido' => 79110,
                'caixa'   => 71480,
            ],

            'business' => [
                'id'   => $businessId,
                'name' => $business['name'] ?? 'Sua empresa',
            ],
        ]);
    }

    /** O administrador pede; a plataforma confirma o pagamento e liga. */
    public function pedir(Request $request, PlanoDaJana $plano, AdicionaisDoPlano $adicionais, ProtecaoDeConta $contas): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless($contas->administra($request->user(), $businessId), 403, 'Só o administrador da empresa pede a Jana Pro.');
        if (! $plano->ehPro($businessId)) {
            $adicionais->pedir($businessId, AdicionaisDoPlano::JANA_PRO, (int) $request->user()->id);
        }

        return back();
    }

    public function desistir(Request $request, AdicionaisDoPlano $adicionais, ProtecaoDeConta $contas): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_unless($contas->administra($request->user(), $businessId), 403, 'Só o administrador da empresa muda o pedido.');
        $adicionais->desistir($businessId, AdicionaisDoPlano::JANA_PRO);

        return back();
    }
}
