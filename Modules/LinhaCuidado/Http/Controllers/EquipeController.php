<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Equipe do plano (FHIR CareTeam · US-LC-002 · ADR 0461 D3).
 *
 * Profissional entra com papel ligado ao conselho (o conselho sai do papel, nunca do formulário),
 * número de registro e UF; cuidador entra com nome. Um coordenador por plano, sempre profissional.
 * Sair da equipe grava `saiu_em` — a linha fica para o log e para as metas dele.
 */
class EquipeController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user), 403);
        $biz = (int) $plano->business_id;

        $dados = $request->validate([
            'papel' => ['required', Rule::in(array_merge(Membro::papeisProfissionais(), ['cuidador']))],
            'user_id' => ['exclude_if:papel,cuidador', 'required', 'integer'],
            'registro' => ['exclude_if:papel,cuidador', 'required', 'string', 'max:20', 'regex:/^[0-9A-Za-z\-\/\.]+$/'],
            'uf' => ['exclude_if:papel,cuidador', 'required', 'string', 'size:2', 'alpha'],
            'nome' => ['exclude_unless:papel,cuidador', 'required', 'string', 'max:120'],
        ], [
            'user_id.required' => 'Escolha o usuário do profissional.',
            'registro.required' => 'Informe o número de registro no conselho.',
            'registro.regex' => 'Use só letras, números, ponto, barra e hífen no registro.',
            'uf.required' => 'Informe a UF do conselho.',
            'nome.required' => 'Informe o nome do cuidador.',
        ]);

        if ($dados['papel'] === 'cuidador') {
            $membro = Membro::query()->create([
                'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'cuidador', 'papel' => 'cuidador',
                'nome' => $dados['nome'], 'entrou_em' => now()->toDateString(),
            ]);
        } else {
            $uid = (int) $dados['user_id'];
            $daEmpresa = User::query()->whereKey($uid)->where('business_id', $biz)->where('status', 'active')->exists();
            if (! $daEmpresa) {
                throw ValidationException::withMessages(['user_id' => 'Escolha um usuário ativo desta empresa.']);
            }
            $jaEsta = Membro::query()->ativos()->where('business_id', $biz)->where('plano_id', $plano->id)->where('tipo', 'profissional')->where('user_id', $uid)->exists();
            if ($jaEsta) {
                throw ValidationException::withMessages(['user_id' => 'Este profissional já está na equipe.']);
            }
            $membro = Membro::query()->create([
                'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $dados['papel'],
                'user_id' => $uid, 'conselho' => Membro::conselhoDoPapel($dados['papel']),
                'registro' => $dados['registro'], 'uf' => strtoupper($dados['uf']), 'entrou_em' => now()->toDateString(),
            ]);
        }
        $this->log->registrar($plano, $user, 'membro_incluido', ['membro_id' => $membro->id, 'papel' => $membro->papel]);

        return back()->with('success', 'Membro incluído na equipe.');
    }

    public function saida(Request $request, int $id, int $membro): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user), 403);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $m = Membro::query()->ativos()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->whereKey($membro)->firstOrFail();
        if ($m->tipo === 'paciente') {
            throw ValidationException::withMessages(['membro' => 'O paciente não sai da equipe do próprio plano.']);
        }
        $abertas = Meta::query()->where('business_id', $plano->business_id)->where('responsavel_id', $m->id)->whereIn('situacao', Meta::ABERTAS)->exists();
        if ($abertas) {
            throw ValidationException::withMessages(['membro' => 'Passe as metas abertas deste profissional para outro antes de tirá-lo da equipe.']);
        }
        $m->update(['saiu_em' => now()->toDateString(), 'coordenador' => false]);
        $this->log->registrar($plano, $user, 'membro_saiu', ['membro_id' => $m->id]);

        return back()->with('success', 'Membro saiu da equipe.');
    }

    public function coordenador(Request $request, int $id, int $membro): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user), 403);
        $m = Membro::query()->ativos()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->where('tipo', 'profissional')->whereKey($membro)->firstOrFail();

        DB::transaction(function () use ($plano, $m) {
            Membro::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->whereKeyNot($m->id)->where('coordenador', true)->update(['coordenador' => false]);
            $m->update(['coordenador' => true]);
        });
        $this->log->registrar($plano, $user, 'coordenador_definido', ['membro_id' => $m->id]);

        return back()->with('success', 'Coordenador do caso definido.');
    }
}
