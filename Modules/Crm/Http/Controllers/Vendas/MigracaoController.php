<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crm\Services\Vendas\EmpresaOperadora;
use Modules\Crm\Services\Vendas\MigracaoService;
use Modules\Officeimpresso\Services\AcessoOperador;

/** Fila de migração do programa instalado (US-CRM-112). Só gente da empresa operadora com acesso às licenças. */
class MigracaoController extends VendasController
{
    public function __construct(private readonly MigracaoService $migracao) {}

    public function index(): Response
    {
        $biz = $this->operadora();

        return Inertia::render('Crm/Migracao/Index', ['painel' => $this->migracao->painel($biz), 'fila' => Inertia::defer(fn () => $this->migracao->fila($biz)), 'situacoes' => MigracaoService::SITUACOES, 'equipe' => $this->equipe($biz)]);
    }

    public function preencher(): RedirectResponse|JsonResponse
    {
        $biz = $this->operadora();
        $n = $this->migracao->preencher($biz);

        return back()->with('success', $n === 0 ? 'A fila já tem todos.' : "{$n} cliente(s) entraram na fila.");
    }

    public function organizar(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->operadora();
        $x = $request->validate(['onda' => ['nullable', 'integer', 'between:1,999'], 'prioridade' => ['nullable', 'integer', 'between:-100,100'], 'responsavel_id' => ['nullable', 'integer']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->migracao->organizar($biz, $id, $x);
        }, 'Fila atualizada.');
    }

    public function mudar(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->operadora();
        $x = $request->validate(['para' => ['required', Rule::in(array_keys(MigracaoService::SITUACOES))], 'virada_em' => ['nullable', 'date'], 'juntos_ate' => ['nullable', 'date'], 'motivo' => ['nullable', 'string', 'max:500'], 'totais' => ['nullable', 'array', 'max:20'], 'totais.*.antigo' => ['required', 'numeric'], 'totais.*.novo' => ['required', 'numeric']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->migracao->mudar($biz, $id, $x['para'], $x, (int) $this->pessoa()->id);
        }, 'Situação atualizada.');
    }

    public function conferir(int $id): JsonResponse
    {
        $biz = $this->operadora();
        try {
            return response()->json($this->migracao->conferir($biz, $id));
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
        }
    }

    public function liberar(): RedirectResponse|JsonResponse
    {
        $biz = $this->operadora();
        $this->migracao->liberar($biz, (int) $this->pessoa()->id);

        return back()->with('success', 'Viradas liberadas.');
    }

    /** Empresa certa, função ligada e pessoa da operadora: quem está visitando pelo suporte não entra. */
    private function operadora(): int
    {
        $biz = $this->empresa('crm.implantacao.editar', 'fila_de_migracao');
        EmpresaOperadora::exigir($biz);
        abort_unless(AcessoOperador::pode($this->pessoa(), 'officeimpresso.access'), 403);

        return $biz;
    }
}
