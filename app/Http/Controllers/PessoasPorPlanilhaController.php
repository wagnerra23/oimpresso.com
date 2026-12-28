<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Notifications\ConviteParaCriarSenha;
use App\Services\Acesso\ConviteDeAcesso;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\RegistroDeAcesso;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Incluir ou desligar muitas pessoas de uma vez, e o link para a pessoa criar a própria senha.
 * Cada linha passa pelo mesmo caminho do cadastro de um usuário: limite do plano, função, loja e
 * proteções valem igual. Com `gravar` ausente a planilha inteira roda e é desfeita: a conferência mostra
 * a mesma recusa que a gravação daria, até o limite de usuários do plano.
 */
final class PessoasPorPlanilhaController extends Controller
{
    public const MAXIMO = 100;

    public function __construct(private readonly ConviteDeAcesso $convite) {}

    public function importar(Request $request): JsonResponse
    {
        $autor = $request->user();
        abort_unless($autor->can('user.create') || $autor->can('user.update'), 403);
        $dados = $request->validate([
            'linhas' => 'required|array|list|min:1|max:'.self::MAXIMO, 'linhas.*' => 'array', 'linhas.*.*' => 'nullable|string|max:255',
            'linhas.*.nome' => 'nullable|string|max:255', 'linhas.*.sobrenome' => 'nullable|string|max:255',
            'linhas.*.email' => 'nullable|string|max:255', 'linhas.*.usuario' => 'nullable|string|max:100',
            'linhas.*.funcao' => 'nullable|string|max:191', 'linhas.*.acao' => 'nullable|string|max:20',
            'gravar' => 'sometimes|boolean',
        ], ['linhas.max' => 'São no máximo '.self::MAXIMO.' linhas por vez.', 'linhas.required' => 'A planilha está vazia.', 'linhas.*.array' => 'Cada linha da planilha precisa das colunas.']);

        $biz = (int) $request->session()->get('user.business_id');
        $gravar = (bool) ($dados['gravar'] ?? false);
        $funcoes = Role::query()->where('business_id', $biz)->get(['id', 'name'])
            ->mapWithKeys(fn ($r) => [Str::lower((string) preg_replace('/#\d+$/', '', $r->name)) => (int) $r->id])->all();
        $vistos = [];
        $saida = [];
        $gravar || DB::beginTransaction();
        try {
            foreach ($dados['linhas'] as $i => $l) {
                $l = array_map(fn ($v) => trim((string) $v), $l) + ['nome' => '', 'sobrenome' => '', 'email' => '', 'usuario' => '', 'funcao' => '', 'acao' => ''];
                $chave = Str::lower($l['email'] !== '' ? $l['email'] : $l['usuario']);
                if ($chave !== '' && isset($vistos[$chave])) {
                    $r = ['ok' => false, 'msg' => 'Repetida: já está na linha '.$vistos[$chave].'.'];
                } else {
                    $vistos[$chave] = $i + 1;
                    $r = Str::startsWith(Str::lower($l['acao']), 'desl') ? $this->desligar($request, $biz, $l, $gravar) : $this->incluir($request, $biz, $l, $funcoes, $gravar);
                }
                $saida[] = ['linha' => $i + 1, 'quem' => trim($l['nome'].' '.$l['sobrenome']) ?: $chave] + $r;
            }
        } finally {
            $gravar || DB::rollBack();
        }

        $feitas = count(array_filter($saida, fn ($r) => $r['ok']));
        if ($gravar && $feitas > 0) {
            app(RegistroDeAcesso::class)->aconteceu(\App\Business::findOrFail($biz), 'pessoas_por_planilha', $biz, ['linhas' => count($saida), 'feitas' => $feitas]);
        }

        return response()->json(['success' => true, 'gravou' => $gravar, 'feitas' => $feitas, 'linhas' => $saida]);
    }

    /** Link de sete dias e um uso, para copiar ou, com `enviar`, por e-mail à própria pessoa. Vale como trocar a senha de alguém, então passa pela mesma proteção. */
    public function convite(Request $request, int $user): JsonResponse
    {
        abort_unless($request->user()->can('user.update'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $alvo = User::query()->where('business_id', $biz)->findOrFail($user);
        if ($motivo = app(ProtecaoDeConta::class)->mexerNoAcesso($request->user(), $alvo, $biz)) {
            return response()->json(['success' => false, 'msg' => $motivo], 403);
        }
        if ($alvo->status !== 'active' || ! $alvo->allow_login) {
            return response()->json(['success' => false, 'msg' => 'Esta pessoa não entra no sistema. Ative o login antes.'], 422);
        }
        if ($request->boolean('enviar')) {
            if (trim((string) $alvo->email) === '') {
                return response()->json(['success' => false, 'msg' => 'Esta pessoa não tem e-mail no cadastro.'], 422);
            }
            $alvo->notify(new ConviteParaCriarSenha($this->convite->link($alvo), (string) DB::table('business')->where('id', $biz)->value('name')));
            app(RegistroDeAcesso::class)->aconteceu($alvo, 'convite_enviado', $biz);

            return response()->json(['success' => true, 'msg' => 'Convite enviado para '.$alvo->email.'.']);
        }
        app(RegistroDeAcesso::class)->aconteceu($alvo, 'link_de_acesso_gerado', $biz);

        return response()->json(['success' => true, 'link' => $this->convite->link($alvo), 'dias' => ConviteDeAcesso::DIAS]);
    }

    /**
     * @param  array<string, string>  $l
     * @param  array<string, int>  $funcoes
     * @return array{ok: bool, msg: string, usuario?: string, link?: string}
     */
    private function incluir(Request $request, int $biz, array $l, array $funcoes, bool $gravar): array
    {
        if (! $request->user()->can('user.create')) {
            return ['ok' => false, 'msg' => 'Você não pode cadastrar usuários.'];
        }
        $funcao = $funcoes[Str::lower($l['funcao'])] ?? null;
        if ($funcao === null) {
            return ['ok' => false, 'msg' => $l['funcao'] === '' ? 'Informe a função.' : "A função “{$l['funcao']}” não existe."];
        }
        $senha = Str::password(32);
        $corpo = ['first_name' => $l['nome'], 'last_name' => $l['sobrenome'], 'email' => $l['email'], 'username' => $l['usuario'] ?: null, 'role' => $funcao,
            'is_active' => 'active', 'allow_login' => 1, 'password' => $senha, 'password_confirmation' => $senha,
            'access_all_locations' => 'access_all_locations', 'location_permissions' => []];

        $criado = null;
        $r = $this->tentar(function () use ($request, $corpo, &$criado): JsonResponse {
            $resposta = app(ManageUserController::class)->store($this->pedido($request, $corpo));
            abort_unless($resposta instanceof JsonResponse, 422, 'Não foi possível cadastrar.');
            $criado = $resposta->getData(true)['id'] ?? null;

            return $resposta;
        });
        if (! $r['ok'] || ! $gravar || ! $criado || ! ($pessoa = User::query()->where('business_id', $biz)->find($criado))) {
            return ['ok' => $r['ok'], 'msg' => $r['ok'] ? 'Será incluída.' : $r['msg']];
        }

        return ['ok' => true, 'msg' => 'Incluída.', 'usuario' => (string) $pessoa->username, 'link' => $this->convite->link($pessoa)];
    }

    /**
     * @param  array<string, string>  $l
     * @return array{ok: bool, msg: string}
     */
    private function desligar(Request $request, int $biz, array $l, bool $gravar): array
    {
        if (! $request->user()->can('user.update')) {
            return ['ok' => false, 'msg' => 'Você não pode alterar usuários.'];
        }
        $achadas = User::query()->where('business_id', $biz)->where('user_type', 'user')
            ->where(fn ($q) => $l['usuario'] !== '' ? $q->where('username', $l['usuario']) : $q->where('email', $l['email']))->limit(2)->get();
        if (($l['usuario'] === '' && $l['email'] === '') || $achadas->count() !== 1) {
            return ['ok' => false, 'msg' => $achadas->count() > 1 ? 'Mais de uma pessoa com este e-mail. Use o usuário.' : 'Pessoa não encontrada.'];
        }
        $pessoa = $achadas->first();
        if ($pessoa->status !== 'active') {
            return ['ok' => true, 'msg' => 'Já estava desligada.'];
        }
        $r = $this->tentar(fn () => app(ManageUserController::class)->update($this->pedido($request, ['is_active' => 'inactive']), $pessoa->id));

        return ['ok' => $r['ok'], 'msg' => $r['ok'] ? ($gravar ? 'Desligada.' : 'Será desligada.') : $r['msg']];
    }

    /**
     * @return array{ok: bool, msg: string}
     */
    private function tentar(\Closure $fazer): array
    {
        DB::beginTransaction();
        try {
            $resposta = $fazer();
            $corpo = $resposta instanceof JsonResponse ? (array) $resposta->getData(true) : [];
            $ok = $resposta instanceof JsonResponse && $resposta->isSuccessful() && ($corpo['success'] ?? false);
            $ok ? DB::commit() : DB::rollBack();

            return ['ok' => (bool) $ok, 'msg' => (string) ($corpo['msg'] ?? 'Não foi possível gravar esta linha.')];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();

            return ['ok' => false, 'msg' => $e->getMessage() ?: 'Você não pode fazer isto.'];
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return ['ok' => false, 'msg' => 'Não foi possível gravar esta linha.'];
        }
    }

    /** @param  array<string, mixed>  $corpo */
    private function pedido(Request $de, array $corpo): Request
    {
        $r = Request::create($de->url(), 'POST', $corpo, [], [], ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $de->ip()]);
        $r->setLaravelSession($de->session());
        $r->setUserResolver($de->getUserResolver());

        return $r;
    }
}
