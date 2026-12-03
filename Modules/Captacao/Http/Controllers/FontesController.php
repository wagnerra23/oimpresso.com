<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Services\CaptacaoAcesso;

/**
 * Fontes de recurso (US-CAPT-002 · ADR 0452 D4, onda 2).
 *
 * Catálogo da empresa: edital, lei de incentivo, emenda parlamentar, convênio SUS, fundo, doação
 * PJ e PF, parceria e voluntariado. Toda consulta é da empresa da sessão (escopo global do Model);
 * fonte de outra empresa responde 404. Gravar exige `captacao.editar`. Fonte não se apaga — é
 * desativada, porque os aportes da onda 3 apontam para ela.
 */
class FontesController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $tipo = (string) $request->query('tipo', '');
        $tipo = in_array($tipo, Fonte::TIPOS, true) ? $tipo : '';

        return Inertia::render('Captacao/Fontes', [
            'filtros' => ['q' => $q, 'tipo' => $tipo],
            'pode_editar' => $this->podeEditar($request),
            'tipos' => Fonte::TIPOS,
            'fontes' => Inertia::defer(fn () => $this->listar($q, $tipo)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request, null), $this->mensagens());

        Fonte::query()->create($this->campos($dados) + ['business_id' => $this->empresa($request)]);

        return redirect()->to('/captacao/fontes')->with('success', 'Fonte cadastrada.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $fonte = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request, $fonte), $this->mensagens());

        $fonte->fill($this->campos($dados))->save();

        return redirect()->to('/captacao/fontes')->with('success', 'Fonte atualizada.');
    }

    /** @return list<array<string, mixed>> */
    private function listar(string $q, string $tipo): array
    {
        // Ligações da fonte (US-CAPT-008): projetos que concorrem a ela, aportes na lista e emendas.
        $query = Fonte::query()
            ->withCount(['projetos', 'aportes as aportes_na_lista' => fn ($a) => $a->whereNull('removido_em'), 'emendas'])
            ->orderByDesc('ativa')->orderBy('nome');
        if ($tipo !== '') {
            $query->where('tipo', $tipo);
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('nome', 'like', "%{$q}%")
                ->orWhere('orgao', 'like', "%{$q}%")->orWhere('numero_edital', 'like', "%{$q}%"));
        }

        return $query->limit(500)->get()->map(fn (Fonte $f) => [
            'id' => (int) $f->id,
            'tipo' => $f->tipo,
            'nome' => $f->nome,
            'orgao' => $f->orgao,
            'numero_edital' => $f->numero_edital,
            'inscricao_ate' => $f->inscricao_ate?->toDateString(),
            'observacao' => $f->observacao,
            'ativa' => (bool) $f->ativa,
            'projetos' => (int) $f->getAttribute('projetos_count'),
            'aportes' => (int) $f->getAttribute('aportes_na_lista'),
            'emendas' => (int) $f->getAttribute('emendas_count'),
        ])->values()->all();
    }

    /** Fonte da empresa da sessão; de outra empresa → 404. */
    private function daEmpresa(Request $request, int $id): Fonte
    {
        /** @var Fonte $f */
        $f = Fonte::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $f;
    }

    /** @return array<string, mixed> */
    private function regras(Request $request, ?Fonte $atual): array
    {
        return [
            'tipo' => ['required', Rule::in(Fonte::TIPOS)],
            'nome' => ['required', 'string', 'max:191',
                Rule::unique('captacao_fontes', 'nome')->where('business_id', $this->empresa($request))->ignore($atual?->id)],
            'orgao' => ['nullable', 'string', 'max:191'],
            'numero_edital' => ['nullable', 'string', 'max:60'],
            'inscricao_ate' => ['nullable', 'date'],
            'observacao' => ['nullable', 'string', 'max:2000'],
            'ativa' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return [
            'tipo.required' => 'Escolha o tipo da fonte.',
            'tipo.in' => 'Escolha o tipo da fonte.',
            'nome.required' => 'Informe o nome da fonte.',
            'nome.unique' => 'Já existe uma fonte com esse nome.',
            'inscricao_ate.date' => 'Data de inscrição inválida.',
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function campos(array $dados): array
    {
        return array_intersect_key($dados, array_flip(['tipo', 'nome', 'orgao', 'numero_edital', 'inscricao_ate', 'observacao', 'ativa']));
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(CaptacaoAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}