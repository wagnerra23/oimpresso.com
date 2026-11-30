<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\Fhir\AtendimentoFhir;
use Modules\Fisio\Services\Fhir\DiagnosticoFhir;
use Modules\Fisio\Services\Fhir\DocumentoFhir;
use Modules\Fisio\Services\Fhir\DorFhir;
use Modules\Fisio\Services\Fhir\PacienteFhir;
use Modules\Fisio\Services\Fhir\QuestionarioFhir;
use Modules\Fisio\Services\IdentidadeClinica;
use Modules\Fisio\Services\ImpressoPdf;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\SessaoDoPortal;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\HistoricoLegivel;
use Modules\NucleoPaciente\Support\MontadorBundle;

/**
 * "Baixar meu histórico" (ADR 0459 D7 · US-NP-002): o paciente baixa pelo portal o próprio
 * histórico num `Bundle` FHIR R4 em JSON — `Patient`, `Encounter` (atendimentos assinados),
 * `Observation` (dor), `QuestionnaireResponse` (US-NP-003), `Condition` e `DocumentReference` (US-NP-010),
 * e a cópia legível em PDF com os mesmos itens (US-NP-010). Mesmos portões do laudo (PortalLaudoController): link válido, PIN aceito
 * e teleatendimento vigente; e o pacote `nucleopaciente_module` ligado na empresa. Link inválido,
 * paciente bloqueado ou pacote desligado = 404, sem dizer o motivo. Empresa e paciente vêm SÓ do
 * token assinado. Cada download grava `download` em np_auditoria, sem conteúdo clínico.
 */
class PortalHistoricoController extends Controller
{
    public function __construct(
        private readonly PortalTokenService $tokens,
        private readonly Consentimentos $consentimentos,
    ) {}

    public function json(Request $request, string $token): Response
    {
        $paciente = $this->paciente($request, $token);
        $biz = (int) $paciente->business_id;
        $bundle = self::bundle($biz, (int) $paciente->id);
        $json = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        Auditoria::query()->create([
            'business_id' => $biz, 'evento' => 'download', 'ator' => 'paciente', 'paciente_id' => (int) $paciente->id,
            'detalhes' => ['origem' => 'portal_fisio', 'formato' => 'fhir_json', 'tipos' => MontadorBundle::tipos($bundle),
                'recursos' => count($bundle['entry']), 'sha256' => hash('sha256', (string) $json)],
        ]);

        return new Response((string) $json, 200, [
            'Content-Type' => 'application/fhir+json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="meu-historico-'.now()->format('Ymd').'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Cópia legível (D7 · US-NP-010): o MESMO Bundle do JSON vira linhas por HistoricoLegivel, uma por recurso.
     * A auditoria grava o sha256 dessas linhas, para provar que o PDF e o JSON saíram da mesma fonte.
     */
    public function pdf(Request $request, string $token, ImpressoPdf $impresso, IdentidadeClinica $identidade): Response
    {
        $paciente = $this->paciente($request, $token);
        $biz = (int) $paciente->business_id;
        $bundle = self::bundle($biz, (int) $paciente->id);
        $itens = HistoricoLegivel::itens($bundle);
        $pdf = (string) $impresso->gerar('fisio::pdf.historico', ['itens' => $itens, 'clinica' => $identidade->montar($biz),
            'emitido_em' => now()->format('d/m/Y H:i')])->output();

        Auditoria::query()->create([
            'business_id' => $biz, 'evento' => 'download', 'ator' => 'paciente', 'paciente_id' => (int) $paciente->id,
            'detalhes' => ['origem' => 'portal_fisio', 'formato' => 'pdf_legivel', 'tipos' => MontadorBundle::tipos($bundle),
                'recursos' => count($bundle['entry']), 'itens_sha256' => self::assinaturaItens($itens), 'sha256' => hash('sha256', $pdf)],
        ]);

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="meu-historico-'.now()->format('Ymd').'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * O Bundle das duas rotas: uma fonte só (D7).
     *
     * @return array<string, mixed>
     */
    public static function bundle(int $biz, int $pacienteId): array
    {
        return MontadorBundle::montar([new PacienteFhir, new AtendimentoFhir, new DorFhir, new QuestionarioFhir, new DiagnosticoFhir, new DocumentoFhir], $biz, $pacienteId);
    }

    /** @param list<array{secao: string, texto: string}> $itens */
    public static function assinaturaItens(array $itens): string
    {
        return hash('sha256', (string) json_encode($itens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Portões comuns às duas rotas; empresa e paciente vêm só do token assinado. */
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
