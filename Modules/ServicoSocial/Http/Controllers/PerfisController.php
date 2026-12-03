<?php

namespace Modules\ServicoSocial\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Transferencia;
use Modules\ServicoSocial\Services\Auditar;
use Modules\ServicoSocial\Services\CompartimentoSigiloso;
use Modules\ServicoSocial\Services\ServicoSocialAcesso;

/**
 * Perfil CRESS e desligamento com transferência formal (US-SS-001 · Res. CFESS 556/2009).
 *
 * Quem tem `servicosocial.gerir` registra o perfil de um assistente social da empresa e, no
 * desligamento, a transferência do material sigiloso — sem ler o conteúdo. Ninguém registra o
 * próprio perfil (separação de funções): quem abre o sigiloso não se autoriza sozinho.
 */
class PerfisController extends Controller
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly CompartimentoSigiloso $sigiloso,
        private readonly Auditar $auditar,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $gestor = $request->user();
        abort_unless($this->acesso->podeGerir($gestor), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $dados = $request->validate([
            'user_id' => ['required', 'integer'],
            'cress_numero' => ['required', 'string', 'max:20'],
            'cress_regiao' => ['required', 'string', 'max:40'],
            'uf' => ['required', 'string', 'size:2'],
        ]);
        $userId = (int) $dados['user_id'];
        if ($userId === (int) $gestor->getAuthIdentifier()) {
            throw ValidationException::withMessages(['user_id' => 'O perfil CRESS é registrado por outra pessoa: ninguém se autoriza a abrir o sigiloso.']);
        }
        $daEmpresa = User::query()->whereKey($userId)->where('business_id', $biz)->where('user_type', 'user')->exists();
        if (! $daEmpresa) {
            throw ValidationException::withMessages(['user_id' => 'Escolha um usuário desta empresa.']);
        }
        $perfil = Perfil::query()->where('business_id', $biz)->where('user_id', $userId)->first() ?? new Perfil(['business_id' => $biz, 'user_id' => $userId]);
        $perfil->fill([
            'cress_numero' => trim((string) $dados['cress_numero']),
            'cress_regiao' => trim((string) $dados['cress_regiao']),
            'uf' => mb_strtoupper((string) $dados['uf']),
            'situacao' => 'ativo',
            'desligado_em' => null,
            'created_by' => $perfil->created_by ?? (int) $gestor->getAuthIdentifier(),
        ])->save();
        $this->auditar->registrar($biz, $gestor, 'perfil_registrado', null, 'perfil', (int) $perfil->id, ['user_id' => $userId]);

        return back()->with('success', 'Perfil CRESS registrado.');
    }

    public function desligar(Request $request, int $id): RedirectResponse
    {
        $gestor = $request->user();
        abort_unless($this->acesso->podeGerir($gestor), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $perfil = Perfil::query()->where('business_id', $biz)->whereKey($id)->firstOrFail();
        $dados = $request->validate([
            'destino' => ['required', Rule::in(Transferencia::DESTINOS)],
            'para_user_id' => ['nullable', 'integer', 'required_if:destino,assistente_social'],
            'motivo' => ['required', 'string', 'max:255'],
        ], [
            'para_user_id.required_if' => 'Escolha o assistente social que recebe o material sigiloso.',
        ]);
        $t = $this->sigiloso->desligar($perfil, $gestor, (string) $dados['destino'], isset($dados['para_user_id']) ? (int) $dados['para_user_id'] : null, (string) $dados['motivo']);

        return back()->with('success', $t->destino === 'lacrado'
            ? "Desligamento registrado: {$t->registros} registro(s) sigiloso(s) lacrado(s) para entrega ao CRESS."
            : "Desligamento registrado: {$t->registros} registro(s) sigiloso(s) transferido(s).");
    }
}
