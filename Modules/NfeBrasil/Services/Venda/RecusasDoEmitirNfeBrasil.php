<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use App\Contracts\Fiscal\RecusasDoEmitir;
use App\Transaction;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Support\ClienteDaNfe;
use Modules\NfeBrasil\Support\RecusaDaNota;

/**
 * As recusas da NF-e e da NFC-e para a lista "Pronto para faturar" (UC-SH-35): monta a nota como a prévia, confere o
 * cliente e o certificado, as três perguntas que a prévia da gaveta faz (UC-VSHOW-46). Aqui as três são sempre feitas, para a
 * lista dizer de uma vez o que a pessoa descobriria uma por uma.
 */
final class RecusasDoEmitirNfeBrasil implements RecusasDoEmitir
{
    public function __construct(private readonly NfeService $nfe) {}

    public function daVenda(int $businessId, int $transactionId, array $botoes): array
    {
        $modelos = array_values(array_intersect(['55', '65'], $botoes));
        $venda = $modelos === [] ? null : Transaction::where('business_id', $businessId)->where('type', 'sell')->find($transactionId);
        if ($venda === null) {
            return [];
        }
        $recusas = [];
        foreach ($modelos as $modelo) {
            $recusas[$modelo] = [];
            foreach ([
                fn () => $this->nfe->previaDaTransaction($venda, $modelo),
                fn () => ClienteDaNfe::exigir($venda, $modelo),
                fn () => $this->nfe->exigirCertificadoDaVenda($venda, $modelo),
            ] as $pergunta) {
                try {
                    $pergunta();
                } catch (\Throwable $e) {
                    $r = RecusaDaNota::de($e, $venda);
                    $recusas[$modelo][$r['error']] ??= $r;
                }
            }
            $recusas[$modelo] = array_values($recusas[$modelo]);
        }

        return $recusas;
    }
}
