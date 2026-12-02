<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\VinculoDaAssociacao;

/**
 * Empresa de cada associação (ADR 0464 · US-ASSOC-006). Uma tela, três papéis da empresa:
 *
 *  - `rede` (a federação, com fichas de associações-membro): vê se cada associação já tem empresa
 *    própria, gera o código de adesão e desfaz o vínculo. O superadmin vincula direto, por id da
 *    empresa. Criar a empresa da associação é um caminho só: `EmpresaDaAssociacao::criar` (botão
 *    no dossiê, `DossieController::criarEmpresa`), que grava o vínculo por `VinculoDaAssociacao`.
 *  - `associacao` (empresa que já aderiu): vê a que rede pertence. Nada da federação além do nome.
 *  - `avulsa` (nem rede nem membro): digita o código que a rede mandou para aderir.
 *
 * Gravar exige `associacoes.editar`; o lado da rede exige também `associacoes.rede` (D5: que só
 * vale na federação). Ficha fora da empresa da sessão = 404.
 */
class EmpresasDaRedeController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly VinculoDaAssociacao $vinculo,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $biz = $this->empresa($request);
        $papel = $this->papel($biz);

        return Inertia::render('Associacoes/Empresas', [
            'papel' => $papel,
            'pode_editar' => $this->podeEditar($request),
            'pode_rede' => $this->acesso->veARede($user),
            'superadmin' => (bool) $user->can('superadmin'),
            'validade_dias' => VinculoDaAssociacao::VALIDADE_DIAS,
            'rede' => $papel === 'associacao' ? $this->redeDaEmpresa($biz) : null,
            'fichas' => Inertia::defer(fn () => $papel === 'rede' ? $this->fichas($request) : []),
        ]);
    }

    /** Gera o código de adesão (JSON, mostrado uma vez). */
    public function codigo(Request $request, int $id): JsonResponse
    {
        $ficha = $this->fichaDaRede($request, $id);
        try {
            $codigo = $this->vinculo->gerarCodigo($ficha);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json([
            'codigo' => $codigo,
            'expira_em' => $ficha->refresh()->adesao_expira_em?->toDateString(),
        ], 201);
    }

    /** A associação, na empresa dela, digita o código. */
    public function aderir(Request $request): RedirectResponse
    {
        abort_unless($this->podeEditar($request), 403);
        $dados = $request->validate(['codigo' => ['required', 'string', 'max:20']], ['codigo.required' => 'Digite o código que a rede enviou.']);
        try {
            $ficha = $this->vinculo->aderir($this->empresa($request), (string) $dados['codigo']);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['codigo' => $e->getMessage()]);
        }

        return redirect()->route('associacoes.empresas.index')
            ->with('success', 'Pronto: a associação "'.$ficha->nome.'" agora faz parte da rede.');
    }

    /** Superadmin vincula direto pelo id da empresa (suporte, ADR 0464 D6). */
    public function vincular(Request $request, int $id): RedirectResponse
    {
        abort_unless((bool) $request->user()->can('superadmin'), 403);
        $ficha = $this->fichaDaRede($request, $id);
        $dados = $request->validate(['business_id' => ['required', 'integer', 'min:1']], ['business_id.required' => 'Informe o número da empresa.']);
        try {
            $this->vinculo->vincular($ficha, (int) $dados['business_id']);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['business_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Empresa vinculada.');
    }

    public function desvincular(Request $request, int $id): RedirectResponse
    {
        $ficha = $this->fichaDaRede($request, $id);
        $this->vinculo->desvincular($ficha);

        return back()->with('success', 'Vínculo desfeito. As associadas continuam com a associação, na empresa dela.');
    }

    /** @return 'rede'|'associacao'|'avulsa' */
    private function papel(int $biz): string
    {
        if ($this->acesso->ehEmpresaDeAssociacao($biz)) {
            return 'associacao';
        }

        // Rede = tem ficha de associação-membro (mais de uma, ou alguma já vinculada a outra empresa).
        $fichas = Associacao::query()->where('business_id', $biz)->get(['id', 'empresa_id']);
        if ($fichas->count() > 1 || $fichas->contains(fn (Associacao $a) => $a->empresa_id !== null)) {
            return 'rede';
        }

        return 'avulsa';
    }

    /** @return array{nome: string, vinculada_em: string|null} */
    private function redeDaEmpresa(int $biz): array
    {
        $ficha = DB::table('assoc_associacoes')->where('empresa_id', $biz)->first(['business_id', 'vinculada_em']);

        return [
            // Só o nome da empresa da rede: nada da federação além disso.
            'nome' => (string) DB::table('business')->where('id', (int) ($ficha->business_id ?? 0))->value('name'),
            'vinculada_em' => $ficha?->vinculada_em !== null ? substr((string) $ficha->vinculada_em, 0, 10) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function fichas(Request $request): array
    {
        $query = $this->acesso->restringir(Associacao::query()->where('business_id', $this->empresa($request)), $request->user(), 'id');
        /** @var \Illuminate\Database\Eloquent\Collection<int, Associacao> $fichas */
        $fichas = $query->orderBy('nome')->get();
        $nomes = DB::table('business')->whereIn('id', $fichas->pluck('empresa_id')->filter()->all())->pluck('name', 'id');

        return $fichas->map(fn (Associacao $a) => [
            'id' => (int) $a->id,
            'nome' => $a->nome,
            'cidade' => $a->cidade,
            'situacao' => $a->situacao,
            'empresa_id' => $a->empresa_id,
            'empresa' => $a->empresa_id !== null ? (string) ($nomes[$a->empresa_id] ?? '') : null,
            'vinculada_em' => $a->vinculada_em?->toDateString(),
            'codigo_ate' => $a->adesao_expira_em?->isFuture() ? $a->adesao_expira_em->toDateString() : null,
        ])->values()->all();
    }

    /** Ficha de associação-membro na empresa da sessão, com rede + edição. Fora = 404/403. */
    private function fichaDaRede(Request $request, int $id): Associacao
    {
        $user = $request->user();
        abort_unless($this->podeEditar($request) && $this->acesso->veARede($user), 403);

        /** @var Associacao $ficha */
        $ficha = $this->acesso->restringir(Associacao::query(), $user, 'id')
            ->where('business_id', $this->empresa($request))
            ->findOrFail($id);

        return $ficha;
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }
}
