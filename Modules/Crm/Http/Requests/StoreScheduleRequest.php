<?php

namespace Modules\Crm\Http\Requests;

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FormRequest pra criar follow-up (Schedule) no Crm.
 *
 * Extraido de ScheduleController@store (D8.c Security — Onda 3).
 * Antes: validação inline inexistente; abort(403) inline.
 * Agora: authorize() centraliza permissão + rules() formaliza contrato.
 *
 * Comportamento preservado: mesmas chaves aceitas (date/start_datetime/end_datetime/contact_id/etc.).
 * NUNCA fixar business_id em rules (multi-tenant scope automatico via session).
 */
class StoreScheduleRequest extends FormRequest
{
    /**
     * Apenas quem tem o modulo Crm habilitado na assinatura pode criar follow-up.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if ($user->can('superadmin')) {
            return true;
        }

        $businessId = $this->session()->get('user.business_id');
        $moduleUtil = app(ModuleUtil::class);

        // Mesma permissão de abrir a lista e de editar (S-12 da auditoria do Crm): antes bastava ter o módulo.
        return (bool) $moduleUtil->hasThePermissionInSubscription($businessId, 'crm_module')
            && ($user->can('crm.access_all_schedule') || $user->can('crm.access_own_schedule'));
    }

    /**
     * Regras minimas — datas opcionais (3 modos: simples/recursivo/advanced).
     * Preserva flexibilidade do ScheduleService->createFollowUp.
     */
    public function rules(): array
    {
        return [
            'start_datetime' => ['nullable', 'date'],
            'end_datetime' => ['nullable', 'date', 'after_or_equal:start_datetime'],
            // Contato precisa ser do negócio da sessão: sem isto o acompanhamento gravava com
            // contact_id de outro tenant e a lista mostrava o nome dele (Tier 0, ADR 0093).
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', session('user.business_id'))],
            'contact_ids' => ['nullable', 'array'],
            'contact_ids.*' => ['integer'],
            'schedule_type' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'is_recursive' => ['nullable', 'boolean'],
            'followup_category_id' => ['nullable', 'integer'],
            'follow_up_by' => ['nullable', 'string', 'max:50'],
            'schedule_for' => ['nullable', 'in:customer,lead'],
            'user_id' => ['nullable', 'array'],
            'user_id.*' => ['integer', Rule::exists('users', 'id')->where('business_id', session('user.business_id'))],
            // Acompanhamento antecipado (`follow_ups[<contato>][user_id][]`, `[invoices][]`): a
            // CHAVE de cada item é o contato. Sem estas regras, contato e fatura de outro negócio
            // entravam no título ({customer_name}, {invoice_numbers}) e as faturas eram vinculadas
            // ao acompanhamento (Tier 0, ADR 0093 — thread Crm/07).
            'follow_ups' => ['nullable', 'array', function (string $campo, mixed $valor, \Closure $falha) {
                $ids = array_map('intval', array_keys((array) $valor));
                $meus = \DB::table('contacts')->where('business_id', session('user.business_id'))->whereIn('id', $ids)->count();
                if ($meus !== count(array_unique($ids))) {
                    $falha('Há contato que não é deste negócio.');
                }
            }],
            'follow_ups.*.user_id' => ['nullable', 'array'],
            'follow_ups.*.user_id.*' => ['integer', Rule::exists('users', 'id')->where('business_id', session('user.business_id'))],
            'follow_ups.*.invoices' => ['nullable', 'array'],
            'follow_ups.*.invoices.*' => ['integer', Rule::exists('transactions', 'id')->where('business_id', session('user.business_id'))],
        ];
    }
}
