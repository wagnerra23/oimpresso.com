<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Contact;
use App\Support\Busca\FiltroDePessoa;
use App\Support\Busca\LimiteDeBusca;
use App\Utils\ContactUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Services\DocumentosDoPaciente;
use Modules\Fisio\Services\Documentos\DocumentosDaClinica;
use Modules\Fisio\Services\Documentos\ModelosDeDocumento;
use Modules\Fisio\Services\Documentos\SessoesRealizadas;
use Modules\Fisio\Services\ColunaDoPaciente;
use Modules\Fisio\Services\ConfiguracaoClinica;
use Modules\Fisio\Services\EditorProgramaPayload;
use Modules\Fisio\Services\FisioAcesso;
use Modules\Fisio\Services\MedicamentosDoPaciente;
use Modules\Fisio\Services\Laudo\LaudoBiopsicossocialDocumento;
use Modules\Fisio\Services\Laudo\MatrizIfbrm;
use Modules\Fisio\Services\PainelFisio;
use Modules\Fisio\Services\Fibromialgia\KitAvaliacao;
use Modules\Fisio\Services\Fibromialgia\ProgressaoDoPaciente;
use Modules\Fisio\Services\Prontuario\CifDorGeneralizada;
use Modules\Fisio\Services\Questionarios\CatalogoQuestionarios;
use Modules\Fisio\Services\Questionarios\PedidosDeQuestionario;
use Modules\Fisio\Services\Questionarios\QuestionariosDaClinica;
use Modules\Fisio\Services\ResponsavelPaciente;
use Modules\Fisio\Services\TranscricaoDocumentos;
use Modules\Fisio\Services\Social\DadosSociais;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;

/**
 * Pacientes do Fisio (US-FISIO-005). O paciente É um contact (ADR 0437 §4): aqui mora só o
 * perfil clínico 1:1. Nome e telefone são sempre lidos do contact, nunca copiados.
 *
 * "Excluir" é bloquear (Lei 13.787/2018, guarda de 20 anos): `destroy` só preenche
 * `blocked_at`, e a ficha continua legível.
 *
 * Escopo por empresa: `Patient` usa HasBusinessScope, então a ligação de rota de outra
 * empresa já responde 404 (UC-FPS-01). `business_id` vem sempre da sessão.
 *
 * Origem do paciente (UC-FPI-05..07): contato da empresa achado pela busca no servidor
 * (`contatos`), ou criado no próprio cadastro pelo ContactUtil do UltimatePOS. Contato apagado
 * (soft-delete) nunca é origem. Nome e celular não vão para log.
 */
class PacientesController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        // Filtro por responsável (UC-FPI-20): '' = todos, 'meus' = o usuário logado, ou o id de um profissional.
        $resp = trim((string) $request->query('responsavel', ''));
        $respId = $resp === 'meus' ? (int) $request->user()?->id : (ctype_digit($resp) ? (int) $resp : null);
        $biz = $this->businessId($request);

        return Inertia::render('Fisio/Pacientes/Index', [
            'filtros' => ['q' => $q, 'responsavel' => $respId !== null ? $resp : ''],
            'condicoes' => Patient::CONDITION_FLAGS,
            'pode_editar' => $this->podeEditar($request),
            // US-FISIO-025: uso do plano grátis (null fora dele).
            'plano_gratis' => $this->usoDoPlano($biz),
            // Link para o Dossiê do paciente (LinhaCuidado · ADR 0466 lote N3), só com o módulo liberado.
            'dossie' => $this->dossieLiberado($request),
            'pacientes' => Inertia::defer(fn () => $this->listarPacientes($q, $respId, max(1, (int) $request->query('pagina', 1)))),
            'paginacao' => Inertia::defer(fn () => $this->paginas($q, $respId, max(1, (int) $request->query('pagina', 1)))),
            'profissionais' => Inertia::defer(fn () => app(ResponsavelPaciente::class)->profissionais($biz)->all()),
        ]);
    }

    /**
     * Busca de contato para o cadastro (UC-FPI-06): nome ou celular, até 20, só da empresa da
     * sessão, só cliente, só quem ainda não tem ficha Fisio, nunca apagado.
     */
    public function contatos(Request $request): JsonResponse
    {
        $this->exigirEdicao($request);
        $q = trim((string) $request->query('q', ''));
        LimiteDeBusca::exigir($request->user(), $q);

        return response()->json([
            'contatos' => $this->buscarContatosSemFicha($this->businessId($request), $q),
        ]);
    }

    public function store(Request $request, ContactUtil $contactUtil): RedirectResponse
    {
        $this->exigirEdicao($request);
        $biz = $this->businessId($request);

        $dados = $request->validate([
            ...$this->regrasOrigem($biz),
            ...$this->regrasPerfil(),
        ], $this->mensagensOrigem());

        // US-FISIO-025: o plano grátis vai até N pacientes ativos. Recusa antes de gravar qualquer coisa.
        $uso = $this->usoDoPlano($biz);
        if ($uso !== null && $uso['ativos'] >= $uso['limite']) {
            throw ValidationException::withMessages([
                'plano' => "O plano grátis do Fisio vai até {$uso['limite']} pacientes ativos. Para cadastrar mais, passe para o plano Profissional.",
            ]);
        }

        $novo = isset($dados['contact_id']) ? null : $this->novoContatoSemDuplicar($biz, (array) ($dados['novo_contato'] ?? []));

        $paciente = DB::transaction(function () use ($dados, $biz, $novo, $request, $contactUtil) {
            $contactId = $novo === null
                ? (int) $dados['contact_id']
                : $this->criarContato($contactUtil, $biz, (int) $request->user()->id, $novo);

            return Patient::query()->create([
                'business_id' => $biz,
                'contact_id' => $contactId,
                'main_complaint' => $dados['main_complaint'] ?? null,
                'goals' => array_values($dados['goals'] ?? []),
                'sessions_per_week' => (int) $dados['sessions_per_week'],
                'condition_flags' => array_values($dados['condition_flags'] ?? []),
                'status' => 'ativo',
                // Quem cadastra é o responsável até alguém transferir (UC-FPS-30). Nunca do corpo.
                'responsible_user_id' => (int) $request->user()->id,
            ]);
        });

        return redirect()->route('fisio.pacientes.show', $paciente->id)->with('success', 'Paciente cadastrado.');
    }

    public function show(Request $request, int $id, string $aba = 'evolucao'): Response
    {
        $paciente = $this->paciente($id)->loadMissing(['contact:id,name,mobile', 'responsavel:id,first_name,last_name,username']);
        $evolucao = null;

        // Comum a todas as abas: o cabeçalho e a coluna fixa (perfil, responsável, link do portal).
        $props = [
            // Aba da ficha pela rota (US-FISIO-070).
            'aba' => $aba,
            'paciente' => [
                'id' => $paciente->id,
                'nome' => $paciente->contact?->name,
                'telefone' => $paciente->contact?->mobile,
                'main_complaint' => $paciente->main_complaint,
                'goals' => $paciente->goals ?? [],
                'sessions_per_week' => $paciente->sessions_per_week,
                'condition_flags' => $paciente->condition_flags ?? [],
                'bloqueado' => $paciente->estaBloqueado(),
                'responsavel' => $this->responsavelResumo($paciente),
            ],
            // Responsável e transferência (UC-FPS-30..32): queries → defer.
            'profissionais' => Inertia::defer(fn () => app(ResponsavelPaciente::class)->profissionais($this->businessId($request))->all(), 'responsavel'),
            'transferencias' => Inertia::defer(fn () => app(ResponsavelPaciente::class)->historico($paciente), 'responsavel'),
            'condicoes' => Patient::CONDITION_FLAGS,
            'pode_editar' => $this->podeEditar($request),
            // O CREFITO que assina é o do perfil (UC-FPS-03): a tela mostra qual, ou avisa que falta.
            'crefito_perfil' => app(ConfiguracaoClinica::class)->crefitoDe($this->businessId($request), (int) $request->user()->id),
            // Link para o Dossiê do paciente (LinhaCuidado · ADR 0466 lote N3), só com o módulo liberado.
            'dossie' => $this->dossieLiberado($request),
        ];

        // Cada aba manda só o que mostra (US-FISIO-070): abrir o Programa não calcula o laudo.
        $daAba = match ($aba) {
            'programa' => [
                'programa' => Inertia::defer(fn () => app(EditorProgramaPayload::class)->programaAtivo($paciente), 'programa'),
                'exercicios' => Inertia::defer(fn () => app(EditorProgramaPayload::class)->exercicios($paciente), 'programa'),
                'protocolos' => Inertia::defer(fn () => app(EditorProgramaPayload::class)->protocolos(), 'programa'),
                // Coluna do paciente (US-FISIO-073): avaliação, pacote e histórico — query → defer.
                'coluna' => Inertia::defer(fn () => app(ColunaDoPaciente::class)->montar($paciente), 'coluna'),
                // Progressão pela regra de dor (US-FISIO-082): sugestão e decisões — query → defer.
                'progressao' => Inertia::defer(fn () => app(ProgressaoDoPaciente::class)->daFicha($paciente), 'progressao'),
            ],
            'avaliacao' => [
                // Kit de fibromialgia nos marcos T0, T4 e T12 (US-FISIO-080) — query → defer.
                'kit_fibromialgia' => Inertia::defer(fn () => app(KitAvaliacao::class)->doPaciente($paciente), 'kit_fibromialgia'),
                // Catálogo com a escolha e o texto da clínica (uma leitura de fisio_settings): vai junto.
                // O histórico é query → defer (US-FISIO-011).
                'instrumentos' => array_values(CatalogoQuestionarios::disponiveis(app(QuestionariosDaClinica::class)->doBusiness($this->businessId($request)))),
                'questionarios' => Inertia::defer(fn () => $this->historicoQuestionarios($paciente)),
                // Pedidos ao paciente pelo link ainda sem resposta (mesmo grupo deferido do histórico).
                'pedidos_questionario' => Inertia::defer(fn () => app(PedidosDeQuestionario::class)->daFicha($paciente)),
                // Dados sociais (US-FISIO-061): listas fechadas vão junto (estáticas); os valores são query → defer.
                'opcoes_sociais' => ['opcoes' => DadosSociais::OPCOES, 'comorbidades' => DadosSociais::COMORBIDADES, 'ufs' => DadosSociais::UFS],
                'dados_sociais' => Inertia::defer(fn () => app(DadosSociais::class)->doPaciente($paciente), 'dados_sociais'),
            ],
            'documentos' => [
                // Laudo biopsicossocial (US-FISIO-060): catálogo da matriz é estático (vai junto); os laudos são query → defer.
                'laudo_bps_dominios' => MatrizIfbrm::DOMINIOS,
                'laudos_bps' => Inertia::defer(fn () => app(LaudoBiopsicossocialDocumento::class)->doPaciente($paciente, $this->businessId($request)), 'laudos_bps'),
                // Exames e receitas (US-FISIO-063): a lista de tipos é estática (vai junto); os documentos são query → defer.
                'documento_tipos' => DocumentoPaciente::TIPOS,
                // Transcrição pela IA (parte 3): uma leitura de configuração da empresa, vai junto.
                'transcricao_ia' => app(TranscricaoDocumentos::class)->ligada($this->businessId($request)),
                'documentos' => Inertia::defer(fn () => app(DocumentosDoPaciente::class)->daFicha($paciente), 'documentos'),
                'medicamentos' => Inertia::defer(fn () => app(MedicamentosDoPaciente::class)->daFicha($paciente), 'documentos'),
                // Documentos que a clínica emite (US-FISIO-085..090): tipos, categorias e variáveis são estáticos
                // (vão junto); emitidos, modelos da clínica e sessões realizadas são query → defer.
                'documento_clinica_opcoes' => [
                    'tipos' => ModelosDeDocumento::TIPOS,
                    'categorias' => ModelosDeDocumento::categoriasReceituario(),
                    'variaveis' => ModelosDeDocumento::VARIAVEIS,
                    'vias' => ModelosDeDocumento::VIAS,
                    // A1 pessoal de quem está logado (US-FISIO-090): só titular e validade, nunca o arquivo.
                    'meu_certificado' => app(\Modules\Fisio\Services\Documentos\CertificadosDosProfissionais::class)->situacao($this->businessId($request), (int) $request->user()->id),
                ],
                'documentos_clinica' => Inertia::defer(fn () => app(DocumentosDaClinica::class)->doPaciente($paciente), 'documentos_clinica'),
                'modelos_documento' => Inertia::defer(fn () => array_values(app(ModelosDeDocumento::class)->daClinica($this->businessId($request), (int) $request->user()->id)), 'documentos_clinica'),
                // Destinos, itens de receituário e exames que a clínica já usou (sugestão; sem paciente).
                'sugestoes_documento' => Inertia::defer(fn () => app(DocumentosDaClinica::class)->sugestoes($this->businessId($request)), 'documentos_clinica'),
                'sessoes_realizadas' => Inertia::defer(fn () => app(SessoesRealizadas::class)->doPaciente($paciente, now()->subDays(120)), 'documentos_clinica'),
            ],
            default => [
                'prontuario' => Inertia::defer(fn () => $this->linhaDoTempo($paciente)),
                // A sessão que se conclui junto com a assinatura (UC-FAG-06); nula com duas ou nenhuma.
                'sessao_aberta' => Inertia::defer(function () use ($paciente, $request) {
                    $s = app(\Modules\Fisio\Services\Agenda\AgendaService::class)->sessoesAbertas($this->businessId($request), (int) $paciente->id, (int) $request->user()->id, now());

                    return $s->count() === 1 ? $s->first()->starts_at->format('H:i') : null;
                }),
                // Qualificadores CIF da avaliação (US-FISIO-081): lista fechada e estática, vai junto.
                'cif_catalogo' => CifDorGeneralizada::catalogo(),
                // Aba Evolução (US-FISIO-010): série de dor e adesão, só na visão do profissional
                // (ADR 0437 §5; o portal não recebe `serie_dor` — UC-FPP-20). Um cálculo só para as duas.
                'evolucao' => Inertia::defer(function () use (&$evolucao, $paciente) {
                    $e = $evolucao ??= app(PainelFisio::class)->evolucao($paciente);
                    unset($e['serie_dor']);

                    return $e;
                }),
                'serie_dor' => Inertia::defer(fn () => ($evolucao ??= app(PainelFisio::class)->evolucao($paciente))['serie_dor']),
                // Coluna do paciente (US-FISIO-073): diário, dor em casa, último questionário, pacote e histórico.
                'coluna' => Inertia::defer(fn () => app(ColunaDoPaciente::class)->montar($paciente), 'coluna'),
            ],
        };

        return Inertia::render('Fisio/Pacientes/Show', $props + $daAba);
    }

    /**
     * O Dossiê do paciente mora no LinhaCuidado (ADR 0466 lote N3). Sem dependência dura: sem o
     * módulo instalado, ou sem o pacote e a permissão dele, a ficha não mostra o link.
     */
    private function dossieLiberado(Request $request): bool
    {
        return class_exists(LinhaCuidadoAcesso::class)
            && app(LinhaCuidadoAcesso::class)->liberado($request->user(), $this->businessId($request));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $paciente = $this->paciente($id);

        $dados = $request->validate($this->regrasPerfil());

        // Bloqueado = ficha guardada só para leitura (Lei 13.787/2018; UC-FPS-18).
        if ($paciente->estaBloqueado()) {
            throw ValidationException::withMessages(['main_complaint' => 'Paciente bloqueado: o perfil clínico não aceita alteração.']);
        }

        // Só muda o que veio: editar a meta semanal não apaga objetivos nem marcadores.
        $campos = ['sessions_per_week' => (int) $dados['sessions_per_week']];
        if (array_key_exists('main_complaint', $dados)) {
            $campos['main_complaint'] = $dados['main_complaint'];
        }
        foreach (['goals', 'condition_flags'] as $lista) {
            if (array_key_exists($lista, $dados)) {
                $campos[$lista] = array_values($dados[$lista] ?? []);
            }
        }
        $paciente->fill($campos)->save();

        return back()->with('success', 'Perfil clínico atualizado.');
    }

    /** Bloquear, nunca apagar. Repetir não muda a data do primeiro bloqueio (UC-FPS-07). */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $paciente = $this->paciente($id);

        if (! $paciente->estaBloqueado()) {
            $paciente->blocked_at = now();
            $paciente->save();
        }

        return redirect()->route('fisio.pacientes.index')->with('success', 'Paciente bloqueado. O prontuário continua guardado.');
    }

    /** @return array<string, mixed> */
    private function regrasPerfil(): array
    {
        return [
            'main_complaint' => ['nullable', 'string', 'max:2000'],
            'goals' => ['nullable', 'array', 'max:10'],
            'goals.*' => ['string', 'max:255'],
            'sessions_per_week' => ['required', 'integer', 'between:1,7'],
            'condition_flags' => ['nullable', 'array'],
            'condition_flags.*' => ['string', Rule::in(Patient::CONDITION_FLAGS)],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function listarPacientes(string $q, ?int $responsavelId, int $pagina = 1): array
    {
        return $this->filtrados($q, $responsavelId)
            ->with(['contact:id,name,mobile', 'responsavel:id,first_name,last_name,username'])
            ->orderByDesc('id')
            ->forPage($pagina, self::POR_PAGINA)
            ->get()
            ->map(fn (Patient $p) => [
                'id' => $p->id,
                'nome' => $p->contact?->name,
                'telefone' => $p->contact?->mobile,
                'main_complaint' => $p->main_complaint,
                'sessions_per_week' => $p->sessions_per_week,
                'condition_flags' => $p->condition_flags ?? [],
                'responsavel' => $this->responsavelResumo($p),
            ])
            ->all();
    }

    private const POR_PAGINA = 100;

    /** @return \Illuminate\Database\Eloquent\Builder<Patient> */
    private function filtrados(string $q, ?int $responsavelId): \Illuminate\Database\Eloquent\Builder
    {
        return Patient::query()
            ->whereNull('blocked_at')
            ->when($q !== '', fn ($query) => $query->whereHas('contact', fn ($c) => $c->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($responsavelId !== null, fn ($query) => $query->where('responsible_user_id', $responsavelId));
    }

    /** @return array{pagina: int, paginas: int, total: int} a lista não para em silêncio: diz quantos são */
    private function paginas(string $q, ?int $responsavelId, int $pagina): array
    {
        $total = $this->filtrados($q, $responsavelId)->count();

        return ['pagina' => $pagina, 'paginas' => max(1, (int) ceil($total / self::POR_PAGINA)), 'total' => $total];
    }

    /** @return array{id: int, nome: string}|null */
    private function responsavelResumo(Patient $p): ?array
    {
        $u = $p->responsavel;

        return $u !== null ? ['id' => (int) $u->id, 'nome' => ResponsavelPaciente::nome($u)] : null;
    }

    /**
     * Origem do paciente: contato existente OU contato novo (UC-FPI-05, UC-FPI-07). O existente
     * precisa ser da empresa da sessão e não estar apagado (soft-delete).
     *
     * @return array<string, mixed>
     */
    private function regrasOrigem(int $biz): array
    {
        return [
            'contact_id' => [
                'nullable', 'required_without:novo_contato', 'integer',
                Rule::exists('contacts', 'id')->where('business_id', $biz)->whereNull('deleted_at'),
                Rule::unique('fisio_patients', 'contact_id')->where('business_id', $biz),
            ],
            'novo_contato' => ['nullable', 'array', 'required_without:contact_id'],
            'novo_contato.nome' => ['required_with:novo_contato', 'nullable', 'string', 'max:191'],
            'novo_contato.telefone' => ['required_with:novo_contato', 'nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    private function mensagensOrigem(): array
    {
        return [
            'contact_id.unique' => 'Este contato já é paciente.',
            'contact_id.exists' => 'Contato não encontrado nesta empresa.',
            'contact_id.required_without' => 'Escolha um contato ou cadastre um novo.',
            'novo_contato.required_without' => 'Escolha um contato ou cadastre um novo.',
            'novo_contato.nome.required_with' => 'Informe o nome do contato.',
            'novo_contato.telefone.required_with' => 'Informe o celular do contato.',
        ];
    }

    /**
     * Normaliza o contato novo e recusa celular já usado na empresa (UC-FPI-07). A comparação
     * é só pelos dígitos: "(48) 9 9999-0000" e "48999990000" são o mesmo número.
     *
     * @param  array<string, mixed>  $entrada
     * @return array{nome: string, celular: string}
     */
    private function novoContatoSemDuplicar(int $biz, array $entrada): array
    {
        $nome = trim((string) ($entrada['nome'] ?? ''));
        $celular = preg_replace('/\D/', '', (string) ($entrada['telefone'] ?? '')) ?? '';

        if ($nome === '') {
            throw ValidationException::withMessages(['novo_contato.nome' => 'Informe o nome do contato.']);
        }
        if (strlen($celular) < 10 || strlen($celular) > 13) {
            throw ValidationException::withMessages(['novo_contato.telefone' => 'Celular inválido: informe DDD e número.']);
        }

        $existente = $this->contatoComCelular($biz, $celular);
        if ($existente !== null) {
            throw ValidationException::withMessages([
                'novo_contato.telefone' => "Já existe o contato \"{$existente->name}\" com este celular. Escolha-o em \"Contato existente\".",
            ]);
        }

        return ['nome' => $nome, 'celular' => $celular];
    }

    /** Contato não apagado da empresa com este celular, comparando só os dígitos. */
    private function contatoComCelular(int $biz, string $celular): ?object
    {
        $soNumero = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(mobile, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";

        return DB::table('contacts')
            ->where('business_id', $biz)
            ->whereNull('deleted_at')
            ->whereRaw($soNumero.' = ?', [$celular])
            ->first(['id', 'name']);
    }

    /**
     * Cria o contato pelo caminho canônico do UltimatePOS — ContactUtil::createNewContact, o
     * mesmo do cadastro de contatos (gera a referência `contacts.contact_id` da empresa) —, tipo
     * cliente. Roda dentro da transação do `store`: se a ficha falhar, o contato não fica.
     *
     * @param  array{nome: string, celular: string}  $novo
     */
    private function criarContato(ContactUtil $contactUtil, int $biz, int $userId, array $novo): int
    {
        $criado = $contactUtil->createNewContact([
            'business_id' => $biz,
            'type' => 'customer',
            'is_customer' => 1,
            'contact_type' => 'person', // paciente é pessoa física; sem isto a ficha do cliente abre em jurídica
            'name' => $novo['nome'],
            'mobile' => $novo['celular'],
            'contact_status' => 'active',
            'created_by' => $userId,
        ]);
        $contact = $criado['data'];
        $contactUtil->activityLog($contact, 'added');

        return (int) $contact->id;
    }

    /**
     * Seguimento U2 (refutação r3): o número compara como na busca global ({@see FiltroDePessoa}) — só
     * os 4 últimos exatos, o celular completo ou o CPF completo, nunca trecho do meio; a busca por
     * número conta no limite por minuto ({@see LimiteDeBusca}, em contatos()); o celular volta mascarado.
     *
     * @return list<array{id: int, nome: string, telefone: string}>
     */
    private function buscarContatosSemFicha(int $biz, string $q): array
    {
        return Contact::query()
            ->where('contacts.business_id', $biz)
            ->whereIn('contacts.type', ['customer', 'both'])
            ->whereNotExists(fn ($s) => $s->from('fisio_patients')
                ->whereColumn('fisio_patients.contact_id', 'contacts.id')
                ->where('fisio_patients.business_id', $biz))
            ->when($q !== '', fn ($w) => FiltroDePessoa::aplicar($w, $q))
            ->orderBy('contacts.name')
            ->limit(20)
            ->get(['contacts.id', 'contacts.name', 'contacts.mobile'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name, 'telefone' => ($f = FiltroDePessoa::final((string) $c->mobile, 4)) !== null ? 'final '.$f : ''])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function linhaDoTempo(Patient $paciente): array
    {
        return Record::query()
            ->where('patient_id', $paciente->id)
            ->with('signer:id,first_name,last_name')
            ->orderByDesc('signed_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Record $r) => [
                'id' => $r->id,
                'kind' => $r->kind,
                'body' => $r->body,
                'signed_at' => $r->signed_at?->toIso8601String(),
                'signed_crefito' => $r->signed_crefito,
                'assinado_por' => trim(($r->signer?->first_name ?? '').' '.($r->signer?->last_name ?? '')),
                'amends_id' => $r->amends_id !== null ? (int) $r->amends_id : null,
            ])
            ->all();
    }

    /**
     * Respostas de questionário do paciente, mais recente primeiro (UC-FPS-16). O escopo por empresa
     * vem do model; o filtro por paciente, daqui.
     *
     * ACR 2016 sai sem escore e sem detalhe, mesmo em resposta gravada antes de o Fisio parar de somar
     * (ADR 0458 D7 · US-DFIB-014): o payload da ficha nunca traz WPI, SSS nem conclusão do critério.
     *
     * @return list<array<string, mixed>>
     */
    private function historicoQuestionarios(Patient $paciente): array
    {
        return Questionnaire::query()
            ->where('business_id', $paciente->business_id)
            ->where('patient_id', $paciente->id)
            ->orderByDesc('answered_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Questionnaire $q) => [
                'id' => $q->id,
                'instrumento' => $q->instrument,
                'versao' => $q->instrument_version,
                // Quem preencheu: o paciente pelo link (portal) ou o profissional transcrevendo (clinica).
                'origem' => $q->origin === PedidosDeQuestionario::ORIGEM_PORTAL ? PedidosDeQuestionario::ORIGEM_PORTAL : PedidosDeQuestionario::ORIGEM_CLINICA,
                'score' => $q->score !== null && $q->instrument !== 'acr2016' ? (float) $q->score : null,
                'detalhe' => $q->instrument === 'acr2016' ? [] : (array) ($q->answers['detalhe'] ?? []),
                'answered_at' => $q->answered_at?->toIso8601String(),
            ])
            ->all();
    }

    /** Paciente de outra empresa não existe para esta: 404 pelo escopo (UC-FPS-01). */
    private function paciente(int $id): Patient
    {
        return Patient::daSessaoOuFalha($id);
    }

    private function businessId(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        return (bool) $request->user()?->can('fisio.editar');
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }

    /** @return array{limite:int, ativos:int}|null */
    private function usoDoPlano(int $biz): ?array
    {
        $limite = app(FisioAcesso::class)->limitePacientes($biz);
        if ($limite === null) {
            return null;
        }

        return ['limite' => $limite, 'ativos' => Patient::query()->where('business_id', $biz)->where('status', 'ativo')->count()];
    }
}