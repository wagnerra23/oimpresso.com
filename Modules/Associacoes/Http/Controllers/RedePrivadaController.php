<?php

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\BibliotecaDeLeis;
use Modules\Associacoes\Services\ImportarGerente;

/**
 * Área privada da diretoria da rede ([W] 2026-12-02): biblioteca de leis, mapeamento nacional de
 * associações e tarefas. Só quem vê a rede inteira (`associacoes.rede`) entra; editar exige
 * `associacoes.editar`. `business_id` sempre explícito (ADR 0093).
 */
class RedePrivadaController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly BibliotecaDeLeis $biblioteca,
        private readonly ImportarGerente $importador,
    ) {}

    public function leis(Request $request): Response
    {
        $this->exigirRede($request);
        $biz = $this->empresa($request);

        return Inertia::render('Associacoes/Leis', [
            'leis' => $this->biblioteca->listar($biz),
            'cidadesDaRede' => DB::table('assoc_associacoes')->where('business_id', $biz)
                ->where('situacao', '!=', 'desligada')->orderBy('cidade')->distinct()->pluck('cidade')->values()->all(),
            'podeEditar' => $this->podeEditar($request),
        ]);
    }

    public function salvarLei(Request $request, ?int $id = null): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'nivel' => ['required', Rule::in(BibliotecaDeLeis::NIVEIS)],
            'uf' => ['nullable', 'string', 'size:2'],
            'cidade' => ['nullable', 'required_if:nivel,municipal', 'string', 'max:120'],
            'numero' => ['required', 'string', 'max:191'],
            'data' => ['nullable', 'string', 'max:40'],
            'titulo' => ['required', 'string', 'max:191'],
            'resumo' => ['nullable', 'string', 'max:5000'],
            'como_usar' => ['nullable', 'string', 'max:5000'],
            'situacao' => ['required', Rule::in(BibliotecaDeLeis::SITUACOES)],
            'confianca' => ['nullable', Rule::in(BibliotecaDeLeis::CONFIANCAS)],
            'oficial' => ['nullable', 'url', 'max:500'],
            'nota' => ['nullable', 'string', 'max:255'],
            'publicar_site' => ['boolean'],
        ], [
            'cidade.required_if' => 'Lei municipal precisa da cidade.',
            'oficial.url' => 'Informe o link completo, começando com https://',
        ]);
        $this->biblioteca->salvar($this->empresa($request), $dados, $id, $request->user()?->id);

        return back()->with('success', $id ? 'Lei atualizada.' : 'Lei cadastrada.');
    }

    public function apagarLei(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $this->biblioteca->apagar($this->empresa($request), $id);

        return back()->with('success', 'Lei tirada da biblioteca.');
    }

    public function importarLeisDoSite(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $n = $this->biblioteca->importarDoSite($this->empresa($request));

        return back()->with('success', $n === 0 ? 'As leis do site já estavam na biblioteca.' : "{$n} lei(s) do site trazidas para a biblioteca.");
    }

    public function mapa(Request $request): Response
    {
        $this->exigirRede($request);
        $biz = $this->empresa($request);
        $temTabela = Schema::hasTable('assoc_mapa');

        $entidades = $temTabela ? DB::table('assoc_mapa')->where('business_id', $biz)->orderBy('uf')->orderBy('cidade')->orderBy('nome')->get()
            ->map(function ($m) {
                $pub = (array) json_decode((string) ($m->publico ?? '{}'), true);
                $int = (array) json_decode((string) ($m->interno ?? '{}'), true);

                return [
                    'id' => (int) $m->id,
                    'nome' => (string) $m->nome,
                    'sigla' => $m->sigla,
                    'uf' => $m->uf,
                    'cidade' => $m->cidade,
                    'cnpj' => $m->cnpj,
                    'abertura' => $m->abertura,
                    'status' => $m->status,
                    'tipo' => $m->tipo,
                    'verificacao' => $m->verificacao,
                    'instagram' => $pub['insta'] ?? null,
                    'fonte' => $pub['fonte'] ?? null,
                    'homens' => (bool) ($pub['homens'] ?? false),
                    'lider' => $int['lider'] ?? null,
                    'contato' => $int['contato'] ?? null,
                    'obs' => trim(implode(' ', array_filter([$int['obs'] ?? null, $int['obsContato'] ?? null]))),
                ];
            })->values()->all() : [];

        $tarefas = Schema::hasTable('assoc_tarefas') ? DB::table('assoc_tarefas')->where('business_id', $biz)
            ->orderBy('feito')->orderBy('destino')->orderBy('ordem')->get()
            ->map(fn ($t) => [
                'id' => (int) $t->id,
                'destino' => $t->destino,
                'titulo' => (string) $t->titulo,
                'detalhe' => $t->detalhe,
                'feito' => (bool) $t->feito,
            ])->values()->all() : [];

        return Inertia::render('Associacoes/Mapa', [
            'entidades' => $entidades,
            'tarefas' => $tarefas,
            'podeEditar' => $this->podeEditar($request),
        ]);
    }

    /** Recebe o export (JSON) do Gerente de Associações. */
    public function importar(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $request->validate(['arquivo' => ['required', 'file', 'max:5120']], ['arquivo.required' => 'Escolha o arquivo exportado do Gerente.']);
        $json = json_decode((string) file_get_contents($request->file('arquivo')->getRealPath()), true);
        if (! is_array($json) || ! isset($json['assoc'])) {
            return back()->withErrors(['arquivo' => 'Arquivo não reconhecido: esperado o export do Gerente de Associações (JSON com "assoc").']);
        }
        $r = $this->importador->importar($this->empresa($request), $json);

        return back()->with('success', "Importado: {$r['entidades']} entidades, {$r['leis']} lei(s) nova(s), {$r['tarefas']} tarefas, {$r['fichas']} ficha(s) completada(s).");
    }

    public function tarefa(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['feito' => ['required', 'boolean']]);
        DB::table('assoc_tarefas')->where('business_id', $this->empresa($request))->where('id', $id)
            ->update(['feito' => $dados['feito'], 'updated_at' => now()]);

        return back();
    }

    private function exigirRede(Request $request): void
    {
        abort_unless($this->acesso->veARede($request->user()), 403);
    }

    private function exigirEdicao(Request $request): void
    {
        $this->exigirRede($request);
        abort_unless($this->podeEditar($request), 403);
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
