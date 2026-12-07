<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Processo;
use Modules\Associacoes\Entities\ProcessoModelo;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CatalogoDeDocumentos;
use Modules\Associacoes\Services\MotorDeProcessos;

/**
 * Processos da associação (US-ASSOC-008/009/012 · ADR 0463 D4) — `/associacoes/processos`.
 *
 * Cadastro de modelo (etapas, checklist de documentos, prazo), modelos prontos, abrir instância (da
 * associação ou um pedido de direito de uma associada), avançar etapa e anotar. Atraso avisa e não trava.
 *
 * Empresa da sessão (ADR 0093) + alcance D4 (`AssociacoesAcesso::restringir`) em toda consulta: o que é
 * de outra empresa ou fora do alcance responde 404 antes de validar. Gravar exige `associacoes.editar`.
 */
class ProcessosController extends Controller
{
    public function __construct(private AssociacoesAcesso $acesso, private MotorDeProcessos $motor) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresa($request);
        $u = $request->user();
        $ver = (int) $request->query('ver', 0);

        return Inertia::render('Associacoes/Processos', [
            'pode_editar' => $this->podeEditar($request),
            'catalogo' => array_values(array_filter(CatalogoDeDocumentos::paraTela(), static fn ($t) => $t['chave'] !== 'outro')),
            'categorias' => ['associacao' => 'Da associação', 'cadastro_oficial' => 'Cadastro oficial', 'direito' => 'Pedido de direito da associada'],
            'ver' => $ver ?: null,
            'modelos' => Inertia::defer(fn () => ProcessoModelo::query()->where('business_id', $biz)->where('ativo', true)->orderBy('categoria')->orderBy('nome')->get()
                ->map(fn (ProcessoModelo $m) => [
                    'id' => (int) $m->id, 'nome' => $m->nome, 'categoria' => $m->categoria, 'descricao' => $m->descricao,
                    'etapas' => $m->etapas, 'documentos' => $m->documentos ?? [], 'modelo_url' => $m->modelo_url, 'pronto' => $m->chave !== null,
                ])->values()->all()),
            'processos' => Inertia::defer(fn () => $this->acesso->restringir(Processo::query(), $u)->where('business_id', $biz)
                ->with('modelo')->orderByRaw("situacao = 'aberto' desc")->orderByDesc('id')->limit(200)->get()
                ->map(fn (Processo $p) => [
                    'id' => (int) $p->id, 'titulo' => $p->titulo, 'modelo' => $p->modelo?->nome, 'situacao' => $p->situacao,
                    'etapa' => $p->modelo?->etapas[(int) $p->etapa]['nome'] ?? '', 'atraso' => $this->motor->atraso($p),
                    'da_associada' => $p->associada_id !== null,
                ])->values()->all()),
            'detalhe' => Inertia::defer(fn () => $ver > 0 ? $this->detalhe($request, $ver) : null),
            'responsaveis' => Inertia::defer(fn () => DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')
                ->where('allow_login', 1)->orderBy('first_name')->limit(200)->get(['id', 'first_name', 'last_name'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'nome' => trim(((string) $r->first_name).' '.((string) $r->last_name))])->values()->all()),
        ]);
    }

    public function storeModelo(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:120'],
            'categoria' => ['required', Rule::in(ProcessoModelo::CATEGORIAS)],
            'descricao' => ['nullable', 'string', 'max:255'],
            'etapas' => ['required', 'array', 'min:1', 'max:20'],
            'etapas.*.nome' => ['required', 'string', 'min:2', 'max:120'],
            'etapas.*.prazo_dias' => ['nullable', 'integer', 'min:1', 'max:730'],
            'documentos' => ['nullable', 'array', 'max:20'],
            'documentos.*' => ['string', Rule::in(array_keys(CatalogoDeDocumentos::tipos()))],
            'modelo_url' => ['nullable', 'string', 'max:191', 'regex:#^(/|https://)#'],
        ], [
            'nome.required' => 'Dê um nome ao processo.',
            'etapas.required' => 'Informe ao menos uma etapa.',
            'etapas.*.nome.required' => 'Dê um nome a cada etapa.',
            'modelo_url.regex' => 'O documento de apoio precisa ser um endereço do site (começa com / ou https://).',
        ]);
        try {
            $this->motor->criarModelo($this->empresa($request), $dados, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['etapas' => $e->getMessage()]);
        }

        return back()->with('success', 'Processo cadastrado. Já dá para abrir um pedido com ele.');
    }

    public function instalarProntos(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['categoria' => ['nullable', Rule::in(ProcessoModelo::CATEGORIAS)]]);
        $n = $this->motor->instalarProntos($this->empresa($request), (int) $request->user()->id, $dados['categoria'] ?? null);

        return back()->with('success', $n === 0 ? 'Os modelos prontos já estavam cadastrados.' : "{$n} modelos prontos cadastrados.");
    }

    public function abrir(Request $request): RedirectResponse
    {
        $biz = $this->empresa($request);
        $u = $request->user();
        $dados = $request->validate([
            'modelo_id' => ['required', 'integer'],
            'associada_id' => ['nullable', 'integer'],
            'titulo' => ['nullable', 'string', 'max:160'],
            'responsavel_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('business_id', $biz)],
            'prazo' => ['nullable', 'date'],
        ], ['responsavel_id.exists' => 'Escolha alguém desta associação.']);
        /** @var ProcessoModelo $modelo */
        $modelo = ProcessoModelo::query()->where('business_id', $biz)->findOrFail((int) $dados['modelo_id']);
        $associada = null;
        if (! empty($dados['associada_id'])) {
            /** @var Associada $associada */
            $associada = $this->acesso->restringir(Associada::query(), $u)->where('assoc_associadas.business_id', $biz)->findOrFail((int) $dados['associada_id']);
            $associacao = Associacao::query()->where('business_id', $biz)->findOrFail((int) $associada->associacao_id);
        } else {
            /** @var Associacao $associacao */
            $associacao = $this->acesso->restringir(Associacao::query(), $u, 'id')->where('business_id', $biz)->orderBy('id')->firstOrFail();
        }
        $this->exigirEdicao($request);
        $p = $this->motor->abrir($modelo, $associacao, $associada, $dados, (int) $u->id);

        $destino = $associada !== null ? "/associacoes/associados/{$associada->id}?aba=direitos" : "/associacoes/processos?ver={$p->id}";

        return redirect()->to($destino)->with('success', 'Pedido aberto. A linha do tempo começa agora.');
    }

    public function avancar(Request $request, int $processo): RedirectResponse
    {
        $p = $this->processo($request, $processo);
        $this->exigirEdicao($request);
        $dados = $request->validate(['nota' => ['nullable', 'string', 'max:500']]);
        try {
            $this->motor->avancar($p, $dados['nota'] ?? null, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $p->situacao === 'concluido' ? 'Processo concluído.' : 'Etapa concluída.');
    }

    public function anotar(Request $request, int $processo): RedirectResponse
    {
        $p = $this->processo($request, $processo);
        $this->exigirEdicao($request);
        $dados = $request->validate(['texto' => ['required', 'string', 'min:2', 'max:500']], ['texto.required' => 'Escreva a anotação.']);
        $this->motor->anotar($p, $dados['texto'], (int) $request->user()->id);

        return back()->with('success', 'Anotação na linha do tempo.');
    }

    /** @return array<string, mixed>|null */
    private function detalhe(Request $request, int $id): ?array
    {
        $p = $this->acesso->restringir(Processo::query(), $request->user())->where('business_id', $this->empresa($request))->with('modelo')->find($id);

        return $p === null ? null : $this->motor->paraTela($p);
    }

    private function processo(Request $request, int $id): Processo
    {
        /** @var Processo $p */
        $p = $this->acesso->restringir(Processo::query(), $request->user())->where('business_id', $this->empresa($request))->with('modelo')->findOrFail($id);

        return $p;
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

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}
