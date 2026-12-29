<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use App\Utils\Util;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /connector/api/expense. Recusa (422) o que antes era gravado errado: `1.234,56` virava 1,23 e data inválida virava zeros.
 *
 * Permissão e posse dos ids do corpo (Tier 0, ADR 0093) ficam no controller.
 */
class StoreExpenseApiRequest extends FormRequest
{
    public const DATAS = 'date_format:Y-m-d H:i:s,Y-m-d H:i,Y-m-d,Y-m-d\TH:i:s,Y-n-j H:i:s,Y-n-j';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'location_id'      => ['required', 'integer', 'min:1'],
            'final_total'      => ['required', 'numeric', 'gt:0', 'max:99999999.9999'],
            'transaction_date' => ['sometimes', self::DATAS],
            'is_recurring'     => ['sometimes', 'nullable', 'boolean'],
            'recur_interval'   => ['sometimes', 'nullable', 'integer', 'min:0'],
            'payment'          => ['sometimes', 'nullable', 'array'],
            'payment.*'        => ['array'],
            'payment.*.amount' => ['required', 'numeric', 'min:0'],
            'payment.*.method' => ['required', 'string', Rule::in(array_keys(app(Util::class)->payment_types(null, true)))],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty() || ! $this->filled('final_total')) {
                return;
            }
            // Em centavos inteiros, para 0,1 + 0,2 não passar de 0,30 por arredondamento.
            $pago = collect($this->input('payment') ?? [])->sum(fn ($p) => round((float) $p['amount'] * 100));
            if ($pago > round((float) $this->input('final_total') * 100)) {
                $v->errors()->add('payment', 'O pagamento não pode ser maior que a despesa.');
            }
        });
    }

    /** Número nativo: em texto, a leitura brasileira toma "100.500" por cem mil e quinhentos. */
    protected function passedValidation(): void
    {
        if ($this->filled('payment')) {
            $this->merge(['payment' => array_map(fn ($p) => ['amount' => (float) $p['amount']] + $p, $this->input('payment'))]);
        }
    }

    public function messages(): array
    {
        return [
            'location_id.required'         => 'Informe a loja (location_id).',
            'final_total.required'         => 'Informe o valor da despesa.',
            'final_total.numeric'          => 'O valor deve vir com ponto decimal e sem separador de milhar, como 1234.56.',
            'final_total.gt'               => 'O valor da despesa deve ser maior que zero.',
            'transaction_date.date_format' => 'A data deve vir como aaaa-mm-dd hh:mm:ss.',
            'payment.*.amount.required'    => 'Informe o valor do pagamento.',
            'payment.*.amount.numeric'     => 'O valor do pagamento deve vir com ponto decimal e sem separador de milhar, como 1234.56.',
            'payment.*.amount.min'         => 'O valor do pagamento não pode ser negativo.',
            'payment.*.method.required'    => 'Informe a forma de pagamento.',
            'payment.*.method.in'          => 'Forma de pagamento desconhecida. Use cash, card, cheque, bank_transfer, other, advance ou custom_pay_1 a custom_pay_7.',
            'recur_interval.min'           => 'O intervalo de repetição não pode ser negativo.',
        ];
    }
}
