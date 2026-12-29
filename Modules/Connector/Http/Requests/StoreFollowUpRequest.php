<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * D8.c Security Wave 10 — FormRequest extraido de Api\Crm\FollowUpController::store.
 *
 * authorize() confere o usuário do token, o módulo CRM instalado e a permissão de acompanhamentos
 * (access_all_schedule OU access_own_schedule), a mesma de ver a lista, na tela e na API.
 *
 * Tier 0 (ADR 0093): contato, responsáveis e categoria têm de ser da empresa do token.
 */
class StoreFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = Auth::user();

        if ($user === null || empty($user->business_id)) {
            return false;
        }

        // Confere CRM module instalado pro business (chamada original em store()).
        $moduleUtil = app(ModuleUtil::class);

        if (! $moduleUtil->isModuleInstalled('Crm')) {
            return false;
        }

        return $user->can('crm.access_all_schedule') || $user->can('crm.access_own_schedule');
    }

    public function rules(): array
    {
        $responsavel = ['required', 'integer', $this->daEmpresa('users')];

        return [
            'title' => ['required'],
            'contact_id' => ['required', 'integer', $this->daEmpresa('contacts')],
            'start_datetime' => ['required'],
            'end_datetime' => ['required'],
            'schedule_type' => ['required'],
            // Lista (documentado) ou id avulso (sempre aceito). Item que não é inteiro é recusado:
            // em `[id => []]` o sync() leria a chave como id.
            ...(is_array($this->input('user_id'))
                ? ['user_id' => ['required'], 'user_id.*' => $responsavel]
                : ['user_id' => $responsavel]),
            // Opcional: vazio e zero continuam valendo como "sem categoria".
            'followup_category_id' => empty($this->input('followup_category_id'))
                ? ['nullable']
                : ['integer', $this->daEmpresa('categories')],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_id.integer' => 'Contato inválido.',
            'contact_id.exists' => 'Contato não encontrado nesta empresa.',
            'user_id.integer' => 'Responsável inválido.',
            'user_id.exists' => 'Responsável não encontrado nesta empresa.',
            'user_id.*.integer' => 'Responsável inválido.',
            'user_id.*.exists' => 'Responsável não encontrado nesta empresa.',
            'followup_category_id.integer' => 'Categoria inválida.',
            'followup_category_id.exists' => 'Categoria não encontrada nesta empresa.',
        ];
    }

    /** Confere só a posse: registro próprio já excluído continua aceito, como antes. */
    private function daEmpresa(string $tabela): Exists
    {
        return Rule::exists($tabela, 'id')->where('business_id', (int) Auth::user()?->business_id);
    }
}
