<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services;

use App\Contracts\Fiscal\RetransmissaoDeNota;
use Illuminate\Support\Facades\Log;
use Modules\NfeBrasil\Models\NfeEmissao;

/**
 * {@see RetransmissaoDeNota} pelo caminho que o NfeBrasil já tem ({@see NfeService::retransmitir},
 * o mesmo do botão "Retransmitir" do Fiscal): a emissão antiga fica `inutilizada` (nunca apagada) e a
 * nota sai de novo com número novo. Quem chama hoje: o sim do dono no cartão da nota rejeitada
 * (Forja, etapa 5 da tela única da Jana, chave `janaSimCorrigirNfe`).
 */
final class RetransmissaoNfeBrasil implements RetransmissaoDeNota
{
    public function __construct(private readonly NfeService $nfe) {}

    public function retransmitir(int $businessId, int $emissaoId): array
    {
        if ($businessId <= 0 || $emissaoId <= 0) {
            return self::nao('Empresa ou nota inválida.');
        }
        // Defesa em profundidade: o NfeService também confere a empresa.
        $existe = NfeEmissao::withoutGlobalScopes() // SUPERADMIN: sem sessão (fila); filtro de empresa explícito abaixo
            ->where('business_id', $businessId)
            ->whereKey($emissaoId)
            ->whereIn('status', ['rejeitada', 'erro_envio'])
            ->whereNotNull('transaction_id')
            ->exists();
        if (! $existe) {
            return self::nao('A nota não está mais recusada nesta empresa: nada a retransmitir.');
        }

        try {
            $nova = $this->nfe->retransmitir($businessId, $emissaoId);
        } catch (\Throwable $e) {
            Log::warning('nfebrasil.retransmissao_pelo_cartao.falhou', ['business_id' => $businessId, 'nfe_emissao_id' => $emissaoId, 'erro' => $e->getMessage()]);

            return self::nao('A retransmissão não foi feita: '.mb_substr($e->getMessage(), 0, 200));
        }

        return [
            'retransmitida' => true,
            'status'        => (string) $nova->status,
            'numero'        => $nova->numero !== null ? (string) $nova->numero : null,
            'cstat'         => $nova->cstat !== null ? (string) $nova->cstat : null,
            'motivo'        => $nova->motivo !== null ? mb_substr((string) $nova->motivo, 0, 200) : null,
        ];
    }

    /** @return array{retransmitida: false, status: null, numero: null, cstat: null, motivo: string} */
    private static function nao(string $motivo): array
    {
        return ['retransmitida' => false, 'status' => null, 'numero' => null, 'cstat' => null, 'motivo' => $motivo];
    }
}
