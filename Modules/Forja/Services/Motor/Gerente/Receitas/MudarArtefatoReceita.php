<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\Receitas;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\MudancaNoArtefato;
use Modules\Forja\Services\Motor\Gerente\Passos;

/**
 * "Pedir uma mudança" num artefato (UC-JUNICA-61), como tarefa da Jana: entender o pedido, mudar o
 * arquivo e avisar. O passo de mudar chama a IA uma vez ({@see MudancaNoArtefato}); quem o toca é o
 * job da fila do motor, logo depois do pedido, ou a rodada do gerente, se o job não rodou. Uma trava
 * por tarefa impede as duas de mudarem o mesmo arquivo ao mesmo tempo.
 *
 * Mudança que não passa na conferência para o passo com o motivo e não tenta de novo sozinha: cada
 * tentativa gasta IA. Nada sai da empresa.
 */
final class MudarArtefatoReceita implements ReceitaDeTrabalho
{
    public const TIPO = 'mudar_artefato';

    public function __construct(private readonly MudancaNoArtefato $mudanca) {}

    public function tipo(): string
    {
        return self::TIPO;
    }

    /** @return list<array<string, mixed>> */
    public static function passosIniciais(): array
    {
        return [
            Passos::novo('entender', 'Entender o pedido', Passos::GERENTE),
            Passos::novo('mudar', 'Mudar o arquivo', Passos::GERENTE),
            Passos::novo('avisar', 'Avisar você', Passos::GERENTE),
        ];
    }

    public function avancar(Trabalho $trabalho, array $passos, CarbonImmutable $hoje): array
    {
        $i = Passos::atual($passos);
        if ($i === null || ($passos[$i]['estado'] ?? null) === Passos::PARADO) {
            return $passos;
        }
        $agora = CarbonImmutable::now();

        return match ($passos[$i]['chave'] ?? null) {
            'entender' => Passos::feito($passos, $i, 'Pedido: "'.mb_substr((string) $trabalho->pedido, 0, 200).'"', null, $agora),
            'mudar'    => $this->mudar($trabalho, $passos, $i, $agora),
            // O aviso na conversa é o de tarefa terminada; o resultado da tarefa fica o do passo de mudar.
            default    => Passos::feito($passos, $i, null, null, $agora),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function mudar(Trabalho $trabalho, array $passos, int $i, CarbonImmutable $agora): array
    {
        $trava = Cache::lock('forja-motor:mudar-artefato:'.(int) $trabalho->id, 120);
        if (! $trava->get()) {
            return $passos; // outra volta (job ou rodada) já está mudando
        }
        try {
            $r = $this->mudanca->aplicar(
                (int) $trabalho->business_id,
                (int) (((array) ($trabalho->dados ?? []))['artefato_id'] ?? 0),
                (string) $trabalho->pedido,
                $trabalho->user_id === null ? null : (int) $trabalho->user_id,
                $agora,
            );
        } catch (\InvalidArgumentException $e) {
            $r = ['ok' => false, 'mensagem' => $e->getMessage()];
        } finally {
            $trava->release();
        }

        return $r['ok'] ? Passos::feito($passos, $i, $r['mensagem'], null, $agora) : Passos::parado($passos, $i, $r['mensagem']);
    }
}
