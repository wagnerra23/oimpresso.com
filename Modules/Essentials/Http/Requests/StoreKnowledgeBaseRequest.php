<?php

declare(strict_types=1);

namespace Modules\Essentials\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * D8 Security Wave 15 — FormRequest extraído de KnowledgeBaseController::store.
 *
 * KB tem 3 tipos hierárquicos (knowledge_base → section → article).
 * Share modes: public (todos do tenant) ou only_with (whitelist user_ids).
 */
class StoreKnowledgeBaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Empresa da sessão, com a mesma origem do `KnowledgeBaseController::currentBusinessId`.
     * Sem sessão vira 0 e nada passa (falha fechada).
     */
    public function businessId(): int
    {
        return (int) (session('business.id') ?: session('user.business_id'));
    }

    public function rules(): array
    {
        return [
            'title'      => ['required', 'string', 'max:255'],
            'content'    => ['nullable', 'string'],
            'kb_type'    => ['nullable', Rule::in(['knowledge_base', 'section', 'article'])],
            // Lote 2.1 (auditoria 2026-12-22, D3): pai e usuários só da empresa da sessão.
            // Antes bastava o id existir em QUALQUER empresa.
            'parent_id'  => ['nullable', 'integer', Rule::exists('essentials_kb', 'id')->where('business_id', $this->businessId())],
            'share_with' => ['nullable', Rule::in(['public', 'only_with'])],
            'user_ids'   => ['nullable', 'array'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('business_id', $this->businessId())],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required'  => 'O título é obrigatório.',
            'kb_type.in'      => 'Tipo deve ser livro, seção ou artigo.',
            'share_with.in'   => 'Compartilhamento deve ser público ou restrito.',
        ];
    }
}
