<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Scopes\ScopeByBusiness;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;

/**
 * Backfill das devoluções já gravadas para a tabela de ocorrências (ADR 0465, decisão 9).
 *
 * Cada `sell_return` existente ganha UMA ocorrência `canal = legado`, `estado = concluida`,
 * efetivada na data da devolução. Os itens saem do `quantity_returned > 0` de cada linha da venda,
 * e os totais são COPIADOS do `sell_return`, nunca recalculados.
 *
 * O QUE ESTE SERVIÇO NUNCA FAZ (REGRA MESTRE de valor e estoque, memory/proibicoes.md):
 *   - não escreve em `transactions`, `transaction_sell_lines`, `variation_location_details`,
 *     `transaction_payments` nem em nenhuma tabela do Financeiro;
 *   - só INSERE em `devolucao_ocorrencias` e `devolucao_ocorrencia_itens`.
 *
 * Idempotente: um `sell_return` que já é acumulador de alguma ocorrência é pulado. As gravações
 * de uma empresa correm numa transação com a linha da empresa travada (`lockForUpdate`), então
 * duas execuções ao mesmo tempo não duplicam nem colidem no número DV-xxxx.
 *
 * Dados que não se encaixam no desenho NÃO são adivinhados: ficam de fora e saem no relatório
 * de anomalias (venda de origem ausente ou de outra empresa, mais de uma devolução na mesma venda).
 *
 * Tier 0 (ADR 0093): toda leitura filtra `business_id` explicitamente. Roda em CLI, sem sessão,
 * por isso os models são lidos sem o ScopeByBusiness e com o `where('business_id')` à mão.
 */
final class BackfillOcorrenciasLegado
{
    public const ANOMALIA_SEM_VENDA = 'sem_venda_de_origem';

    public const ANOMALIA_VENDA_DE_OUTRA_EMPRESA = 'venda_de_outra_empresa_ou_ausente';

    public const ANOMALIA_VARIAS_DEVOLUCOES = 'venda_com_mais_de_uma_devolucao';

    public const REGRA_R2 = 'R2';

    public const REGRA_R3 = 'R3';

    private const EPSILON = 0.00005;

    public function __construct(private readonly TransactionUtil $transactionUtil)
    {
    }

    /**
     * Empresas com pelo menos um `sell_return` (ou só a pedida).
     *
     * @return list<int>
     */
    public function empresas(?int $businessId = null): array
    {
        $q = DB::table('transactions')->where('type', 'sell_return');
        if ($businessId !== null) {
            $q->where('business_id', $businessId);
        }

        return array_values(array_map('intval', $q->distinct()->orderBy('business_id')->pluck('business_id')->all()));
    }

    /**
     * Dry-run de uma empresa: o que seria criado, sem gravar nada.
     *
     * @return array{
     *     business_id:int,
     *     devolucoes:int,
     *     ja_com_ocorrencia:int,
     *     a_criar:int,
     *     itens:int,
     *     soma_quantidade:float,
     *     soma_total_antes_imposto:float,
     *     soma_imposto:float,
     *     soma_desconto:float,
     *     soma_total:float,
     *     anomalias:array<string,int>,
     *     detalhe_anomalias:list<array{sell_return_id:int,venda_id:int|null,motivo:string}>
     * }
     */
    public function resumo(int $businessId): array
    {
        $plano = $this->plano($businessId);

        $resumo = [
            'business_id' => $businessId,
            'devolucoes' => $plano['devolucoes'],
            'ja_com_ocorrencia' => $plano['ja_com_ocorrencia'],
            'a_criar' => count($plano['a_criar']),
            'itens' => 0,
            'soma_quantidade' => 0.0,
            'soma_total_antes_imposto' => 0.0,
            'soma_imposto' => 0.0,
            'soma_desconto' => 0.0,
            'soma_total' => 0.0,
            'anomalias' => [],
            'detalhe_anomalias' => $plano['anomalias'],
        ];

        foreach ($plano['a_criar'] as $d) {
            $resumo['itens'] += count($d['itens']);
            foreach ($d['itens'] as $i) {
                $resumo['soma_quantidade'] += $i['quantidade'];
            }
            $resumo['soma_total_antes_imposto'] += $d['total_antes_imposto'];
            $resumo['soma_imposto'] += $d['imposto'];
            $resumo['soma_desconto'] += $d['desconto_valor'];
            $resumo['soma_total'] += $d['total'];
        }
        foreach (['soma_quantidade', 'soma_total_antes_imposto', 'soma_imposto', 'soma_desconto', 'soma_total'] as $k) {
            $resumo[$k] = round($resumo[$k], 4);
        }
        foreach ($plano['anomalias'] as $a) {
            $resumo['anomalias'][$a['motivo']] = ($resumo['anomalias'][$a['motivo']] ?? 0) + 1;
        }

        return $resumo;
    }

    /**
     * Grava as ocorrências `legado` de uma empresa. Só insere linhas novas.
     *
     * @return array{criadas:int, itens:int, ja_com_ocorrencia:int, anomalias:int}
     */
    public function gravar(int $businessId): array
    {
        return DB::transaction(function () use ($businessId) {
            // Serializa as execuções da mesma empresa: o plano (quem já tem ocorrência) e o
            // próximo número DV-xxxx são lidos com a empresa travada.
            DB::table('business')->where('id', $businessId)->lockForUpdate()->first();

            $plano = $this->plano($businessId);

            $criadas = 0;
            $itens = 0;
            foreach ($plano['a_criar'] as $d) {
                $itens += $this->criarOcorrenciaLegado($businessId, $d);
                $criadas++;
            }

            return [
                'criadas' => $criadas,
                'itens' => $itens,
                'ja_com_ocorrencia' => $plano['ja_com_ocorrencia'],
                'anomalias' => count($plano['anomalias']),
            ];
        });
    }

    /**
     * Garante a ocorrência `legado` da devolução de UMA venda (ADR 0465, decisão 9), para o serviço
     * de ocorrências partir sempre de "acumulado = Σ ocorrências" mesmo antes de o backfill rodar
     * na empresa. Sem `sell_return`, ou com ele já coberto, não faz nada.
     *
     * Só insere, como o backfill. Quem chama precisa estar numa transação com a linha da empresa
     * travada (`lockForUpdate`), por causa do número DV-xxxx.
     *
     * @throws \App\Exceptions\SellReturnExceedsSold quando a devolução da venda é uma anomalia
     *                                                 (por exemplo, duas `sell_return` na mesma venda)
     */
    public function garantirParaVenda(int $businessId, int $vendaId): ?DevolucaoOcorrencia
    {
        $plano = $this->plano($businessId, $vendaId);
        if ($plano['anomalias'] !== []) {
            throw new \App\Exceptions\SellReturnExceedsSold(
                'A devolução desta venda tem dados inconsistentes (' . $plano['anomalias'][0]['motivo'] . ') '
                . 'e não pode ser alterada pela tela. Fale com o suporte.'
            );
        }
        if ($plano['a_criar'] === []) {
            return null;
        }

        $this->criarOcorrenciaLegado($businessId, $plano['a_criar'][0]);

        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('acumulador_transaction_id', $plano['a_criar'][0]['sell_return_id'])
            ->first();
    }

    /**
     * Grava uma ocorrência `legado` e os itens dela. Devolve quantos itens criou.
     *
     * @param  array{
     *     sell_return_id:int, venda_id:int, data:string, created_by:int|null,
     *     total_antes_imposto:float, imposto:float, desconto_valor:float, total:float,
     *     itens:list<array{sell_line_id:int, quantidade:float, sub_unit_id:int|null, preco_unitario:float, total:float}>
     * }  $d
     */
    private function criarOcorrenciaLegado(int $businessId, array $d): int
    {
        // Sem o ScopeByBusiness: CLI sem sessão; o business_id vai explícito no where.
        $sequencial = 1 + (int) DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->max('sequencial');
        $agora = now();

        $ocorrencia = DevolucaoOcorrencia::create([
            'business_id' => $businessId,
            'area' => DevolucaoOcorrencia::AREA_VENDA,
            'sequencial' => $sequencial,
            'numero' => DevolucaoOcorrencia::formatarNumero(DevolucaoOcorrencia::AREA_VENDA, $sequencial),
            'origem_transaction_id' => $d['venda_id'],
            'acumulador_transaction_id' => $d['sell_return_id'],
            'modo' => $this->transactionUtil->vendaTemNfeDeDevolucao($businessId, $d['venda_id'])
                ? DevolucaoOcorrencia::MODO_COM_NFE
                : DevolucaoOcorrencia::MODO_SEM_NOTA,
            'estado' => DevolucaoOcorrencia::ESTADO_CONCLUIDA,
            'canal' => DevolucaoOcorrencia::CANAL_LEGADO,
            'total_antes_imposto' => $d['total_antes_imposto'],
            'imposto' => $d['imposto'],
            'desconto_valor' => $d['desconto_valor'],
            'total' => $d['total'],
            'efetivada_em' => $d['data'],
            'created_by' => $d['created_by'],
            'created_at' => $agora,
            'updated_at' => $agora,
        ]);

        foreach ($d['itens'] as $i) {
            DevolucaoOcorrenciaItem::create([
                'business_id' => $businessId,
                'ocorrencia_id' => $ocorrencia->id,
                'transaction_sell_line_id' => $i['sell_line_id'],
                'quantidade' => $i['quantidade'],
                'sub_unit_id' => $i['sub_unit_id'],
                'preco_unitario' => $i['preco_unitario'],
                'total' => $i['total'],
                'destino_tipo' => DevolucaoOcorrenciaItem::DESTINO_ESTOQUE,
                'resolucao' => DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER,
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);
        }

        return count($d['itens']);
    }

    /**
     * Confere R2 e R3 da ADR 0465, linha a linha, para uma empresa. Só lê.
     *
     *   R2: `quantity_returned` da linha = Σ quantidade dos itens (resolução `devolver`) das
     *       ocorrências efetivadas e não canceladas.
     *   R3: `final_total` do `sell_return` = Σ total das ocorrências efetivadas que o usam como
     *       acumulador. Um `sell_return` sem nenhuma ocorrência também é divergência.
     *
     * @return list<array{regra:string, venda_id:int|null, sell_line_id:int|null, sell_return_id:int|null, esperado:float, encontrado:float}>
     */
    public function verificar(int $businessId): array
    {
        $divergencias = [];

        // ── R2: linha a linha ────────────────────────────────────────────────────────────
        $somaPorLinha = [];
        DB::table('devolucao_ocorrencia_itens as i')
            ->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')
            ->where('i.business_id', $businessId)
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_VENDA)
            ->whereNotNull('o.efetivada_em')
            ->whereNull('o.cancelada_em')
            ->where('o.estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->where('i.resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER)
            ->whereNotNull('i.transaction_sell_line_id')
            ->groupBy('i.transaction_sell_line_id')
            ->select('i.transaction_sell_line_id', DB::raw('SUM(i.quantidade) as soma'))
            ->get()
            ->each(function ($r) use (&$somaPorLinha) {
                $somaPorLinha[(int) $r->transaction_sell_line_id] = (float) $r->soma;
            });

        $linhas = [];
        $consultaLinhas = fn () => DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'sell')
            ->leftJoin('transaction_sell_lines as kit', function ($j) {
                $j->on('kit.id', '=', 'l.parent_sell_line_id')->where('l.children_type', 'combo');
            })
            ->select('l.id', 'l.transaction_id', 'l.quantity_returned', 'l.quantity', 'kit.id as kit_id', 'kit.quantity as kit_quantity');

        $consultaLinhas()->where('l.quantity_returned', '>', 0)->orderBy('l.id')
            ->chunk(1000, function ($lote) use (&$linhas) {
                foreach ($lote as $l) {
                    $linhas[(int) $l->id] = $l;
                }
            });
        $faltam = array_values(array_diff(array_keys($somaPorLinha), array_keys($linhas)));
        foreach (array_chunk($faltam, 1000) as $ids) {
            foreach ($consultaLinhas()->whereIn('l.id', $ids)->get() as $l) {
                $linhas[(int) $l->id] = $l;
            }
        }
        // Item que aponta para linha que não é venda desta empresa: divergência Tier 0.
        foreach ($faltam as $id) {
            if (! array_key_exists($id, $linhas)) {
                $divergencias[] = [
                    'regra' => self::REGRA_R2,
                    'venda_id' => null,
                    'sell_line_id' => $id,
                    'sell_return_id' => null,
                    'esperado' => 0.0,
                    'encontrado' => round($somaPorLinha[$id], 4),
                ];
            }
        }

        ksort($linhas);
        foreach ($linhas as $id => $l) {
            $acumulado = round((float) $l->quantity_returned, 4);
            $soma = round($somaPorLinha[$id] ?? 0.0, 4);
            // Peça de kit não tem item próprio: volta na proporção do kit (UC-EST-21). As devoluções
            // de antes dessa regra ficaram sem mexer na peça, por isso as duas contas valem.
            $doKit = (float) $l->kit_quantity > 0.0
                ? round(($somaPorLinha[(int) $l->kit_id] ?? 0.0) * (float) $l->quantity / (float) $l->kit_quantity, 4)
                : 0.0;
            if (abs($acumulado - $soma) > self::EPSILON && abs($acumulado - $soma - $doKit) > self::EPSILON) {
                $divergencias[] = [
                    'regra' => self::REGRA_R2,
                    'venda_id' => (int) $l->transaction_id,
                    'sell_line_id' => (int) $id,
                    'sell_return_id' => null,
                    'esperado' => $acumulado,
                    'encontrado' => $soma,
                ];
            }
        }

        // ── R3: sell_return a sell_return ────────────────────────────────────────────────
        $somaPorAcumulador = [];
        DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->whereNotNull('acumulador_transaction_id')
            ->whereNotNull('efetivada_em')
            ->whereNull('cancelada_em')
            ->where('estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->groupBy('acumulador_transaction_id')
            ->select('acumulador_transaction_id', DB::raw('SUM(total) as soma'))
            ->get()
            ->each(function ($r) use (&$somaPorAcumulador) {
                $somaPorAcumulador[(int) $r->acumulador_transaction_id] = (float) $r->soma;
            });

        $vistos = [];
        DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'sell_return')
            ->select('id', 'return_parent_id', 'final_total')
            ->orderBy('id')
            ->chunk(1000, function ($lote) use (&$divergencias, &$vistos, $somaPorAcumulador) {
                foreach ($lote as $sr) {
                    $vistos[(int) $sr->id] = true;
                    $total = round((float) $sr->final_total, 4);
                    $soma = round($somaPorAcumulador[(int) $sr->id] ?? 0.0, 4);
                    if (! isset($somaPorAcumulador[(int) $sr->id]) || abs($total - $soma) > self::EPSILON) {
                        $divergencias[] = [
                            'regra' => self::REGRA_R3,
                            'venda_id' => $sr->return_parent_id !== null ? (int) $sr->return_parent_id : null,
                            'sell_line_id' => null,
                            'sell_return_id' => (int) $sr->id,
                            'esperado' => $total,
                            'encontrado' => $soma,
                        ];
                    }
                }
            });
        // Ocorrência cujo acumulador não é um sell_return desta empresa.
        foreach ($somaPorAcumulador as $id => $soma) {
            if (! array_key_exists($id, $vistos)) {
                $divergencias[] = [
                    'regra' => self::REGRA_R3,
                    'venda_id' => null,
                    'sell_line_id' => null,
                    'sell_return_id' => $id,
                    'esperado' => 0.0,
                    'encontrado' => round($soma, 4),
                ];
            }
        }

        return $divergencias;
    }

    /**
     * Lê os `sell_return` da empresa (ou só os de uma venda) e separa: os que já têm ocorrência, os que serão criados
     * (com os itens montados) e as anomalias. Só lê.
     *
     * @return array{
     *     devolucoes:int,
     *     ja_com_ocorrencia:int,
     *     a_criar:list<array{
     *         sell_return_id:int, venda_id:int, data:string, created_by:int|null,
     *         total_antes_imposto:float, imposto:float, desconto_valor:float, total:float,
     *         itens:list<array{sell_line_id:int, quantidade:float, sub_unit_id:int|null, preco_unitario:float, total:float}>
     *     }>,
     *     anomalias:list<array{sell_return_id:int,venda_id:int|null,motivo:string}>
     * }
     */
    private function plano(int $businessId, ?int $vendaId = null): array
    {
        $devolucoes = DB::table('transactions as sr')
            ->leftJoin('transactions as v', function ($j) use ($businessId) {
                $j->on('v.id', '=', 'sr.return_parent_id')
                    ->where('v.business_id', '=', $businessId)
                    ->where('v.type', '=', 'sell');
            })
            ->where('sr.business_id', $businessId)
            ->where('sr.type', 'sell_return')
            ->when($vendaId !== null, fn ($q) => $q->where('sr.return_parent_id', $vendaId))
            ->orderBy('sr.transaction_date')
            ->orderBy('sr.id')
            ->select(
                'sr.id',
                'sr.return_parent_id',
                'sr.transaction_date',
                'sr.created_by',
                'sr.total_before_tax',
                'sr.tax_amount',
                'sr.discount_type',
                'sr.discount_amount',
                'sr.final_total',
                'v.id as venda_id',
            )
            ->get();

        // Sem o ScopeByBusiness: CLI sem sessão; o business_id vai explícito no where.
        $jaComOcorrencia = array_flip(array_map('intval', DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->whereNotNull('acumulador_transaction_id')
            ->distinct()
            ->pluck('acumulador_transaction_id')
            ->all()));

        $porVenda = [];
        foreach ($devolucoes as $d) {
            if ($d->return_parent_id !== null) {
                $porVenda[(int) $d->return_parent_id] = ($porVenda[(int) $d->return_parent_id] ?? 0) + 1;
            }
        }

        $candidatas = [];
        $anomalias = [];
        $ja = 0;
        foreach ($devolucoes as $d) {
            $id = (int) $d->id;
            if (isset($jaComOcorrencia[$id])) {
                $ja++;

                continue;
            }
            $motivo = null;
            if ($d->return_parent_id === null) {
                $motivo = self::ANOMALIA_SEM_VENDA;
            } elseif ($d->venda_id === null) {
                $motivo = self::ANOMALIA_VENDA_DE_OUTRA_EMPRESA;
            } elseif (($porVenda[(int) $d->return_parent_id] ?? 0) > 1) {
                $motivo = self::ANOMALIA_VARIAS_DEVOLUCOES;
            }
            if ($motivo !== null) {
                $anomalias[] = [
                    'sell_return_id' => $id,
                    'venda_id' => $d->return_parent_id !== null ? (int) $d->return_parent_id : null,
                    'motivo' => $motivo,
                ];

                continue;
            }
            $candidatas[] = $d;
        }

        // Linhas devolvidas das vendas candidatas (unidade base, como o quantity_returned).
        $linhasPorVenda = [];
        $vendaIds = array_map(fn ($d) => (int) $d->venda_id, $candidatas);
        foreach (array_chunk($vendaIds, 1000) as $ids) {
            DB::table('transaction_sell_lines as l')
                ->join('transactions as t', 't.id', '=', 'l.transaction_id')
                ->where('t.business_id', $businessId)
                ->whereIn('l.transaction_id', $ids)
                ->where('l.quantity_returned', '>', 0)
                ->orderBy('l.id')
                ->select('l.id', 'l.transaction_id', 'l.quantity_returned', 'l.sub_unit_id', 'l.unit_price_inc_tax')
                ->get()
                ->each(function ($l) use (&$linhasPorVenda) {
                    $linhasPorVenda[(int) $l->transaction_id][] = $l;
                });
        }

        $aCriar = [];
        foreach ($candidatas as $d) {
            $itens = [];
            foreach ($linhasPorVenda[(int) $d->venda_id] ?? [] as $l) {
                $qtd = round((float) $l->quantity_returned, 4);
                $preco = round((float) $l->unit_price_inc_tax, 4);
                $itens[] = [
                    'sell_line_id' => (int) $l->id,
                    'quantidade' => $qtd,
                    'sub_unit_id' => $l->sub_unit_id !== null ? (int) $l->sub_unit_id : null,
                    'preco_unitario' => $preco,
                    // informativo: o total da ocorrência é o do sell_return, copiado abaixo
                    'total' => round($qtd * $preco, 4),
                ];
            }

            $antes = round((float) $d->total_before_tax, 4);
            $aCriar[] = [
                'sell_return_id' => (int) $d->id,
                'venda_id' => (int) $d->venda_id,
                'data' => (string) $d->transaction_date,
                'created_by' => $d->created_by !== null ? (int) $d->created_by : null,
                'total_antes_imposto' => $antes,
                'imposto' => round((float) $d->tax_amount, 4),
                'desconto_valor' => $this->descontoEmValor($d->discount_type, (float) $d->discount_amount, $antes),
                'total' => round((float) $d->final_total, 4),
                'itens' => $itens,
            ];
        }

        return [
            'devolucoes' => $devolucoes->count(),
            'ja_com_ocorrencia' => $ja,
            'a_criar' => $aCriar,
            'anomalias' => $anomalias,
        ];
    }

    /**
     * O desconto do `sell_return` em valor, pela mesma regra que o gravou
     * (ProductUtil::calculateInvoiceTotal): fixo = o próprio valor; percentual = % do total antes
     * do imposto. Sem tipo, o addSellReturn trata como fixo.
     */
    private function descontoEmValor(?string $tipo, float $valor, float $totalAntesImposto): float
    {
        if ($tipo === 'percentage') {
            return round($valor / 100 * $totalAntesImposto, 4);
        }

        return round($valor, 4);
    }
}
