<?php

declare(strict_types=1);

namespace Modules\Ponto\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\FilaGestorRepPService;

/**
 * Sinal `marcacao_fora_do_local`: marcação feita no celular fora do local da empresa e ainda sem
 * decisão do gestor.
 *
 * Fonte: {@see FilaGestorRepPService}, a mesma fila da tela de Aprovações e do app (últimos 7 dias).
 * Depois desses 7 dias a marcação sai da fila, por isso o fato leva `limite`.
 *
 * O fato leva só o nome e o dia. Nunca a coordenada, o aparelho ou o hash. Só leitura: validar e
 * recusar ficam na tela do Ponto. A conta roda dentro da empresa pedida (o motor roda no CLI e os
 * models do Ponto filtram pela empresa do contexto).
 */
final class MarcacaoForaDoLocalSinal implements SinaisDoModulo
{
    public const SINAL = 'marcacao_fora_do_local';

    /** Dias que a marcação fica na fila do gestor (MobileMarcacaoService). */
    private const DIAS_NA_FILA = 7;

    /** A medida acontece dias depois do cartão: a trilha é lida mais longe que os 7 dias da fila. */
    private const DIAS_DA_TRILHA = 30;

    public function __construct(
        private readonly FilaGestorRepPService $fila,
        private readonly ContextoEmpresa $contexto,
    ) {}

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! $this->temTabelas()) {
            return [];
        }

        return $this->contexto->comEmpresa($businessId, function () use ($businessId): array {
            $marcacoes = $this->fila->fila($businessId)
                ->filter(static fn (Marcacao $m): bool => $m->origem === Marcacao::ORIGEM_REP_P)
                ->values();
            if ($marcacoes->isEmpty()) {
                return [];
            }
            $estados = $this->fila->estados($businessId, $marcacoes->map(static fn (Marcacao $m): string => (string) $m->id)->all());
            $nomes = $this->fila->nomes($businessId, $marcacoes);

            $saida = [];
            foreach ($marcacoes as $m) {
                $id = (string) $m->id;
                if (($estados[$id] ?? null) !== FilaGestorRepPService::PENDENTE) {
                    continue;
                }
                $momento = CarbonImmutable::parse($m->momento);
                $nome = (string) ($nomes[$m->colaborador_config_id] ?? '—');
                $saida[$id] = [
                    'referencia' => 'marcacao:'.$id,
                    'dados'      => [
                        'nome'   => $nome !== '—' ? $nome : 'Funcionário sem nome',
                        'de'     => $momento->toDateString(),
                        'ate'    => $momento->toDateString(),
                        'desde'  => $momento->toDateString(),
                        'limite' => $momento->addDays(self::DIAS_NA_FILA)->toDateString(),
                    ],
                ];
            }
            ksort($saida, SORT_STRING);

            return array_values($saida);
        });
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'marcacao:') ? substr($referencia, 9) : '';
        if ($businessId <= 0 || $id === '' || ! $this->temTabelas()) {
            return null;
        }

        return $this->contexto->comEmpresa($businessId, function () use ($businessId, $id): ?array {
            if ($this->fila->marcacao($businessId, $id) === null) {
                return null;
            }
            $estado = $this->fila->estados($businessId, [$id], self::DIAS_DA_TRILHA)[$id];

            return ['decidida' => $estado !== FilaGestorRepPService::PENDENTE];
        });
    }

    private function temTabelas(): bool
    {
        return Schema::hasTable('ponto_marcacoes') && Schema::hasTable('ponto_colaborador_config') && Schema::hasTable('activity_log');
    }
}
