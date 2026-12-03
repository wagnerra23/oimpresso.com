<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Comprovante;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;

/**
 * Prestação de contas do projeto (US-CAPT-004 · ADR 0452 onda 4, D6).
 *
 * Três respostas, sempre na empresa do projeto:
 *  - **prazo** — o prazo gravado no projeto; sem ele, o do MROSC (até 90 dias do fim da execução,
 *    Lei 13.019/2014 art. 69). Projeto em `execucao` ou `prestacao_contas` com prazo perto entra em
 *    alerta; passado, fica atrasado; contas entregues param o alerta. O sistema avisa, não bloqueia.
 *  - **financeiro** — previsto, executado e saldo por item do plano de trabalho, contra o dinheiro
 *    que entrou. O total executado sai de UMA soma no banco; o contrato prova a mesma conta pela
 *    soma das linhas (regra mestre de valor: dupla prova e antes→depois).
 *  - **objeto** — metas do plano com o resultado alcançado, para o relatório de execução do objeto.
 *
 * Valores saem como número: quem mostra formata (tela com Intl, PDF na hora de gerar).
 */
final class PrestacaoDeContas
{
    /** Situações em que a prestação de contas corre (D6). */
    public const SITUACOES_COM_PRAZO = ['execucao', 'prestacao_contas'];

    /** MROSC art. 69: prestação de contas final em até 90 dias do fim da vigência. */
    public const DIAS_MROSC = 90;

    /**
     * Prazo efetivo e estado do alerta.
     *
     * @return array{prazo: ?string, origem: ?string, estado: string, dias: ?int, entregue_em: ?string}
     */
    public function prazo(Projeto $p, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $origem = null;
        $data = null;
        if ($p->prestacao_contas_ate !== null) {
            $data = $p->prestacao_contas_ate->copy()->startOfDay();
            $origem = 'definido';
        } elseif ($p->execucao_fim !== null) {
            $data = $p->execucao_fim->copy()->startOfDay()->addDays(self::DIAS_MROSC);
            $origem = 'mrosc';
        }

        $dias = $data !== null ? (int) $hoje->diffInDays($data, false) : null;
        $estado = match (true) {
            $p->prestacao_entregue_em !== null => 'entregue',
            $data === null => 'sem_prazo',
            ! in_array($p->situacao, self::SITUACOES_COM_PRAZO, true) => 'fora_do_periodo',
            $dias < 0 => 'atrasado',
            $dias <= (int) config('captacao.alerta_prestacao_contas_dias', 30) => 'vencendo',
            default => 'em_dia',
        };

        return [
            'prazo' => $data?->toDateString(),
            'origem' => $origem,
            'estado' => $estado,
            'dias' => $dias,
            'entregue_em' => $p->prestacao_entregue_em?->toDateString(),
        ];
    }

    /**
     * Projetos da empresa com prestação de contas vencendo ou atrasada (D6), o mais urgente antes.
     *
     * @return list<array<string, mixed>>
     */
    public function alertas(int $businessId, ?Carbon $hoje = null): array
    {
        return Projeto::query()->where('business_id', $businessId)
            ->whereIn('situacao', self::SITUACOES_COM_PRAZO)
            ->whereNull('prestacao_entregue_em')
            ->where(fn ($q) => $q->whereNotNull('prestacao_contas_ate')->orWhereNotNull('execucao_fim'))
            ->orderBy('titulo')->get()
            ->map(fn (Projeto $p) => ['projeto_id' => (int) $p->id, 'titulo' => $p->titulo] + $this->prazo($p, $hoje))
            ->filter(fn (array $a) => in_array($a['estado'], ['atrasado', 'vencendo'], true))
            ->sortBy('dias')->values()->all();
    }

    /**
     * Execução financeira por item do plano de trabalho.
     *
     * @return array{itens: list<array<string, mixed>>, sem_item: array{executado: float, quantas: int}, previsto: float, executado: float, recebido: float, saldo: float, despesas: int, incompletas: int}
     */
    public function financeiro(Projeto $p): array
    {
        $biz = (int) $p->business_id;
        $despesas = Comprovante::query()->where('business_id', $biz)->where('projeto_id', (int) $p->id)->whereNull('removido_em');

        $porItem = (clone $despesas)->groupBy('plano_item_id')
            ->get(['plano_item_id', DB::raw('SUM(valor) as executado'), DB::raw('COUNT(*) as quantas')])
            ->keyBy(fn ($l) => (int) $l->getAttribute('plano_item_id'));

        $itens = PlanoItem::query()->where('business_id', $biz)->where('projeto_id', (int) $p->id)->whereNull('removido_em')
            ->orderBy('numero')->get()
            ->map(function (PlanoItem $i) use ($porItem) {
                $l = $porItem->get((int) $i->id);
                $executado = $l ? (float) $l->getAttribute('executado') : 0.0;

                return [
                    'id' => (int) $i->id,
                    'numero' => (int) $i->numero,
                    'descricao' => $i->descricao,
                    'meta' => $i->meta,
                    'previsto' => (float) $i->valor_previsto,
                    'executado' => $executado,
                    'saldo' => round((float) $i->valor_previsto - $executado, 2),
                    'despesas' => $l ? (int) $l->getAttribute('quantas') : 0,
                    'resultado' => $i->resultado,
                    'resultado_em' => $i->resultado_em?->toDateString(),
                    // E1-08: o selo "tabela aprovada" na tela.
                    'origem' => $i->origem,
                ];
            })->values()->all();

        $semItem = $porItem->get(0);
        // A conta do total é UMA soma no banco, independente da soma por item acima.
        $executado = (float) (clone $despesas)->sum('valor');
        $incompletas = (clone $despesas)->where(fn ($q) => $q->whereNull('plano_item_id')->orWhereNull('arquivo_id')
            ->orWhereNull('numero_nota')->orWhere('numero_nota', ''))->count();
        $recebido = (float) Aporte::query()->where('business_id', $biz)->where('projeto_id', (int) $p->id)
            ->whereNull('removido_em')->where('natureza', 'financeiro')->sum('valor');
        $previsto = (float) PlanoItem::query()->where('business_id', $biz)->where('projeto_id', (int) $p->id)->whereNull('removido_em')->sum('valor_previsto');

        return [
            'itens' => $itens,
            'sem_item' => ['executado' => $semItem ? (float) $semItem->getAttribute('executado') : 0.0, 'quantas' => $semItem ? (int) $semItem->getAttribute('quantas') : 0],
            'previsto' => $previsto,
            'executado' => $executado,
            'recebido' => $recebido,
            'saldo' => round($recebido - $executado, 2),
            'despesas' => (int) (clone $despesas)->count(),
            'incompletas' => $incompletas,
        ];
    }

    /**
     * Dados do relatório de execução do objeto: o projeto, o período e cada meta com o resultado.
     *
     * @return array<string, mixed>
     */
    public function objeto(Projeto $p): array
    {
        $fin = $this->financeiro($p);

        return [
            'projeto' => [
                'titulo' => $p->titulo,
                'objetivo' => $p->objetivo,
                'proponente_nome' => $p->proponente_nome,
                'proponente_cnpj' => $p->proponente_cnpj,
                'execucao_inicio' => $p->execucao_inicio?->toDateString(),
                'execucao_fim' => $p->execucao_fim?->toDateString(),
            ],
            'metas' => array_map(fn (array $i) => [
                'numero' => $i['numero'],
                'descricao' => $i['descricao'],
                'meta' => $i['meta'],
                'resultado' => $i['resultado'],
                'despesas' => $i['despesas'],
            ], $fin['itens']),
            'sem_resultado' => count(array_filter($fin['itens'], fn (array $i) => $i['resultado'] === null || trim((string) $i['resultado']) === '')),
            'prazo' => $this->prazo($p),
        ];
    }
}