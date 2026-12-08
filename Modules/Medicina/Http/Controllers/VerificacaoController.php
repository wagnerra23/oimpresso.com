<?php

declare(strict_types=1);

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\LinhaCuidado\Services\Assinatura\AssinaturaDeDocumento;
use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Medico;

/**
 * Verificação pública do documento médico pelo código do QR (US-MED-007 · ADR 0472).
 *
 * Quem lê o QR (farmácia, empregador, perito) confirma que o documento existe, de quando é, quem
 * emitiu e se a assinatura ICP-Brasil vale. Nada clínico sai daqui: nem paciente, nem CID, nem texto.
 * O código tem 32 caracteres aleatórios; sem ele não há como chegar ao documento.
 */
class VerificacaoController extends Controller
{
    public function __construct(private readonly AssinaturaDeDocumento $assinaturas) {}

    public function show(string $codigo): JsonResponse
    {
        // SUPERADMIN: rota pública sem sessão; o alcance é o próprio código aleatório de 32 caracteres.
        $d = Documento::withoutGlobalScopes()->where('codigo_verificacao', $codigo)->first();
        if ($d === null) {
            return response()->json(['encontrado' => false], 404);
        }
        $biz = (int) $d->business_id;
        // SUPERADMIN: idem; o médico é lido na mesma empresa do documento.
        $medico = Medico::withoutGlobalScopes()->where('business_id', $biz)->whereKey($d->medico_id)->first();
        $assinatura = $this->assinaturas->ultimas('medicina-documento', [(int) $d->id], $biz)[(int) $d->id] ?? null;

        return response()->json([
            'encontrado' => true,
            'documento' => Documento::TIPOS[$d->tipo] ?? $d->tipo,
            'emitido_em' => $d->created_at->toDateString(),
            'medico' => $medico?->crm(),
            'assinatura' => $assinatura['situacao'] ?? 'sem_assinatura',
            'aviso' => 'Confirma a existência e a assinatura do documento. O conteúdo clínico não é exibido.',
        ]);
    }
}
