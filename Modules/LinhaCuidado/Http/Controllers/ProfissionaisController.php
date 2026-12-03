<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\RegistroConselho;
use Modules\LinhaCuidado\Entities\VinculoProfissional;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\LinhaCuidado\Services\Profissional\VinculosDoProfissional;

/**
 * Profissionais da associação (US-LC-016/017 · ADR 0472): convidar quem atende com login de outra
 * associação, cadastrar o registro do conselho e registrar a conferência na consulta pública.
 * Só com `linhacuidado.profissionais`, sempre na empresa da sessão.
 */
class ProfissionaisController extends Controller
{
    public function __construct(
        private readonly ConferenciaDoConselho $conselho,
        private readonly VinculosDoProfissional $vinculos,
    ) {}

    public function index(Request $request): Response
    {
        $this->exigirPermissao($request);
        $biz = $this->empresa($request);

        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $registros = RegistroConselho::query()->with('usuario:id,first_name,last_name')
            ->where('business_id', $biz)->orderBy('conselho')->orderBy('id')->get();
        $vinculos = VinculoProfissional::query()->with(['usuario:id,first_name,last_name', 'origem:id,first_name,last_name,business_id'])
            ->where('business_id', $biz)->orderByDesc('ativo')->orderBy('id')->get();

        return Inertia::render('LinhaCuidado/Profissionais', [
            'registros' => $registros->map(fn (RegistroConselho $r) => [
                'id' => $r->id,
                'profissional' => $this->nome($r->usuario, $r->user_id),
                'conselho' => $r->conselho,
                'numero' => $r->numero,
                'uf' => $r->uf,
                'situacao' => $r->situacao,
                'situacao_rotulo' => RegistroConselho::SITUACOES[$r->situacao] ?? $r->situacao,
                'conferido_em' => $r->conferido_em?->toDateString(),
                'fonte' => $r->fonte,
                'via' => $r->conferido_via,
                'escreve' => $this->conselho->conferido($r),
            ])->values()->all(),
            'vinculos' => $vinculos->map(fn (VinculoProfissional $v) => [
                'id' => $v->id,
                'profissional' => $this->nome($v->origem, $v->origem_user_id),
                'usuario_id' => $v->user_id,
                'situacao' => ! $v->ativo || $v->removido_em !== null ? 'removido' : ($v->aceito_em === null ? 'convidado' : 'ativo'),
                'desde' => $v->created_at?->toDateString(),
            ])->values()->all(),
            'usuarios' => User::query()->where('business_id', $biz)->where('user_type', 'user')
                ->orderBy('first_name')->limit(500)->get(['id', 'first_name', 'last_name'])
                ->map(fn (User $u) => ['id' => $u->id, 'nome' => $this->nome($u, (int) $u->id)])->values()->all(),
            'conselhos' => RegistroConselho::CONSELHOS,
            'situacoes' => collect(RegistroConselho::SITUACOES)->except('pendente')->map(fn ($r, $k) => ['valor' => $k, 'rotulo' => $r])->values()->all(),
            'consultas_publicas' => (array) config('linhacuidado.conselho.consultas_publicas', []),
        ]);
    }

    public function convidar(Request $request): RedirectResponse
    {
        $this->exigirPermissao($request);
        $dados = $request->validate(['login' => ['required', 'string', 'max:191']]);
        $this->vinculos->convidar($this->empresa($request), $dados['login'], $request->user());

        return back()->with('success', 'Profissional convidado. Dê a ele o papel e o lugar na equipe; o acesso começa quando ele escolher esta associação.');
    }

    public function remover(Request $request, int $id): RedirectResponse
    {
        $this->exigirPermissao($request);
        $vinculo = VinculoProfissional::query()->where('business_id', $this->empresa($request))->findOrFail($id);
        $this->vinculos->remover($vinculo, $request->user());

        return back()->with('success', 'Vínculo removido: o acesso do profissional a esta associação acabou.');
    }

    public function registrar(Request $request): RedirectResponse
    {
        $this->exigirPermissao($request);
        $biz = $this->empresa($request);
        $dados = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('business_id', $biz)],
            'conselho' => ['required', Rule::in(RegistroConselho::CONSELHOS)],
            'numero' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z\/.\-]+$/'],
            'uf' => ['required', 'string', 'size:2', 'alpha'],
        ], ['user_id.exists' => 'Escolha um usuário desta associação.']);
        $this->conselho->cadastrar($biz, (int) $dados['user_id'], $dados['conselho'], $dados['numero'], $dados['uf'], $request->user());

        return back()->with('success', 'Registro cadastrado. Confira na consulta pública do conselho e registre a conferência.');
    }

    public function conferir(Request $request, int $id): RedirectResponse
    {
        $this->exigirPermissao($request);
        $registro = RegistroConselho::query()->where('business_id', $this->empresa($request))->findOrFail($id);
        $dados = $request->validate([
            'situacao' => ['required', Rule::in(array_keys(RegistroConselho::SITUACOES))],
            'fonte' => ['required', 'string', 'max:255'],
        ]);
        $this->conselho->atestar($registro, $dados['situacao'], $dados['fonte'], $request->user());

        return back()->with('success', 'Conferência registrada.');
    }

    private function exigirPermissao(Request $request): void
    {
        abort_unless((bool) $request->user()?->can(LinhaCuidadoAcesso::PERMISSAO_PROFISSIONAIS), 403, 'Só quem cuida dos profissionais da associação.');
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function nome(?User $u, int $id): string
    {
        return $u !== null ? trim($u->first_name.' '.$u->last_name) : 'Usuário #'.$id;
    }
}