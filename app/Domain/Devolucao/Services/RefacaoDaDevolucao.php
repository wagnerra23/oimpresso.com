<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Exceptions\SellReturnExceedsSold;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refação da devolução de venda (Devolução V3.2, onda 4; decisão 3 do Luiz em 2026-12-08).
 *
 * Os itens "Refazer" de uma ocorrência efetivada viram:
 *  - uma OS de retrabalho por item, na Produção (`Modules\Producao\Services\OsDeRetrabalho`),
 *    ligada à venda original, marcada garantia ou cobrável e com o motivo da refação;
 *  - na refação COBRÁVEL, também uma venda nova em RASCUNHO para o mesmo cliente e local, com os
 *    itens refeitos ao preço da venda original. Rascunho não mexe em estoque nem cria conta a
 *    receber: o vendedor revisa e finaliza, e aí a venda segue o caminho de sempre.
 *
 * A refação não tira valor da venda original nem mexe no estoque agora: os insumos baixam quando a
 * OS produzir. Na garantia o custo da OS é perda de qualidade (`retrabalho_tipo = garantia`).
 *
 * Refazer pelo módulo do setor (2026-12-09, comparação por setor): quando a venda veio de uma OS da
 * Oficina (`service_orders.transaction_id`) ou do Reparo (`transactions.repair_job_sheet_id`), a
 * refação abre UMA OS nova no próprio módulo, ligada à original (`garantia_de_id`), com todos os
 * itens a refazer — e não OS da Produção. Na refação cobrável, a própria OS nova é cobrada pelo
 * caminho do módulo: não nasce a venda em rascunho. A ocorrência guarda `refacao_os_modulo` e
 * `refacao_os_id`.
 *
 * Idempotente: `abrir` só cria o que falta (item sem `ordem_id`, ocorrência sem `refacao_venda_id`).
 * Cancelar a ocorrência desfaz: cancela a OS que ainda não foi liberada e exclui a venda que ainda
 * é rascunho; depois disso, recusa.
 *
 * Tier 0 (ADR 0093): tudo pelo `$businessId` recebido, sem depender da sessão.
 */
final class RefacaoDaDevolucao
{
    public function __construct(private readonly TransactionUtil $transactionUtil)
    {
    }

    /** Serviço de OS de garantia de cada módulo de setor (mesmo contrato: daVenda, abrir, cancelar, situacao). */
    public const MODULOS_SETOR = [
        'oficina' => \Modules\OficinaAuto\Services\OsDeGarantiaDaDevolucao::class,
        'reparo' => \Modules\Repair\Services\OsDeGarantiaDaDevolucao::class,
    ];

    /** A Produção está instalada com a OS de retrabalho (migração da onda 4)? */
    public function disponivel(): bool
    {
        return class_exists(\Modules\Producao\Services\OsDeRetrabalho::class)
            && Schema::hasTable('pcp_ordens')
            && Schema::hasColumn('pcp_ordens', 'devolucao_item_id');
    }

    /**
     * Abre a OS de cada item "refazer" (e a venda nova da refação cobrável). Só ocorrência efetivada
     * e não cancelada.
     *
     * @return array{ordens: list<int>, venda_id: ?int, os_setor?: array{modulo:string, id:int}}
     */
    public function abrir(int $businessId, int $ocorrenciaId, int $userId): array
    {
        return DB::transaction(function () use ($businessId, $ocorrenciaId, $userId) {
            $ocorrencia = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('area', DevolucaoOcorrencia::AREA_VENDA)
                ->lockForUpdate()
                ->findOrFail($ocorrenciaId);
            if ($ocorrencia->efetivada_em === null || $ocorrencia->cancelada_em !== null) {
                throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} não está efetivada: a OS de retrabalho nasce depois.");
            }
            $itens = $this->itensARefazer($businessId, (int) $ocorrencia->id);
            if ($itens->isEmpty()) {
                return ['ordens' => [], 'venda_id' => null];
            }

            $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')
                ->findOrFail((int) $ocorrencia->origem_transaction_id);
            $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)
                ->whereIn('id', $itens->pluck('transaction_sell_line_id'))->get()->keyBy('id');

            $setor = $this->setorDaVenda($businessId, (int) $venda->id);
            if ($setor !== null) {
                return $this->abrirNoSetor($businessId, $ocorrencia, $setor, $itens, $linhas, $userId);
            }

            if (! $this->disponivel()) {
                throw new SellReturnExceedsSold('A refação abre uma OS na Produção, e o módulo Produção não está disponível.');
            }
            $os = app(\Modules\Producao\Services\OsDeRetrabalho::class);

            $ordens = [];
            foreach ($itens as $item) {
                $linha = $linhas->get((int) $item->transaction_sell_line_id);
                if ($linha === null) {
                    throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} aponta para uma linha que não é desta venda.");
                }
                $ordem = $os->abrir($businessId, [
                    'devolucao_item_id' => (int) $item->id,
                    'transaction_id' => (int) $venda->id,
                    'transaction_sell_line_id' => (int) $linha->id,
                    'product_id' => (int) $linha->product_id,
                    'variation_id' => $linha->variation_id === null ? null : (int) $linha->variation_id,
                    'quantidade' => (float) $item->quantidade,
                    'tipo' => (string) $ocorrencia->refacao_tipo,
                    'motivo' => $ocorrencia->refacao_motivo,
                    'created_by' => $userId > 0 ? $userId : (int) ($ocorrencia->created_by ?? 0),
                ]);
                if ((int) $item->ordem_id !== (int) $ordem->id) {
                    $item->ordem_id = (int) $ordem->id;
                    $item->save();
                }
                $ordens[] = (int) $ordem->id;
            }

            if ($ocorrencia->refacao_tipo === DevolucaoOcorrencia::REFACAO_COBRAVEL && $ocorrencia->refacao_venda_id === null) {
                $ocorrencia->refacao_venda_id = $this->vendaEmRascunho($businessId, $venda, $ocorrencia, $itens, $linhas, $userId);
                $ocorrencia->save();
            }

            return ['ordens' => $ordens, 'venda_id' => $ocorrencia->refacao_venda_id === null ? null : (int) $ocorrencia->refacao_venda_id];
        });
    }

    /**
     * Desfaz a refação para cancelar a ocorrência (chamado dentro da transação do cancelamento).
     * Recusa se a OS já foi liberada ou se a venda nova já foi finalizada.
     */
    public function desfazer(int $businessId, DevolucaoOcorrencia $ocorrencia): void
    {
        if ($ocorrencia->refacao_os_id !== null && $ocorrencia->refacao_os_modulo !== null) {
            $servico = $this->servicoDoSetor((string) $ocorrencia->refacao_os_modulo);
            if ($servico !== null) {
                try {
                    $servico->cancelar($businessId, (int) $ocorrencia->refacao_os_id);
                } catch (\RuntimeException|\DomainException $e) {
                    throw new SellReturnExceedsSold($e->getMessage());
                }
            }
        }

        $ordens = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrencia->id)
            ->where('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_REFAZER)
            ->whereNotNull('ordem_id')
            ->pluck('ordem_id');
        if ($ordens->isNotEmpty() && class_exists(\Modules\Producao\Services\OsDeRetrabalho::class)) {
            $os = app(\Modules\Producao\Services\OsDeRetrabalho::class);
            foreach ($ordens as $ordemId) {
                try {
                    $os->cancelar($businessId, (int) $ordemId);
                } catch (\RuntimeException $e) {
                    throw new SellReturnExceedsSold($e->getMessage());
                }
            }
        }

        if ($ocorrencia->refacao_venda_id === null) {
            return;
        }
        $nova = Transaction::where('business_id', $businessId)->where('type', 'sell')->find((int) $ocorrencia->refacao_venda_id);
        if ($nova === null) {
            return;
        }
        if ($nova->status !== 'draft') {
            throw new SellReturnExceedsSold(
                "A venda da refação {$nova->invoice_no} já foi finalizada: cancele-a em Vendas antes de cancelar a ocorrência {$ocorrencia->numero}."
            );
        }
        // Rascunho não tem estoque, pagamento nem título: sai com as linhas.
        DB::table('transaction_sell_lines')->where('transaction_id', $nova->id)->delete();
        $this->transactionUtil->activityLog($nova, 'deleted');
        $nova->delete();
        $ocorrencia->refacao_venda_id = null;
    }

    /**
     * Resumo da refação para a gaveta: tipo, motivo, uma OS por item e a venda nova.
     *
     * @return array{tipo:?string, motivo:?string, ordens:list<array{item_id:int, ordem_id:?int, situacao:?string, quantidade:float}>, venda:?array{id:int, numero:string, status:string, total:float}, pendente:bool}|null
     */
    public function resumo(int $businessId, DevolucaoOcorrencia $ocorrencia): ?array
    {
        $itens = $this->itensARefazer($businessId, (int) $ocorrencia->id);
        if ($itens->isEmpty()) {
            return null;
        }
        $situacoes = [];
        if ($this->disponivel()) {
            $situacoes = app(\Modules\Producao\Services\OsDeRetrabalho::class)
                ->situacaoDosItens($businessId, $itens->pluck('id')->map(fn ($id) => (int) $id)->all());
        }
        $ordens = $itens->map(fn (DevolucaoOcorrenciaItem $i) => [
            'item_id' => (int) $i->id,
            'ordem_id' => $i->ordem_id === null ? null : (int) $i->ordem_id,
            'situacao' => $situacoes[(int) $i->id]['situacao'] ?? null,
            'quantidade' => round((float) $i->quantidade, 4),
        ])->values()->all();

        $venda = null;
        if ($ocorrencia->refacao_venda_id !== null) {
            $t = Transaction::where('business_id', $businessId)->find((int) $ocorrencia->refacao_venda_id);
            if ($t !== null) {
                $venda = ['id' => (int) $t->id, 'numero' => (string) $t->invoice_no, 'status' => (string) $t->status, 'total' => round((float) $t->final_total, 2)];
            }
        }
        $efetivada = $ocorrencia->efetivada_em !== null && $ocorrencia->cancelada_em === null;

        // Refação pelo módulo do setor: uma OS só (da Oficina ou do Reparo), cobrada pelo módulo.
        $modulo = $ocorrencia->refacao_os_modulo;
        $osSetor = null;
        if ($modulo !== null && $ocorrencia->refacao_os_id !== null) {
            $situacao = $this->servicoDoSetor((string) $modulo)?->situacao($businessId, (int) $ocorrencia->refacao_os_id);
            $osSetor = ['modulo' => (string) $modulo, 'rotulo' => self::rotuloDoSetor((string) $modulo)]
                + ($situacao ?? ['id' => (int) $ocorrencia->refacao_os_id, 'numero' => '#'.(int) $ocorrencia->refacao_os_id, 'situacao' => '', 'url' => null]);
        }
        if ($osSetor !== null) {
            $faltaOs = false;
            $faltaVenda = false;
        } else {
            $faltaOs = collect($ordens)->contains(fn ($o) => $o['ordem_id'] === null);
            $faltaVenda = $ocorrencia->refacao_tipo === DevolucaoOcorrencia::REFACAO_COBRAVEL && $venda === null;
        }

        return [
            'tipo' => $ocorrencia->refacao_tipo,
            'motivo' => $ocorrencia->refacao_motivo,
            'ordens' => $osSetor !== null ? [] : $ordens,
            'venda' => $venda,
            'os_setor' => $osSetor,
            'pendente' => $efetivada && ($faltaOs || $faltaVenda),
        ];
    }

    /**
     * O módulo do setor de onde a venda veio (Oficina ou Reparo), com a OS de origem. Nulo = a
     * refação vai para a Produção. Só módulo instalado e com a migração da onda 4.
     *
     * @return array{modulo:string, origem_id:int, servico:object}|null
     */
    public function setorDaVenda(int $businessId, int $transactionId): ?array
    {
        foreach (array_keys(self::MODULOS_SETOR) as $modulo) {
            $servico = $this->servicoDoSetor($modulo);
            if ($servico === null) {
                continue;
            }
            $origem = $servico->daVenda($businessId, $transactionId);
            if ($origem !== null) {
                return ['modulo' => $modulo, 'origem_id' => (int) $origem, 'servico' => $servico];
            }
        }

        return null;
    }

    /**
     * Para a tela de registrar: a refação está ligada para esta venda, e por qual setor.
     *
     * @return array{disponivel: bool, setor: ?string}
     */
    public function situacaoDaVenda(int $businessId, int $transactionId): array
    {
        $setor = $this->setorDaVenda($businessId, $transactionId);

        return [
            'disponivel' => $setor !== null || $this->disponivel(),
            'setor' => $setor === null ? null : self::rotuloDoSetor($setor['modulo']),
        ];
    }

    public static function rotuloDoSetor(string $modulo): string
    {
        return match ($modulo) {
            'oficina' => 'Oficina',
            'reparo' => 'Assistência técnica',
            default => $modulo,
        };
    }

    private function servicoDoSetor(string $modulo): ?object
    {
        $classe = self::MODULOS_SETOR[$modulo] ?? null;
        if ($classe === null || ! class_exists($classe)) {
            return null;
        }
        $servico = app($classe);

        return $servico->disponivel() ? $servico : null;
    }

    /**
     * Abre a OS de garantia no módulo do setor, uma por ocorrência, com todos os itens a refazer.
     * Idempotente: com `refacao_os_id` gravado, não abre outra.
     *
     * @param  array{modulo:string, origem_id:int, servico:object}  $setor
     * @param  \Illuminate\Database\Eloquent\Collection<int, DevolucaoOcorrenciaItem>  $itens
     * @param  \Illuminate\Support\Collection<int|string, \stdClass>  $linhas
     * @return array{ordens: list<int>, venda_id: ?int, os_setor: array{modulo:string, id:int}}
     */
    private function abrirNoSetor(int $businessId, DevolucaoOcorrencia $ocorrencia, array $setor, $itens, $linhas, int $userId): array
    {
        if ($ocorrencia->refacao_os_id === null) {
            $nomes = DB::table('products')->where('business_id', $businessId)
                ->whereIn('id', $linhas->pluck('product_id'))->pluck('name', 'id');
            $pedidoItens = [];
            foreach ($itens as $item) {
                $linha = $linhas->get((int) $item->transaction_sell_line_id);
                if ($linha === null) {
                    throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} aponta para uma linha que não é desta venda.");
                }
                $pedidoItens[] = [
                    'product_id' => (int) $linha->product_id,
                    'variation_id' => $linha->variation_id === null ? null : (int) $linha->variation_id,
                    'quantidade' => round((float) $item->quantidade, 4),
                    'descricao' => (string) ($nomes[(int) $linha->product_id] ?? 'Item da venda'),
                ];
            }
            try {
                $osId = $setor['servico']->abrir($businessId, [
                    'ocorrencia_id' => (int) $ocorrencia->id,
                    'ocorrencia_numero' => (string) $ocorrencia->numero,
                    'origem_id' => $setor['origem_id'],
                    'tipo' => (string) $ocorrencia->refacao_tipo,
                    'motivo' => $ocorrencia->refacao_motivo,
                    'itens' => $pedidoItens,
                    'created_by' => $userId > 0 ? $userId : (int) ($ocorrencia->created_by ?? 0),
                ]);
            } catch (\RuntimeException|\DomainException $e) {
                throw new SellReturnExceedsSold($e->getMessage());
            }
            $ocorrencia->refacao_os_modulo = $setor['modulo'];
            $ocorrencia->refacao_os_id = (int) $osId;
            $ocorrencia->save();
        }

        return [
            'ordens' => [],
            'venda_id' => null,
            'os_setor' => ['modulo' => (string) $ocorrencia->refacao_os_modulo, 'id' => (int) $ocorrencia->refacao_os_id],
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, DevolucaoOcorrenciaItem> */
    private function itensARefazer(int $businessId, int $ocorrenciaId)
    {
        return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->where('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_REFAZER)
            ->whereNotNull('transaction_sell_line_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * A venda nova da refação cobrável, em RASCUNHO: mesmo cliente e local, uma linha por produto
     * (o núcleo não aceita o mesmo produto duas vezes numa venda), quantidade na unidade base e o
     * preço da linha da venda original. Sem pagamento: `payment_status` fica nulo e o Financeiro não
     * cria título (TituloAutoService só cria para `due`/`partial`).
     *
     * REGRA MESTRE: total = Σ quantidade × preço da linha original, em centavos; o `final_total` É
     * essa soma (sem desconto nem frete).
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, DevolucaoOcorrenciaItem>  $itens
     * @param  \Illuminate\Support\Collection<int|string, \stdClass>  $linhas
     */
    private function vendaEmRascunho(int $businessId, Transaction $venda, DevolucaoOcorrencia $ocorrencia, $itens, $linhas, int $userId): int
    {
        $porProduto = [];
        foreach ($itens as $item) {
            $linha = $linhas->get((int) $item->transaction_sell_line_id);
            $chave = (int) $linha->product_id . ':' . (int) $linha->variation_id;
            $qtd = round((float) $item->quantidade, 4);
            $centavos = (int) round($qtd * (float) $linha->unit_price_inc_tax * 100);
            $porProduto[$chave] ??= ['linha' => $linha, 'quantidade' => 0.0, 'centavos' => 0];
            $porProduto[$chave]['quantidade'] = round($porProduto[$chave]['quantidade'] + $qtd, 4);
            $porProduto[$chave]['centavos'] += $centavos;
        }

        $linhasNovas = [];
        $soma = 0;
        foreach ($porProduto as $p) {
            $l = $p['linha'];
            $unitario = round($p['centavos'] / 100 / $p['quantidade'], 4);
            $soma += $p['centavos'];
            $proporcao = (float) $l->unit_price_inc_tax > 0 ? $unitario / (float) $l->unit_price_inc_tax : 1.0;
            $linhasNovas[] = [
                'product_id' => (int) $l->product_id,
                'variation_id' => (int) $l->variation_id,
                'quantity' => $p['quantidade'],
                'unit_price' => round((float) $l->unit_price * $proporcao, 4),
                'unit_price_inc_tax' => $unitario,
                'item_tax' => round((float) $l->item_tax * $proporcao, 4),
                'tax_id' => $l->tax_id,
                'sell_line_note' => "Refação da devolução {$ocorrencia->numero}",
            ];
        }
        $total = $soma / 100;
        if (empty($venda->contact_id) || ! DB::table('contacts')->where('business_id', $businessId)->where('id', (int) $venda->contact_id)->exists()) {
            throw new SellReturnExceedsSold('A refação cobrável vira uma venda para o cliente, e esta venda não tem cliente: escolha garantia ou cadastre o cliente na venda.');
        }

        $nova = $this->transactionUtil->createSellTransaction($businessId, [
            'location_id' => (int) $venda->location_id,
            'status' => 'draft',
            'contact_id' => (int) $venda->contact_id,
            'customer_group_id' => $venda->customer_group_id,
            'transaction_date' => now()->format('Y-m-d H:i:s'),
            'final_total' => $total,
            'discount_type' => 'fixed',
            'discount_amount' => 0,
            'source' => 'devolucao_refacao',
            'staff_note' => "Refação cobrável da devolução {$ocorrencia->numero} (venda {$venda->invoice_no}) · {$ocorrencia->refacao_motivo}",
            'is_direct_sale' => 1,
        ], ['total_before_tax' => $total, 'tax' => 0], $userId > 0 ? $userId : (int) $venda->created_by, false);

        $this->transactionUtil->createOrUpdateSellLines($nova, $linhasNovas, (int) $venda->location_id, false, null, [], false);

        return (int) $nova->id;
    }
}
