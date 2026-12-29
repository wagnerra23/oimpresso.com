<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * POST /connector/api/cash-register. Recusa (422) valor que não é número, abertura ou fechamento negativo, situação inventada, data inválida e caixa sem loja.
 *
 * Permissão e posse da loja (Tier 0, ADR 0093) ficam no controller.
 */
class StoreCashRegisterApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'location_id'    => ['required', 'integer', 'min:1'],
            'status'         => ['sometimes', 'string', 'in:open,close'],
            'initial_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.9999'],
            'closing_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.9999'],
            'created_at'     => ['sometimes', 'nullable', StoreExpenseApiRequest::DATAS],
            'closed_at'      => ['sometimes', 'nullable', StoreExpenseApiRequest::DATAS],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isEmpty() && $this->filled('created_at') && $this->filled('closed_at')
                && Carbon::parse($this->input('closed_at'))->lt(Carbon::parse($this->input('created_at')))) {
                $v->errors()->add('closed_at', 'O caixa não pode fechar antes de abrir.');
            }
        });
    }

    public function messages(): array
    {
        $numero = 'O valor deve vir com ponto decimal e sem separador de milhar, como 1234.56.';
        $data = 'A data deve vir como aaaa-mm-dd hh:mm:ss.';

        return [
            'location_id.required'   => 'Informe a loja (location_id).',
            'initial_amount.numeric' => $numero,
            'initial_amount.min'     => 'O valor de abertura não pode ser negativo.',
            'closing_amount.numeric' => $numero,
            'closing_amount.min'     => 'O valor de fechamento não pode ser negativo.',
            'status.in'              => 'A situação do caixa deve ser open ou close.',
            'created_at.date_format' => $data,
            'closed_at.date_format'  => $data,
        ];
    }
}
