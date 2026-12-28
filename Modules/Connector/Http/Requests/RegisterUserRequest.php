<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * D8.c Security Wave 10 — FormRequest extraido de Api\UserController::registerUser.
 *
 * Regras espelham o $request->validate inline original (linhas 374-378) sem expansao
 * de escopo. Endpoint POST /connector/api/user-registration ja sob middleware auth:api
 * (somente users autenticados podem criar outros users).
 */
class RegisterUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Endpoint exige user autenticado via Passport (auth:api).
        // Mesma permissão da tela de usuários; o acesso do cliente ao portal segue a do contato.
        $user = Auth::user();

        return $user !== null && $user->canAny($this->input('user_type') === 'user_customer'
            ? ['user.create', 'crm.access_contact_login'] : ['user.create']);
    }

    public function rules(): array
    {
        return [
            'username' => ['unique:users'],
            'email' => ['required', 'unique:users'],
            'user_type' => ['required', 'string'],
            'password' => ['nullable', 'required_if:allow_login,1,true', 'string', $this->senhaNova()],
            'role' => ['exclude_unless:user_type,user', 'required', 'integer', $this->papelPermitido()],
            'location_permissions' => [$this->daEmpresa('business_locations', 'Filial não encontrada nesta empresa.')],
            'selected_contact_ids' => [$this->daEmpresa('contacts', 'Contato não encontrado nesta empresa.')],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required_if' => 'Informe a senha de quem vai entrar no sistema.',
            'role.required' => 'Informe o papel do usuário.',
            'role.integer' => 'Papel inválido.',
            'role.exists' => 'Papel não encontrado nesta empresa.',
        ];
    }

    /** A mesma regra de senha da tela de usuários. */
    private function senhaNova(): \Closure
    {
        return function (string $campo, mixed $senha, \Closure $fail): void {
            $nova = (new \App\User)->forceFill(['business_id' => Auth::user()?->business_id, 'username' => $this->input('username'), 'email' => $this->input('email')]);
            if ($motivo = app(\App\Services\Acesso\TrocaDeSenha::class)->recusaPara($nova, $senha)) {
                $fail($motivo);
            }
        };
    }

    /** Tier 0 (ADR 0093): a mesma conferência do createUser, aqui para responder 422 com o campo. */
    private function daEmpresa(string $tabela, string $mensagem): \Closure
    {
        return function (string $campo, mixed $ids, \Closure $fail) use ($tabela, $mensagem): void {
            if (app(\App\Utils\Util::class)->temIdDeFora((int) Auth::user()?->business_id, $tabela, $ids)) {
                $fail($mensagem);
            }
        };
    }

    /**
     * Tier 0 (ADR 0093): mesma regra da tela web (ManageUserController::recusarFuncaoDeFora) — papel da
     * empresa de quem está autenticado, e o Admin só para quem já é Admin.
     */
    private function papelPermitido(): \Illuminate\Validation\Rules\Exists
    {
        $user = Auth::user();
        $businessId = (int) $user?->business_id;
        $regra = Rule::exists('roles', 'id')->where('business_id', $businessId);

        return $user?->hasRole('Admin#'.$businessId) ? $regra : $regra->whereNot('name', 'Admin#'.$businessId);
    }
}
