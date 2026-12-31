<?php

namespace Modules\Essentials\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Essentials\Http\Requests\Concerns\ValidaOsDaTarefa;

class ToDoUpdateRequest extends FormRequest
{
    use ValidaOsDaTarefa;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Empresa da sessão; sem sessão vira 0 e nenhum usuário passa (falha fechada). */
    private function businessId(): int
    {
        return (int) session('user.business_id');
    }

    public function rules(): array
    {
        // Mudança exclusiva de status (modal "trocar status") só valida status.
        if ($this->boolean('only_status')) {
            return [
                'only_status' => 'boolean',
                'status'      => 'required|in:new,in_progress,on_hold,completed',
            ];
        }

        return [
            'task'            => 'required|string|max:255',
            'users'           => 'nullable|array',
            // Lote 2.1 (auditoria 2026-12-22, D2): só usuário da empresa da sessão. Antes
            // bastava o id existir em QUALQUER empresa, e a tarefa era atribuída e notificada
            // (`NewTaskNotification`) a usuário de fora.
            'users.*'         => ['integer', Rule::exists('users', 'id')->where('business_id', $this->businessId())],
            'priority'        => 'nullable|in:low,medium,high,urgent',
            'status'          => 'nullable|in:new,in_progress,on_hold,completed',
            'date'            => 'required',
            'end_date'        => 'nullable',
            'estimated_hours' => 'nullable|string|max:32',
            'description'     => 'nullable|string',
        ] + $this->regrasDaOs();
    }
}
