<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use App\Contracts\Chamados\ChamadoDoAtendimento;
use App\Events\ChamadoRespondido;
use Modules\VozDoCliente\Entities\Sinal;

/** Implementação de {@see ChamadoDoAtendimento}: passa pela mesma porta dos outros canais ({@see AbrirChamado}). */
final class ChamadoPeloAtendimento implements ChamadoDoAtendimento
{
    public function __construct(private readonly AbrirChamado $abrir) {}

    public function abrir(int $businessId, string $texto, array $dados = []): array
    {
        $s = $this->abrir->abrir($businessId, 'whatsapp', $texto, $dados);

        return ['id' => (int) $s->id, 'numero' => self::numero($s)];
    }

    public function situacao(int $businessId, int $chamadoId): ?array
    {
        // SUPERADMIN: contrato com empresa explícita, fora da sessão; filtra por business_id aqui.
        $s = Sinal::withoutGlobalScope('business_id')->where('business_id', $businessId)->where('id', $chamadoId)->first();

        return $s === null ? null : [
            'id' => (int) $s->id, 'numero' => self::numero($s), 'resposta' => $s->getAttribute('resposta'), 'tarefa' => $s->triado_para_us,
            'situacao' => match ($s->status) {
                Sinal::STATUS_FECHADO => 'Concluído', Sinal::STATUS_TRIADO => 'Em andamento', default => 'Recebido',
            },
        ];
    }

    /** `eloquent.updated` do chamado: avisa quem abriu por fora do sistema, uma vez por fechamento. */
    public static function aoGravar(Sinal $s): void
    {
        if ($s->wasChanged('status') && $s->status === Sinal::STATUS_FECHADO && $s->canal === 'whatsapp') {
            event(new ChamadoRespondido((int) $s->business_id, (int) $s->id, self::numero($s), (string) $s->getAttribute('resposta')));
        }
    }

    private static function numero(Sinal $s): string
    {
        return 'CHAM-'.$s->id;
    }
}
