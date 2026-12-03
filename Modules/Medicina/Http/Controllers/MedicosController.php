<?php

namespace Modules\Medicina\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Perfil do médico com CRM (US-MED-001/005). Só a gestão (`medicina.gerir`) cadastra: o médico
 * não se declara sozinho. Desativar não apaga — os registros dele seguem com o CRM dele.
 */
class MedicosController extends Controller
{
    public const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly RegistroDeAcessoMedico $log,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->acesso->podeGerir($user), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $request->merge(['crm_uf' => strtoupper((string) $request->input('crm_uf'))]);
        $dados = $request->validate([
            'user_id' => ['required', 'integer'],
            'crm_numero' => ['required', 'regex:/^[0-9]{1,8}$/'],
            'crm_uf' => ['required', Rule::in(self::UFS)],
            'especialidade' => ['required', Rule::in(array_keys((array) config('medicina.especialidades')))],
            'rqe' => ['nullable', 'regex:/^[0-9]{1,10}$/'],
        ], [
            'crm_numero.regex' => 'O CRM tem só números (até 8).',
            'rqe.regex' => 'O RQE tem só números.',
        ]);

        $uid = (int) $dados['user_id'];
        $daEmpresa = User::query()->whereKey($uid)->where('business_id', $biz)->where('status', 'active')->exists();
        if (! $daEmpresa) {
            throw ValidationException::withMessages(['user_id' => 'Escolha um usuário ativo desta empresa.']);
        }
        $crmEmUso = Medico::query()->where('business_id', $biz)->where('crm_uf', $dados['crm_uf'])
            ->where('crm_numero', $dados['crm_numero'])->where('user_id', '<>', $uid)->exists();
        if ($crmEmUso) {
            throw ValidationException::withMessages(['crm_numero' => 'Este CRM já está no perfil de outro usuário.']);
        }

        $existente = Medico::query()->where('business_id', $biz)->where('user_id', $uid)->first();
        if ($existente !== null && $existente->ativo) {
            throw ValidationException::withMessages(['user_id' => 'Este usuário já tem perfil de médico ativo.']);
        }
        $campos = [
            'crm_numero' => $dados['crm_numero'], 'crm_uf' => $dados['crm_uf'], 'especialidade' => $dados['especialidade'],
            'rqe' => $dados['rqe'] ?? null, 'ativo' => true,
        ];
        $medico = $existente !== null
            ? tap($existente)->update($campos)
            : Medico::query()->create($campos + ['business_id' => $biz, 'user_id' => $uid, 'created_by' => (int) $user->getAuthIdentifier()]);
        $this->log->registrar($biz, null, null, $user, 'medico_cadastrado', ['medico_id' => $medico->id]);

        return back()->with('success', 'Perfil de médico cadastrado.');
    }

    public function desativar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->acesso->podeGerir($user), 403);
        $biz = (int) $request->session()->get('user.business_id');
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $medico = Medico::query()->where('business_id', $biz)->whereKey($id)->firstOrFail();
        $medico->update(['ativo' => false]);
        $this->log->registrar($biz, null, null, $user, 'medico_desativado', ['medico_id' => $medico->id]);

        return back()->with('success', 'Perfil de médico desativado. Os registros dele continuam no prontuário.');
    }
}
