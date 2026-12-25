<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Support\Validacao\ValidacaoHumana;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Entities\Membro;
use Modules\Clinica\Services\NiveisDaClinica;

/**
 * Equipe da clínica (PR C4 · ADR 0474 D6). Só o Responsável técnico convida e define níveis
 * (`clinica.equipe`). A pessoa nova nasce NESTA clínica, com um nível; quem atende informa a
 * profissão e o registro do conselho (conferido pelo serviço do C3); o supervisionado tem supervisor.
 */
class EquipeController extends Controller
{
    public function __construct(private readonly NiveisDaClinica $niveis) {}

    public function index(Request $request): Response
    {
        [$biz] = $this->exigir($request);

        return Inertia::render('Clinica/Equipe', [
            'membros' => $this->membros($biz),
            'niveis' => collect(NiveisDaClinica::niveis())->map(fn ($n, $k) => ['chave' => $k, 'rotulo' => $n['rotulo']])->values()->all(),
            'profissoes' => collect((array) config('clinica.profissoes'))->map(fn ($p, $k) => ['chave' => $k, 'rotulo' => $p['rotulo']])->values()->all(),
        ]);
    }

    public function store(Request $request, RegistroProfissional $registro): JsonResponse
    {
        [$biz] = $this->exigir($request);
        $d = ValidacaoHumana::validar($request, [
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'usuario' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'senha' => ['bail', 'required', 'string', 'max:120', new \App\Rules\SenhaNova($request->input('usuario'), $request->input('email'), (int) $biz)],
            'nivel' => ['required', 'in:'.implode(',', array_keys(NiveisDaClinica::niveis()))],
            'profissao' => ['nullable', 'required_unless:nivel,recepcao', 'in:'.implode(',', array_keys((array) config('clinica.profissoes')))],
            'numero' => ['nullable', 'string', 'max:30'],
            'uf_conselho' => ['nullable', 'string', 'size:2'],
            'supervisor_user_id' => ['nullable', 'integer', 'required_if:nivel,supervisionado'],
        ], [
            'nome' => 'o nome', 'email' => 'o e-mail', 'usuario' => 'o usuário para entrar', 'senha' => 'a senha', 'nivel' => 'o nível de acesso',
            'profissao' => 'a profissão', 'numero' => 'o número no conselho', 'uf_conselho' => 'a UF do conselho', 'supervisor_user_id' => 'quem supervisiona',
        ], ['email.unique' => 'Use outro e-mail: este já tem cadastro.', 'usuario.unique' => 'Escolha outro usuário: este já existe.']);

        $supervisor = null;
        if (! empty($d['supervisor_user_id'])) {
            // O supervisor tem de ser desta clínica (Tier 0): id de outra empresa → 422.
            $supervisor = Membro::query()->where('business_id', $biz)->where('user_id', (int) $d['supervisor_user_id'])->value('user_id');
            abort_if($supervisor === null, 422, 'Escolha um supervisor da equipe.');
        }

        $modulos = app(\App\Utils\ModuleUtil::class);
        abort_if(app(\App\Services\Acesso\RegrasDaEmpresa::class)->vale('cota_na_equipe', $biz) && $modulos->isSubscribed($biz) && ! $modulos->isQuotaAvailable('users', $biz), 422, 'O plano da clínica não permite mais usuários.');

        $user = DB::transaction(function () use ($d, $biz, $supervisor, $registro) {
            $u = User::create_user(['surname' => '', 'first_name' => $d['nome'], 'last_name' => '', 'username' => $d['usuario'],
                'email' => mb_strtolower($d['email']), 'password' => $d['senha'], 'language' => 'pt']);
            $u->business_id = $biz;
            $u->save();
            $profissao = $d['nivel'] === 'recepcao' ? null : ($d['profissao'] ?? null);
            Membro::query()->create(['business_id' => $biz, 'user_id' => (int) $u->id, 'profissao' => $profissao,
                'supervisor_user_id' => $d['nivel'] === 'supervisionado' ? (int) $supervisor : null]);
            $this->niveis->definir($u, $d['nivel'], $biz);
            if ($profissao !== null && ! empty($d['numero']) && ! empty($d['uf_conselho'])) {
                $registro->cadastrar($biz, $u, $profissao, (string) $d['numero'], strtoupper((string) $d['uf_conselho']));
            }

            return $u;
        });

        return response()->json(['id' => (int) $user->id, 'membros' => $this->membros($biz)], 201);
    }

    public function nivel(Request $request, int $userId): JsonResponse
    {
        [$biz, $rt] = $this->exigir($request);
        $d = $request->validate(['nivel' => ['required', 'in:'.implode(',', array_keys(NiveisDaClinica::niveis()))]]);
        $alvo = User::query()->where('business_id', $biz)->findOrFail($userId);
        abort_if((int) $alvo->id === (int) $rt->id && $d['nivel'] !== 'responsavel_tecnico', 422, 'Mantenha o nível de responsável técnico: ele não tira o próprio nível.');
        $this->niveis->definir($alvo, $d['nivel'], $biz);

        return response()->json(['membros' => $this->membros($biz)]);
    }

    /** @return array{0: int, 1: User} */
    private function exigir(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('clinica.equipe'), 403);

        return [(int) $request->session()->get('user.business_id'), $user];
    }

    /** @return list<array{id: int, nome: string, nivel: string|null, profissao: string|null, supervisor_user_id: int|null}> */
    private function membros(int $biz): array
    {
        $membros = Membro::query()->where('business_id', $biz)->get();
        $users = User::query()->where('business_id', $biz)->whereIn('id', $membros->pluck('user_id')->all())->get()->keyBy('id');

        return $membros->map(function (Membro $m) use ($users, $biz) {
            $u = $users[$m->user_id] ?? null;

            return ['id' => (int) $m->user_id, 'nome' => $u ? trim($u->first_name.' '.$u->last_name) : '',
                'nivel' => $u ? $this->niveis->nivelDe($u, $biz) : null, 'profissao' => $m->profissao,
                'supervisor_user_id' => $m->supervisor_user_id !== null ? (int) $m->supervisor_user_id : null];
        })->values()->all();
    }
}