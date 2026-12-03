<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Contracts\Saude\EtapaDoLaudo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A etapa do laudo anda sozinha (E1-07 · ADR 0478): a consulta realizada leva o pedido da
 * carteirinha para "Avaliação biopsicossocial" (4) e o laudo assinado por todos, para "Laudo
 * pronto" (5). Implementa o contrato do núcleo {@see EtapaDoLaudo}; o Fisio e o ServicoSocial
 * chamam sem conhecer este módulo.
 *
 * Só avança: nunca recua e nunca abre pedido (quem abre é a associação). Só mexe na associada
 * ativa daquele contato, naquela empresa (Tier 0). A pessoa em empresa diferente da clínica fica
 * para o compartilhamento autorizado do PR C4.
 */
final class EtapaDoLaudoDaAssociada implements EtapaDoLaudo
{
    public const AVALIACAO = 4;

    public const LAUDO_PRONTO = 5;

    public function __construct(private readonly PedidoDeCarteirinha $pedidos) {}

    public function consultaRealizada(int $businessId, int $contactId): bool
    {
        return $this->avancar($businessId, $contactId, self::AVALIACAO);
    }

    public function laudoPronto(int $businessId, int $contactId): bool
    {
        return $this->avancar($businessId, $contactId, self::LAUDO_PRONTO);
    }

    private function avancar(int $businessId, int $contactId, int $alvo): bool
    {
        if (! Schema::hasTable('assoc_carteirinhas')) {
            return false;
        }
        $associada = DB::table('assoc_associadas')->where('business_id', $businessId)->where('contact_id', $contactId)
            ->where('situacao', 'ativa')->value('id');
        if ($associada === null) {
            return false;
        }
        $atual = DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', (int) $associada)->value('etapa');
        if ($atual === null || (int) $atual >= $alvo) {
            return false;
        }
        $recado = DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', (int) $associada)->value('recado');
        $this->pedidos->registrar($businessId, (int) $associada, $alvo, $recado === null ? null : (string) $recado);

        return true;
    }
}
