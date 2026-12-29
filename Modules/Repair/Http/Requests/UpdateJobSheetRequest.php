<?php

namespace Modules\Repair\Http\Requests;

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * FormRequest pra atualizar JobSheet (Repair).
 *
 * D8.c Security — Wave S. Extraido de JobSheetController@update.
 *
 * Diferença vs StoreJobSheetRequest:
 * - permission 'job_sheet.edit' (não 'create')
 * - contact_id passa a 'sometimes' (PATCH-friendly)
 * - location_id NÃO faz parte do whitelist do update (apenas store)
 */
class UpdateJobSheetRequest extends FormRequest
{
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

        if (! $moduleUtil->hasThePermissionInSubscription($businessId, 'repair_module')) {
            return false;
        }

        return $user->can('job_sheet.edit');
    }

    public function rules(): array
    {
        return [
            'contact_id'             => ['sometimes', 'required', 'integer', $this->daEmpresa('contacts')],
            'service_type'           => ['required', 'in:carry_in,pick_up,on_site'],
            'brand_id'                => ['nullable', 'integer', $this->daEmpresa('brands')],
            'device_id'               => ['nullable', 'integer', $this->daEmpresa('categories')],
            'device_model_id'         => ['nullable', 'integer', $this->daEmpresa('repair_device_models')],
            'security_pwd'            => ['nullable', 'string', 'max:255'],
            'security_pattern'        => ['nullable', 'string', 'max:255'],
            'serial_no'               => ['nullable', 'string', 'max:255'],
            'status_id'               => ['nullable', 'integer', $this->daEmpresa('repair_statuses')],
            'delivery_date'           => ['nullable', 'string'],
            'estimated_cost'          => ['nullable', 'string'],
            'product_configuration'   => ['nullable', 'string'],
            'defects'                 => ['nullable', 'string'], // texto livre (coluna text; a tela e o Blade mandam texto)
            'product_condition'       => ['nullable', 'string'],
            'service_staff'           => ['nullable', 'integer', $this->daEmpresa('users')],
            'pick_up_on_site_addr'    => ['nullable', 'string'],
            'comment_by_ss'           => ['nullable', 'string'],
            'custom_field_1'          => ['nullable', 'string', 'max:255'],
            'custom_field_2'          => ['nullable', 'string', 'max:255'],
            'custom_field_3'          => ['nullable', 'string', 'max:255'],
            'custom_field_4'          => ['nullable', 'string', 'max:255'],
            'custom_field_5'          => ['nullable', 'string', 'max:255'],
            'repair_checklist'        => ['nullable', 'array'],
            'send_notification'       => ['nullable', 'array'],
            'send_notification.*'     => ['string', 'in:sms,email'],
        ];
    }

    /**
     * `exists` preso à empresa da sessão (Tier 0, ADR 0093).
     *
     * `exists:<tabela>,id` sozinho aceita o id de QUALQUER empresa: `App\Contact` não tem
     * escopo global, e a OS de A gravava cliente, loja, status, técnico, marca, aparelho ou
     * modelo de B — com SMS/e-mail ao cliente de B e venda derivada de A com o contato de B.
     * O id da empresa vem da SESSÃO, nunca do formulário.
     */
    private function daEmpresa(string $tabela): Exists
    {
        return Rule::exists($tabela, 'id')
            ->where('business_id', (int) $this->session()->get('user.business_id'));
    }
}
