<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Captacao\Entities\EditalDoCatalogo;
use Modules\Captacao\Entities\PaginaDeEditais;

/**
 * Catálogo comum de editais — tela da PLATAFORMA (ADR 0504 onda 3).
 *
 * Só superadmin (rota com `can:superadmin`): aqui a equipe da plataforma cadastra as páginas
 * oficiais que o robô lê (`captacao:editais-ler`) e confere a fila de editais que a Jana extraiu,
 * publicando ou recusando cada um. As duas tabelas são globais, sem business_id (exceção da
 * ADR 0093 registrada em governance/multi-tenant-global-model-contract.json): nada aqui é dado de
 * uma empresa. As empresas veem o catálogo publicado na onda 4, na tela Fontes.
 */
class CatalogoDeEditaisController extends Controller
{
    private const SITUACOES = [EditalDoCatalogo::PENDENTE, EditalDoCatalogo::PUBLICADO, EditalDoCatalogo::RECUSADO];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $situacao = (string) $request->query('situacao', EditalDoCatalogo::PENDENTE);
        $situacao = in_array($situacao, self::SITUACOES, true) ? $situacao : EditalDoCatalogo::PENDENTE;

        return Inertia::render('Captacao/Editais', [
            'filtros' => ['q' => $q, 'situacao' => $situacao],
            'robo_ligado' => (bool) config('captacao.robo_editais.ligado'),
            'contagem' => Inertia::defer(fn () => $this->contagem()),
            'editais' => Inertia::defer(fn () => $this->listar($q, $situacao)),
            'paginas' => Inertia::defer(fn () => $this->paginas()),
        ]);
    }

    /** Edital digitado pela equipe: entra publicado, porque quem digita já conferiu. */
    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate($this->regrasDoEdital(), $this->mensagens());

        $this->novoEdital($this->camposDoEdital($dados) + [
            'origem' => EditalDoCatalogo::MANUAL,
            'origem_id' => hash('sha256', 'manual|'.($dados['link'] ?? '').'|'.mb_strtolower($dados['titulo']).'|'.microtime(true)),
            'situacao' => EditalDoCatalogo::PUBLICADO,
            'revisado_por' => $request->user()?->id,
            'revisado_em' => now(),
        ]);

        return redirect()->to('/captacao/editais?situacao=publicado')->with('success', 'Edital publicado no catálogo.');
    }

    /** Conferir: corrige o que a Jana leu e decide a situação (publicar, recusar ou voltar à fila). */
    public function update(Request $request, int $id): RedirectResponse
    {
        $edital = $this->edital($id);
        $dados = $request->validate($this->regrasDoEdital() + [
            'situacao' => ['required', Rule::in(self::SITUACOES)],
        ], $this->mensagens());

        $edital->fill($this->camposDoEdital($dados) + [
            'situacao' => $dados['situacao'],
            'revisado_por' => $request->user()?->id,
            'revisado_em' => now(),
        ])->save();

        $msg = match ($dados['situacao']) {
            EditalDoCatalogo::PUBLICADO => 'Edital publicado no catálogo.',
            EditalDoCatalogo::RECUSADO => 'Edital recusado. Ele não volta na próxima leitura.',
            default => 'Edital voltou para a fila.',
        };

        return back()->with('success', $msg);
    }

    public function paginaStore(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:191'],
            'url' => ['required', 'url:http,https', 'max:500'],
        ], [
            'nome.required' => 'Dê um nome à página (ex.: órgão e programa).',
            'url.required' => 'Informe o endereço da página.',
            'url.url' => 'Informe um endereço que comece com http:// ou https://.',
        ]);

        $pagina = PaginaDeEditais::cadastrar(trim($dados['nome']), trim($dados['url']));
        if (! $pagina->wasRecentlyCreated) {
            return back()->withErrors(['url' => 'Esta página já está na lista.']);
        }

        return back()->with('success', 'Página cadastrada. O robô lê na próxima rodada diária.');
    }

    public function paginaUpdate(Request $request, int $id): RedirectResponse
    {
        $pagina = $this->pagina($id);
        $dados = $request->validate([
            'nome' => ['sometimes', 'required', 'string', 'max:191'],
            'ativa' => ['sometimes', 'boolean'],
        ]);
        $pagina->fill($dados)->save();

        return back()->with('success', $pagina->ativa ? 'Página atualizada.' : 'Página pausada: o robô deixa de ler.');
    }

    /*
     * Acesso às duas tabelas GLOBAIS do catálogo, sem filtro de empresa por construção: não têm
     * business_id (exceção da ADR 0093 registrada em governance/multi-tenant-global-model-contract.json,
     * decisão ADR 0504) e a rota inteira é `can:superadmin`. Ficam em helpers para a leitura não
     * parecer um esquecimento de tenant numa action pública.
     */
    private function edital(int $id): EditalDoCatalogo
    {
        /** @var EditalDoCatalogo $e */
        $e = EditalDoCatalogo::query()->findOrFail($id);

        return $e;
    }

    private function pagina(int $id): PaginaDeEditais
    {
        /** @var PaginaDeEditais $p */
        $p = PaginaDeEditais::query()->findOrFail($id);

        return $p;
    }

    /** @param array<string, mixed> $campos */
    private function novoEdital(array $campos): void
    {
        EditalDoCatalogo::query()->create($campos);
    }

    /** @return array<string, int> */
    private function contagem(): array
    {
        $porSituacao = EditalDoCatalogo::query()->selectRaw('situacao, count(*) as n')->groupBy('situacao')->pluck('n', 'situacao');

        return array_combine(self::SITUACOES, array_map(fn (string $s) => (int) ($porSituacao[$s] ?? 0), self::SITUACOES));
    }

    /** @return list<array<string, mixed>> */
    private function listar(string $q, string $situacao): array
    {
        $query = EditalDoCatalogo::query()->with('pagina:id,nome,url')->where('situacao', $situacao);
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('titulo', 'like', "%{$q}%")
                ->orWhere('orgao', 'like', "%{$q}%")->orWhere('numero_edital', 'like', "%{$q}%"));
        }
        // Pendente: o prazo mais perto primeiro (o que vence antes pede conferência antes).
        $query->orderByRaw('inscricao_ate is null')->orderBy('inscricao_ate')->orderByDesc('id');

        return $query->limit(500)->get()->map(fn (EditalDoCatalogo $e): array => $this->linha($e))->values()->all();
    }

    /** @return array<string, mixed> */
    private function linha(EditalDoCatalogo $e): array
    {
        /** @var PaginaDeEditais|null $pagina */
        $pagina = $e->pagina;
        $revisado = $e->getAttribute('revisado_em');

        return [
            'id' => (int) $e->id,
            'origem' => $e->origem,
            'situacao' => $e->situacao,
            'titulo' => $e->titulo,
            'orgao' => $e->orgao,
            'numero_edital' => $e->numero_edital,
            'inscricao_de' => $e->inscricao_de?->toDateString(),
            'inscricao_ate' => $e->inscricao_ate?->toDateString(),
            'link' => $e->link,
            'areas' => array_values((array) ($e->areas ?? [])),
            'abrangencia' => $e->abrangencia,
            'valor_maximo' => $e->valor_maximo !== null ? (float) $e->valor_maximo : null,
            'resumo' => $e->resumo,
            'pagina' => $pagina ? ['nome' => (string) $pagina->getAttribute('nome'), 'url' => (string) $pagina->getAttribute('url')] : null,
            'revisado_em' => $revisado instanceof \DateTimeInterface ? $revisado->format(DATE_ATOM) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function paginas(): array
    {
        return PaginaDeEditais::query()->withCount('editais')->orderByDesc('ativa')->orderBy('nome')->get()
            ->map(fn (PaginaDeEditais $p) => [
                'id' => (int) $p->id,
                'nome' => $p->nome,
                'url' => $p->url,
                'ativa' => (bool) $p->ativa,
                'lida_em' => $p->lida_em?->toIso8601String(),
                'ultimo_erro' => $p->ultimo_erro,
                'editais' => (int) $p->getAttribute('editais_count'),
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function regrasDoEdital(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'orgao' => ['nullable', 'string', 'max:191'],
            'numero_edital' => ['nullable', 'string', 'max:60'],
            'inscricao_de' => ['nullable', 'date'],
            'inscricao_ate' => ['nullable', 'date', 'after_or_equal:inscricao_de'],
            'link' => ['nullable', 'url:http,https', 'max:500'],
            'areas' => ['nullable', 'array', 'max:12'],
            'areas.*' => ['string', 'max:60'],
            'abrangencia' => ['nullable', 'string', 'max:120'],
            'valor_maximo' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'resumo' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return [
            'titulo.required' => 'Informe o título do edital.',
            'link.url' => 'O link precisa começar com http:// ou https://.',
            'inscricao_ate.after_or_equal' => 'O fim da inscrição não pode ser antes do início.',
            'situacao.in' => 'Situação inválida.',
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function camposDoEdital(array $dados): array
    {
        return array_intersect_key($dados, array_flip([
            'titulo', 'orgao', 'numero_edital', 'inscricao_de', 'inscricao_ate', 'link', 'areas', 'abrangencia', 'valor_maximo', 'resumo',
        ]));
    }
}
