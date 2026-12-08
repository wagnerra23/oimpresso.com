<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Evolucao;
use Modules\LinhaCuidado\Entities\LicaoConcluida;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\MensagemDoMural;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Entities\Resposta;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoNaLinha;
use Modules\LinhaCuidado\Services\Instrumentos\InstrumentosComuns;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\LinhasDeCuidado;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Planos de cuidado (US-LC-001/002/004 · ADR 0461 D2/D3/D4).
 *
 *  - index: lista dos planos no alcance do usuário (PT-01) e o plano novo;
 *  - show:  o plano com equipe, metas e histórico de acesso (PT-03);
 *  - store/update: criar e mudar a situação do plano.
 *
 * Todo acesso a um plano fica em `lc_acessos`. Outra empresa ou fora da equipe → 404.
 */
class PlanosController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
        private readonly RegistroDeAcesso $log,
        private readonly InstrumentosComuns $instrumentos,
        private readonly PublicacaoNaLinha $publicacao,
    ) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresa($request);
        $linha = app(LinhasDeCuidado::class)->garantir($biz);
        $q = trim((string) $request->query('q', ''));
        $podeEditar = $this->acesso->podeEditar($request->user());

        return Inertia::render('LinhaCuidado/Index', [
            'filtros' => ['q' => $q],
            'linha' => ['id' => $linha->id, 'nome' => $linha->nome],
            'pode_editar' => $podeEditar,
            've_carteira' => $this->acesso->veCarteira($request->user()),
            'pacientes_disponivel' => $this->pacientes->disponivel(),
            'planos' => Inertia::defer(fn () => $this->listar($request, $q)),
            // Busca do paciente no plano novo: só quando a tela pede (`only: ['pacientes']`).
            'pacientes' => Inertia::optional(fn () => $podeEditar ? $this->pacientes->buscar((string) $request->query('busca', '')) : []),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->acesso->podeEditar($request->user()), 403);
        $biz = $this->empresa($request);
        $dados = $request->validate([
            'paciente_id' => ['required', 'integer'],
            'titulo' => ['required', 'string', 'max:160'],
            'inicio' => ['required', 'date', 'before_or_equal:today'],
            'cuidador_nome' => ['nullable', 'string', 'max:120'],
        ], [
            'inicio.before_or_equal' => 'O marco basal não pode ser no futuro.',
        ]);

        $pacienteId = (int) $dados['paciente_id'];
        if (! $this->pacientes->existe($pacienteId)) {
            throw ValidationException::withMessages(['paciente_id' => 'Escolha um paciente desta empresa.']);
        }
        $linha = app(LinhasDeCuidado::class)->garantir($biz);
        $temAberto = Plano::query()->where('linha_id', $linha->id)->where('paciente_id', $pacienteId)
            ->whereIn('situacao', Plano::ABERTAS)->exists();
        if ($temAberto) {
            throw ValidationException::withMessages(['paciente_id' => 'Este paciente já tem um plano aberto nesta linha de cuidado.']);
        }

        $plano = DB::transaction(function () use ($request, $biz, $linha, $pacienteId, $dados) {
            $plano = Plano::query()->create([
                'business_id' => $biz,
                'fhir_id' => (string) Str::uuid(),
                'linha_id' => $linha->id,
                'paciente_id' => $pacienteId,
                'titulo' => $dados['titulo'],
                'situacao' => 'ativo',
                'inicio' => $dados['inicio'],
                'created_by' => (int) $request->user()->getAuthIdentifier(),
            ]);
            // Paciente e cuidador fazem parte da equipe (ADR 0461 D3).
            Membro::query()->create([
                'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'paciente', 'papel' => 'paciente',
                'entrou_em' => $dados['inicio'],
            ]);
            if (! empty($dados['cuidador_nome'])) {
                Membro::query()->create([
                    'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'cuidador', 'papel' => 'cuidador',
                    'nome' => $dados['cuidador_nome'], 'entrou_em' => $dados['inicio'],
                ]);
            }
            $this->log->registrar($plano, $request->user(), 'plano_criado');

            return $plano;
        });

        return redirect()->to("/linha-cuidado/planos/{$plano->id}")->with('success', 'Plano de cuidado criado. Agora monte a equipe.');
    }

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $plano->load('linha');
        $this->log->registrar($plano, $user, 'plano_visto');

        $gere = $this->acesso->podeGerirEquipe($plano, $user);
        $eu = $this->acesso->membroDoUsuario($plano, $user);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $membros = Membro::query()->with('usuario:id,first_name,last_name')->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->orderByDesc('coordenador')->orderBy('id')->get();
        $nomePaciente = $this->pacientes->nome($plano->paciente_id) ?? 'Paciente #'.$plano->paciente_id;

        return Inertia::render('LinhaCuidado/Plano', [
            'plano' => [
                'id' => $plano->id,
                'fhir_id' => $plano->fhir_id,
                'titulo' => $plano->titulo,
                'linha' => $plano->linha->nome,
                'paciente' => $nomePaciente,
                'situacao' => $plano->situacao,
                'inicio' => $plano->inicio->toDateString(),
                'fim' => $plano->fim?->toDateString(),
            ],
            'equipe' => $membros->map(fn (Membro $m) => $this->membroParaTela($m, $nomePaciente))->values()->all(),
            'metas' => Meta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderBy('prazo')->orderBy('id')->get()
                ->map(fn (Meta $m) => [
                    'id' => $m->id,
                    'descricao' => $m->descricao,
                    'prazo' => $m->prazo->toDateString(),
                    'situacao' => $m->situacao,
                    'responsavel_id' => $m->responsavel_id,
                    'pode_alterar' => $this->acesso->podeAlterarMeta($m, $plano, $user),
                ])->values()->all(),
            'papeis' => collect((array) config('linhacuidado.papeis'))
                ->map(fn ($p, $k) => ['papel' => $k, 'rotulo' => $p['rotulo'], 'conselho' => $p['conselho']])->values()->all(),
            'usuarios' => $gere ? $this->usuariosDaEmpresa($this->empresa($request)) : [],
            'permissoes' => [
                'gerir_equipe' => $gere,
                'editar_plano' => $gere,
                'criar_meta' => $gere || $eu !== null,
                'meu_membro_id' => $eu?->id,
            ],
            'historico' => $this->historico($plano),
            'instrumentos' => $this->instrumentosParaTela($plano, $gere || $eu?->tipo === 'profissional'),
            'compartilhar' => $this->compartilharParaTela($plano, $gere, $eu?->tipo === 'profissional'),
            // US-LC-009: trilha de dor com o progresso do paciente.
            'trilha' => $this->trilhaParaTela($plano, $eu?->tipo === 'profissional'),
            // US-LC-007: últimas 50 mensagens do mural.
            'mural' => [
                'pode_escrever' => $eu?->tipo === 'profissional',
                'mensagens' => MensagemDoMural::query()->with('membro.usuario:id,first_name,last_name')
                    ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->latest('id')->limit(50)->get()
                    ->map(fn (MensagemDoMural $m) => [
                        'id' => $m->id,
                        'texto' => $m->texto,
                        'autor' => trim(($m->membro->usuario->first_name ?? '').' '.($m->membro->usuario->last_name ?? '')),
                        'papel' => (string) data_get(config('linhacuidado.papeis'), $m->membro->papel.'.rotulo', $m->membro->papel),
                        'quando' => $m->created_at->toIso8601String(),
                    ])->values()->all(),
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeGerirEquipe($plano, $user), 403);
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:160'],
            'situacao' => ['required', Rule::in(array_keys(Plano::SITUACOES))],
            'fim' => ['nullable', 'date', 'after_or_equal:'.$plano->inicio->toDateString()],
        ]);
        if (in_array($dados['situacao'], ['concluido', 'cancelado'], true) && empty($dados['fim'])) {
            $dados['fim'] = now()->toDateString();
        }
        if (in_array($dados['situacao'], Plano::ABERTAS, true) && ! $plano->aberto()) {
            $outroAberto = Plano::query()->where('business_id', $plano->business_id)->where('linha_id', $plano->linha_id)->where('paciente_id', $plano->paciente_id)
                ->whereKeyNot($plano->id)->whereIn('situacao', Plano::ABERTAS)->exists();
            if ($outroAberto) {
                throw ValidationException::withMessages(['situacao' => 'O paciente já tem outro plano aberto nesta linha.']);
            }
        }
        $plano->fill($dados);
        $mudou = array_keys($plano->getDirty());
        $plano->save();
        if ($mudou !== []) {
            $this->log->registrar($plano, $user, 'plano_alterado', ['campos' => $mudou]);
        }

        return back()->with('success', 'Plano salvo.');
    }

    /** @return array<string, mixed> */
    private function membroParaTela(Membro $m, string $nomePaciente): array
    {
        $nome = match ($m->tipo) {
            'paciente' => $nomePaciente,
            'cuidador' => (string) $m->nome,
            default => $m->usuario !== null ? trim($m->usuario->first_name.' '.$m->usuario->last_name) : 'Usuário #'.$m->user_id,
        };

        return [
            'id' => $m->id,
            'tipo' => $m->tipo,
            'papel' => $m->papel,
            'papel_rotulo' => Membro::rotuloDoPapel($m->papel),
            'nome' => $nome,
            'conselho' => $m->conselho,
            'registro' => $m->registro,
            'uf' => $m->uf,
            'coordenador' => $m->coordenador,
            'entrou_em' => $m->entrou_em->toDateString(),
            'saiu_em' => $m->saiu_em?->toDateString(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function listar(Request $request, string $q): array
    {
        $planos = $this->acesso->restringir(Plano::query(), $request->user())
            ->with(['linha:id,nome', 'membros' => fn ($m) => $m->ativos()->with('usuario:id,first_name,last_name')])
            ->withCount(['metas as metas_abertas' => fn ($m) => $m->whereIn('situacao', Meta::ABERTAS)])
            ->latest('id')->limit(200)->get();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map(static fn ($v) => (int) $v)->all());

        return $planos
            ->map(function (Plano $p) use ($nomes) {
                $coord = $p->membros->firstWhere('coordenador', true);

                return [
                    'id' => $p->id,
                    'titulo' => $p->titulo,
                    'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    // PR U1 (U1-06): no espaço da associação, o nome abre a ficha única do associado.
                    'paciente_id' => (int) $p->paciente_id,
                    'linha' => $p->linha->nome,
                    'situacao' => $p->situacao,
                    'inicio' => $p->inicio->toDateString(),
                    'coordenador' => $coord?->usuario !== null ? trim($coord->usuario->first_name.' '.$coord->usuario->last_name) : null,
                    'profissionais' => $p->membros->where('tipo', 'profissional')->count(),
                    'metas_abertas' => (int) $p->getAttribute('metas_abertas'),
                ];
            })
            ->filter(fn ($l) => $q === '' || Str::contains(Str::lower($l['paciente'].' '.$l['titulo']), Str::lower($q)))
            ->values()->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function usuariosDaEmpresa(int $biz): array
    {
        return User::query()->where('business_id', $biz)->where('user_type', 'user')->where('status', 'active')
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])
            ->values()->all();
    }

    /**
     * Lições da trilha de dor e quando cada uma foi concluída no plano (US-LC-009).
     *
     * @return array{pode_marcar: bool, licoes: list<array{codigo: string, titulo: string, texto: string, concluida_em: string|null, origem: string|null}>}
     */
    private function trilhaParaTela(Plano $plano, bool $podeMarcar): array
    {
        $feitas = LicaoConcluida::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->get()->keyBy('licao');

        return [
            'pode_marcar' => $podeMarcar,
            'licoes' => collect((array) config('linhacuidado.trilha_dor'))->map(fn (array $l, string $c) => [
                'codigo' => $c,
                'titulo' => $l['titulo'],
                'texto' => $l['texto'],
                'concluida_em' => $feitas->get($c)?->concluida_em->toIso8601String(),
                'origem' => $feitas->get($c)?->origem,
            ])->values()->all(),
        ];
    }

    /**
     * Consentimento do paciente e linha do tempo das evoluções publicadas (US-LC-006/005).
     *
     * @return array<string, mixed>
     */
    private function compartilharParaTela(Plano $plano, bool $gere, bool $profissional): array
    {
        $c = $this->publicacao->consentimentoVigente($plano);
        $evolucoes = Evolucao::query()->with('membro.usuario:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('publicado_em')->orderByDesc('id')->get();

        return [
            'consentido_em' => $c?->concedido_em->toIso8601String(),
            'pode_consentir' => $gere,
            'pode_publicar' => $profissional && $c !== null,
            'evolucoes' => $evolucoes->map(fn (Evolucao $e) => [
                'id' => $e->id,
                'origem' => $e->origem,
                'titulo' => $e->titulo,
                'resumo' => $e->resumo,
                'escores' => $e->escores ?? [],
                'autor' => trim(($e->membro->usuario->first_name ?? '').' '.($e->membro->usuario->last_name ?? '')),
                'papel' => (string) data_get(config('linhacuidado.papeis'), $e->membro->papel.'.rotulo', $e->membro->papel),
                'quando' => $e->publicado_em->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Instrumentos comuns liberados, marcos com lembrete e respostas do plano (US-LC-003).
     *
     * @return array<string, mixed>
     */
    private function instrumentosParaTela(Plano $plano, bool $podeRegistrar): array
    {
        return [
            'pode_registrar' => $podeRegistrar,
            'lista' => collect($this->instrumentos->liberados())
                ->map(fn (array $d, string $c) => ['codigo' => $c, 'rotulo' => $d['rotulo'], 'marcos' => $d['marcos'], 'minimo' => $d['minimo'], 'maximo' => $d['maximo'], 'itens' => $d['itens']])
                ->values()->all(),
            'agenda' => $this->instrumentos->agenda($plano),
            'serie' => $this->instrumentos->serie($plano),
            'respostas' => Resposta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderBy('id')->get()
                ->map(fn (Resposta $r) => ['instrumento' => $r->instrumento, 'marco' => $r->marco, 'escore' => $r->escore, 'origem' => $r->origem])
                ->values()->all(),
        ];
    }

    /**
     * Últimos 30 acessos ao caso (US-LC-002): quem, o quê e quando — sem conteúdo clínico.
     *
     * @return list<array{id: int, acao: string, quem: string, quando: string}>
     */
    private function historico(Plano $plano): array
    {
        $acessos = Acesso::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->latest('id')->limit(30)->get();
        $ids = $acessos->pluck('user_id')->filter()->unique()->values()->all();
        $nomes = User::query()->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();

        return $acessos->map(fn (Acesso $a) => [
            'id' => $a->id,
            'acao' => $a->acao,
            'quem' => $a->user_id === null ? 'sistema' : ($nomes[$a->user_id] ?? 'Usuário #'.$a->user_id),
            'quando' => $a->created_at->toIso8601String(),
        ])->values()->all();
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }
}
