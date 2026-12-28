<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\RecurringBilling\Http\Requests\Concerns\BarraSemPermissao;
use Illuminate\Validation\Rule;

/**
 * FormRequest pra cancelar Subscription — Onda 3 v9,75 RecurringBilling.
 *
 * Authorize delegado pro Controller (SubscriptionPolicy::cancel).
 */
class CancelSubscriptionRequest extends FormRequest
{
    use BarraSemPermissao;

    public function authorize(): bool
    {
        return $this->pode('recurringbilling.subscriptions.cancel');
    }

    public function rules(): array
    {
        return [
            'churn_reason' => ['required', 'string', Rule::in([
                'preço',
                'loja fechou',
                'inadimplência',
                'trocou fornecedor',
                'serviço insatisfatório',
                'outro',
            ])],
            'observacao' => ['nullable', 'string', 'max:500'],
            // UC-RBSUB-24: o que fazer com a fatura que já saiu e ainda vai vencer. Sem dizer, ela fica.
            'faturas_a_vencer' => ['nullable', 'string', Rule::in(['cancelar', 'manter'])],
            // UC-RBCTR-13: havendo multa de fidelidade, quem cancela decide.
            'multa' => ['nullable', 'string', Rule::in(['cobrar', 'dispensar'])],
        ];
    }

    public function messages(): array
    {
        return [
            'churn_reason.required' => 'Selecione o motivo do cancelamento.',
            'churn_reason.in'       => 'Motivo inválido.',
            'faturas_a_vencer.in'   => 'Escolha cancelar ou manter as faturas que ainda vão vencer.',
        ];
    }
}
