<?php

declare(strict_types=1);

namespace Modules\Juridico\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\Recebimento\MaterializadorDoRecebimento;
use Modules\Juridico\Services\Recebimento\RecebimentosDoCaso;
use Modules\NucleoPaciente\Entities\Recebimento;
use Throwable;

/**
 * Quando o escritório aceita, na caixa do NucleoPaciente, um pacote que chegou por convite gerado no caso, o histórico
 * entra no caso sozinho (US-JURIDICO-015). Ouve `eloquent.updated` do Recebimento (o NucleoPaciente não dispara evento
 * de domínio próprio) e roda DEPOIS do commit do aceite: falha aqui não desfaz o aceite — a tela "Importar pacote"
 * mostra o pacote aceito e não importado, e importar de novo é idempotente.
 *
 * Nada acontece se: a decisão não foi aceite; a empresa não usa o modo escritório; o convite não saiu de um caso; o
 * paciente do aceite não é o cliente do caso.
 */
class MaterializarRecebimentoAceito implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly RecebimentosDoCaso $recebimentos,
        private readonly MaterializadorDoRecebimento $materializador,
    ) {}

    public function handle(Recebimento $r): void
    {
        if ($r->situacao !== 'aceito' || ! $r->wasChanged('situacao')) {
            return;
        }
        $biz = (int) $r->business_id;
        try {
            if (! $this->acesso->escritorioAtivo($biz)) {
                return;
            }
            $caso = $this->recebimentos->casoDoConvite($biz, (int) $r->convite_id);
            if ($caso === null) {
                return;
            }
            $this->materializador->materializar($caso, (int) $r->id, auth()->user());
        } catch (Throwable $e) {
            // Só ids: nunca o conteúdo do pacote (dado de saúde).
            Log::warning('juridico: histórico aceito não entrou no caso', ['business_id' => $biz, 'recebimento_id' => (int) $r->id, 'erro' => $e::class]);
        }
    }
}
