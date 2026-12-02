<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\Documentos\PdfDoDocumento;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\SessaoDoPortal;
use Symfony\Component\HttpFoundation\Response;

/**
 * O paciente baixa pelo portal os documentos que a clínica emitiu para ele (US-FISIO-090): é o
 * "link seguro" do envio pelo WhatsApp. Mesmos portões do laudo no portal (PortalLaudoController):
 * link válido (business assinado no token), PIN aceito (ou aparelho lembrado) e consentimento de
 * teleatendimento vigente. Documento de outro paciente ou de outra empresa: 404, sem dizer o motivo.
 * É o mesmo PDF da ficha (PdfDoDocumento), com a mesma assinatura. Rastro só com ids, origem `portal`.
 */
class PortalDocumentoEmitidoController extends Controller
{
    public function pdf(Request $request, string $token, int $documento, PortalTokenService $tokens, Consentimentos $consentimentos, PdfDoDocumento $pdf): Response
    {
        $linha = $tokens->resolver($token);
        abort_if($linha === null, 404);
        abort_unless(app(SessaoDoPortal::class)->pinAceito($request, $linha), 403);
        $paciente = $linha->getRelation('patient');
        abort_unless($paciente instanceof Patient, 404);
        abort_unless($consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO), 403);

        $doc = DocumentoEmitido::query()->withoutGlobalScopes() // SUPERADMIN: portal sem sessão; filtra pela empresa e pelo paciente do token.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->findOrFail($documento);

        return $pdf->resposta($doc, null, 'portal');
    }
}
