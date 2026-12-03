<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Services\ImpressoPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de um documento da clínica — primeira via, reimpressão e download pelo portal
 * (US-FISIO-085..090). Um lugar só, para as três saídas serem o mesmo papel.
 *
 * Ordem: descobre se há certificado (o texto do PDF diz se é assinado) → monta pela base comum
 * (ImpressoPdf) → assina (AssinaturaPdf). Cada saída grava uma linha no activity_log só com ids,
 * tipo, origem e se saiu assinado — nada do conteúdo (LGPD art. 11).
 */
class PdfDoDocumento
{
    public function __construct(
        private readonly DocumentosDaClinica $documentos,
        private readonly AssinaturaPdf $assinatura,
        private readonly ImpressoPdf $impresso,
    ) {}

    /** @return array{pdf: string, assinado: bool} */
    public function gerar(DocumentoEmitido $doc): array
    {
        $biz = (int) $doc->business_id;
        // Assina quem emitiu (e-CPF guardado por ele) ou, sem isso, a empresa.
        $quem = (int) $doc->issued_by;
        $titular = $this->assinatura->titular($biz, $quem);
        $pdf = $this->impresso->gerar('fisio::pdf.documento-clinica', $this->documentos->paraPdf($doc, $titular))->output();

        return $titular !== null
            ? $this->assinatura->assinar($pdf, $biz, (string) (ModelosDeDocumento::TIPOS[$doc->kind] ?? 'Documento'), $quem)
            : ['pdf' => $pdf, 'assinado' => false];
    }

    public function resposta(DocumentoEmitido $doc, ?Authenticatable $usuario, string $origem): Response
    {
        $saida = $this->gerar($doc);

        $log = activity('fisio')->performedOn($doc)->withProperties([
            'business_id' => (int) $doc->business_id,
            'patient_id' => (int) $doc->patient_id,
            'documento_id' => (int) $doc->id,
            'tipo' => $doc->kind,
            'origem' => $origem,
            'assinado' => $saida['assinado'],
        ]);
        if ($usuario instanceof Model) {
            $log->causedBy($usuario);
        }
        $log->log('documento_impresso');

        return response($saida['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('_', '-', $doc->kind).'-'.$doc->id.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
