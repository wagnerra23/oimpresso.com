<?php

declare(strict_types=1);

namespace Modules\Essentials\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * D8 Security Wave 15 — FormRequest extraído de EssentialsHolidayController::store/update.
 *
 * Feriados são entidade admin-only (criados pelo gestor pra impactar folha de ponto
 * e leave balance). Validação preserva regras do método protected validateHoliday().
 */
class StoreHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Empresa da sessão; sem sessão vira 0 e nenhuma loja passa (falha fechada). */
    private function businessId(): int
    {
        return (int) (session('business.id') ?: session('user.business_id'));
    }

    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:255'],
            'start_date'  => ['required'],
            'end_date'    => ['required'],
            // Lote 2.2 (auditoria 2026-12-22, D12): só loja da empresa da sessão. Antes
            // bastava existir em qualquer empresa (`BusinessLocation` não tem escopo global),
            // e o nome da loja do vizinho aparecia na tela.
            'location_id' => ['nullable', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $this->businessId())],
            'note'        => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'        => 'O nome do feriado é obrigatório.',
            'start_date.required'  => 'A data inicial é obrigatória.',
            'end_date.required'    => 'A data final é obrigatória.',
            'location_id.exists'   => 'A loja selecionada é inválida.',
        ];
    }
}
