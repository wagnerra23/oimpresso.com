<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\RecurringBilling\Http\Requests\Concerns\BarraSemPermissao;
use Illuminate\Validation\Rule;
use Modules\RecurringBilling\Services\NotaDaAssinatura;

/**
 * FIN-004 — Update parcial de cobranca recorrente (valor / ciclo / forma_pagamento).
 *
 * Diferenca vs StoreAssinaturaRequest: TODOS os campos sao optional (PATCH-like).
 * Pelo menos um campo obrigatorio — validacao adicional no Service
 * (atualizarCobrancaAssinatura retorna 422 se nenhum campo presente).
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id NUNCA aceito via request;
 * sempre derivado de session('business.id') no Controller.
 *
 * Permissao: checada no Controller (recurringbilling.subscriptions.manage).
 */
class UpdateAssinaturaRequest extends FormRequest
{
    use BarraSemPermissao;

    public function authorize(): bool
    {
        return $this->pode('recurringbilling.subscriptions.manage');
    }

    public function rules(): array
    {
        return [
            'valor' => ['sometimes', 'numeric', 'min:0.01'],
            'ciclo' => ['sometimes', 'string', Rule::in(['mensal', 'trimestral', 'semestral', 'anual'])],
            'forma_pagamento' => ['sometimes', 'string', Rule::in(['boleto', 'pix', 'cartao'])],
            // Licenças do Office Impresso contratadas (decisão [W] 2026-12-21). null limpa.
            'licencas_contratadas' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
        ] + NotaDaAssinatura::regras();
    }

    public function messages(): array
    {
        return [
            'ciclo.in' => 'Ciclo deve ser mensal, trimestral, semestral ou anual.',
            'forma_pagamento.in' => 'Forma de pagamento suportada: boleto, pix ou cartao.',
            'valor.min' => 'Valor deve ser maior que zero.',
            'licencas_contratadas.integer' => 'Licenças contratadas deve ser um número inteiro.',
            'licencas_contratadas.min' => 'Licenças contratadas deve ser pelo menos 1. Deixe vazio se não souber.',
            'licencas_contratadas.max' => 'Licenças contratadas vai até 999.',
        ] + NotaDaAssinatura::mensagens();
    }
}
