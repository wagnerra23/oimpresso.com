<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertConfigDefaultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nfe.tributacao.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'regime' => ['required', Rule::in(['mei', 'simples', 'lucro_presumido', 'lucro_real'])],

            'ncm_default'      => ['required', 'string', 'size:8', 'regex:/^[0-9]{8}$/'],
            'cfop_default'     => ['required', 'string', 'size:4', 'regex:/^[0-9]{4}$/'],

            'csosn'     => ['nullable', 'string', 'size:3', 'regex:/^[0-9]{3}$/', 'required_without:cst'],
            'cst'       => ['nullable', 'string', 'size:3', 'regex:/^[0-9]{3}$/', 'required_without:csosn'],

            'aliquota_icms'   => ['required', 'numeric', 'min:0', 'max:1'],
            'aliquota_pis'    => ['required', 'numeric', 'min:0', 'max:1'],
            'aliquota_cofins' => ['required', 'numeric', 'min:0', 'max:1'],
            'aliquota_ipi'    => ['nullable', 'numeric', 'min:0', 'max:1'],
            // LC 123/2006, art. 23: percentual de ICMS do Simples no mês anterior, o que o cliente toma de crédito
            // (CSOSN 101 e 201). O maior ICMS efetivo dos anexos I e II fica abaixo de 5%. Ausente = não mexe.
            'credito_simples' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:5'],
            // Sabor Brasil 2026-11-04: empresa que industrializa/envasa produto do ST retém o imposto.
            'substituto_tributario' => ['nullable', 'boolean'],
            // US-FISCAL-021 / ADR 0321: chave da reforma por empresa. Ausente = não mexe no que está gravado.
            'reforma_tributaria_modo' => ['sometimes', 'string', Rule::in(['legacy', 'hybrid_2026', 'full'])],
        ];
    }

    public function messages(): array
    {
        return [
            'ncm_default.regex'  => 'NCM padrão deve ter 8 dígitos (ex: 49019900).',
            'cfop_default.regex' => 'CFOP padrão deve ter 4 dígitos (ex: 5102).',
            'credito_simples.max' => 'O crédito do Simples é um percentual entre 0 e 5 (exemplo: 2,56).',
            'csosn.required_without' => 'Informe CSOSN (Simples) ou CST (Regime Normal).',
            'cst.required_without'   => 'Informe CSOSN (Simples) ou CST (Regime Normal).',
            'reforma_tributaria_modo.in' => 'Escolha desligado, transição 2026 ou ligado.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->filled('csosn') && $this->filled('cst')) {
                $v->errors()->add(
                    'csosn',
                    'CSOSN e CST não podem ser preenchidos juntos.'
                );
            }
        });
    }
}
