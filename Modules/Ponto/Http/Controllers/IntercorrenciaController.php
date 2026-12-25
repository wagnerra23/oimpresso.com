<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Intercorrencia;
use Modules\Ponto\Http\Requests\IntercorrenciaRequest;
use Modules\Ponto\Services\IntercorrenciaAIClassifier;
use Modules\Ponto\Services\IntercorrenciaService;

class IntercorrenciaController extends Controller
{
    protected $service;

    public function __construct(IntercorrenciaService $service)
    {
        $this->service = $service;
    }

    public function index(Request $request): Response
    {
        $businessId = session('business.id') ?: $request->user()->business_id;

        // Whitelist (onda F backend, 2026-12-14): estado e tipo só nos vocabulários conhecidos;
        // valor fora deles é ignorado em vez de virar um WHERE que nunca casa.
        $estado = in_array($request->input('estado'), self::ESTADOS_FILTRO, true) ? $request->input('estado') : null;
        $tiposValidos = array_column(self::tiposDisponiveis(), 'value');
        $tipo   = in_array($request->input('tipo'), $tiposValidos, true) ? $request->input('tipo') : null;
        $q      = trim((string) $request->input('q', ''));
        $q      = $q !== '' ? mb_substr($q, 0, 100) : null;
        $ordem  = in_array($request->input('ordem'), self::ORDENS, true) ? $request->input('ordem') : 'data_desc';

        $query = Intercorrencia::query()
            ->where('business_id', $businessId)
            ->when($estado, fn ($q) => $q->where('estado', $estado))
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            // Busca no SERVIDOR, todas as páginas: código, matrícula ou nome do colaborador.
            // Grupo PRÓPRIO — o `orWhere` solto deixaria o `where('business_id')` do lado
            // esquerdo de um OR (mesma lição do ColaboradorController@index, ADR 0093).
            ->when($q, function ($query) use ($q, $businessId) {
                $termo = '%' . $q . '%';
                $query->where(function ($sub) use ($termo, $businessId) {
                    $sub->where('codigo', 'like', $termo)
                        ->orWhereHas('colaborador', function ($c) use ($termo, $businessId) {
                            $c->where('business_id', $businessId)
                                ->where(function ($cc) use ($termo) {
                                    $cc->where('matricula', 'like', $termo)
                                        ->orWhereHas('user', fn ($u) => $u->where('first_name', 'like', $termo)->orWhere('last_name', 'like', $termo));
                                });
                        });
                });
            })
            ->with(['colaborador.user:id,first_name,last_name']);

        match ($ordem) {
            'data_asc' => $query->orderBy('data')->orderBy('created_at'),
            'recentes' => $query->orderByDesc('created_at'),
            default    => $query->orderByDesc('data')->orderByDesc('created_at'),
        };

        $paginated = $query
            ->paginate(25)
            ->withQueryString();

        $paginated->getCollection()->transform(fn ($i) => [
            'id'           => $i->id,
            'codigo'       => $i->codigo ?? ('#' . substr((string) $i->id, 0, 8)),
            'tipo'         => $i->tipo,
            'estado'       => $i->estado,
            'prioridade'   => $i->prioridade,
            'data'         => optional($i->data)->format('Y-m-d'),
            'justificativa'=> mb_substr((string) $i->justificativa, 0, 120),
            'created_at_human' => optional($i->created_at)->diffForHumans(),
            'colaborador'  => [
                'nome'      => trim(optional(optional($i->colaborador)->user)->first_name ?? '—'),
                'matricula' => optional($i->colaborador)->matricula,
            ],
        ]);

        return Inertia::render('Ponto/Intercorrencias/Index', [
            'intercorrencias' => $paginated,
            'filtros' => ['estado' => $estado, 'tipo' => $tipo, 'q' => $q, 'ordem' => $ordem],
        ]);
    }

    /** Estados aceitos no filtro da lista (whitelist — os do model). */
    public const ESTADOS_FILTRO = [
        Intercorrencia::ESTADO_RASCUNHO, Intercorrencia::ESTADO_PENDENTE, Intercorrencia::ESTADO_APROVADA,
        Intercorrencia::ESTADO_REJEITADA, Intercorrencia::ESTADO_APLICADA, Intercorrencia::ESTADO_CANCELADA,
    ];

    /** Ordens aceitas (whitelist). Default: data da ocorrência, mais nova primeiro. */
    public const ORDENS = ['data_desc', 'data_asc', 'recentes'];

    public function create(Request $request, IntercorrenciaAIClassifier $ai): Response
    {
        $businessId = session('business.id') ?: $request->user()->business_id;

        return Inertia::render('Ponto/Intercorrencias/Create', [
            'colaboradores' => $this->buildColaboradoresElegiveis($businessId),
            'tipos'         => self::tiposDisponiveis(),
            'ai_enabled'    => $ai->aiHabilitada(),
        ]);
    }

    /**
     * Os 8 tipos de intercorrência, no vocabulário que o `IntercorrenciaRequest`
     * aceita (`rules()['tipo']`).
     *
     * Extraído quando o `edit()` virou Inertia e passou a precisar da mesma lista:
     * sem isto seriam TRÊS cópias literais do array no repositório. Ainda há uma no
     * `AprovacaoController@index` (a fila de aprovação também rotula os tipos) —
     * unificar as duas é mudança de outro escopo, e fica declarada aqui em vez de
     * silenciosa: **mexeu nesta lista, confira a de lá.**
     *
     * @return array<int,array{value:string,label:string}>
     */
    public static function tiposDisponiveis(): array
    {
        return [
            ['value' => 'CONSULTA_MEDICA',       'label' => 'Consulta médica'],
            ['value' => 'ATESTADO_MEDICO',       'label' => 'Atestado médico'],
            ['value' => 'REUNIAO_EXTERNA',       'label' => 'Reunião externa'],
            ['value' => 'VISITA_CLIENTE',        'label' => 'Visita a cliente'],
            ['value' => 'HORA_EXTRA_AUTORIZADA', 'label' => 'Hora extra autorizada'],
            ['value' => 'ESQUECIMENTO_MARCACAO', 'label' => 'Esquecimento de marcação'],
            ['value' => 'PROBLEMA_EQUIPAMENTO',  'label' => 'Problema no equipamento'],
            ['value' => 'OUTRO',                 'label' => 'Outro'],
        ];
    }

    public function store(IntercorrenciaRequest $request): RedirectResponse
    {
        // US-PONTO-013 — o `business_id` NUNCA era atribuído no caminho de criação, e a
        // coluna é NOT NULL + FK sem default: registrar intercorrência pela tela não
        // gravava. Cadeia medida: o FormRequest não declara a chave (logo `validated()`
        // não a devolve) · o Service seta só `codigo`/`solicitante_id`/`estado` · o
        // `creating` só gera UUID · o trait `HasBusinessScope` só adiciona o scope de
        // LEITURA · 0 `observe()` no módulo. O próprio Service denunciava que sabia:
        // usa `($dados['business_id'] ?? 0)` no span.
        //
        // Injetado AQUI (e não no FormRequest) seguindo o padrão do próprio módulo —
        // `EscalaController@store` faz igual, e o docblock do `StoreEscalaRequest` crava
        // a regra: "business_id injetado pelo Controller via session/auth; nunca aceito
        // do request body (anti-tampering cross-tenant)" — ADR 0093.
        $dados = $request->validated();
        $dados['business_id'] = session('business.id') ?: $request->user()->business_id;

        // D-INTERC-ANEXO (UC-INTCRE-04): o arquivo nunca entra em `$dados` — só o caminho.
        unset($dados['anexo']);
        $anexo = $request->file('anexo');
        if ($anexo instanceof UploadedFile) {
            $dados['anexo_path'] = $this->guardarAnexo($anexo, (int) $dados['business_id']);
        }

        try {
            $intercorrencia = $this->service->criar(
                $dados,
                $request->user()->id
            );
        } catch (\Throwable $e) {
            // Sem registro, o arquivo não pode ficar órfão no disco (dado de saúde sem dono).
            if (! empty($dados['anexo_path'])) {
                Storage::disk(self::discoAnexo())->delete($dados['anexo_path']);
            }
            throw $e;
        }

        return redirect()
            ->route('ponto.intercorrencias.show', $intercorrencia->id)
            ->with('success', "Intercorrência {$intercorrencia->codigo} criada.");
    }

    /**
     * Baixa o comprovante anexado — só quem aprova intercorrência (UC-INTCRE-04).
     *
     * `findOrFail` passa pelo global scope do `HasBusinessScope`: anexo de outro empregador
     * responde 404, não 403 (403 confirmaria que o id existe — mesmo critério do CU-PONTO-12).
     * Nada do caminho vai a log: atestado é dado de saúde (LGPD Art. 11).
     */
    public function anexo(Request $request, $id): StreamedResponse
    {
        // Filtro explícito ALÉM do global scope do `HasBusinessScope` (defesa dupla, ADR 0093):
        // se o trait sair do model, o comprovante de outro empregador segue inalcançável.
        $businessId = session('business.id') ?: $request->user()->business_id;
        $i = Intercorrencia::where('business_id', $businessId)->findOrFail($id);

        abort_unless(self::podeBaixarAnexo($request->user()), 403, 'Só quem aprova intercorrências pode baixar o comprovante.');
        abort_unless($i->anexo_path && Storage::disk(self::discoAnexo())->exists($i->anexo_path), 404);

        $ext = pathinfo($i->anexo_path, PATHINFO_EXTENSION) ?: 'bin';

        return Storage::disk(self::discoAnexo())->download(
            $i->anexo_path,
            'comprovante-' . ($i->codigo ?? $i->id) . '.' . $ext
        );
    }

    /** Mesmo critério que a fila de aprovação usa no menu (`DataController`). */
    private static function podeBaixarAnexo($user): bool
    {
        return $user !== null && ($user->can('superadmin') || $user->can('ponto.aprovacoes.manage'));
    }

    private static function discoAnexo(): string
    {
        return (string) config('pontowr2.intercorrencias.anexo_disk', 'arquivos');
    }

    /**
     * Nome aleatório: o nome original do arquivo costuma carregar o nome do colaborador ou
     * o CID, e não vai para o disco nem para o banco. Extensão pelo conteúdo (`extension()`
     * usa o MIME detectado), não pelo que o cliente declarou.
     */
    private function guardarAnexo(UploadedFile $anexo, int $businessId): string
    {
        $ext = strtolower($anexo->extension() ?: 'bin');
        $path = Storage::disk(self::discoAnexo())->putFileAs(
            "ponto/intercorrencias/biz-{$businessId}",
            $anexo,
            Str::uuid()->toString() . '.' . $ext
        );

        if ($path === false) {
            throw new \RuntimeException('Não foi possível gravar o comprovante da intercorrência.');
        }

        return $path;
    }

    public function show($id): Response
    {
        $i = Intercorrencia::with(['colaborador.user', 'solicitante', 'aprovador'])->findOrFail($id);

        return Inertia::render('Ponto/Intercorrencias/Show', [
            'intercorrencia' => [
                'id'             => $i->id,
                'codigo'         => $i->codigo ?? ('#' . substr((string) $i->id, 0, 8)),
                'tipo'           => $i->tipo,
                'estado'         => $i->estado,
                'prioridade'     => $i->prioridade,
                'data'           => optional($i->data)->format('Y-m-d'),
                'dia_todo'       => (bool) $i->dia_todo,
                'intervalo_inicio' => $i->intervalo_inicio,
                'intervalo_fim'  => $i->intervalo_fim,
                'justificativa'  => $i->justificativa,
                'impacta_apuracao' => (bool) $i->impacta_apuracao,
                'descontar_banco_horas' => (bool) $i->descontar_banco_horas,
                'motivo_rejeicao'=> $i->motivo_rejeicao,
                // Só o FATO de haver comprovante — o caminho nunca vai ao front.
                'tem_anexo'      => (bool) $i->anexo_path,
                'pode_baixar_anexo' => self::podeBaixarAnexo(request()->user()),
                'created_at'     => optional($i->created_at)->format('Y-m-d H:i'),
                'updated_at'     => optional($i->updated_at)->format('Y-m-d H:i'),
                'colaborador'    => [
                    'id'        => optional($i->colaborador)->id,
                    'matricula' => optional($i->colaborador)->matricula,
                    'nome'      => trim(optional(optional($i->colaborador)->user)->first_name ?? '—'),
                ],
                'solicitante'    => ['nome' => optional($i->solicitante)->first_name ?? '—'],
                'aprovador'      => ['nome' => optional($i->aprovador)->first_name ?? null],
            ],
        ]);
    }

    /**
     * Edição de rascunho — a ÚLTIMA tela Blade viva do módulo, até 2026-08-28.
     *
     * O SDD §5.4 item 1 media a dívida: dos 21 renders dos controllers do Ponto,
     * 20 eram Inertia e **1** era Blade — este. O operador que clicava "editar"
     * num rascunho saía do shell React e caía no AdminLTE. Decisão [W] 2026-08-28:
     * a tela FICA (a alternativa era derrubar a rota e deixar cancelar+recriar),
     * então ela migra.
     *
     * O `abort_unless` de RASCUNHO **não muda** — é a âncora do `CU-PONTO-05`
     * (*"só rascunho é editável"*) e vale igual na versão React.
     *
     * A Blade `pontowr2::intercorrencias.edit` ficou no repo até 2026-09-23 como
     * **contrato de paridade** desta migração; saiu com as outras mortas do módulo
     * na limpeza da thread 11 do playbook Ponto. Para conferir campo a campo:
     * `git show 1061dbf2e:Modules/Ponto/Resources/views/intercorrencias/edit.blade.php`.
     */
    public function edit(Request $request, $id): Response
    {
        $intercorrencia = Intercorrencia::with('colaborador.user')->findOrFail($id);

        abort_unless(
            $intercorrencia->estado === Intercorrencia::ESTADO_RASCUNHO,
            403,
            'Apenas rascunhos podem ser editados.'
        );

        $businessId = session('business.id') ?: $request->user()->business_id;

        return Inertia::render('Ponto/Intercorrencias/Edit', [
            'intercorrencia' => [
                'id'                    => $intercorrencia->id,
                'codigo'                => $intercorrencia->codigo ?? ('#' . substr((string) $intercorrencia->id, 0, 8)),
                'estado'                => $intercorrencia->estado,
                'colaborador_config_id' => $intercorrencia->colaborador_config_id,
                'tipo'                  => $intercorrencia->tipo,
                'data'                  => optional($intercorrencia->data)->format('Y-m-d'),
                'dia_todo'              => (bool) $intercorrencia->dia_todo,
                // O `IntercorrenciaRequest` valida `date_format:H:i`; a coluna pode
                // vir como H:i:s. Cortar aqui evita o form nascer inválido contra a
                // própria regra que ele vai submeter.
                'intervalo_inicio'      => $intercorrencia->intervalo_inicio
                    ? substr((string) $intercorrencia->intervalo_inicio, 0, 5)
                    : '',
                'intervalo_fim'         => $intercorrencia->intervalo_fim
                    ? substr((string) $intercorrencia->intervalo_fim, 0, 5)
                    : '',
                'justificativa'         => (string) $intercorrencia->justificativa,
                // Sem `?: 'NORMAL'` de propósito. A coluna é
                // `enum('NORMAL','URGENTE')->default('NORMAL')` — NOT NULL, e os dois
                // valores são não-vazios, então o fallback NUNCA poderia disparar. O
                // PHPStan pegou isso ("Ternary operator condition is always true") e
                // estava certo: era defesa decorativa contra um estado que o schema
                // não permite. É também o idioma do próprio módulo (`show()` e
                // `index()` já leem a coluna direto).
                'prioridade'            => $intercorrencia->prioridade,
                'impacta_apuracao'      => (bool) $intercorrencia->impacta_apuracao,
                'descontar_banco_horas' => (bool) $intercorrencia->descontar_banco_horas,
            ],
            'colaboradores' => $this->buildColaboradoresElegiveis($businessId),
            'tipos'         => self::tiposDisponiveis(),
        ]);
    }

    /**
     * Colaboradores selecionáveis — mesma regra do `create()`: só quem controla
     * ponto e não foi desligado, escopado ao business.
     *
     * ⚠️ SEM PII: `cpf`/`pis` existem na entity e não entram — o payload alimenta
     * um `<Select>` (proibicoes.md §Multi-tenant).
     */
    private function buildColaboradoresElegiveis(int $businessId)
    {
        return Colaborador::where('business_id', $businessId)
            ->where('controla_ponto', true)
            ->whereNull('desligamento')
            ->with(['user:id,first_name,last_name'])
            ->orderBy('matricula')
            ->get()
            ->map(fn ($c) => [
                'id'        => $c->id,
                'matricula' => $c->matricula,
                'nome'      => trim(optional($c->user)->first_name . ' ' . optional($c->user)->last_name),
            ]);
    }

    public function update(IntercorrenciaRequest $request, $id): RedirectResponse
    {
        $intercorrencia = Intercorrencia::findOrFail($id);

        // CU-PONTO-05: só rascunho é editável. A mesma checagem do `edit()` — sem ela, um
        // PUT direto reescrevia intercorrência já submetida ou aprovada (UC-INTEDT-04).
        abort_unless(
            $intercorrencia->estado === Intercorrencia::ESTADO_RASCUNHO,
            403,
            'Apenas rascunhos podem ser editados.'
        );

        $intercorrencia->update($request->validated());

        return redirect()
            ->route('ponto.intercorrencias.show', $id)
            ->with('success', 'Intercorrência atualizada.');
    }

    public function submeter($id): RedirectResponse
    {
        $intercorrencia = Intercorrencia::findOrFail($id);
        $this->service->submeter($intercorrencia);

        return back()->with('success', 'Intercorrência submetida para aprovação.');
    }

    public function cancelar($id): RedirectResponse
    {
        $intercorrencia = Intercorrencia::findOrFail($id);
        $this->service->cancelar($intercorrencia, auth()->id());

        return back()->with('success', 'Intercorrência cancelada.');
    }

    /**
     * Classifica descrição livre via IA (OpenAI). Retorna JSON com os campos
     * sugeridos (tipo, prioridade, justificativa formal, etc.) pra popular o
     * form do React. Endpoint dedicado (não parte do resource).
     */
    public function aiClassify(Request $request, IntercorrenciaAIClassifier $ai): JsonResponse
    {
        $request->validate([
            'descricao' => 'required|string|min:10|max:2000',
        ]);

        $result = $ai->classificar($request->input('descricao'));

        return response()->json($result);
    }
}
