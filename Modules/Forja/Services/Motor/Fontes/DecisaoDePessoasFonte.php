<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Entrega · o que o RH precisa decidir em outra tela (intercorrência, marcação do celular, licença).
 *
 * Base das três fontes. O fato vem do módulo dono pelo contrato `SinaisDoModulo`, só com nome e datas:
 * tipo, motivo e justificativa nunca chegam aqui, porque podem ser dado de saúde.
 * UM cartão por fila (chave `empresa`), com até 20 pedidos, os mais urgentes primeiro. R$ em jogo = 0.
 *
 * O cartão só avisa e leva à tela ({@see \Modules\Forja\Services\Motor\TelaDoCartao}): dizer sim nele
 * NÃO aprova o pedido. Aprovar e recusar ficam na tela do módulo, com a permissão e as regras de lá.
 *
 * Rendeu = todos os pedidos listados foram decididos (aprovados ou recusados).
 */
abstract class DecisaoDePessoasFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    /** O que o cartão diz como próximo passo, para o sim não parecer a aprovação do pedido. */
    private const SO_AVISA = 'Este cartão só avisa: aprovar ou recusar o pedido é na tela do módulo.';

    private const MAX_PEDIDOS = 20;

    private const NOMES_NO_TITULO = 2;

    /** Nome do sinal no módulo dono. */
    abstract protected function sinal(): string;

    /** @return array{0: string, 1: string} singular e plural, como a pessoa lê na tela do módulo */
    abstract protected function rotulos(): array;

    abstract protected function origem(): string;

    public function objetivo(): string
    {
        return 'entrega';
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_decidir_pessoas', 7);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $hoje = $ctx->hoje->startOfDay();
        $pedidos = [];
        foreach ($this->fatosDoSinal($this->sinal(), $ctx, ['dias' => (int) $ctx->cfg('dias_decidir_pessoas', 60)]) as $f) {
            $d = $f['dados'];
            if (empty($d['de']) || empty($d['desde'])) {
                continue;
            }
            $pedidos[] = [
                'referencia' => $f['referencia'],
                'nome'       => (string) ($d['nome'] ?? 'Funcionário sem nome'),
                'de'         => (string) $d['de'],
                'ate'        => (string) ($d['ate'] ?? $d['de']),
                'espera'     => max(0, (int) CarbonImmutable::parse((string) $d['desde'])->startOfDay()->diffInDays($hoje, false)),
                'faltam'     => empty($d['limite']) ? null : (int) $hoje->diffInDays(CarbonImmutable::parse((string) $d['limite'])->startOfDay(), false),
            ];
        }
        $ctx->registrarSinal('entrega', $this->sinal(), 'empresa', (float) count($pedidos));
        if ($pedidos === []) {
            return [];
        }

        // Prazo mais curto primeiro; sem prazo, quem espera há mais tempo.
        usort($pedidos, static fn (array $a, array $b): int => [$a['faltam'] ?? PHP_INT_MAX, -$a['espera'], $a['referencia']]
            <=> [$b['faltam'] ?? PHP_INT_MAX, -$b['espera'], $b['referencia']]);
        $total = count($pedidos);
        $listados = array_slice($pedidos, 0, self::MAX_PEDIDOS);
        $espera = max(array_column($pedidos, 'espera'));
        $faltam = $pedidos[0]['faltam'];

        return [new Candidata(
            objetivo: 'entrega',
            acaoTipo: $this->acaoTipo(),
            acaoChave: $this->acaoTipo(),
            chave: 'empresa',
            titulo: $this->titulo($listados, $total, $espera),
            rsEmJogo: 0.0,
            urgencia: self::urgencia($espera, $faltam),
            minutosDono: (int) $ctx->cfg('minutos_decidir_pessoas', 3),
            risco: (float) $ctx->cfg('risco_decidir_pessoas', 0.02),
            prazoCurto: $faltam !== null && $faltam <= 2,
            explicacao: [
                'pedidos'         => $listados,
                'listadas'        => count($listados),
                'pendentes_total' => $total,
                'maior_espera'    => $espera,
                'regra'           => 'pedido de funcionário enviado e ainda sem decisão',
                'so_avisa'        => self::SO_AVISA,
                'origem'          => $this->origem().' (sinal '.$this->sinal().')',
            ],
            // A chave é fixa: sorteada para o controle, a empresa nunca veria o cartão desta fila.
            semControle: true,
        )];
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $pedidos = array_values((array) ($tarefa->explicacao['pedidos'] ?? []));
        if ($businessId <= 0 || $pedidos === []) {
            return null;
        }
        $medidos = 0;
        $decididos = 0;
        foreach ($pedidos as $p) {
            $agora = $this->situacaoDoSinal($this->sinal(), $businessId, (string) ($p['referencia'] ?? ''), $hoje);
            if ($agora === null) {
                continue; // apagado: não diz se foi decidido
            }
            $medidos++;
            $decididos += ($agora['decidida'] ?? false) ? 1 : 0;
        }
        if ($medidos === 0) {
            return null;
        }

        return [
            'sucesso'       => $decididos === $medidos,
            'rs_recuperado' => 0.0,
            'dados'         => ['listadas' => count($pedidos), 'medidas' => $medidos, 'decididas' => $decididos],
        ];
    }

    /**
     * Prazo vencido ou em até 2 dias 2,5; espera de 7 dias ou mais 2,0; de 3 ou mais 1,6; depois 1,2.
     */
    public static function urgencia(int $espera, ?int $faltam): float
    {
        return match (true) {
            $faltam !== null && $faltam <= 2 => 2.5,
            $espera >= 7                     => 2.0,
            $espera >= 3                     => 1.6,
            default                          => 1.2,
        };
    }

    /** @param  list<array{nome: string}>  $listados */
    private function titulo(array $listados, int $total, int $espera): string
    {
        [$um, $varios] = $this->rotulos();
        $nomes = array_values(array_unique(array_column($listados, 'nome')));
        $mostrados = array_slice($nomes, 0, self::NOMES_NO_TITULO);
        $quem = count($nomes) > count($mostrados) ? implode(', ', $mostrados).' e outros' : implode(' e ', $mostrados);
        $ha = $espera === 0 ? 'desde hoje' : sprintf('há %d %s', $espera, self::plural($espera, 'dia', 'dias'));

        return $total === 1
            ? sprintf('Decidir 1 %s de %s: espera %s', $um, $quem, $ha)
            : sprintf('Decidir %d %s de %s: a mais antiga espera %s', $total, $varios, $quem, $ha);
    }
}
