<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Domain\Devolucao\Models\DevolucaoRma;
use App\Domain\Devolucao\Models\DevolucaoRmaItem;
use App\Exceptions\SellReturnExceedsSold;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * RMA — envio ao fabricante (Devolução V3.2, onda 5, 2026-12-09, decisão do Luiz "rma OK").
 *
 * O cliente devolveu; a mercadoria foi ao destino (um depósito ou Perdas). Daqui, o que tem defeito
 * do fabricante vai a ele num RMA, um por fornecedor:
 *
 *   | Passo        | Estoque                                                  | Financeiro                        |
 *   |--------------|----------------------------------------------------------|-----------------------------------|
 *   | abrir        | nada                                                     | nada                              |
 *   | enviar       | ajuste "abnormal" de saída no local do item (Perdas: nada)| nada                              |
 *   | substituído  | o ajuste do envio é desfeito: o estoque volta            | nada                              |
 *   | creditado    | fica fora                                                | título A RECEBER do fornecedor    |
 *   | recusado     | fica fora                                                | nada                              |
 *   | cancelar     | aberto: nada · enviado: o ajuste do envio é desfeito     | nada                              |
 *
 * Regras:
 *  - só item "Devolver" de ocorrência de venda efetivada e não cancelada, da empresa;
 *  - o mesmo item não passa, somando os RMAs não cancelados, do que ele tem (conferido com a
 *    empresa travada: o MySQL não tem índice único parcial);
 *  - um RMA leva itens de UM local (mais os que estavam em Perdas): o envio gera um ajuste só;
 *  - "substituído" não vale para item que estava em Perdas (a peça nova desses itens entra pela
 *    compra);
 *  - resolvido não cancela; a ocorrência com item em RMA não cancela (travarCancelamentoDaOcorrencia).
 *
 * O ajuste é o mesmo da perda da devolução (DestinoDaDevolucao::baixarAjuste) e o desfazer é o da
 * exclusão da tela de Ajuste (DestinoDaDevolucao::desfazerAjuste). O título do crédito sai pela porta
 * pública do Financeiro (CriaTituloAReceber), opcional: FQCN + class_exists, nunca `use Modules\`.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta e JOIN; a empresa vem do chamador.
 */
final class RmaDaDevolucao
{
    /** Origem do título no Financeiro: `origem_chave = devolucao_rma:{id}` (um título por RMA). */
    public const ORIGEM_TITULO = 'devolucao_rma';

    public const VALOR_MAXIMO = 99999999.99;

    private const EPS_QTD = 0.00005;

    public function __construct(private readonly DestinoDaDevolucao $destinos)
    {
    }

    // ── Abrir ────────────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<array{ocorrencia_item_id:int, quantidade:float|int|string}>  $itens  quantidade na unidade base
     */
    public function abrir(int $businessId, int $fornecedorId, array $itens, ?string $observacao, int $userId): DevolucaoRma
    {
        return DB::transaction(function () use ($businessId, $fornecedorId, $itens, $observacao, $userId) {
            $this->travarEmpresa($businessId);
            $this->fornecedor($businessId, $fornecedorId);

            // O mesmo item duas vezes no pedido soma.
            $pedido = [];
            foreach ($itens as $i) {
                $id = (int) $i['ocorrencia_item_id'];
                $quantidade = round((float) $i['quantidade'], 4);
                if ($id <= 0 || $quantidade <= 0) {
                    throw new SellReturnExceedsSold('Cada item do RMA precisa de quantidade maior que zero.');
                }
                $pedido[$id] = round(($pedido[$id] ?? 0.0) + $quantidade, 4);
            }
            if ($pedido === []) {
                throw new SellReturnExceedsSold('Escolha ao menos um item para enviar ao fabricante.');
            }

            $linhas = [];
            $locais = [];
            foreach ($pedido as $itemId => $quantidade) {
                $item = $this->itemDaOcorrencia($businessId, $itemId);
                $jaEmRma = $this->quantidadeEmRma($businessId, [$itemId])[$itemId] ?? 0.0;
                $disponivel = round((float) $item->quantidade - $jaEmRma, 4);
                if ($quantidade > $disponivel + self::EPS_QTD) {
                    throw new SellReturnExceedsSold(sprintf(
                        'O item %s da %s tem %s disponível para RMA (devolvido %s, já em outro RMA %s). Pedido: %s.',
                        $item->produto, $item->numero,
                        $this->qtd($disponivel), $this->qtd((float) $item->quantidade), $this->qtd($jaEmRma), $this->qtd($quantidade)
                    ));
                }
                $local = $item->destino_tipo === DevolucaoOcorrenciaItem::DESTINO_PERDA
                    ? null
                    : (int) ($item->destino_location_id ?? $item->venda_location_id);
                if ($local !== null) {
                    $locais[$local] = true;
                }
                $linhas[] = [
                    'business_id' => $businessId,
                    'ocorrencia_item_id' => $itemId,
                    'product_id' => (int) $item->product_id,
                    'variation_id' => (int) $item->variation_id,
                    'location_id' => $local,
                    'quantidade' => $quantidade,
                    'custo' => round((float) ($item->custo ?? 0), 4),
                ];
            }
            if (count($locais) > 1) {
                throw new SellReturnExceedsSold('Um RMA leva itens de um local só (mais os que estão em Perdas). Abra um RMA para cada local.');
            }

            $sequencial = 1 + (int) DevolucaoRma::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->max('sequencial');
            $obs = $observacao === null ? null : trim($observacao);
            $rma = DevolucaoRma::withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $businessId,
                'sequencial' => $sequencial,
                'numero' => DevolucaoRma::formatarNumero($sequencial),
                'contact_id' => $fornecedorId,
                'estado' => DevolucaoRma::ESTADO_ABERTO,
                'observacao' => $obs === '' ? null : $obs,
                'created_by' => $userId > 0 ? $userId : null,
            ]);
            foreach ($linhas as $l) {
                DevolucaoRmaItem::withoutGlobalScope(ScopeByBusiness::class)->create($l + ['rma_id' => $rma->id]);
            }

            return $rma;
        });
    }

    // ── Enviar ───────────────────────────────────────────────────────────────────────────────

    /** aberto → enviado. Os itens com local saem do estoque num ajuste "abnormal"; Perdas não mexe. */
    public function enviar(int $businessId, int $rmaId, int $userId): DevolucaoRma
    {
        return DB::transaction(function () use ($businessId, $rmaId, $userId) {
            $this->travarEmpresa($businessId);
            $rma = $this->rmaTravado($businessId, $rmaId);
            if ($rma->estado !== DevolucaoRma::ESTADO_ABERTO) {
                throw new SellReturnExceedsSold("O {$rma->numero} está {$this->rotulo($rma->estado)}: só RMA aberto é enviado.");
            }

            $porLocal = [];
            foreach ($this->itensDo($businessId, $rma) as $item) {
                if ($item->location_id === null || ! $this->destinos->controlaEstoque($businessId, (int) $item->product_id)) {
                    continue;
                }
                $porLocal[(int) $item->location_id][] = [
                    'item_id' => (int) $item->id,
                    'product_id' => (int) $item->product_id,
                    'variation_id' => (int) $item->variation_id,
                    'quantidade' => round((float) $item->quantidade, 4),
                    'custo' => round((float) $item->custo, 4),
                ];
            }
            if (count($porLocal) > 1) {
                throw new SellReturnExceedsSold("O {$rma->numero} tem itens de mais de um local. Fale com o suporte.");
            }

            $ajusteId = null;
            foreach ($porLocal as $local => $linhas) {
                $nome = $this->nomeDoFornecedor($businessId, (int) $rma->contact_id);
                $ajusteId = $this->destinos->baixarAjuste($businessId, $local, array_values($linhas), Carbon::now(), $userId, "{$rma->numero} enviado ao fabricante {$nome}");
            }

            $rma->estado = DevolucaoRma::ESTADO_ENVIADO;
            $rma->enviado_em = now();
            $rma->ajuste_transaction_id = $ajusteId;
            $rma->save();

            return $rma;
        });
    }

    // ── Resolver ─────────────────────────────────────────────────────────────────────────────

    /**
     * Resposta do fabricante a um RMA enviado: substituido | creditado | recusado.
     * Creditado exige valor maior que zero e lança o título a receber do fornecedor; o vencimento
     * (AAAA-MM-DD, hoje ou depois) é hoje quando não vem.
     */
    public function resolver(int $businessId, int $rmaId, string $resultado, ?float $valorCredito, ?string $vencimento, int $userId): DevolucaoRma
    {
        if (! in_array($resultado, DevolucaoRma::RESULTADOS, true)) {
            throw new SellReturnExceedsSold('Escolha o que o fabricante fez: substituiu, creditou ou recusou.');
        }

        return DB::transaction(function () use ($businessId, $rmaId, $resultado, $valorCredito, $vencimento, $userId) {
            $this->travarEmpresa($businessId);
            $rma = $this->rmaTravado($businessId, $rmaId);
            if ($rma->estado !== DevolucaoRma::ESTADO_ENVIADO) {
                throw new SellReturnExceedsSold("O {$rma->numero} está {$this->rotulo($rma->estado)}: só RMA enviado recebe a resposta do fabricante.");
            }

            if ($resultado === DevolucaoRma::ESTADO_SUBSTITUIDO) {
                $emPerdas = $this->itensDo($businessId, $rma)->contains(fn (DevolucaoRmaItem $i) => $i->location_id === null);
                if ($emPerdas) {
                    throw new SellReturnExceedsSold(
                        "O {$rma->numero} tem item que estava em Perdas: \"substituído\" não vale para ele, porque a peça nova desses itens entra pela compra. "
                        . 'Registre como creditado ou recusado.'
                    );
                }
                $this->desfazerEnvio($businessId, $rma, "RMA: ajuste do envio desfeito — {$rma->numero} substituído pelo fabricante.");
            }

            if ($resultado === DevolucaoRma::ESTADO_CREDITADO) {
                $valor = round((float) $valorCredito, 2);
                if ($valorCredito === null || $valor <= 0 || $valor > self::VALOR_MAXIMO) {
                    throw new SellReturnExceedsSold('Informe o valor do crédito do fabricante, maior que zero.');
                }
                $vence = $vencimento === null || trim($vencimento) === '' ? Carbon::today()->toDateString() : trim($vencimento);
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $vence) || $vence < Carbon::today()->toDateString()) {
                    throw new SellReturnExceedsSold('O vencimento do crédito tem de ser hoje ou depois.');
                }
                $rma->titulo_id = $this->lancarCredito($businessId, $rma, $valor, $vence, $userId);
                $rma->valor_credito = number_format($valor, 4, '.', '');
            }

            $rma->estado = $resultado;
            $rma->resolvido_em = now();
            $rma->save();

            return $rma;
        });
    }

    // ── Cancelar ─────────────────────────────────────────────────────────────────────────────

    /** aberto → cancelado (nada a desfazer); enviado → o ajuste do envio é desfeito e cancela. */
    public function cancelar(int $businessId, int $rmaId, string $motivo, int $userId): DevolucaoRma
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 3) {
            throw new SellReturnExceedsSold('Informe o motivo do cancelamento.');
        }

        return DB::transaction(function () use ($businessId, $rmaId, $motivo, $userId) {
            $this->travarEmpresa($businessId);
            $rma = $this->rmaTravado($businessId, $rmaId);
            if ($rma->estado === DevolucaoRma::ESTADO_CANCELADO) {
                throw new SellReturnExceedsSold("O {$rma->numero} já está cancelado.");
            }
            if (! in_array($rma->estado, [DevolucaoRma::ESTADO_ABERTO, DevolucaoRma::ESTADO_ENVIADO], true)) {
                throw new SellReturnExceedsSold("O {$rma->numero} já foi resolvido ({$this->rotulo($rma->estado)}) e não pode ser cancelado.");
            }
            if ($rma->estado === DevolucaoRma::ESTADO_ENVIADO) {
                $this->desfazerEnvio($businessId, $rma, "RMA: ajuste do envio desfeito — {$rma->numero} cancelado (usuário {$userId}).");
            }

            $rma->estado = DevolucaoRma::ESTADO_CANCELADO;
            $rma->motivo_cancelamento = mb_substr($motivo, 0, 255);
            $rma->save();

            return $rma;
        });
    }

    // ── Trava da ocorrência ──────────────────────────────────────────────────────────────────

    /**
     * A ocorrência com item num RMA não cancelado não pode ser cancelada: o cancelamento tiraria do
     * estoque de novo o que o envio ao fabricante já tirou. Chamado pelo cancelamento da ocorrência,
     * com a empresa já travada. Sem a tabela (migração não rodou), não há RMA.
     */
    public function travarCancelamentoDaOcorrencia(int $businessId, DevolucaoOcorrencia $ocorrencia): void
    {
        if (! Schema::hasTable('devolucao_rma_itens')) {
            return;
        }
        $numeros = DB::table('devolucao_rma_itens as ri')
            ->join('devolucao_rmas as r', function ($j) use ($businessId) {
                $j->on('r.id', '=', 'ri.rma_id')->where('r.business_id', '=', $businessId);
            })
            ->join('devolucao_ocorrencia_itens as i', function ($j) use ($businessId) {
                $j->on('i.id', '=', 'ri.ocorrencia_item_id')->where('i.business_id', '=', $businessId);
            })
            ->where('ri.business_id', $businessId)
            ->where('i.ocorrencia_id', $ocorrencia->id)
            ->where('r.estado', '<>', DevolucaoRma::ESTADO_CANCELADO)
            ->distinct()
            ->orderBy('r.numero')
            ->pluck('r.numero')
            ->all();
        if ($numeros !== []) {
            throw new SellReturnExceedsSold(
                "A ocorrência {$ocorrencia->numero} não pode ser cancelada: tem item no " . implode(', ', $numeros)
                . ' (envio ao fabricante). Cancele o RMA antes; RMA já resolvido não deixa cancelar a devolução.'
            );
        }
    }

    // ── Leitura (telas) ──────────────────────────────────────────────────────────────────────

    /**
     * Quanto de cada item da ocorrência já está em RMA não cancelado.
     *
     * @param  list<int>  $itemIds
     * @return array<int, float>
     */
    public function quantidadeEmRma(int $businessId, array $itemIds): array
    {
        if ($itemIds === [] || ! Schema::hasTable('devolucao_rma_itens')) {
            return [];
        }

        return DB::table('devolucao_rma_itens as ri')
            ->join('devolucao_rmas as r', function ($j) use ($businessId) {
                $j->on('r.id', '=', 'ri.rma_id')->where('r.business_id', '=', $businessId);
            })
            ->where('ri.business_id', $businessId)
            ->whereIn('ri.ocorrencia_item_id', $itemIds)
            ->where('r.estado', '<>', DevolucaoRma::ESTADO_CANCELADO)
            ->groupBy('ri.ocorrencia_item_id')
            ->select('ri.ocorrencia_item_id', DB::raw('SUM(ri.quantidade) as q'))
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->ocorrencia_item_id => round((float) $r->q, 4)])
            ->all();
    }

    /**
     * Bloco "Fabricante (RMA)" da gaveta da ocorrência: os itens "Devolver" com o que já está em RMA
     * (e em qual) e o que ainda pode ir. Null quando a tabela não existe ou não há item "Devolver".
     *
     * @return array{itens: list<array<string, mixed>>, pode_abrir: bool}|null
     */
    public function daOcorrencia(int $businessId, DevolucaoOcorrencia $ocorrencia): ?array
    {
        if (! Schema::hasTable('devolucao_rmas')) {
            return null;
        }
        $itens = DB::table('devolucao_ocorrencia_itens as i')
            ->join('transaction_sell_lines as l', 'l.id', '=', 'i.transaction_sell_line_id')
            ->join('transactions as v', function ($j) use ($businessId) {
                $j->on('v.id', '=', 'l.transaction_id')->where('v.business_id', '=', $businessId);
            })
            ->join('products as p', function ($j) use ($businessId) {
                $j->on('p.id', '=', 'l.product_id')->where('p.business_id', '=', $businessId);
            })
            ->leftJoin('variations as va', 'va.id', '=', 'l.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('business_locations as dl', function ($j) use ($businessId) {
                $j->on('dl.id', '=', 'i.destino_location_id')->where('dl.business_id', '=', $businessId);
            })
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $ocorrencia->id)
            ->where('i.resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER)
            ->orderBy('i.id')
            ->get(['i.id', 'i.quantidade', 'i.destino_tipo', 'p.name as produto', 'p.type as produto_tipo', 'va.name as variacao', 'u.short_name as unidade', 'dl.name as local'])
            ->all();
        if ($itens === []) {
            return null;
        }

        $ids = array_map(fn ($i) => (int) $i->id, $itens);
        $emRma = $this->quantidadeEmRma($businessId, $ids);
        $rmasPorItem = [];
        DB::table('devolucao_rma_itens as ri')
            ->join('devolucao_rmas as r', function ($j) use ($businessId) {
                $j->on('r.id', '=', 'ri.rma_id')->where('r.business_id', '=', $businessId);
            })
            ->where('ri.business_id', $businessId)
            ->whereIn('ri.ocorrencia_item_id', $ids)
            ->orderBy('r.id')
            ->get(['ri.ocorrencia_item_id', 'ri.quantidade', 'r.id', 'r.numero', 'r.estado'])
            ->each(function ($r) use (&$rmasPorItem) {
                $rmasPorItem[(int) $r->ocorrencia_item_id][] = [
                    'id' => (int) $r->id,
                    'numero' => (string) $r->numero,
                    'estado' => (string) $r->estado,
                    'rotulo' => DevolucaoRma::ESTADOS[$r->estado] ?? (string) $r->estado,
                    'quantidade' => round((float) $r->quantidade, 4),
                ];
            });

        $efetivada = $ocorrencia->contaNoAcumulado();
        $lista = [];
        foreach ($itens as $i) {
            $id = (int) $i->id;
            $ja = $emRma[$id] ?? 0.0;
            $lista[] = [
                'id' => $id,
                'produto' => $i->produto_tipo === 'variable' && $i->variacao ? "{$i->produto} - {$i->variacao}" : (string) $i->produto,
                'unidade' => (string) ($i->unidade ?? ''),
                'onde' => $i->destino_tipo === DevolucaoOcorrenciaItem::DESTINO_PERDA ? 'Perdas' : (string) ($i->local ?? '—'),
                'quantidade' => round((float) $i->quantidade, 4),
                'em_rma' => $ja,
                'disponivel' => $efetivada ? max(0.0, round((float) $i->quantidade - $ja, 4)) : 0.0,
                'rmas' => $rmasPorItem[$id] ?? [],
            ];
        }

        return [
            'itens' => $lista,
            'pode_abrir' => $efetivada && array_sum(array_column($lista, 'disponivel')) > self::EPS_QTD,
        ];
    }

    /**
     * Fornecedores da empresa (supplier | both), para o select do RMA.
     *
     * @return list<array{id:int, nome:string}>
     */
    public function fornecedores(int $businessId): array
    {
        return array_values(DB::table('contacts')
            ->where('business_id', $businessId)
            ->whereIn('type', ['supplier', 'both'])
            ->whereNull('deleted_at')
            ->orderByRaw("COALESCE(NULLIF(supplier_business_name, ''), name)")
            ->limit(500)
            ->get(['id', 'name', 'supplier_business_name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) ($c->supplier_business_name ?: $c->name)])
            ->all());
    }

    // ── Peças internas ───────────────────────────────────────────────────────────────────────

    /** Trava a empresa: numeração e conferência do "já em RMA" sem corrida (como as ocorrências). */
    private function travarEmpresa(int $businessId): void
    {
        if (DB::table('business')->where('id', $businessId)->lockForUpdate()->first() === null) {
            throw new SellReturnExceedsSold('Empresa não encontrada.');
        }
    }

    private function rmaTravado(int $businessId, int $rmaId): DevolucaoRma
    {
        $rma = DevolucaoRma::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->lockForUpdate()
            ->find($rmaId);
        if ($rma === null) {
            throw new SellReturnExceedsSold('RMA não encontrado nesta empresa.');
        }

        return $rma;
    }

    /** @return Collection<int, DevolucaoRmaItem> */
    private function itensDo(int $businessId, DevolucaoRma $rma): Collection
    {
        return DevolucaoRmaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('rma_id', $rma->id)
            ->orderBy('id')
            ->get();
    }

    /** O fornecedor tem de ser contato desta empresa, do tipo fornecedor (ou os dois). */
    private function fornecedor(int $businessId, int $fornecedorId): object
    {
        $contato = DB::table('contacts')
            ->where('business_id', $businessId)
            ->where('id', $fornecedorId)
            ->whereIn('type', ['supplier', 'both'])
            ->whereNull('deleted_at')
            ->first(['id', 'name', 'supplier_business_name']);
        if ($contato === null) {
            throw new SellReturnExceedsSold('Escolha um fornecedor desta empresa.');
        }

        return $contato;
    }

    private function nomeDoFornecedor(int $businessId, int $fornecedorId): string
    {
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $fornecedorId)->first(['name', 'supplier_business_name']);

        return $c === null ? 'Fornecedor' : (string) ($c->supplier_business_name ?: $c->name);
    }

    /**
     * O item da ocorrência, travado, com a linha da venda, o produto, o custo de compra e a ocorrência.
     * Recusa o que não é desta empresa, não é "Devolver" ou não foi efetivado.
     */
    private function itemDaOcorrencia(int $businessId, int $itemId): object
    {
        // Trava a linha do item (a empresa já está travada; isto protege a leitura da quantidade).
        $travado = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->lockForUpdate()
            ->find($itemId);
        if ($travado === null) {
            throw new SellReturnExceedsSold('Item da devolução não encontrado nesta empresa.');
        }

        $item = DB::table('devolucao_ocorrencia_itens as i')
            ->join('devolucao_ocorrencias as o', function ($j) use ($businessId) {
                $j->on('o.id', '=', 'i.ocorrencia_id')->where('o.business_id', '=', $businessId);
            })
            ->join('transaction_sell_lines as l', 'l.id', '=', 'i.transaction_sell_line_id')
            ->join('transactions as v', function ($j) use ($businessId) {
                $j->on('v.id', '=', 'l.transaction_id')->where('v.business_id', '=', $businessId);
            })
            ->join('products as p', function ($j) use ($businessId) {
                $j->on('p.id', '=', 'l.product_id')->where('p.business_id', '=', $businessId);
            })
            ->join('variations as va', function ($j) {
                $j->on('va.id', '=', 'l.variation_id')->on('va.product_id', '=', 'p.id');
            })
            ->where('i.business_id', $businessId)
            ->where('i.id', $itemId)
            ->first([
                'i.id', 'i.quantidade', 'i.resolucao', 'i.destino_tipo', 'i.destino_location_id',
                'o.numero', 'o.area', 'o.estado', 'o.efetivada_em', 'o.cancelada_em',
                'v.location_id as venda_location_id', 'l.product_id', 'l.variation_id',
                'p.name as produto', 'va.default_purchase_price as custo',
            ]);
        if ($item === null) {
            throw new SellReturnExceedsSold('Item da devolução não encontrado nesta empresa.');
        }
        if ($item->area !== DevolucaoOcorrencia::AREA_VENDA) {
            throw new SellReturnExceedsSold("O RMA leva itens de devolução de venda; a {$item->numero} não é.");
        }
        if ($item->estado === DevolucaoOcorrencia::ESTADO_CANCELADA || $item->cancelada_em !== null) {
            throw new SellReturnExceedsSold("A ocorrência {$item->numero} está cancelada: o item dela não vai ao fabricante.");
        }
        if ($item->efetivada_em === null) {
            throw new SellReturnExceedsSold("A ocorrência {$item->numero} ainda não recebeu a mercadoria: só item recebido vai ao fabricante.");
        }
        if (($item->resolucao ?? DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER) !== DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER) {
            throw new SellReturnExceedsSold("Só item \"Devolver\" vai ao fabricante: {$item->produto} da {$item->numero} não voltou à loja.");
        }

        return $item;
    }

    /** Desfaz o ajuste do envio, se houver (itens só em Perdas não geram ajuste). */
    private function desfazerEnvio(int $businessId, DevolucaoRma $rma, string $registro): void
    {
        if ($rma->ajuste_transaction_id === null) {
            return;
        }
        $ajuste = Transaction::where('business_id', $businessId)
            ->where('type', 'stock_adjustment')
            ->lockForUpdate()
            ->find((int) $rma->ajuste_transaction_id);
        if ($ajuste === null) {
            // Excluído pela tela de Ajuste: a exclusão de lá já devolveu o estoque. Nada a desfazer.
            Log::warning('RMA: ajuste do envio já excluído fora do RMA.', [
                'business_id' => $businessId, 'rma_id' => $rma->id, 'ajuste_id' => (int) $rma->ajuste_transaction_id,
            ]);
        } else {
            $this->destinos->desfazerAjuste($businessId, $ajuste, $registro);
        }
        $rma->ajuste_transaction_id = null;
    }

    /** Título A RECEBER do fornecedor no Financeiro (opcional). Devolve o id do título. */
    private function lancarCredito(int $businessId, DevolucaoRma $rma, float $valor, string $vencimento, int $userId): int
    {
        if (! interface_exists(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)
            || ! class_exists(\Modules\Financeiro\Dto\NovoTituloAReceber::class)
            || ! app()->bound(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)
            || ! Schema::hasTable('fin_titulos')) {
            throw new SellReturnExceedsSold('O crédito do fabricante vira um título a receber no Financeiro, e o módulo Financeiro não está ativo. Registre como recusado ou fale com o suporte.');
        }
        $descricao = "Crédito do {$rma->numero} (fabricante)";
        try {
            $titulo = app(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)->criarAReceber(new \Modules\Financeiro\Dto\NovoTituloAReceber(
                businessId: $businessId,
                contatoId: (int) $rma->contact_id,
                valor: number_format($valor, 2, '.', ''),
                vencimento: $vencimento,
                descricao: $descricao,
                origemTipo: self::ORIGEM_TITULO,
                origemId: (int) $rma->id,
                criadoPor: $userId > 0 ? $userId : null,
                observacoes: "{$descricao}: valor a receber do fornecedor pelo envio ao fabricante",
                metadata: ['descricao' => $descricao, 'devolucao_rma_id' => (int) $rma->id],
            ));
        } catch (\InvalidArgumentException | \DomainException $e) {
            throw new SellReturnExceedsSold("O crédito do {$rma->numero} não foi lançado no Financeiro: " . lcfirst($e->getMessage()));
        }

        return (int) $titulo->id;
    }

    private function rotulo(string $estado): string
    {
        return mb_strtolower(DevolucaoRma::ESTADOS[$estado] ?? $estado);
    }

    private function qtd(float $q): string
    {
        return rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',');
    }
}
