<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Rascunho;

use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeRascunho;
use Modules\NfeBrasil\Services\Devolucao\EmissaoSemRepetir;
use Modules\NfeBrasil\Services\NfeService;
use RuntimeException;

/**
 * Transmite o rascunho pelo mesmo caminho das outras notas (`NfeService::emitir`), só no clique da pessoa em Fiscal › Notas a transmitir.
 * Nenhuma tarefa, evento, comando ou fila chama esta classe.
 *
 * Refaz a conta antes: o que mudou no cadastro vale, e o que falta recusa. Clique duplo e envio que caiu no meio são do
 * `EmissaoSemRepetir`, como na devolução.
 */
final class TransmissaoDoRascunho
{
    use EmissaoSemRepetir;

    public function __construct(private readonly NfeService $nfeService, private readonly RascunhosNfeBrasil $rascunhos) {}

    public function transmitir(int $businessId, int $rascunhoId, int $userId): NfeEmissao
    {
        $marca = fn () => NfeEmissao::where('business_id', $businessId)->where('metadata->rascunho->id', $rascunhoId);
        $nota = $this->emitirSemRepetir($businessId, "rascunho-{$rascunhoId}", $marca(), function () use ($businessId, $rascunhoId): NfeEmissao {
            $r = NfeRascunho::where('business_id', $businessId)->findOrFail($rascunhoId);
            if ($r->situacao === NfeRascunho::DESCARTADO) {
                throw new RuntimeException('Este rascunho foi descartado.');
            }
            $feita = $this->rascunhos->notaValendo($r);
            // `erro_envio` e `enviando` já foram perguntados à SEFAZ pelo `emitirSemRepetir`: ela não os conhece.
            if ($feita !== null && ! in_array($feita->status, ['erro_envio', 'enviando'], true)) {
                throw new RuntimeException("Esta nota já foi transmitida (nº {$feita->getAttribute('numero')}).");
            }
            $m = $this->rascunhos->conferir($r);
            if ($m['pendencias'] !== [] || $m['dados'] === null) {
                throw new RuntimeException('Falta resolver antes de transmitir: '.implode(' ', $m['pendencias']));
            }

            return $this->nfeService->emitir($businessId, $m['dados']);
        });
        if (in_array($nota->status, RascunhosNfeBrasil::VALENDO, true)) {
            NfeRascunho::where('business_id', $businessId)->whereKey($rascunhoId)
                ->update(['situacao' => NfeRascunho::EMITIDA, 'nfe_emissao_id' => $nota->id, 'transmitida_por' => $userId]);
        }

        return $nota;
    }
}
