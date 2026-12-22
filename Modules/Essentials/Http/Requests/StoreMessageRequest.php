<?php

declare(strict_types=1);

namespace Modules\Essentials\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * D8 Security Wave 15 — FormRequest extraído de EssentialsMessageController::store.
 *
 * Chat interno do tenant — limita mensagem a 5000 chars (preserva regra do Controller).
 * location_id opcional pra mensagens scopadas por loja física.
 */
class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && (bool) $this->user()->can('essentials.create_message');
    }

    /** Empresa da sessão; sem sessão vira 0 e nenhuma loja passa (falha fechada). */
    private function businessId(): int
    {
        return (int) (session('business.id') ?: session('user.business_id'));
    }

    public function rules(): array
    {
        return [
            'message'     => ['required', 'string', 'max:5000'],
            // Lote 2.2 (auditoria 2026-12-22, D12): só loja da empresa da sessão. Antes
            // bastava existir em qualquer empresa (`BusinessLocation` não tem escopo global),
            // e o nome da loja do vizinho aparecia na tela.
            'location_id' => ['nullable', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $this->businessId())],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required' => 'A mensagem não pode ficar em branco.',
            'message.max'      => 'A mensagem é muito longa (máx 5000 caracteres).',
        ];
    }
}
