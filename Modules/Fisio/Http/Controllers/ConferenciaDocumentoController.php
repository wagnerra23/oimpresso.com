<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Services\Documentos\ModelosDeDocumento;
use Modules\Fisio\Services\IdentidadeClinica;

/**
 * Conferência pública de um documento da clínica pelo QR do PDF (US-FISIO-090). O código é o
 * SHA-256 do conteúdo gravado na emissão (64 hex, não se adivinha); sem login.
 *
 * Mostra só o que o papel já mostra de fora: clínica, tipo, número, data, quem emitiu e o código.
 * NÃO mostra o paciente nem o texto (LGPD art. 11) — quem tem o papel compara com ele. Código que
 * não existe: 404 com a mesma página dizendo "não encontrado". Throttle na rota.
 */
class ConferenciaDocumentoController extends Controller
{
    public function show(string $codigo): Response
    {
        // SUPERADMIN: rota pública sem sessão; o código (hash do conteúdo) identifica a emissão em qualquer empresa.
        $doc = DocumentoEmitido::query()->withoutGlobalScopes()->where('hash', $codigo)->orderBy('id')->first();
        if ($doc === null) {
            return response()->view('fisio::conferir', ['achou' => false, 'codigo' => $codigo], 404);
        }
        $c = (array) $doc->conteudo;
        activity('fisio')->performedOn($doc)
            ->withProperties(['business_id' => (int) $doc->business_id, 'documento_id' => (int) $doc->id])
            ->log('documento_conferido');

        return response()->view('fisio::conferir', [
            'achou' => true,
            'codigo' => $codigo,
            'clinica' => app(IdentidadeClinica::class)->montar((int) $doc->business_id)['nome'],
            'titulo' => (string) ($c['titulo'] ?? (ModelosDeDocumento::TIPOS[$doc->kind] ?? 'Documento')),
            'numero' => (int) $doc->id,
            'emitido_em' => (string) ($c['emitido_em'] ?? $doc->created_at?->format('d/m/Y H:i')),
            'profissional' => (string) ($c['profissional'] ?? ''),
            'crefito' => $c['crefito'] ?? null,
        ])->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }
}
