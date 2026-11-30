<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\Fhir\AtendimentoFhir;
use Modules\Fisio\Services\Fhir\DorFhir;
use Modules\Fisio\Services\Fhir\PacienteFhir;
use Modules\Fisio\Services\Fhir\QuestionarioFhir;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\SessaoDoPortal;
use Modules\NucleoPaciente\Entities\Consentimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Jobs\TransferenciaPorConsentimento;
use Modules\NucleoPaciente\Support\ConsentimentosEnvio;
use Modules\NucleoPaciente\Support\RevogacaoConsentimento;

/**
 * "Enviar meu histórico para outra clínica" (ADR 0459 D2/D5 · US-NP-005): o paciente informa o
 * código que o destino lhe deu e autoriza o envio. Grava o consentimento e põe na fila o job da
 * US-NP-007 (`TransferenciaPorConsentimento`), que relê tudo antes de enviar. Mesmos portões do "Baixar meu histórico": link válido, PIN, teleatendimento vigente e
 * pacote `nucleopaciente_module` (sem PIN = 403; link inválido ou pacote desligado = 404). Empresa
 * e paciente vêm SÓ do token; o destino SÓ do código.
 *
 * "Quem recebeu meus dados" + revogar (ADR 0459 D6 · US-NP-009): a mesma tela lista as autorizações do
 * paciente do link e revoga uma delas pelo serviço do núcleo (`RevogacaoConsentimento`), que cancela
 * só os pacotes ainda pendentes no destino. Mesmos portões; autorização de outro paciente = 404.
 */
class PortalEnvioController extends Controller
{
    /** Adaptadores do Fisio entregues ao núcleo pelo nome da classe (o núcleo não importa o Fisio — ADR 0459 D1). */
    public const ADAPTADORES = [PacienteFhir::class, AtendimentoFhir::class, DorFhir::class, QuestionarioFhir::class];

    public const CODIGO_INVALIDO = 'Código não encontrado, vencido ou já usado. Peça um novo à clínica que vai receber.';

    public function __construct(
        private readonly PortalTokenService $tokens,
        private readonly Consentimentos $consentimentos,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $paciente = $this->paciente($request, $token);
        $biz = (int) $paciente->business_id;
        $pacienteId = (int) $paciente->id;

        return Inertia::render('Fisio/Public/EnvioHistorico', [
            // Lê as duas pontas (situação no destino): só quando a tela pede.
            'autorizacoes' => Inertia::defer(fn () => app(RevogacaoConsentimento::class)->quemRecebeu($biz, $pacienteId)),
            'token' => $token,
            'texto' => (string) config('nucleopaciente.consentimento_texto'),
            'texto_versao' => (string) config('nucleopaciente.consentimento_texto_versao'),
            'tipos' => array_values((array) config('nucleopaciente.tipos_envio')),
            'finalidades' => Consentimento::FINALIDADES,
        ]);
    }

    public function store(Request $request, string $token): JsonResponse
    {
        $paciente = $this->paciente($request, $token);
        $d = $request->validate([
            'codigo' => ['required', 'string', 'max:20'],
            'finalidade' => ['required', 'in:'.implode(',', Consentimento::FINALIDADES)],
            'tipos' => ['required', 'array', 'min:1'],
            'tipos.*' => ['string', 'distinct', 'in:'.implode(',', (array) config('nucleopaciente.tipos_envio'))],
            'periodo_inicio' => ['nullable', 'date'],
            'periodo_fim' => ['nullable', 'date', 'after_or_equal:periodo_inicio'],
            'validade' => ['required', 'in:'.implode(',', Consentimento::VALIDADES)],
            'valido_ate' => ['nullable', 'required_if:validade,continuo', 'date', 'after:today'],
            'aceito' => ['accepted'],
        ]);
        $c = app(ConsentimentosEnvio::class)->registrar((int) $paciente->business_id, (int) $paciente->id, $d['codigo'], $d);
        if ($c === null) {
            return response()->json(['message' => self::CODIGO_INVALIDO, 'errors' => ['codigo' => [self::CODIGO_INVALIDO]]], 422);
        }

        // Só ids na fila: origem do token, consentimento recém-gravado; o destino o job tira do convite.
        TransferenciaPorConsentimento::dispatch((int) $paciente->business_id, (int) $c->id, self::ADAPTADORES);

        return response()->json(['ok' => true, 'enviado' => false], 201);
    }

    public function revogar(Request $request, string $token, int $consentimento): JsonResponse
    {
        $paciente = $this->paciente($request, $token);
        $r = app(RevogacaoConsentimento::class)->revogar((int) $paciente->business_id, (int) $paciente->id, $consentimento);
        abort_if($r === null, 404);

        return response()->json(['ok' => true] + $r);
    }

    private function paciente(Request $request, string $token): Patient
    {
        $linha = $this->tokens->resolver($token);
        abort_if($linha === null, 404);
        abort_unless(app(SessaoDoPortal::class)->pinAceito($request, $linha), 403);
        $paciente = $linha->getRelation('patient');
        abort_unless($paciente instanceof Patient, 404);
        abort_unless($this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO), 403);
        abort_unless(app(ModuleUtil::class)->hasThePermissionInSubscription((int) $paciente->business_id, Nucleo::PACOTE, 'superadmin_package'), 404);

        return $paciente;
    }
}
