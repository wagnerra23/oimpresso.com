<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resumo;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Resumo da manhã do dono (ADR 0496 itens 3 e 6): monta POR REGRA um texto curto com
 * as decisões do topo e os números do caixa da empresa, grava um por empresa e por dia
 * (idempotente) e marca o aviso dentro do sistema.
 *
 * Regras de casa:
 * - `business_id` vem do chamador e entra em TODA consulta (CLI não tem sessão).
 * - A ordem é a da tela: propostas do grupo tratado, por pontuação. Controle nunca entra.
 * - A IA só reescreve se `projectmgmt.motor.resumo_ia` estiver ligada; todo número do texto
 *   dela precisa existir no texto da regra, senão fica o da regra (`redigido_por = regra`).
 * - Aviso só no sistema (`notificado_em`, mostrado na tela). WhatsApp e e-mail ficam para
 *   a fase de envio, atrás de flag (ADR 0497).
 */
final class ResumoDaManha
{
    /** Sinais da empresa que entram no resumo, quando o ciclo do dia os gravou. */
    public const SINAIS = ['inadimplencia_total', 'vendas_mes', 'furo_caixa_30d'];

    public function __construct(private readonly RedatorDoResumo $redator) {}

    /** Null quando o motor está desligado para a empresa. */
    public function montar(int $businessId, CarbonImmutable $hoje): ?Resumo
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no resumo da manhã.');
        }
        $hoje = $hoje->startOfDay();

        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica !== null && ! $politica->ligado) {
            return null;
        }

        $top = max(1, (int) config('projectmgmt.motor.top_resumo', 3));
        $base = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereDate('ciclo_data', '<=', $hoje->toDateString());
        $total = (clone $base)->count();
        $tarefas = (clone $base)->orderByDesc('pontuacao')->orderBy('id')->limit($top)->get();

        $numeros = [];
        $sinais = Sinal::query()
            ->where('business_id', $businessId)
            ->where('chave', 'empresa')
            ->whereIn('tipo', self::SINAIS)
            ->whereDate('ciclo_data', $hoje->toDateString())
            ->get(['tipo', 'valor']);
        foreach ($sinais as $s) {
            $numeros[$s->tipo] = round((float) $s->valor, 2);
        }

        $textoRegra = self::textoDaRegra($hoje, $numeros, $tarefas->all(), $total);
        [$texto, $redigidoPor] = $this->talvezReescrever($businessId, $textoRegra);

        $dados = [
            'texto'        => $texto,
            'tarefas'      => $tarefas->map(fn (Tarefa $t) => [
                'id'         => $t->id,
                'objetivo'   => $t->objetivo,
                'titulo'     => $t->titulo,
                'rs_em_jogo' => round((float) $t->rs_em_jogo, 2),
                'chance'     => round((float) $t->chance, 4),
                'pontuacao'  => round((float) $t->pontuacao, 2),
            ])->values()->all(),
            'numeros'      => $numeros,
            'redigido_por' => $redigidoPor,
        ];

        $resumo = Resumo::query()->where('business_id', $businessId)->whereDate('data', $hoje->toDateString())->first();
        if ($resumo === null) {
            $resumo = Resumo::query()->create($dados + [
                'business_id'   => $businessId,
                'data'          => $hoje->toDateString(),
                'notificado_em' => now(), // aviso no sistema: a tela mostra o resumo no topo
            ]);
        } else {
            if ($resumo->notificado_em === null) {
                $dados['notificado_em'] = now();
            }
            $resumo->update($dados);
        }

        return $resumo;
    }

    /**
     * O texto da regra, puro PHP: a mesma entrada dá o mesmo texto.
     *
     * @param  array<string, float>  $numeros
     * @param  list<Tarefa>  $tarefas
     */
    public static function textoDaRegra(CarbonImmutable $hoje, array $numeros, array $tarefas, int $total): string
    {
        $linhas = ['Bom dia. Decisões de '.$hoje->format('d/m/Y').'.'];

        $caixa = [];
        if (isset($numeros['inadimplencia_total'])) {
            $caixa[] = 'vencido a receber '.self::brl($numeros['inadimplencia_total']);
        }
        if (isset($numeros['vendas_mes'])) {
            $caixa[] = 'vendas do mês '.self::brl($numeros['vendas_mes']);
        }
        if (isset($numeros['furo_caixa_30d'])) {
            $caixa[] = $numeros['furo_caixa_30d'] > 0
                ? 'furo de caixa previsto em 30 dias '.self::brl($numeros['furo_caixa_30d'])
                : 'sem furo de caixa previsto em 30 dias';
        }
        if ($caixa !== []) {
            $linhas[] = 'Caixa: '.implode(' · ', $caixa).'.';
        }

        if ($tarefas === []) {
            $linhas[] = 'Nada para decidir hoje.';
        } else {
            foreach (array_values($tarefas) as $i => $t) {
                $linhas[] = sprintf('%d. %s (%s em jogo, chance %d%%)', $i + 1, $t->titulo, self::brl((float) $t->rs_em_jogo), (int) round((float) $t->chance * 100));
            }
            $resto = $total - count($tarefas);
            if ($resto > 0) {
                $linhas[] = sprintf('Mais %d para decidir na tela Decisões do dia.', $resto);
            }
        }
        $linhas[] = 'Aprovar não envia nada ao cliente.';

        return implode("\n", $linhas);
    }

    /**
     * Todo número do texto da IA precisa aparecer, igual, no texto da regra
     * (ADR 0496 item 3 + ADR 0497 item 2). Um número a mais, trocado ou reformatado derruba o texto.
     */
    public static function numerosConferem(string $textoIa, string $textoRegra): bool
    {
        $daRegra = array_flip(self::numerosDe($textoRegra));
        foreach (self::numerosDe($textoIa) as $n) {
            if (! isset($daRegra[$n])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    public static function numerosDe(string $texto): array
    {
        preg_match_all('/\d+(?:[.,]\d+)*/u', $texto, $m);

        return array_values(array_unique($m[0]));
    }

    /** @return array{0: string, 1: string} texto e quem redigiu */
    private function talvezReescrever(int $businessId, string $textoRegra): array
    {
        if (! (bool) config('projectmgmt.motor.resumo_ia', false)) {
            return [$textoRegra, Resumo::REGRA];
        }

        try {
            $ia = $this->redator->reescrever($businessId, $textoRegra);
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] redator do resumo falhou; fica o texto da regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return [$textoRegra, Resumo::REGRA];
        }

        $ia = trim((string) $ia);
        if ($ia === '' || mb_strlen($ia) > 2 * mb_strlen($textoRegra) + 200) {
            return [$textoRegra, Resumo::REGRA];
        }
        if (! self::numerosConferem($ia, $textoRegra)) {
            Log::info('[forja-motor] texto da IA trazia número fora da regra; fica o texto da regra', ['business_id' => $businessId]);

            return [$textoRegra, Resumo::REGRA];
        }

        return [$ia, Resumo::IA];
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
