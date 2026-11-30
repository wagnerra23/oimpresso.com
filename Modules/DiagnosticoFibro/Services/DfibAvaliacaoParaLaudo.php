<?php

namespace Modules\DiagnosticoFibro\Services;

use App\Contracts\Prontuario\ForneceAvaliacaoAssinada;
use Modules\DiagnosticoFibro\Entities\Assinatura;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Entities\Registro;

/**
 * Sugestão para o laudo biopsicossocial (US-DFIB-017 · ADR 0458 D13): critério, data e escores da
 * avaliação ASSINADA mais recente do contato. Lê o que o registro já gravou (não chama o núcleo) e
 * entrega por contrato do núcleo, sem importar o Fisio. Avaliação sem assinatura não sai; com o
 * módulo desligado na empresa, nada sai. Não devolve matriz IFBr-M nem conclusão: essas são da
 * equipe multiprofissional.
 */
class DfibAvaliacaoParaLaudo implements ForneceAvaliacaoAssinada
{
    public function __construct(private readonly DfibModos $modos) {}

    public function assinadaMaisRecente(int $businessId, int $contactId): ?array
    {
        if ($businessId <= 0 || $this->modos->modoEfetivo($businessId) === DfibModos::DESLIGADO) {
            return null;
        }
        // SUPERADMIN: o filtro é o business_id explícito do argumento do contrato (ADR 0093).
        $ids = Avaliacao::withoutGlobalScopes()->where('business_id', $businessId)->where('contact_id', $contactId)->pluck('id');
        // SUPERADMIN: idem — empresa explícita; a assinatura é o que libera a saída.
        $assinatura = Assinatura::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('avaliacao_id', $ids)
            ->orderByDesc('id')->first();
        if ($assinatura === null) {
            return null;
        }
        // SUPERADMIN: idem — o registro da avaliação assinada, na mesma empresa.
        $registro = Registro::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $assinatura->registro_id)->first();
        if ($registro === null) {
            return null;
        }
        $saida = $registro->saida_nucleo;

        return [
            'criterio' => 'ACR 2016',
            'criterio_atendido' => (bool) ($saida['criterios_acr2016_atendidos'] ?? false),
            'decisao_medico' => $registro->decisao,
            'escores' => ['wpi' => (int) ($saida['wpi'] ?? 0), 'sss' => (int) ($saida['sss'] ?? 0)],
            'versao_nucleo' => $registro->versao_nucleo,
            'assinado_em' => (string) $assinatura->created_at?->toIso8601String(),
            'medico' => ['nome' => $assinatura->medico_nome, 'crm_numero' => $assinatura->crm_numero, 'crm_uf' => $assinatura->crm_uf],
        ];
    }
}
