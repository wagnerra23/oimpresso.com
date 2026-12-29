<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

/**
 * PUT/PATCH /connector/api/expense/{id}: as regras de criar, só para o que veio no corpo. Pagamento não muda por aqui.
 */
class UpdateExpenseApiRequest extends StoreExpenseApiRequest
{
    public function rules(): array
    {
        $regras = collect(parent::rules())->only(['location_id', 'final_total', 'transaction_date', 'is_recurring', 'recur_interval']);

        return $regras->map(fn (array $r) => in_array('sometimes', $r, true) ? $r : ['sometimes', ...$r])->all();
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
    }

    protected function passedValidation(): void
    {
    }
}
