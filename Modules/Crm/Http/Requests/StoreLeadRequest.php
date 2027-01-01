<?php

namespace Modules\Crm\Http\Requests;

use App\Http\Requests\Cliente\EstadoEmSigla;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Http\FormRequest;

/**
 * FormRequest pra criar Lead (CrmContact com type=lead) no Crm.
 *
 * Extraido de LeadController@store (Wave 15 D8 Security).
 * Antes: abort(403) inline + zero validate(); aceitava qualquer payload via $request->only(...).
 * Agora: authorize() centraliza permissão + rules() formaliza campos esperados.
 *
 * NUNCA fixar business_id em rules (multi-tenant scope automatico via session — ADR 0093).
 *
 * @see Modules/Crm/Http/Controllers/LeadController.php
 */
class StoreLeadRequest extends FormRequest
{
    use EstadoEmSigla;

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

        return (bool) $moduleUtil->hasThePermissionInSubscription($businessId, 'crm_module')
            && ($user->can('crm.access_all_leads') || $user->can('crm.access_own_leads') || ! $this->ligou('permissao_de_vendas'));
    }

    /**
     * Regras tolerantes — preserva back-compat com formulario contact.create (UltimatePOS herdado).
     * Maioria dos campos é opcional (custom_fields, shipping, etc); strings limit 191 evita overflow.
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'string', 'max:50'],
            'prefix' => ['nullable', 'string', 'max:50'],
            'first_name' => ['required', 'string', 'max:191'],
            'middle_name' => ['nullable', 'string', 'max:191'],
            'last_name' => ['nullable', 'string', 'max:191'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            // Só na empresa que ligou: sem telefone e sem e-mail não há retorno, e o repetido é recusado. Desligado, só avisa.
            'mobile' => ['nullable', 'string', 'max:50', ...($this->ligou('contato_sem_repetir') ? ['required_without_all:email,landline,alternate_number', new \Modules\Crm\Rules\ContatoNaoRepetido($this)] : [])],
            'landline' => ['nullable', 'string', 'max:50'],
            'alternate_number' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:191'],
            'city' => ['nullable', 'string', 'max:191'],
            'state' => ['nullable', 'string', 'max:191', $this->regraDoEstado()],
            'country' => ['nullable', 'string', 'max:191'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'contact_id' => ['nullable', 'string', 'max:191'],
            'crm_source' => ['nullable', 'integer'],
            'crm_life_stage' => ['nullable', 'integer'],
            'dob' => ['nullable', 'string', 'max:30'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'zip_code' => ['nullable', 'string', 'max:30'],
            'supplier_business_name' => ['nullable', 'string', 'max:191'],
            'user_id' => ['nullable', 'array'],
            'user_id.*' => ['integer'],
            'is_export' => ['nullable'],
        ];
    }

    private function ligou(string $recurso): bool
    {
        return app(\Modules\Crm\Services\Vendas\RecursosDeVendas::class)->ligado((int) $this->session()->get('user.business_id'), $recurso);
    }

    public function messages(): array
    {
        return ['mobile.required_without_all' => 'Informe o telefone ou o e-mail, para dar o retorno.'];
    }
}
