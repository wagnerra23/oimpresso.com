<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Memoria;

use App\Contracts\Motor\MemoriaDoDono as Contrato;
use App\Tenancy\ContextoEmpresa;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

/**
 * A memória do dono vista pela conversa da Jana (UC-MEM-11 a 14): uma memória só, em
 * {@see MemoriaDoDono}. O que ele disse vai na frente; o que a IA deduziu vai marcado como palpite.
 * Quem não é o dono não recebe nada. Tier 0 (ADR 0093): a empresa vem da conversa autenticada.
 */
class MemoriaDoDonoParaJana implements Contrato
{
    /** Itens por grupo nas instruções: a memória não pode tomar o espaço da conversa. */
    public const POR_GRUPO = 15;

    public const PALPITES_NA_CONVERSA = 5;

    private const GRUPOS = [
        'regras'       => 'Regras',
        'pessoas'      => 'Pessoas',
        'pendencias'   => 'Pendências',
        'preferencias' => 'Preferências',
    ];

    public function __construct(private readonly MemoriaDoDono $memoria) {}

    public function paraConversa(int $businessId, int $userId): string
    {
        $m = $this->ler($businessId, $userId);
        if ($m === null) {
            return '';
        }
        $partes = [];
        foreach (self::GRUPOS as $grupo => $titulo) {
            $linhas = array_map(
                static fn (array $i): string => '- '.$i['texto'].($i['vence_em'] !== null ? ' (até '.$i['vence_em'].($i['vencida'] ? ', vencida' : '').')' : ''),
                array_slice($m[$grupo], 0, self::POR_GRUPO),
            );
            if ($linhas !== []) {
                $partes[] = $titulo.":\n".implode("\n", $linhas);
            }
        }
        $texto = $partes === [] ? '' : "O que o dono disse (vale sempre; se algo abaixo discordar, siga isto):\n".implode("\n", $partes)."\n";
        $palpites = array_map(static fn (array $i): string => '- '.$i['texto'], array_slice($m['palpites'], 0, self::PALPITES_NA_CONVERSA));
        if ($palpites !== []) {
            $texto .= "Palpites que o dono ainda não confirmou (não trate como certo; se precisar, pergunte):\n".implode("\n", $palpites)."\n";
        }

        return $texto;
    }

    public function guardarPalpite(int $businessId, int $userId, string $texto, string $categoria, int $conversaId): bool
    {
        if (! app(DonoDaEmpresa::class)->confere($businessId, $userId)) {
            return false;
        }

        return $this->memoria->guardarPalpiteDaConversa($businessId, $texto, $categoria, $conversaId);
    }

    public function resumo(int $businessId, int $userId): ?array
    {
        $m = $this->ler($businessId, $userId);

        return $m === null ? null : ['total' => $m['total'], 'palpites' => count($m['palpites']), 'url' => '/forja/motor'];
    }

    /** @return array<string, mixed>|null null = não é o dono, ou a memória não está instalada */
    private function ler(int $businessId, int $userId): ?array
    {
        if (! MemoriaDoDono::tabela() || ! app(DonoDaEmpresa::class)->confere($businessId, $userId)) {
            return null;
        }

        return app(ContextoEmpresa::class)->comEmpresa($businessId, fn (): array => $this->memoria->paraTela($businessId));
    }
}
