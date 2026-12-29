<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PUT/PATCH /connector/api/contactapi/{id}: atualização parcial, só o que veio no corpo é conferido e gravado.
 *
 * Permissão e posse do cadastro (Tier 0, ADR 0093) ficam no controller, que carrega o contato.
 */
class UpdateContactApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $texto = ['sometimes', 'nullable', 'string', 'max:191'];
        $daEmpresa = fn (string $coluna) => Rule::unique('contacts', $coluna)
            ->where('business_id', $this->user()?->business_id)
            ->ignore($this->route('contactapi'));

        return [
            'type'              => ['sometimes', 'string', 'in:customer,supplier,both,lead'],
            'first_name'        => ['sometimes', 'string', 'max:100'],
            'prefix'            => ['sometimes', 'nullable', 'string', 'max:20'],
            'middle_name'       => ['sometimes', 'nullable', 'string', 'max:30'],
            'last_name'         => ['sometimes', 'nullable', 'string', 'max:35'],
            'email'             => ['sometimes', 'nullable', 'email', 'max:120'],
            'mobile'            => ['sometimes', 'nullable', 'string', 'max:50'],
            'landline'          => ['sometimes', 'nullable', 'string', 'max:50'],
            'alternate_number'  => ['sometimes', 'nullable', 'string', 'max:50'],
            'tax_number'        => [...$texto, $daEmpresa('tax_number')],
            'contact_id'        => ['sometimes', 'string', 'max:191', $daEmpresa('contact_id')->whereNull('deleted_at')],
            'dob'               => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'pay_term_number'   => ['sometimes', 'nullable', 'integer', 'min:0'],
            'pay_term_type'     => ['sometimes', 'nullable', 'string', 'in:days,months'],
            'customer_group_id' => ['sometimes', 'nullable', 'integer'],
            'zip_code'          => ['sometimes', 'nullable', 'string', 'max:20'],
            'shipping_address'  => ['sometimes', 'nullable', 'string'],
            'source_id'         => ['sometimes', 'nullable', 'integer'],
            'life_stage_id'     => ['sometimes', 'nullable', 'integer'],
            'assigned_to'       => ['sometimes', 'nullable', 'array'],
            'assigned_to.*'     => ['integer'],
        ] + array_fill_keys(['supplier_business_name', 'address_line_1', 'address_line_2', 'city', 'state', 'country', 'position', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4'], $texto);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            // O nome é um campo só: gravar apenas o sobrenome apagaria o primeiro nome.
            if (! $this->filled('first_name') && ($this->filled('prefix') || $this->filled('middle_name') || $this->filled('last_name'))) {
                $v->errors()->add('first_name', 'Para mudar o nome, envie também o first_name.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'type.in'           => 'Tipo deve ser customer, supplier, both ou lead.',
            'email.email'       => 'E-mail em formato inválido.',
            'dob.date_format'   => 'A data de nascimento deve vir como aaaa-mm-dd.',
            'tax_number.unique' => 'Já existe um cadastro com este documento nesta empresa.',
            'contact_id.unique' => 'Já existe um cadastro com este código nesta empresa.',
        ];
    }
}
