<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Devolucao;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\NfeService;
use RuntimeException;

/**
 * Devolução e Nota de Crédito não têm venda presa à emissão, então a trava e a consulta que o
 * NfeService faz por venda não valem para elas. Aqui: uma emissão por vez para a mesma origem, e a
 * tentativa anterior sem resposta da SEFAZ é consultada antes de sair outra.
 *
 * @property-read NfeService $nfeService
 */
trait EmissaoSemRepetir
{
    /**
     * @param  string  $origem  o que está sendo devolvido (nota ou ocorrência), único na empresa
     * @param  Builder<NfeEmissao>  $tentativas  emissões anteriores da mesma origem
     * @param  Closure(): NfeEmissao  $emitir
     * @param  (Closure(NfeEmissao): bool)|null  $eAMesma  a tentativa recuperada é a que se quer emitir agora? null = sempre
     */
    private function emitirSemRepetir(int $businessId, string $origem, Builder $tentativas, Closure $emitir, ?Closure $eAMesma = null): NfeEmissao
    {
        $trava = Cache::lock("nfebrasil:devolucao:{$businessId}:{$origem}", NfeService::TRAVA_EMISSAO_SEGUNDOS);
        if (! $trava->get()) {
            throw new RuntimeException('Já há uma nota desta devolução sendo emitida. Aguarde o resultado antes de tentar de novo.');
        }

        try {
            foreach ($tentativas->whereIn('status', ['erro_envio', 'enviando'])->orderBy('id')->get() as $anterior) {
                $desfecho = $this->nfeService->confirmarEnvio($anterior, $this->emitenteDaTentativa($businessId, $anterior));
                $anterior->refresh();
                if ($anterior->status === 'autorizada' && ($eAMesma === null || $eAMesma($anterior))) {
                    return $anterior;
                }
                // Com a trava na mão ninguém está enviando: a SEFAZ não conhece a nota, o saldo volta.
                if ($desfecho === 'livre' && $anterior->status === 'enviando') {
                    $anterior->update(['status' => 'erro_envio', 'motivo' => 'A SEFAZ não recebeu esta nota.']);
                }
            }

            return $emitir();
        } finally {
            $trava->release();
        }
    }

    /** @return array<string,mixed> */
    private function emitenteDaTentativa(int $businessId, NfeEmissao $nota): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        $local = $nota->getAttribute('location_id');

        return $business === null || $local === null
            ? []
            : $this->nfeService->resolverEmitente($business, (int) $local, (string) $nota->modelo)['emit'];
    }
}
