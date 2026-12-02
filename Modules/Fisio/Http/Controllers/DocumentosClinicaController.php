<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Fisio\Contracts\LinkDoPortal;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Jobs\EnviarDocumentoWhatsappJob;
use Modules\Fisio\Services\Documentos\DocumentosDaClinica;
use Modules\Fisio\Services\Documentos\ModelosDeDocumento;
use Modules\Fisio\Services\Documentos\PdfDoDocumento;
use Modules\Fisio\Services\Documentos\SessoesRealizadas;
use Modules\Fisio\Services\Whatsapp\EnvioWhatsappFisio;
use Modules\Fisio\Services\Whatsapp\MensagensFisio;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documentos que a clínica emite, na aba Documentos da ficha (US-FISIO-085..090).
 *
 *  - `store`: emite (grava no prontuário, append-only) e devolve o link do PDF. Exige `fisio.editar`
 *    e o CREFITO de quem assina, exceto na declaração de comparecimento (documento administrativo,
 *    Res. CFM 2.381/2024 art. 4º III).
 *  - `pdf`: primeira via e reimpressão — o mesmo `conteudo` gravado. Leitura: `fisio.access`.
 *  - `enviar`: avisa o paciente pelo WhatsApp que o documento está no link dele (fila), ou devolve
 *    os dois `wa.me` sem canal ativo. Mesmas guardas do envio do programa. Exige `fisio.editar`.
 *  - `salvarModelo`: texto da clínica para um tipo (US-FISIO-088). Exige `fisio.editar`.
 *
 * Paciente ou documento de outra empresa: 404 antes de qualquer coisa (escopo do model + where
 * explícito, ADR 0093). Paciente bloqueado: o prontuário só recebe adendo, então não emite (422).
 */
class DocumentosClinicaController extends Controller
{
    public function __construct(
        private readonly DocumentosDaClinica $documentos,
        private readonly PdfDoDocumento $pdf,
    ) {}

    public function store(Request $request, int $id): JsonResponse
    {
        $paciente = Patient::daSessaoOuFalha($id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);

        $tipo = (string) $request->input('tipo');
        $dados = $request->validate(self::regras($tipo, exigeCrefito: $tipo !== ModelosDeDocumento::COMPARECIMENTO));
        if ($paciente->estaBloqueado()) {
            throw ValidationException::withMessages(['tipo' => 'Paciente bloqueado: o prontuário só recebe correção.']);
        }
        self::exigirSessoes($paciente, $dados);

        $doc = $this->documentos->emitir($paciente, $tipo, $dados, $request->user(), isset($dados['crefito']) ? trim((string) $dados['crefito']) : null);
        self::registrar($doc, $request, DocumentoEmitido::ORIGEM_FICHA);

        return response()->json([
            'documento' => ['id' => (int) $doc->id, 'tipo' => $doc->kind],
            'pdf' => route('fisio.documentos-clinica.pdf', $doc->id),
        ], 201);
    }

    public function pdf(Request $request, int $documento): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $doc = DocumentoEmitido::query()->where('business_id', $biz)->findOrFail($documento);

        return $this->pdf->resposta($doc, $request->user(), DocumentoEmitido::ORIGEM_FICHA);
    }

    public function enviar(Request $request, int $documento): JsonResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $doc = DocumentoEmitido::query()->where('business_id', $biz)->findOrFail($documento);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);

        return self::avisar($doc, $request);
    }

    /**
     * Avisa o paciente que o documento está no link dele (fila ou dois `wa.me`). Usado pela ficha e
     * pela recepção (só declaração); quem chama já conferiu empresa e permissão.
     */
    public static function avisar(DocumentoEmitido $doc, Request $request): JsonResponse
    {
        $biz = (int) $doc->business_id;
        $envio = app(EnvioWhatsappFisio::class);
        $paciente = Patient::query()->where('business_id', $biz)->findOrFail((int) $doc->patient_id);
        if ($paciente->estaBloqueado()) {
            return response()->json(['erro' => 'paciente_bloqueado'], 422);
        }
        if (! $envio->consentimentoVigente($paciente)) {
            return response()->json(['erro' => 'sem_consentimento_whatsapp'], 422);
        }
        $para = $envio->telefoneDoPaciente($paciente);
        if ($para === null) {
            return response()->json(['erro' => 'sem_telefone'], 422);
        }

        if ($envio->canalAtivo($biz) !== null) {
            $chave = EnviarDocumentoWhatsappJob::chave((int) $doc->id, $envio->hoje($biz));
            if ($envio->jaEnviadoComChave($paciente, EnvioWhatsappFisio::DOCUMENTO, $chave)) {
                return response()->json(['erro' => 'ja_enviado_hoje'], 409);
            }
            EnviarDocumentoWhatsappJob::dispatch($biz, (int) $doc->id);

            return response()->json(['modo' => 'fila'], 202);
        }

        $portal = app(LinkDoPortal::class)->emitir($paciente);
        if ($portal === null) {
            return response()->json(['erro' => 'portal_indisponivel'], 503);
        }
        activity('fisio')->performedOn($doc)->causedBy($request->user())
            ->withProperties(['business_id' => $biz, 'patient_id' => (int) $paciente->id, 'documento_id' => (int) $doc->id, 'modo' => 'manual'])
            ->log('documento_enviado');

        return response()->json([
            'modo' => 'manual',
            'wa_me' => [
                'link' => MensagensFisio::waMe($para, MensagensFisio::documento($envio->primeiroNome($paciente), $envio->nomeDaClinica($biz), $portal['url'].'?tela=progresso')),
                'codigo' => MensagensFisio::waMe($para, MensagensFisio::pinDocumento($portal['pin'])),
            ],
        ]);
    }

    public function salvarModelo(Request $request, string $tipo): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        abort_unless(array_key_exists($tipo, ModelosDeDocumento::TIPOS), 404);
        $dados = $request->validate(['texto' => ['nullable', 'string', 'max:'.ModelosDeDocumento::MAX_TEXTO]]);
        if ($erro = ModelosDeDocumento::erroDosCampos((string) ($dados['texto'] ?? ''))) {
            throw ValidationException::withMessages(['texto' => $erro]);
        }
        $biz = (int) $request->session()->get('user.business_id');

        $modelos = app(ModelosDeDocumento::class);
        $modelos->salvar($biz, $tipo, $dados['texto'] ?? null, (int) $request->user()->id);

        return response()->json(['modelo' => $modelos->daClinica($biz, (int) $request->user()->id)[$tipo]]);
    }

    /** Cria (sem `id`) ou muda um modelo com nome do tipo; `so_meu` = só quem criou enxerga (US-FISIO-088). */
    public function salvarModeloNomeado(Request $request, string $tipo, ?int $modelo = null): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        abort_unless(array_key_exists($tipo, ModelosDeDocumento::TIPOS), 404);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'texto' => ['required', 'string', 'max:'.ModelosDeDocumento::MAX_TEXTO],
            'so_meu' => ['nullable', 'boolean'],
        ]);
        $biz = (int) $request->session()->get('user.business_id');
        $salvo = app(ModelosDeDocumento::class)->salvarNomeado($biz, $tipo, $modelo, (string) $dados['nome'], (string) $dados['texto'], (bool) ($dados['so_meu'] ?? false), (int) $request->user()->id);

        return response()->json(['modelo' => $salvo], $modelo === null ? 201 : 200);
    }

    public function removerModeloNomeado(Request $request, int $modelo): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        app(ModelosDeDocumento::class)->removerNomeado((int) $request->session()->get('user.business_id'), $modelo, (int) $request->user()->id);

        return response()->json(['ok' => true]);
    }

    /**
     * Regras por tipo. Itens e textos têm teto; o receituário só aceita as categorias da norma
     * (medicamento com `fisio.receituario.medicamentos`, ligado por padrão, com via, dose, frequência e duração).
     *
     * @return array<string, mixed>
     */
    public static function regras(string $tipo, bool $exigeCrefito): array
    {
        $base = [
            'tipo' => ['required', Rule::in(array_keys(ModelosDeDocumento::TIPOS))],
            'crefito' => [$exigeCrefito ? 'required' : 'nullable', 'string', 'max:40'],
            'observacao' => ['nullable', 'string', 'max:'.ModelosDeDocumento::MAX_TEXTO],
            // Valores dos campos do modelo, na ordem do texto (US-FISIO-088); conferidos em ModelosDeDocumento::preencherCampos.
            'campos' => ['nullable', 'array', 'max:'.ModelosDeDocumento::MAX_CAMPOS],
            'campos.*' => ['nullable', 'string', 'max:200'],
            // Modelo com nome escolhido (US-FISIO-088); conferido em ModelosDeDocumento::texto (422 se não for deste tipo ou de quem emite).
            'modelo_id' => ['nullable', 'integer'],
        ];

        // array_merge, não `+`: a regra do tipo SOBRESCREVE a base (o encaminhamento torna `observacao` obrigatória).
        return array_merge($base, match ($tipo) {
            ModelosDeDocumento::COMPARECIMENTO => [
                'modo' => ['required', Rule::in(['sessao', 'periodo'])],
                'atendimento_id' => ['required_if:modo,sessao', 'nullable', 'integer'],
                'de' => ['required_if:modo,periodo', 'nullable', 'date'],
                'ate' => ['required_if:modo,periodo', 'nullable', 'date', 'after_or_equal:de', 'before_or_equal:today'],
                // Declaração de acompanhante: o nome de quem acompanhou o paciente.
                'acompanhante' => ['nullable', 'string', 'max:120'],
            ],
            ModelosDeDocumento::RECEITUARIO => [
                'itens' => ['required', 'array', 'min:1', 'max:20'],
                'itens.*.categoria' => ['required', Rule::in(array_keys(ModelosDeDocumento::categoriasReceituario()))],
                'itens.*.descricao' => ['required', 'string', 'max:200'],
                // Medicamento estruturado (US-FISIO-086): via, dose, frequência e duração obrigatórias;
                // quantidade e orientação (`uso`) opcionais. Nas outras categorias, `uso` é o "como usar".
                'itens.*.via' => ['nullable', 'required_if:itens.*.categoria,medicamento', Rule::in(array_keys(ModelosDeDocumento::VIAS))],
                'itens.*.dose' => ['nullable', 'required_if:itens.*.categoria,medicamento', 'string', 'max:60'],
                'itens.*.frequencia' => ['nullable', 'required_if:itens.*.categoria,medicamento', 'string', 'max:60'],
                'itens.*.duracao' => ['nullable', 'required_if:itens.*.categoria,medicamento', 'string', 'max:60'],
                'itens.*.quantidade' => ['nullable', 'string', 'max:60'],
                'itens.*.uso' => ['nullable', 'string', 'max:500'],
            ],
            ModelosDeDocumento::SOLICITACAO_EXAMES => [
                'itens' => ['required', 'array', 'min:1', 'max:20'],
                'itens.*.descricao' => ['required', 'string', 'max:200'],
                // Código TUSS do procedimento (8 dígitos), opcional — o convênio pede.
                'itens.*.codigo' => ['nullable', 'regex:/^\d{8}$/'],
                'itens.*.uso' => ['nullable', 'string', 'max:500'],
            ],
            ModelosDeDocumento::ATESTADO => [
                // Sessão atendida (data e horário no papel) e CID-10 só com a autorização do paciente (LGPD art. 11, I).
                'atendimento_id' => ['nullable', 'integer'],
                'cid' => ['nullable', 'string', 'regex:/^[A-Za-z]\d{2}(\.?[0-9A-Za-z]{1,2})?$/'],
                'cid_autorizado' => ['exclude_without:cid', 'accepted'],
                // Res. COFFITO 464/2016, art. 1º, "b": afastamento do ambiente de trabalho para a eficácia do tratamento.
                'afastamento_dias' => ['nullable', 'integer', 'between:1,90'],
                'afastamento_inicio' => ['nullable', 'date', 'required_with:afastamento_dias'],
            ],
            ModelosDeDocumento::ENCAMINHAMENTO => [
                'destino' => ['required', 'string', 'max:160'],
                'observacao' => ['required', 'string', 'max:'.ModelosDeDocumento::MAX_TEXTO],
            ],
            default => [],
        });
    }

    /**
     * A declaração só sai com sessão que aconteceu: atendimento de outro paciente, faltou ou futuro
     * → 422; período sem sessão → 422; período maior que um ano → 422.
     *
     * @param  array<string, mixed>  $dados
     */
    public static function exigirSessoes(Patient $paciente, array $dados): void
    {
        $sessoes = app(SessoesRealizadas::class);
        if (($dados['tipo'] ?? '') === ModelosDeDocumento::ATESTADO && ! empty($dados['atendimento_id'])) {
            if ($sessoes->uma($paciente, (int) $dados['atendimento_id']) === null) {
                throw ValidationException::withMessages(['atendimento_id' => 'Escolha uma sessão em que o paciente esteve na clínica.']);
            }

            return;
        }
        if (($dados['tipo'] ?? '') !== ModelosDeDocumento::COMPARECIMENTO) {
            return;
        }
        if (($dados['modo'] ?? '') === 'sessao') {
            if ($sessoes->uma($paciente, (int) $dados['atendimento_id']) === null) {
                throw ValidationException::withMessages(['atendimento_id' => 'Escolha uma sessão em que o paciente esteve na clínica.']);
            }

            return;
        }
        $de = \Illuminate\Support\Carbon::parse((string) $dados['de']);
        $ate = \Illuminate\Support\Carbon::parse((string) $dados['ate']);
        if ($de->diffInDays($ate) > SessoesRealizadas::MAX_PERIODO_DIAS) {
            throw ValidationException::withMessages(['ate' => 'O período vai até um ano.']);
        }
        if ($sessoes->doPaciente($paciente, $de, $ate, 1) === []) {
            throw ValidationException::withMessages(['de' => 'Não há sessão realizada nesse período.']);
        }
    }

    public static function registrar(DocumentoEmitido $doc, Request $request, string $origem): void
    {
        activity('fisio')->performedOn($doc)->causedBy($request->user())
            ->withProperties([
                'business_id' => (int) $doc->business_id,
                'patient_id' => (int) $doc->patient_id,
                'documento_id' => (int) $doc->id,
                'tipo' => $doc->kind,
                'origem' => $origem,
            ])
            ->log('documento_emitido');
    }
}
