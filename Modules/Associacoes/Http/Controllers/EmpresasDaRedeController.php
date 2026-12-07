<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use DomainException;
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
 * Empresa de cada associação (ADR 0464 · US-ASSOC-006), na versão sem papel de rede (ADR 0469).
 *
 * Só o superadmin, na empresa da plataforma ({@see AssociacoesAcesso::vePlataforma}): vê se cada
 * associação já tem empresa própria, vincula direto pelo id da empresa (suporte) e desfaz o
 * vínculo. Criar a empresa da associação é um caminho só: `EmpresaDaAssociacao::criar` (botão no
 * dossiê, `DossieController::criarEmpresa`), que grava o vínculo por `VinculoDaAssociacao`.
 * A adesão por código (a associação entrando numa "rede") saiu: não existe mais rede.
 * Qualquer outro usuário, inclusive o Admin de uma associação, recebe 403.
 */
class EmpresasDaRedeController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly VinculoDaAssociacao $vinculo,
    ) {}

    public function index(Request $request): Response
    {
        $this->exigirPlataforma($request);

        return Inertia::render('Associacoes/Empresas', [
            'fichas' => Inertia::defer(fn () => $this->fichas($request)),
        ]);
    }

    /** Superadmin vincula direto pelo id da empresa (suporte, ADR 0464 D6). */
    public function vincular(Request $request, int $id): RedirectResponse
    {
        $ficha = $this->fichaDaPlataforma($request, $id);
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
        $ficha = $this->fichaDaPlataforma($request, $id);
        $this->vinculo->desvincular($ficha);

        return back()->with('success', 'Vínculo desfeito. As associadas continuam com a associação, na empresa dela.');
    }

    /** @return list<array<string, mixed>> */
    private function fichas(Request $request): array
    {
        $query = $this->acesso->restringir(Associacao::query()->where('business_id', $this->empresa($request)), $request->user(), 'id');
        /** @var \Illuminate\Database\Eloquent\Collection<int, Associacao> $fichas */
        $fichas = $query->orderBy('nome')->get();
        $nomes = DB::table('business')->whereIn('id', $fichas->pluck('empresa_id')->filter()->all())->pluck('name', 'id');
        // US-ASSOC-006: o aceite do termo de operador mora na empresa da associação; aqui só data e versão.
        $contratos = app(\Modules\Associacoes\Services\ContratoDeOperador::class)
            ->porFicha($fichas->mapWithKeys(fn (Associacao $a) => [(int) $a->id => $a->empresa_id !== null ? (int) $a->empresa_id : null])->all());

        return $fichas->map(fn (Associacao $a) => [
            'id' => (int) $a->id,
            'nome' => $a->nome,
            'cidade' => $a->cidade,
            'situacao' => $a->situacao,
            'empresa_id' => $a->empresa_id,
            'empresa' => $a->empresa_id !== null ? (string) ($nomes[$a->empresa_id] ?? '') : null,
            'vinculada_em' => $a->vinculada_em?->toDateString(),
            'contrato_operador' => $contratos[(int) $a->id] ?? ['aceito' => false, 'aceito_em' => null, 'versao_aceita' => null],
        ])->values()->all();
    }

    /** Ficha da empresa da plataforma, só para o superadmin. Fora = 404/403. */
    private function fichaDaPlataforma(Request $request, int $id): Associacao
    {
        $this->exigirPlataforma($request);

        /** @var Associacao $ficha */
        $ficha = Associacao::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $ficha;
    }

    private function exigirPlataforma(Request $request): void
    {
        abort_unless($this->acesso->vePlataforma($request->user()), 403);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }
}
