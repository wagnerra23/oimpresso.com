<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use App\Contact;
use App\Rules\BR\CpfCnpj;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\GestaoDoProjeto;

/**
 * Projetos de captação (US-CAPT-002 · ADR 0452 D3/D5/D8, onda 2).
 *
 * O proponente é texto no projeto (nome + CNPJ, vazio para grupo em formação — D3). O líder é um
 * contato do núcleo da MESMA empresa: a FK para `contacts` não garante isso, então a validação
 * confere o `business_id` da sessão (D8). A situação anda pela lista fechada do D5 e grava a data
 * da mudança; não usa o FSM canônico. Projeto de outra empresa responde 404. Gravar exige
 * `captacao.editar`. Valores chegam como número e saem como número: a tela formata em runtime.
 */
class ProjetosController extends Controller
{
    private const CAMPOS = [
        'titulo', 'objetivo', 'proponente_nome', 'proponente_cnpj', 'lider_contact_id', 'fonte_id', 'tipo', 'area',
        'valor_solicitado', 'valor_aprovado', 'execucao_inicio', 'execucao_fim', 'prestacao_contas_ate',
        // ADR 0470: chamamento público (MROSC) e prazo de inscrição no edital.
        'instrumento', 'numero_termo', 'prazo_inscricao',
    ];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $situacao = (string) $request->query('situacao', '');
        $situacao = in_array($situacao, Projeto::SITUACOES, true) ? $situacao : '';
        $biz = $this->empresa($request);
        $fontes = Fonte::query()->where('business_id', $biz)->orderByDesc('ativa')->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa'])
            ->map(fn (Fonte $f) => ['id' => (int) $f->id, 'nome' => $f->nome, 'tipo' => $f->tipo, 'ativa' => (bool) $f->ativa])->values()->all();
        $fonteId = (int) $request->query('fonte', 0);
        $fonteId = in_array($fonteId, array_column($fontes, 'id'), true) ? $fonteId : 0;

        return Inertia::render('Captacao/Projetos', [
            'filtros' => ['q' => $q, 'situacao' => $situacao, 'fonte' => $fonteId ?: null],
            'fontes' => $fontes,
            'pode_editar' => $this->podeEditar($request),
            'situacoes' => Projeto::SITUACOES,
            'tipos' => Projeto::TIPOS,
            'instrumentos' => Projeto::INSTRUMENTOS,
            'areas' => Projeto::AREAS,
            'dias_urgente' => GestaoDoProjeto::DIAS_URGENTE,
            'projetos' => Inertia::defer(fn () => $this->listar($q, $situacao, $fonteId)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request), $this->mensagens());

        Projeto::query()->create(self::semMroscForaDoTipo($this->campos($dados)) + [
            'business_id' => $this->empresa($request),
            'situacao' => 'ideia',
            'situacao_desde' => now()->toDateString(),
            'created_by' => (int) $request->user()->id,
        ]);

        return redirect()->to('/captacao/projetos')->with('success', 'Projeto cadastrado.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $projeto = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request), $this->mensagens());

        $projeto->fill(self::semMroscForaDoTipo($this->campos($dados)))->save();

        return redirect()->to('/captacao/projetos')->with('success', 'Projeto atualizado.');
    }

    /** D5: troca a situação e grava a data da mudança. Repetir a mesma situação não mexe na data. */
    public function situacao(Request $request, int $id): RedirectResponse
    {
        $projeto = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate(
            ['situacao' => ['required', Rule::in(Projeto::SITUACOES)]],
            ['situacao.required' => 'Escolha a situação.', 'situacao.in' => 'Escolha a situação.']
        );

        if ($projeto->situacao !== $dados['situacao']) {
            $projeto->forceFill(['situacao' => $dados['situacao'], 'situacao_desde' => now()->toDateString()])->save();
        }

        return redirect()->to('/captacao/projetos')->with('success', 'Situação do projeto atualizada.');
    }

    /** Busca do líder: contatos ativos da empresa da sessão, no máximo 20. */
    public function contatos(Request $request): JsonResponse
    {
        $this->exigirEdicao($request);
        $q = trim((string) $request->query('q', ''));
        $query = Contact::query()->where('business_id', $this->empresa($request))
            ->where('contact_status', 'active')->orderBy('name')->limit(20);
        if ($q !== '') {
            $query->where('name', 'like', "%{$q}%");
        }

        return response()->json([
            'contatos' => $query->get(['id', 'name'])
                ->map(fn (Contact $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values()->all(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function listar(string $q, string $situacao, int $fonteId): array
    {
        // Ligações do projeto (US-CAPT-008): fonte, aportes na lista e emendas — contagens no banco.
        $query = Projeto::query()->with('fonte:id,nome,tipo,inscricao_ate')
            ->withCount(['aportes as aportes_na_lista' => fn ($a) => $a->whereNull('removido_em'), 'emendas'])
            ->orderByDesc('updated_at');
        if ($situacao !== '') {
            $query->where('situacao', $situacao);
        }
        if ($fonteId > 0) {
            $query->where('fonte_id', $fonteId);
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('titulo', 'like', "%{$q}%")->orWhere('proponente_nome', 'like', "%{$q}%"));
        }
        $projetos = $query->limit(500)->get();
        $lideres = $this->nomesContatos($projetos->pluck('lider_contact_id')->filter()->map('intval')->unique()->values()->all());

        // ADR 0470: progresso e próximo prazo, 2 consultas para a página inteira.
        $resumos = app(GestaoDoProjeto::class)->resumos(
            (int) ($projetos->first()?->business_id ?? 0),
            $projetos->pluck('id')->map('intval')->values()->all()
        );

        return $projetos->map(fn (Projeto $p) => self::gestao($p, $resumos[(int) $p->id] ?? null) + [
            'id' => (int) $p->id,
            'titulo' => $p->titulo,
            'objetivo' => $p->objetivo,
            'proponente_nome' => $p->proponente_nome,
            'proponente_cnpj' => $p->proponente_cnpj,
            'lider_contact_id' => $p->lider_contact_id !== null ? (int) $p->lider_contact_id : null,
            'lider' => $p->lider_contact_id !== null ? ($lideres[(int) $p->lider_contact_id] ?? null) : null,
            'fonte_id' => $p->fonte_id !== null ? (int) $p->fonte_id : null,
            'fonte' => $p->fonte?->nome,
            'aportes' => (int) $p->getAttribute('aportes_na_lista'),
            'emendas' => (int) $p->getAttribute('emendas_count'),
            'tipo' => $p->tipo,
            'area' => $p->area,
            'situacao' => $p->situacao,
            'situacao_desde' => $p->situacao_desde?->toDateString(),
            'valor_solicitado' => $p->valor_solicitado !== null ? (float) $p->valor_solicitado : null,
            'valor_aprovado' => $p->valor_aprovado !== null ? (float) $p->valor_aprovado : null,
            'execucao_inicio' => $p->execucao_inicio?->toDateString(),
            'execucao_fim' => $p->execucao_fim?->toDateString(),
            'prestacao_contas_ate' => $p->prestacao_contas_ate?->toDateString(),
            'instrumento' => $p->instrumento,
            'numero_termo' => $p->numero_termo,
            'prazo_inscricao' => $p->prazo_inscricao?->toDateString(),
        ])->values()->all();
    }

    /**
     * Progresso e próximo prazo do projeto (ADR 0470).
     *
     * @param array{etapas: int, concluidas: int, exigencias: int, atendidas: int, etapa_mais_cedo: ?string}|null $r
     * @return array<string, mixed>
     */
    public static function gestao(Projeto $p, ?array $r): array
    {
        $r ??= ['etapas' => 0, 'concluidas' => 0, 'exigencias' => 0, 'atendidas' => 0, 'etapa_mais_cedo' => null];

        return [
            'progresso' => GestaoDoProjeto::progresso($r['etapas'], $r['concluidas'], $r['exigencias'], $r['atendidas']),
            'etapas_total' => $r['etapas'],
            'etapas_concluidas' => $r['concluidas'],
            'exigencias_total' => $r['exigencias'],
            'exigencias_atendidas' => $r['atendidas'],
            'proximo_prazo' => GestaoDoProjeto::proximoPrazo($p, $r['etapa_mais_cedo']),
        ];
    }

    /**
     * Instrumento e número do termo só valem no chamamento público (MROSC). Em outro tipo saem
     * limpos, para o projeto não carregar um termo que não é dele.
     *
     * @param array<string, mixed> $campos
     * @return array<string, mixed>
     */
    private static function semMroscForaDoTipo(array $campos): array
    {
        if (($campos['tipo'] ?? null) !== 'chamamento_mrosc') {
            $campos['instrumento'] = null;
            $campos['numero_termo'] = null;
        }

        return $campos;
    }

    /** Projeto da empresa da sessão; de outra empresa → 404. */
    private function daEmpresa(Request $request, int $id): Projeto
    {
        /** @var Projeto $p */
        $p = Projeto::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $p;
    }

    /** @return array<string, mixed> */
    private function regras(Request $request): array
    {
        $biz = $this->empresa($request);

        return [
            'titulo' => ['required', 'string', 'max:191'],
            'objetivo' => ['nullable', 'string', 'max:5000'],
            'proponente_nome' => ['required', 'string', 'max:191'],
            'proponente_cnpj' => ['nullable', 'string', 'max:18',
                'regex:/^[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?[0-9]{2}$/', new CpfCnpj()],
            // D8: o líder é contato da empresa da sessão — a FK sozinha aceitaria o de outra empresa.
            'lider_contact_id' => ['nullable', 'integer',
                Rule::exists('contacts', 'id')->where('business_id', $biz)->whereNull('deleted_at')],
            // A fonte é da empresa da sessão: a FK sozinha aceitaria a de outra empresa (ADR 0093).
            'fonte_id' => ['nullable', 'integer', Rule::exists('captacao_fontes', 'id')->where('business_id', $biz)],
            'tipo' => ['required', Rule::in(Projeto::TIPOS)],
            // ADR 0470: no chamamento público (MROSC) o instrumento é obrigatório (Lei 13.019/2014).
            'instrumento' => ['nullable', 'required_if:tipo,chamamento_mrosc', Rule::in(Projeto::INSTRUMENTOS)],
            'numero_termo' => ['nullable', 'string', 'max:60'],
            'prazo_inscricao' => ['nullable', 'date'],
            'area' => ['nullable', Rule::in(Projeto::AREAS)],
            'valor_solicitado' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'valor_aprovado' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'execucao_inicio' => ['nullable', 'date'],
            'execucao_fim' => ['nullable', 'date', 'after_or_equal:execucao_inicio'],
            'prestacao_contas_ate' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return [
            'titulo.required' => 'Informe o título do projeto.',
            'proponente_nome.required' => 'Informe quem é o proponente.',
            'proponente_cnpj.regex' => 'CNPJ inválido. Deixe vazio se o grupo ainda não tem CNPJ.',
            'lider_contact_id.exists' => 'O líder precisa ser um contato desta empresa.',
            'fonte_id.exists' => 'Escolha uma fonte cadastrada nesta empresa.',
            'tipo.required' => 'Escolha o tipo do projeto.',
            'tipo.in' => 'Escolha o tipo do projeto.',
            'area.in' => 'Escolha a área.',
            'instrumento.required_if' => 'No chamamento público, escolha o instrumento: termo de fomento, termo de colaboração ou acordo de cooperação.',
            'instrumento.in' => 'Escolha o instrumento: termo de fomento, termo de colaboração ou acordo de cooperação.',
            'numero_termo.max' => 'O número do termo passa de 60 caracteres.',
            'valor_solicitado.min' => 'O valor não pode ser negativo.',
            'valor_aprovado.min' => 'O valor não pode ser negativo.',
            'execucao_fim.after_or_equal' => 'O fim da execução não pode ser antes do início.',
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function campos(array $dados): array
    {
        return array_intersect_key($dados, array_flip(self::CAMPOS));
    }

    /** @param list<int> $ids @return array<int, string> */
    private function nomesContatos(array $ids): array
    {
        return $ids === [] ? [] : Contact::query()->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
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