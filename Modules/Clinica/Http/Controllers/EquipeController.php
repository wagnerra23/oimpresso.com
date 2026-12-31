<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Services\Acesso\ProtecaoDeConta;
use App\Support\Validacao\ValidacaoHumana;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Entities\Membro;
use Modules\Clinica\Services\NiveisDaClinica;

/**
 * Equipe da clínica (PR C4 · ADR 0474 D6). Só o Responsável técnico convida e define níveis
 * (`clinica.equipe`). A pessoa nova nasce NESTA clínica, com um nível; quem já entra no sistema por
 * esta empresa vem da lista, com o login, a senha e os acessos que já tem. Quem atende informa a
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
            'pessoas' => $this->pessoas($biz),
            // O menu da clínica não tem o grupo Usuários: quem administra a empresa chega à Segurança por aqui.
            'seguranca' => app(ProtecaoDeConta::class)->administra($request->user(), $biz) ? route('seguranca.index', [], false) : null,
            'niveis' => collect(NiveisDaClinica::niveis())->map(fn ($n, $k) => ['chave' => $k, 'rotulo' => $n['rotulo']])->values()->all(),
            'profissoes' => collect((array) config('clinica.profissoes'))->map(fn ($p, $k) => ['chave' => $k, 'rotulo' => $p['rotulo']])->values()->all(),
        ]);
    }

    public function store(Request $request, RegistroProfissional $registro): JsonResponse
    {
        [$biz, $quem] = $this->exigir($request);
        // Quem já tem login nesta empresa entra só com o nível: nome, e-mail, usuário e senha não são lidos nem mudam.
        $login = $request->filled('user_id') ? [] : [
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'usuario' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'senha' => ['bail', 'required', 'string', 'max:120', new \App\Rules\SenhaNova($request->input('usuario'), $request->input('email'), (int) $biz)],
        ];
        $d = ValidacaoHumana::validar($request, $login + [
            'user_id' => ['nullable', 'integer'],
            'nivel' => ['required', 'in:'.implode(',', array_keys(NiveisDaClinica::niveis()))],
            'profissao' => ['nullable', 'required_unless:nivel,recepcao', 'in:'.implode(',', array_keys((array) config('clinica.profissoes')))],
            'numero' => ['nullable', 'string', 'max:30'],
            'uf_conselho' => ['nullable', 'required_with:numero', 'string', 'size:2'],
            'supervisor_user_id' => ['nullable', 'integer', 'required_if:nivel,supervisionado'],
        ], [
            'user_id' => 'a pessoa', 'nome' => 'o nome', 'email' => 'o e-mail', 'usuario' => 'o usuário para entrar', 'senha' => 'a senha', 'nivel' => 'o nível de acesso',
            'profissao' => 'a profissão', 'numero' => 'o número no conselho', 'uf_conselho' => 'a UF do conselho', 'supervisor_user_id' => 'quem supervisiona',
        ], ['email.unique' => 'Use outro e-mail: este já tem cadastro.', 'usuario.unique' => 'Escolha outro usuário: este já existe.']);

        $supervisor = null;
        if (! empty($d['supervisor_user_id'])) {
            // O supervisor tem de ser desta clínica (Tier 0): id de outra empresa → 422.
            $supervisor = Membro::query()->where('business_id', $biz)->where('user_id', (int) $d['supervisor_user_id'])->value('user_id');
            self::recusar($supervisor === null, 'supervisor_user_id', 'Escolha um supervisor da equipe.');
        }

        // Quem já tem login já conta no plano; só o login novo passa pelo limite.
        $modulos = app(\App\Utils\ModuleUtil::class);
        self::recusar(! isset($d['user_id']) && app(\App\Services\Acesso\RegrasDaEmpresa::class)->vale('cota_na_equipe', $biz) && $modulos->isSubscribed($biz) && ! $modulos->isQuotaAvailable('users', $biz),
            'nome', 'O plano da clínica não permite mais usuários.');

        $user = DB::transaction(function () use ($d, $biz, $supervisor, $registro, $quem) {
            $u = isset($d['user_id']) ? $this->jaCadastrada($biz, (int) $d['user_id'], $d['nivel'], $quem, $supervisor) : $this->nova($biz, $d);
            $profissao = $d['nivel'] === 'recepcao' ? null : ($d['profissao'] ?? null);
            Membro::query()->create(['business_id' => $biz, 'user_id' => (int) $u->id, 'profissao' => $profissao,
                'supervisor_user_id' => $d['nivel'] === 'supervisionado' ? (int) $supervisor : null]);
            $this->niveis->definir($u, $d['nivel'], $biz);
            if ($profissao !== null && ! empty($d['numero']) && ! empty($d['uf_conselho'])) {
                $registro->cadastrar($biz, $u, $profissao, (string) $d['numero'], strtoupper((string) $d['uf_conselho']));
            }

            return $u;
        });

        return response()->json(['id' => (int) $user->id, 'membros' => $this->membros($biz), 'pessoas' => $this->pessoas($biz)], 201);
    }

    public function nivel(Request $request, int $userId): JsonResponse
    {
        [$biz, $rt] = $this->exigir($request);
        $d = $request->validate(['nivel' => ['required', 'in:'.implode(',', array_keys(NiveisDaClinica::niveis()))]]);
        $alvo = User::query()->where('business_id', $biz)->findOrFail($userId);
        self::recusar((int) $alvo->id === (int) $rt->id && $d['nivel'] !== 'responsavel_tecnico', 'nivel', 'Mantenha o nível de responsável técnico: ele não tira o próprio nível.');
        $this->niveis->definir($alvo, $d['nivel'], $biz);

        return response()->json(['membros' => $this->membros($biz)]);
    }

    /** Recusa com o motivo no campo: é o que a tela lê para mostrar à pessoa. */
    private static function recusar(bool $se, string $campo, string $motivo): void
    {
        if ($se) {
            throw ValidationException::withMessages([$campo => $motivo]);
        }
    }

    /** @param  array<string, mixed>  $d */
    private function nova(int $biz, array $d): User
    {
        $u = User::create_user(['surname' => '', 'first_name' => $d['nome'], 'last_name' => '', 'username' => $d['usuario'],
            'email' => mb_strtolower($d['email']), 'password' => $d['senha'], 'language' => 'pt']);
        $u->business_id = $biz;
        $u->save();

        return $u;
    }

    /** Pessoa que já entra no sistema por esta empresa. A linha fica travada: dois cliques não a põem duas vezes. */
    private function jaCadastrada(int $biz, int $userId, string $nivel, User $quem, ?int $supervisor): User
    {
        /** @var User|null $u */
        $u = $this->ativos($biz)->lockForUpdate()->find($userId);
        if ($u === null) {
            throw ValidationException::withMessages(['user_id' => 'Escolha uma pessoa desta empresa.']);
        }
        self::recusar(Membro::query()->where('business_id', $biz)->where('user_id', $u->id)->exists(), 'user_id', 'Esta pessoa já está na equipe.');
        self::recusar((int) $u->id === $supervisor, 'supervisor_user_id', 'Escolha outro supervisor: a pessoa não supervisiona a si mesma.');
        self::recusar((int) $u->id === (int) $quem->id && $nivel !== 'responsavel_tecnico' && $this->niveis->nivelDe($u, $biz) === 'responsavel_tecnico',
            'nivel', 'Mantenha o nível de responsável técnico: ele não tira o próprio nível.');

        return $u;
    }

    /** @return Builder<User> quem entra no sistema por esta empresa (Tier 0) */
    private function ativos(int $biz): Builder
    {
        return User::query()->where('business_id', $biz)->where('user_type', 'user')->where('status', 'active')->where('allow_login', 1);
    }

    /** @return list<array{chave: string, rotulo: string}> quem já tem login nesta empresa e ainda não está na equipe */
    private function pessoas(int $biz): array
    {
        return $this->ativos($biz)->whereNotIn('id', Membro::query()->where('business_id', $biz)->pluck('user_id')->all())
            ->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'username'])
            ->map(fn (User $u) => ['chave' => (string) $u->id, 'rotulo' => trim($u->first_name.' '.$u->last_name) ?: (string) $u->username])->values()->all();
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