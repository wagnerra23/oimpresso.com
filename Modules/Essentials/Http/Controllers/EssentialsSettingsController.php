<?php

namespace Modules\Essentials\Http\Controllers;

use App\Business;
use App\Utils\ModuleUtil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * EssentialsSettingsController — versão Inertia.
 *
 * Configurações do módulo por business. Valores ficam em
 * `businesses.essentials_settings` (JSON). Apenas admin vê/edita.
 *
 * Campos preservados do Blade:
 *   - leave_ref_no_prefix, leave_instructions
 *   - payroll_ref_no_prefix
 *   - essentials_todos_prefix (usado em ToDoController::store)
 *   - calculate_sales_target_commission_without_tax (bool)
 *
 * APOSENTADAS em 2026-09-24 ([W]; ADR 0014 emenda): grace_before_checkin, grace_after_checkin,
 * grace_before_checkout, grace_after_checkout e is_location_required. Eram da presença web, que
 * cedeu ao Ponto — e no Ponto a lei já fixa as duas coisas (tolerância do Art. 58 §1º CLT;
 * geolocalização obrigatória no REP-P, Portaria 671). Não migram para configuração do Ponto.
 */
class EssentialsSettingsController extends Controller
{
    /** Chaves da presença web, que cedeu ao Ponto: salvar a tela limpa o resto delas. */
    private const APOSENTADAS = ['grace_before_checkin', 'grace_after_checkin', 'grace_before_checkout', 'grace_after_checkout', 'is_location_required'];

    protected ModuleUtil $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    public function edit(): Response
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAdmin($businessId);

        $raw = request()->session()->get('business.essentials_settings');
        $settings = ! empty($raw) ? json_decode($raw, true) : [];

        return Inertia::render('Essentials/Settings/Index', [
            'settings' => [
                'leave_ref_no_prefix'                           => $settings['leave_ref_no_prefix']   ?? '',
                'leave_instructions'                            => $settings['leave_instructions']    ?? '',
                'payroll_ref_no_prefix'                         => $settings['payroll_ref_no_prefix'] ?? '',
                'essentials_todos_prefix'                       => $settings['essentials_todos_prefix'] ?? '',
                'calculate_sales_target_commission_without_tax' => ! empty($settings['calculate_sales_target_commission_without_tax']),
                'licenca_sem_sobrepor'                          => ! empty($settings['licenca_sem_sobrepor']),
                'licenca_por_outra_pessoa'                      => ! empty($settings['licenca_por_outra_pessoa']),
                'folha_uma_por_mes'                             => ! empty($settings['folha_uma_por_mes']),
                'folha_sem_quem_saiu'                           => ! empty($settings['folha_sem_quem_saiu']),
                'folha_licenca_aprovada'                        => ! empty($settings['folha_licenca_aprovada']),
                'ferias_regras_clt'                             => ! empty($settings['ferias_regras_clt']),
                'limite_ausentes_setor'                         => (int) ($settings['limite_ausentes_setor'] ?? 0),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $businessId = $this->currentBusinessId();
        $this->authorizeAdmin($businessId);

        $validated = $request->validate([
            'leave_ref_no_prefix'                           => 'nullable|string|max:32',
            'leave_instructions'                            => 'nullable|string|max:4000',
            'payroll_ref_no_prefix'                         => 'nullable|string|max:32',
            'essentials_todos_prefix'                       => 'nullable|string|max:32',
            'calculate_sales_target_commission_without_tax' => 'boolean',
            // Nascem desligadas (Modules\Essentials\Services\RegrasDaLicenca).
            'licenca_sem_sobrepor'                          => 'sometimes|boolean',
            'licenca_por_outra_pessoa'                      => 'sometimes|boolean',
            'folha_uma_por_mes'                             => 'sometimes|boolean',
            'folha_sem_quem_saiu'                           => 'sometimes|boolean',
            'folha_licenca_aprovada'                        => 'sometimes|boolean',
            'ferias_regras_clt'                             => 'sometimes|boolean',
            'limite_ausentes_setor'                         => 'sometimes|integer|between:0,99',
        ]);

        // Normaliza flag para int (compat com código legado que lê `? 1 : 0`)
        $validated['calculate_sales_target_commission_without_tax'] = ! empty($validated['calculate_sales_target_commission_without_tax']) ? 1 : 0;

        $business = Business::findOrFail($businessId);
        // Soma ao que já está gravado: outra tela pode ter guardado uma chave que esta não mostra.
        $gravado = json_decode((string) $business->getAttribute('essentials_settings'), true);
        $business->essentials_settings = json_encode($validated + array_diff_key(is_array($gravado) ? $gravado : [], array_flip(self::APOSENTADAS)));
        $business->save();

        // Reflete na sessão para que ToDoController e outros leiam sem
        // precisar refetch do banco
        $request->session()->put('business', $business);

        return back()->with('success', __('lang_v1.updated_succesfully'));
    }

    // ------------------------------------------------------------------------

    protected function currentBusinessId(): int
    {
        return (int) (session('business.id') ?: request()->session()->get('user.business_id'));
    }

    protected function authorizeAdmin(int $businessId): void
    {
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($businessId, 'essentials_module'))) {
            abort(403, 'Unauthorized action.');
        }
        if (! $this->moduleUtil->is_admin(auth()->user(), $businessId)) {
            abort(403, 'Apenas administradores podem ver/editar as configurações do Essentials.');
        }
    }
}
