<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Business;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Events\TransactionPaymentDeleted;
use App\Exceptions\SellReturnExceedsSold;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Serviço das ocorrências de devolução de VENDA (ADR 0465, onda 1, passo 2).
 *
 * Uma venda aceita várias devoluções parciais (ocorrências). O acumulado continua onde sempre
 * esteve, para relatórios, API, Financeiro e NF-e lerem uma devolução por venda:
 *
 *   R1  saldo do item = vendido − já devolvido (quantity_returned) − reservado pelas ocorrências
 *       confirmadas que ainda esperam o recebimento. Conferido com as linhas da venda travadas.
 *   R2  quantity_returned = Σ itens das ocorrências efetivadas e não canceladas. Só muda ao
 *       efetivar (+) ou cancelar (−), por diferença, com as mesmas funções de estoque de sempre.
 *   R3  sell_return da venda = Σ totais das ocorrências efetivadas. Criado na primeira efetivação,
 *       recalculado a cada efetivação ou cancelamento e excluído quando a soma zera.
 *   R4  ocorrência efetivada não se apaga: é cancelada, e o cancelamento desfaz o que ela fez.
 *       Com NF-e de devolução valendo para a venda, o cancelamento é recusado (trava da onda 0).
 *
 * ESTE é o único lugar que escreve no acumulado da devolução de venda. Os caminhos antigos
 * (tela atual, Blade e API do Connector, via TransactionUtil::addSellReturn; exclusão pela
 * SellReturnController@destroy) entram pelos adaptadores `registrarTotalPorLinha` e
 * `excluirDevolucao`.
 *
 * Destino do item (passo 2b, ADR 0465 decisão 6): a mercadoria sempre entra no local da venda e,
 * se o destino for outro local ou perdas, DestinoDaDevolucao a leva até lá (transferência ou ajuste
 * de perda) na efetivação e desfaz isso no cancelamento.
 *
 * Tier 0 (ADR 0093): todo acesso filtra `business_id` explicitamente. Os models das ocorrências
 * são lidos sem o ScopeByBusiness (o serviço roda também na API e em jobs, sem sessão), sempre com
 * o `where('business_id')` à mão. A venda é conferida contra a empresa antes de qualquer escrita.
 *
 * Concorrência: toda escrita trava a linha da empresa (número DV-xxxx) e, em seguida, as linhas da
 * venda. A ordem é sempre essa, para duas devoluções ao mesmo tempo não se cruzarem.
 */
final class OcorrenciaDevolucaoVenda
{
    /** Tolerância de quantidade (unidade base, 4 casas). */
    private const EPS_QTD = 0.00001;

    /** Tolerância de valor (meio centavo). */
    private const EPS_VALOR = 0.005;

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ProductUtil $productUtil,
        private readonly BackfillOcorrenciasLegado $legado,
        private readonly DestinoDaDevolucao $destinos,
        private readonly FinanceiroDaDevolucao $financeiro,
    ) {
    }

    // ── Ciclo de vida da ocorrência ──────────────────────────────────────────────────────────

    /**
     * Cria uma ocorrência em rascunho. Não mexe em estoque, valor nem Financeiro, e não reserva
     * saldo (o saldo é conferido ao confirmar).
     *
     * @param  list<array{sell_line_id:int, quantidade:float|int|string, motivo?:string|null, destino_tipo?:string|null, destino_location_id?:int|null}>  $itens
     *         `quantidade` na unidade da LINHA (a sub-unidade, quando a venda usou uma), como a tela mostra
     * @param  array{desconto_tipo?:string|null, desconto_valor?:float|int|string|null, motivo_geral?:string|null, canal?:string|null, created_by?:int|null}  $opcoes
     */
    public function criarRascunho(int $businessId, int $vendaId, array $itens, array $opcoes = []): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $vendaId, $itens, $opcoes) {
            $this->travarEmpresa($businessId);
            $venda = $this->venda($businessId, $vendaId);
            $this->legado->garantirParaVenda($businessId, $vendaId);
            $linhas = $this->linhasDaVenda($businessId, $vendaId);
            $montagem = $this->montarRascunho($businessId, $venda, $linhas, $itens, $opcoes);

            $ocorrencia = $this->novaOcorrencia($businessId, $venda, [
                'estado' => DevolucaoOcorrencia::ESTADO_RASCUNHO,
                'canal' => (string) ($opcoes['canal'] ?? DevolucaoOcorrencia::CANAL_TELA),
                'motivo_geral' => $opcoes['motivo_geral'] ?? null,
                'created_by' => $opcoes['created_by'] ?? null,
            ] + $montagem['totais']);

            $this->gravarItensDoRascunho($businessId, $ocorrencia, $montagem['itens']);

            return $this->comItens($businessId, $ocorrencia);
        });
    }

    /**
     * Troca os itens e os totais de um rascunho, mantendo o número (DV-xxxx). Como o rascunho, não
     * mexe em estoque, valor nem Financeiro e não reserva saldo (onda 1, passo 3: rascunho salvo
     * no servidor). Só rascunho pode ser atualizado.
     *
     * @param  list<array{sell_line_id:int, quantidade:float|int|string, motivo?:string|null, destino_tipo?:string|null, destino_location_id?:int|null}>  $itens
     * @param  array{desconto_tipo?:string|null, desconto_valor?:float|int|string|null, motivo_geral?:string|null}  $opcoes
     */
    public function atualizarRascunho(int $businessId, int $ocorrenciaId, array $itens, array $opcoes = []): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $ocorrenciaId, $itens, $opcoes) {
            $this->travarEmpresa($businessId);
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if ($ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
                throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} não está em rascunho.");
            }
            $venda = $this->venda($businessId, (int) $ocorrencia->origem_transaction_id);
            $linhas = $this->linhasDaVenda($businessId, (int) $venda->id);
            $montagem = $this->montarRascunho($businessId, $venda, $linhas, $itens, $opcoes);

            DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('ocorrencia_id', $ocorrencia->id)
                ->delete();

            $ocorrencia->fill($montagem['totais']);
            if (array_key_exists('motivo_geral', $opcoes)) {
                $ocorrencia->setAttribute('motivo_geral', $opcoes['motivo_geral']);
            }
            $ocorrencia->save();

            $this->gravarItensDoRascunho($businessId, $ocorrencia, $montagem['itens']);

            return $this->comItens($businessId, $ocorrencia);
        });
    }

    /**
     * Prévia: os totais que uma ocorrência teria com estes itens, pela mesma conta do rascunho.
     * Não grava nada e não trava linha (onda 1, passo 4: prévia financeira do registro). As mesmas
     * recusas do rascunho valem aqui (linha de outra venda, quantidade zero, desconto inválido).
     *
     * @param  list<array{sell_line_id:int, quantidade:float|int|string, motivo?:string|null, destino_tipo?:string|null, destino_location_id?:int|null}>  $itens
     * @param  array{desconto_tipo?:string|null, desconto_valor?:float|int|string|null}  $opcoes
     * @return array{total_antes_imposto:float, imposto:float, desconto_valor:float, total:float}
     */
    public function simular(int $businessId, int $vendaId, array $itens, array $opcoes = []): array
    {
        $venda = $this->venda($businessId, $vendaId);
        $linhas = $this->linhasDaVenda($businessId, $vendaId, false);

        return $this->montarRascunho($businessId, $venda, $linhas, $itens, $opcoes)['totais'];
    }

    /**
     * Confere e monta os itens do rascunho e calcula os totais pelo servidor (preço da linha da
     * venda, imposto da venda e desconto pedido). Não grava nada.
     *
     * @param  Collection<int, TransactionSellLine>  $linhas
     * @param  list<array{sell_line_id:int, quantidade:float|int|string, motivo?:string|null, destino_tipo?:string|null, destino_location_id?:int|null}>  $itens
     * @param  array{desconto_tipo?:string|null, desconto_valor?:float|int|string|null}  $opcoes
     * @return array{itens: list<array{linha:TransactionSellLine, base:float, total:float, motivo:?string, destino_tipo:string, destino_location_id:int}>, totais: array{total_antes_imposto:float, imposto:float, desconto_valor:float, total:float}}
     */
    private function montarRascunho(int $businessId, Transaction $venda, Collection $linhas, array $itens, array $opcoes): array
    {
        $tipo = (string) ($opcoes['desconto_tipo'] ?? 'fixed');
        $valorDesconto = (float) ($opcoes['desconto_valor'] ?? 0);
        if (! in_array($tipo, ['fixed', 'percentage'], true)
            || $valorDesconto < 0
            || ($tipo === 'percentage' && $valorDesconto > 100)) {
            throw new SellReturnExceedsSold('O desconto da devolução não pode ser negativo nem passar de 100%.');
        }

        $montados = [];
        foreach ($itens as $item) {
            $linha = $linhas->get((int) $item['sell_line_id']);
            if ($linha === null) {
                throw new SellReturnExceedsSold('Uma das linhas devolvidas não pertence a esta venda.');
            }
            $multiplicador = $this->multiplicador($businessId, $linha);
            $digitada = (float) $item['quantidade'];
            if ($digitada <= 0) {
                throw new SellReturnExceedsSold('A quantidade de cada item devolvido tem de ser maior que zero.');
            }
            $motivo = isset($item['motivo']) ? (string) $item['motivo'] : null;
            $destino = $this->destinos->resolver(
                $businessId,
                $venda,
                $motivo,
                isset($item['destino_tipo']) ? (string) $item['destino_tipo'] : null,
                isset($item['destino_location_id']) ? (int) $item['destino_location_id'] : null,
            );
            $montados[] = [
                'linha' => $linha,
                'digitada' => $digitada,
                'base' => round($digitada * $multiplicador, 4),
                'motivo' => $motivo,
                'destino_tipo' => $destino['destino_tipo'],
                'destino_location_id' => $destino['destino_location_id'],
            ];
        }
        if ($montados === []) {
            throw new SellReturnExceedsSold('Informe ao menos um item para devolver.');
        }

        $precisao = $this->precisao($businessId);
        $produtos = [];
        foreach ($montados as $m) {
            $produtos[] = [
                'quantity' => $m['digitada'],
                'unit_price_inc_tax' => $this->precoNaUnidadeDaLinha($businessId, $m['linha'], $precisao),
            ];
        }
        $totais = $this->productUtil->calculateInvoiceTotal(
            $produtos,
            $venda->tax_id,
            ['discount_type' => $tipo, 'discount_amount' => $valorDesconto],
            false
        );

        $saida = [];
        foreach ($montados as $i => $m) {
            $saida[] = [
                'linha' => $m['linha'],
                'base' => $m['base'],
                'total' => (float) $produtos[$i]['unit_price_inc_tax'] * $m['digitada'],
                'motivo' => $m['motivo'],
                'destino_tipo' => $m['destino_tipo'],
                'destino_location_id' => $m['destino_location_id'],
            ];
        }

        return [
            'itens' => $saida,
            'totais' => [
                'total_antes_imposto' => round((float) $totais['total_before_tax'], 4),
                'imposto' => round((float) $totais['tax'], 4),
                'desconto_valor' => round((float) $totais['discount'], 4),
                'total' => round((float) $totais['final_total'], 4),
            ],
        ];
    }

    /**
     * @param  list<array{linha:TransactionSellLine, base:float, total:float, motivo:?string, destino_tipo:string, destino_location_id:int}>  $itens
     */
    private function gravarItensDoRascunho(int $businessId, DevolucaoOcorrencia $ocorrencia, array $itens): void
    {
        foreach ($itens as $m) {
            $this->novoItem($businessId, $ocorrencia, $m['linha'], $m['base'], $m['total'], $m['motivo'], $m['destino_tipo'], $m['destino_location_id']);
        }
    }

    /**
     * Rascunho → aguardando o recebimento. Confere o saldo (R1) com as linhas da venda travadas e
     * passa a reservá-lo. Estoque e valor ainda não mudam.
     */
    public function confirmar(int $businessId, int $ocorrenciaId): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $ocorrenciaId) {
            $this->travarEmpresa($businessId);
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if ($ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
                throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} não está em rascunho.");
            }
            $linhas = $this->linhasDaVenda($businessId, (int) $ocorrencia->origem_transaction_id);
            $this->conferirSaldo($businessId, $ocorrencia, $linhas);

            $ocorrencia->estado = DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO;
            $ocorrencia->save();

            return $ocorrencia;
        });
    }

    /**
     * Recebe a mercadoria e EFETIVA a ocorrência: soma no quantity_returned (R2), devolve ao estoque
     * do local da venda e recalcula o sell_return (R3). O Financeiro reage ao sell_return, como hoje.
     */
    public function receber(int $businessId, int $ocorrenciaId, ?string $data = null): DevolucaoOcorrencia
    {
        // Onda 3: o abatimento do Financeiro roda uma vez, no fim, com a escolha já gravada.
        return DB::transaction(fn () => FinanceiroDaDevolucao::emLote(function () use ($businessId, $ocorrenciaId, $data) {
            $this->travarEmpresa($businessId);
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if ($ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO) {
                throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} não está aguardando o recebimento.");
            }
            $venda = $this->venda($businessId, (int) $ocorrencia->origem_transaction_id);
            $linhas = $this->linhasDaVenda($businessId, (int) $venda->id);

            $this->moverAcumulado($businessId, $venda, $ocorrencia, $linhas, +1);

            $efetivadaEm = $data === null ? now() : Carbon::parse($data);
            // Destino em outro local ou em perdas: a mercadoria acabou de entrar no local da venda e
            // segue para lá (ADR 0465 decisão 6).
            $this->destinos->aplicar($businessId, $venda, $ocorrencia, $this->itensDa($businessId, $ocorrencia), $efetivadaEm, (int) ($ocorrencia->created_by ?? 0));

            $ocorrencia->estado = DevolucaoOcorrencia::ESTADO_CONCLUIDA;
            $ocorrencia->efetivada_em = $efetivadaEm;
            $ocorrencia->save();

            $acumulador = $this->sincronizarAcumulador($businessId, $venda, null, [], (int) ($ocorrencia->created_by ?? 0));
            $ocorrencia->acumulador_transaction_id = $acumulador?->id;
            $ocorrencia->save();

            // Onda 3: o que fazer com o valor (crédito, parcela a pagar, estorno...).
            if ($acumulador !== null) {
                $this->financeiro->aplicar($businessId, $ocorrencia, $acumulador, (int) (auth()->id() ?? $ocorrencia->created_by ?? 0));
            }

            return $this->comItens($businessId, $ocorrencia);
        }));
    }

    /**
     * Balcão: cria, confirma e recebe num passo só (a mercadoria está na mão).
     *
     * @param  list<array{sell_line_id:int, quantidade:float|int|string, motivo?:string|null, destino_tipo?:string|null, destino_location_id?:int|null}>  $itens
     * @param  array{desconto_tipo?:string|null, desconto_valor?:float|int|string|null, motivo_geral?:string|null, canal?:string|null, created_by?:int|null}  $opcoes
     */
    public function registrar(int $businessId, int $vendaId, array $itens, array $opcoes = [], ?string $data = null): DevolucaoOcorrencia
    {
        return DB::transaction(function () use ($businessId, $vendaId, $itens, $opcoes, $data) {
            $ocorrencia = $this->criarRascunho($businessId, $vendaId, $itens, $opcoes);
            $this->confirmar($businessId, (int) $ocorrencia->id);

            return $this->receber($businessId, (int) $ocorrencia->id, $data);
        });
    }

    /**
     * Cancela uma ocorrência (R4). Efetivada: desfaz exatamente o que ela fez no acumulado e no
     * estoque, e recalcula o sell_return (que some se a soma zerar). Aguardando o recebimento: só
     * libera o saldo reservado. Rascunho não se cancela: exclui-se.
     */
    public function cancelar(int $businessId, int $ocorrenciaId, string $motivo): DevolucaoOcorrencia
    {
        return DB::transaction(fn () => FinanceiroDaDevolucao::emLote(function () use ($businessId, $ocorrenciaId, $motivo) {
            $this->travarEmpresa($businessId);
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);

            return $this->cancelarTravada($businessId, $ocorrencia, $motivo);
        }));
    }

    /** Só rascunho pode ser excluído (R4). */
    public function excluirRascunho(int $businessId, int $ocorrenciaId): void
    {
        DB::transaction(function () use ($businessId, $ocorrenciaId) {
            $this->travarEmpresa($businessId);
            $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
            if ($ocorrencia->estado !== DevolucaoOcorrencia::ESTADO_RASCUNHO) {
                throw new SellReturnExceedsSold("Só rascunho pode ser excluído. Cancele a ocorrência {$ocorrencia->numero}.");
            }
            $ocorrencia->delete(); // os itens saem pela FK (cascade)
        });
    }

    /**
     * Saldo por linha da venda (R1): o que ainda pode voltar. Só lê.
     *
     * @return array<int, array{vendida:float, devolvida:float, reservada:float, saldo:float}>
     */
    public function saldoPorLinha(int $businessId, int $vendaId): array
    {
        $this->venda($businessId, $vendaId);
        $reservado = $this->reservadoPorLinha($businessId, $vendaId, null);
        $saida = [];
        foreach ($this->linhasDaVenda($businessId, $vendaId, false) as $id => $linha) {
            $vendida = round((float) $linha->quantity, 4);
            $devolvida = round((float) $linha->quantity_returned, 4);
            $reservada = round($reservado[$id] ?? 0.0, 4);
            $saida[(int) $id] = [
                'vendida' => $vendida,
                'devolvida' => $devolvida,
                'reservada' => $reservada,
                'saldo' => round(max(0.0, $vendida - $devolvida - $reservada), 4),
            ];
        }

        return $saida;
    }

    // ── Adaptadores dos caminhos antigos ─────────────────────────────────────────────────────

    /**
     * Adaptador do caminho "total por linha" (ADR 0465, decisão 7): a tela atual, a Blade e a API
     * do Connector mandam, por linha, o TOTAL que deve estar devolvido.
     *
     *   - aumentou: cria e efetiva uma ocorrência com a diferença;
     *   - diminuiu: recusa (para diminuir, cancela-se a ocorrência);
     *   - igual: não cria ocorrência; só atualiza o cabeçalho (número e data), como antes.
     *
     * O sell_return fica EXATAMENTE como o addSellReturn sempre gravou (o total pedido, com o
     * desconto no formato pedido); a ocorrência nova guarda a diferença, então R3 continua valendo.
     *
     * @param  array<int, float>  $pedidoBase  sell_line_id => total pedido, na unidade base
     * @param  array{total_before_tax:float|int, tax:float|int, discount:float|int, final_total:float|int}  $totalPedido
     *         o total da devolução inteira pelo pedido (ProductUtil::calculateInvoiceTotal)
     * @param  array{discount_type:string, discount_amount:float|int|string, tax_id:mixed, invoice_no?:string|null, transaction_date?:mixed}  $cabecalho
     */
    public function registrarTotalPorLinha(
        int $businessId,
        int $vendaId,
        array $pedidoBase,
        array $totalPedido,
        array $cabecalho,
        int $userId,
        string $canal,
    ): Transaction {
        return DB::transaction(function () use ($businessId, $vendaId, $pedidoBase, $totalPedido, $cabecalho, $userId, $canal) {
            $this->travarEmpresa($businessId);
            $venda = $this->venda($businessId, $vendaId);
            $this->legado->garantirParaVenda($businessId, $vendaId);
            $linhas = $this->linhasDaVenda($businessId, $vendaId);
            $reservado = $this->reservadoPorLinha($businessId, $vendaId, null);
            $temNfe = $this->transactionUtil->vendaTemNfeDeDevolucao($businessId, $vendaId);

            $diferencas = [];
            foreach ($pedidoBase as $linhaId => $pedido) {
                $linha = $linhas->get((int) $linhaId);
                if ($linha === null) {
                    throw new SellReturnExceedsSold('Uma das linhas devolvidas não pertence a esta venda.');
                }
                $atual = round((float) $linha->quantity_returned, 4);
                $diferenca = round((float) $pedido - $atual, 4);
                if ($diferenca < -self::EPS_QTD) {
                    throw new SellReturnExceedsSold($temNfe
                        ? 'Esta devolução já tem NF-e de devolução: a quantidade não pode diminuir. '
                            . 'Cancele a NF-e de devolução no Fiscal antes de reduzir.'
                        : 'A quantidade devolvida não pode diminuir por aqui. '
                            . 'Para devolver menos, cancele a ocorrência de devolução (DV) que passou do ponto.');
                }
                if ($diferenca <= self::EPS_QTD) {
                    continue;
                }
                $saldo = (float) $linha->quantity - $atual - ($reservado[(int) $linhaId] ?? 0.0);
                if ($diferenca > $saldo + self::EPS_QTD) {
                    throw new SellReturnExceedsSold(
                        'A devolução passa do saldo desta linha da venda: cabem mais '
                        . $this->legivel(max(0.0, $saldo)) . ' e foram pedidas ' . $this->legivel($diferenca) . '.'
                    );
                }
                $diferencas[(int) $linhaId] = ['linha' => $linha, 'quantidade' => $diferenca];
            }

            $acumulador = $this->acumulador($businessId, $vendaId);
            $somas = $this->somasEfetivadas($businessId, $vendaId);
            $delta = [
                'total_antes_imposto' => round((float) $totalPedido['total_before_tax'] - $somas['total_antes_imposto'], 4),
                'imposto' => round((float) $totalPedido['tax'] - $somas['imposto'], 4),
                'desconto_valor' => round((float) $totalPedido['discount'] - $somas['desconto_valor'], 4),
                'total' => round((float) $totalPedido['final_total'] - $somas['total'], 4),
            ];

            if ($diferencas === []) {
                if ($acumulador === null) {
                    throw new SellReturnExceedsSold('Informe ao menos uma quantidade a devolver.');
                }
                if (abs($delta['total']) > self::EPS_VALOR) {
                    throw new SellReturnExceedsSold(
                        'Sem item novo a devolver, o valor da devolução não muda por aqui. '
                        . 'Para mudar o desconto, cancele a ocorrência de devolução (DV) e lance outra.'
                    );
                }
            } elseif ($delta['desconto_valor'] < -self::EPS_VALOR || $delta['total'] < -self::EPS_VALOR) {
                throw new SellReturnExceedsSold(
                    'O desconto da devolução não pode diminuir por aqui. '
                    . 'Para mudar o desconto, cancele a ocorrência de devolução (DV) e lance outra.'
                );
            }

            $valores = [
                'total_before_tax' => $totalPedido['total_before_tax'],
                'tax_amount' => $totalPedido['tax'],
                'discount_type' => $cabecalho['discount_type'],
                'discount_amount' => $cabecalho['discount_amount'],
                'final_total' => $totalPedido['final_total'],
            ];
            if ($diferencas === []) {
                return $this->sincronizarAcumulador($businessId, $venda, $valores, $cabecalho, $userId)
                    ?? throw new SellReturnExceedsSold('Informe ao menos uma quantidade a devolver.');
            }

            $ocorrencia = $this->novaOcorrencia($businessId, $venda, [
                'estado' => DevolucaoOcorrencia::ESTADO_CONCLUIDA,
                'canal' => $canal,
                'created_by' => $userId,
                'total_antes_imposto' => $delta['total_antes_imposto'],
                'imposto' => $delta['imposto'],
                'desconto_valor' => $delta['desconto_valor'],
                'total' => $delta['total'],
            ]);
            $precisao = $this->precisao($businessId);
            foreach ($diferencas as $d) {
                $digitada = $d['quantidade'] / $this->multiplicador($businessId, $d['linha']);
                $total = $digitada * $this->precoNaUnidadeDaLinha($businessId, $d['linha'], $precisao);
                $this->novoItem($businessId, $ocorrencia, $d['linha'], $d['quantidade'], $total, null, DevolucaoOcorrenciaItem::DESTINO_ESTOQUE, (int) $venda->location_id);
            }
            $this->comItens($businessId, $ocorrencia);

            // Mesma ordem do addSellReturn antigo: primeiro o sell_return, depois linhas e estoque.
            $acumulador = $this->sincronizarAcumulador($businessId, $venda, $valores, $cabecalho, $userId);
            $this->moverAcumulado($businessId, $venda, $ocorrencia, $linhas, +1);

            $ocorrencia->acumulador_transaction_id = $acumulador?->id;
            $ocorrencia->efetivada_em = empty($cabecalho['transaction_date']) ? now() : Carbon::parse((string) $cabecalho['transaction_date']);
            $ocorrencia->save();

            return $acumulador ?? throw new SellReturnExceedsSold('Informe ao menos uma quantidade a devolver.');
        });
    }

    /**
     * Adaptador da exclusão antiga (SellReturnController@destroy): "excluir a devolução" vira
     * cancelar todas as ocorrências efetivadas da venda. O estoque volta e o sell_return some,
     * como antes. Rascunhos e ocorrências aguardando o recebimento não são tocados.
     */
    public function excluirDevolucao(int $businessId, int $sellReturnId, string $motivo): void
    {
        DB::transaction(fn () => FinanceiroDaDevolucao::emLote(function () use ($businessId, $sellReturnId, $motivo) {
            $this->travarEmpresa($businessId);
            $vendaId = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('type', 'sell_return')
                ->where('id', $sellReturnId)
                ->value('return_parent_id');
            if ($vendaId === null) {
                throw new SellReturnExceedsSold('Esta devolução não tem a venda de origem e não pode ser excluída pela tela. Fale com o suporte.');
            }
            $this->legado->garantirParaVenda($businessId, (int) $vendaId);

            $efetivadas = $this->ocorrenciasDaVenda($businessId, (int) $vendaId)
                ->whereNotNull('efetivada_em')
                ->whereNull('cancelada_em')
                ->where('estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();
            // Recalcula o sell_return UMA vez, no fim: sem passar por somas intermediárias, o
            // Financeiro vê só "a devolução saiu", como na exclusão antiga.
            foreach ($efetivadas as $ocorrencia) {
                $this->cancelarTravada($businessId, $ocorrencia, $motivo, false);
            }
            if ($efetivadas->isNotEmpty()) {
                $this->sincronizarAcumulador($businessId, $this->venda($businessId, (int) $vendaId), null, [], 0);
            }
        }));
    }

    // ── Peças internas ───────────────────────────────────────────────────────────────────────

    private function cancelarTravada(int $businessId, DevolucaoOcorrencia $ocorrencia, string $motivo, bool $recalcular = true): DevolucaoOcorrencia
    {
        if ($ocorrencia->estado === DevolucaoOcorrencia::ESTADO_CANCELADA) {
            throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} já está cancelada.");
        }
        if ($ocorrencia->estado === DevolucaoOcorrencia::ESTADO_RASCUNHO) {
            throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} é rascunho: exclua em vez de cancelar.");
        }
        if (trim($motivo) === '') {
            throw new SellReturnExceedsSold('Informe o motivo do cancelamento.');
        }

        $venda = $this->venda($businessId, (int) $ocorrencia->origem_transaction_id);
        if ($ocorrencia->contaNoAcumulado()) {
            if ($this->transactionUtil->vendaTemNfeDeDevolucao($businessId, (int) $venda->id)) {
                throw new SellReturnExceedsSold(
                    "A ocorrência {$ocorrencia->numero} não pode ser cancelada: a venda tem NF-e de devolução valendo. "
                    . 'Cancele a NF-e de devolução no Fiscal antes.'
                );
            }
            // Onda 3: desfaz o que a escolha financeira gravou (ou recusa: estorno feito, parcela
            // paga, crédito usado) antes de mexer em estoque e acumulado.
            $this->financeiro->desfazer($businessId, $ocorrencia);
            $linhas = $this->linhasDaVenda($businessId, (int) $venda->id);
            // Primeiro traz de volta o que foi para outro local ou para perdas; depois tira do
            // local da venda, como a efetivação fez na ordem inversa.
            $this->destinos->desfazer($businessId, $venda, $ocorrencia, $this->itensDa($businessId, $ocorrencia));
            $this->moverAcumulado($businessId, $venda, $ocorrencia, $linhas, -1);
        }

        $ocorrencia->estado = DevolucaoOcorrencia::ESTADO_CANCELADA;
        $ocorrencia->cancelada_em = now();
        $ocorrencia->motivo_cancelamento = $motivo;
        $ocorrencia->save();

        if ($recalcular && $ocorrencia->efetivada_em !== null) {
            $this->sincronizarAcumulador($businessId, $venda, null, [], (int) ($ocorrencia->created_by ?? 0));
        }

        return $ocorrencia;
    }

    /**
     * Soma (+1) ou tira (−1) os itens da ocorrência do quantity_returned das linhas e move o
     * estoque do local da venda pela diferença — as mesmas funções que o addSellReturn sempre usou.
     *
     * @param  Collection<int, TransactionSellLine>  $linhas
     */
    private function moverAcumulado(int $businessId, Transaction $venda, DevolucaoOcorrencia $ocorrencia, Collection $linhas, int $sinal): void
    {
        $itens = $this->itensDa($businessId, $ocorrencia);
        foreach ($itens as $item) {
            if ($item->resolucao !== DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER || $item->transaction_sell_line_id === null) {
                continue;
            }
            $linha = $linhas->get((int) $item->transaction_sell_line_id);
            if ($linha === null) {
                throw new SellReturnExceedsSold("A ocorrência {$ocorrencia->numero} aponta para uma linha que não é desta venda.");
            }
            $antes = (float) $linha->quantity_returned;
            $depois = round($antes + $sinal * (float) $item->quantidade, 4);
            if ($depois < -self::EPS_QTD || $depois > (float) $linha->quantity + self::EPS_QTD) {
                throw new SellReturnExceedsSold(
                    "A ocorrência {$ocorrencia->numero} deixaria a quantidade devolvida da linha fora do vendido. Fale com o suporte."
                );
            }
            $depois = max(0.0, $depois);

            $linha->quantity_returned = $depois;
            $linha->save();

            // O docblock do TransactionUtil declara tipos que não existem (`obj`, `decimal`); a chamada
            // é a mesma que o addSellReturn antigo fazia, com a linha e quantidades em float.
            // @phpstan-ignore argument.type, argument.type, argument.type
            $this->transactionUtil->updateQuantitySoldFromSellLine($linha, $depois, $antes, false);
            $this->productUtil->updateProductQuantity($venda->location_id, $linha->product_id, $linha->variation_id, $depois, $antes, null, false);
        }
    }

    /**
     * R3: grava o sell_return da venda.
     *
     * Com `$valores` (adaptador): grava exatamente o total pedido, no formato pedido — o que o
     * addSellReturn sempre gravou. Sem `$valores`: a Σ das ocorrências efetivadas; o desconto fica
     * no formato atual do sell_return quando ele reproduz a soma (percentual), senão em valor fixo.
     * Sem nenhuma ocorrência efetivada, o sell_return é excluído, como a exclusão antiga fazia.
     *
     * @param  array{total_before_tax:float|int, tax_amount:float|int, discount_type:string, discount_amount:float|int|string, final_total:float|int}|null  $valores
     * @param  array{invoice_no?:string|null, transaction_date?:mixed}  $cabecalho
     */
    private function sincronizarAcumulador(int $businessId, Transaction $venda, ?array $valores, array $cabecalho, int $userId): ?Transaction
    {
        $acumulador = $this->acumulador($businessId, (int) $venda->id);

        if ($valores === null) {
            $somas = $this->somasEfetivadas($businessId, (int) $venda->id);
            if ($somas['n'] === 0) {
                if ($acumulador !== null) {
                    // Avisa a exclusão dos pagamentos ANTES de apagar a devolução. O listener do saldo
                    // (DeleteAccountTransaction) reconhece o vale-troca procurando a devolução no
                    // banco (ValeTrocaService::ehVale); depois do delete ela não existe mais, o vale
                    // passava por adiantamento comum e o saldo do cliente SUBIA em vez de descer.
                    // Os pagamentos saem junto pela FK (cascade).
                    $pagamentos = $acumulador->payment_lines()->get();
                    foreach ($pagamentos as $pagamento) {
                        event(new TransactionPaymentDeleted($pagamento));
                    }
                    $acumulador->delete();
                }

                return null;
            }
            $tipo = 'fixed';
            $desconto = $somas['desconto_valor'];
            if ($acumulador !== null && $acumulador->discount_type === 'percentage') {
                $pct = (float) $acumulador->discount_amount;
                if (abs($pct / 100 * $somas['total_antes_imposto'] - $somas['desconto_valor']) <= self::EPS_VALOR) {
                    $tipo = 'percentage';
                    $desconto = $pct;
                }
            }
            $valores = [
                'total_before_tax' => $somas['total_antes_imposto'],
                'tax_amount' => $somas['imposto'],
                'discount_type' => $tipo,
                'discount_amount' => $desconto,
                'final_total' => $somas['total'],
            ];
        }

        $dados = [
            'discount_type' => $valores['discount_type'],
            'discount_amount' => $valores['discount_amount'],
            'tax_id' => $venda->tax_id,
            'tax_amount' => $valores['tax_amount'],
            'total_before_tax' => $valores['total_before_tax'],
            'final_total' => $valores['final_total'],
        ];
        if (! empty($cabecalho['transaction_date'])) {
            $dados['transaction_date'] = $cabecalho['transaction_date'];
        }
        $numero = $cabecalho['invoice_no'] ?? null;

        if ($acumulador === null) {
            $acumulador = Transaction::create($dados + [
                'invoice_no' => empty($numero) ? $this->novoNumeroDeDevolucao($businessId) : $numero,
                'transaction_date' => $dados['transaction_date'] ?? now(),
                'business_id' => $businessId,
                'location_id' => $venda->location_id,
                'contact_id' => $venda->contact_id,
                'customer_group_id' => $venda->customer_group_id,
                'type' => 'sell_return',
                'status' => 'final',
                'created_by' => $userId > 0 ? $userId : $venda->created_by,
                'return_parent_id' => $venda->id,
            ]);
            $this->transactionUtil->activityLog($acumulador, 'added');
        } else {
            $antes = $acumulador->replicate();
            $dados['invoice_no'] = empty($numero) ? $acumulador->invoice_no : $numero;
            $acumulador->update($dados);
            $this->transactionUtil->activityLog($acumulador, 'edited', $antes);
        }

        // Pontos de fidelidade: a mesma conta que o addSellReturn sempre fez.
        $business = Business::findOrFail($businessId);
        if ($business->enable_rp == 1 && ! empty($venda->rp_earned)) {
            if (! $this->transactionUtil->isRewardExpired($venda->transaction_date, $businessId)) {
                $diferenca = (float) $venda->final_total - (float) $acumulador->final_total;
                $novos = $this->transactionUtil->calculateRewardPoints($businessId, $diferenca);
                $this->transactionUtil->updateCustomerRewardPoints($venda->contact_id, $novos, $venda->rp_earned);
                $venda->rp_earned = $novos;
                $venda->save();
            }
        }

        $this->transactionUtil->updatePaymentStatus($acumulador->id, $acumulador->final_total);

        // Toda ocorrência efetivada da venda aponta para o acumulador atual.
        $this->ocorrenciasDaVenda($businessId, (int) $venda->id)
            ->whereNotNull('efetivada_em')
            ->whereNull('cancelada_em')
            ->update(['acumulador_transaction_id' => $acumulador->id]);

        return $acumulador;
    }

    /** R1 ao confirmar: cada item cabe no saldo da linha, descontadas as reservas das outras. */
    private function conferirSaldo(int $businessId, DevolucaoOcorrencia $ocorrencia, Collection $linhas): void
    {
        $reservado = $this->reservadoPorLinha($businessId, (int) $ocorrencia->origem_transaction_id, (int) $ocorrencia->id);
        $pedido = [];
        foreach ($this->itensDa($businessId, $ocorrencia) as $item) {
            if ($item->resolucao === DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER && $item->transaction_sell_line_id !== null) {
                $id = (int) $item->transaction_sell_line_id;
                $pedido[$id] = ($pedido[$id] ?? 0.0) + (float) $item->quantidade;
            }
        }
        foreach ($pedido as $id => $qtd) {
            $linha = $linhas->get($id);
            if ($linha === null) {
                throw new SellReturnExceedsSold('Uma das linhas devolvidas não pertence a esta venda.');
            }
            $saldo = (float) $linha->quantity - (float) $linha->quantity_returned - ($reservado[$id] ?? 0.0);
            if ($qtd > $saldo + self::EPS_QTD) {
                throw new SellReturnExceedsSold(
                    'A devolução passa do saldo desta linha da venda: cabem mais '
                    . $this->legivel(max(0.0, $saldo)) . ' e foram pedidas ' . $this->legivel($qtd) . '.'
                );
            }
        }
    }

    /**
     * Quanto as ocorrências confirmadas e ainda não recebidas reservam, por linha.
     *
     * @return array<int, float>
     */
    private function reservadoPorLinha(int $businessId, int $vendaId, ?int $excetoOcorrenciaId): array
    {
        $reservado = [];
        DB::table('devolucao_ocorrencia_itens as i')
            ->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')
            ->where('i.business_id', $businessId)
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_VENDA)
            ->where('o.origem_transaction_id', $vendaId)
            ->whereNull('o.efetivada_em')
            ->whereNull('o.cancelada_em')
            ->whereNotIn('o.estado', [DevolucaoOcorrencia::ESTADO_RASCUNHO, DevolucaoOcorrencia::ESTADO_CANCELADA])
            ->when($excetoOcorrenciaId !== null, fn ($q) => $q->where('o.id', '<>', $excetoOcorrenciaId))
            ->where('i.resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER)
            ->whereNotNull('i.transaction_sell_line_id')
            ->groupBy('i.transaction_sell_line_id')
            ->select('i.transaction_sell_line_id', DB::raw('SUM(i.quantidade) as soma'))
            ->get()
            ->each(function ($r) use (&$reservado) {
                $reservado[(int) $r->transaction_sell_line_id] = (float) $r->soma;
            });

        return $reservado;
    }

    /**
     * Σ das ocorrências efetivadas e não canceladas da venda.
     *
     * @return array{n:int, total_antes_imposto:float, imposto:float, desconto_valor:float, total:float}
     */
    private function somasEfetivadas(int $businessId, int $vendaId): array
    {
        $r = DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->where('origem_transaction_id', $vendaId)
            ->whereNotNull('efetivada_em')
            ->whereNull('cancelada_em')
            ->where('estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total_antes_imposto),0) as antes, COALESCE(SUM(imposto),0) as imposto, COALESCE(SUM(desconto_valor),0) as desconto, COALESCE(SUM(total),0) as total')
            ->first();

        return [
            'n' => (int) ($r->n ?? 0),
            'total_antes_imposto' => round((float) ($r->antes ?? 0), 4),
            'imposto' => round((float) ($r->imposto ?? 0), 4),
            'desconto_valor' => round((float) ($r->desconto ?? 0), 4),
            'total' => round((float) ($r->total ?? 0), 4),
        ];
    }

    /**
     * @param  array{estado:string, canal:string, motivo_geral?:string|null, created_by?:int|null, total_antes_imposto:float, imposto:float, desconto_valor:float, total:float}  $dados
     */
    private function novaOcorrencia(int $businessId, Transaction $venda, array $dados): DevolucaoOcorrencia
    {
        if (! in_array($dados['canal'], [DevolucaoOcorrencia::CANAL_TELA, DevolucaoOcorrencia::CANAL_API], true)) {
            throw new SellReturnExceedsSold('Canal de devolução inválido.');
        }
        $sequencial = 1 + (int) DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->max('sequencial');

        return DevolucaoOcorrencia::create($dados + [
            'business_id' => $businessId,
            'area' => DevolucaoOcorrencia::AREA_VENDA,
            'sequencial' => $sequencial,
            'numero' => DevolucaoOcorrencia::formatarNumero(DevolucaoOcorrencia::AREA_VENDA, $sequencial),
            'origem_transaction_id' => $venda->id,
        ]);
    }

    private function novoItem(int $businessId, DevolucaoOcorrencia $ocorrencia, TransactionSellLine $linha, float $quantidadeBase, float $total, ?string $motivo, string $destinoTipo, int $destinoLocalId): DevolucaoOcorrenciaItem
    {
        return DevolucaoOcorrenciaItem::create([
            'business_id' => $businessId,
            'ocorrencia_id' => $ocorrencia->id,
            'transaction_sell_line_id' => $linha->id,
            'quantidade' => round($quantidadeBase, 4),
            'sub_unit_id' => $linha->sub_unit_id,
            'preco_unitario' => round((float) $linha->unit_price_inc_tax, 4),
            'total' => round($total, 4),
            'motivo' => $motivo,
            'destino_location_id' => $destinoLocalId,
            'destino_tipo' => $destinoTipo,
            'resolucao' => DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER,
        ]);
    }

    /** Trava a linha da empresa: serializa as devoluções dela e o próximo número DV-xxxx. */
    private function travarEmpresa(int $businessId): void
    {
        if (DB::table('business')->where('id', $businessId)->lockForUpdate()->first() === null) {
            throw new SellReturnExceedsSold('Empresa não encontrada.');
        }
    }

    private function venda(int $businessId, int $vendaId): Transaction
    {
        return Transaction::where('business_id', $businessId)
            ->where('type', 'sell')
            ->findOrFail($vendaId);
    }

    /**
     * Linhas da venda (já conferida contra a empresa), indexadas por id e, por padrão, travadas.
     *
     * @return Collection<int, TransactionSellLine>
     */
    private function linhasDaVenda(int $businessId, int $vendaId, bool $travar = true): Collection
    {
        $q = TransactionSellLine::query()
            ->join('transactions as t', 't.id', '=', 'transaction_sell_lines.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('transaction_sell_lines.transaction_id', $vendaId)
            ->select('transaction_sell_lines.*')
            ->orderBy('transaction_sell_lines.id');
        if ($travar) {
            $q->lockForUpdate();
        }

        return $q->get()->keyBy('id');
    }

    /**
     * Itens da ocorrência, sem depender da sessão (API e jobs não têm): business_id explícito.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, DevolucaoOcorrenciaItem>
     */
    private function itensDa(int $businessId, DevolucaoOcorrencia $ocorrencia)
    {
        return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrencia->id)
            ->orderBy('id')
            ->get();
    }

    private function comItens(int $businessId, DevolucaoOcorrencia $ocorrencia): DevolucaoOcorrencia
    {
        $ocorrencia->setRelation('itens', $this->itensDa($businessId, $ocorrencia));

        return $ocorrencia;
    }

    private function ocorrencia(int $businessId, int $ocorrenciaId): DevolucaoOcorrencia
    {
        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->lockForUpdate()
            ->findOrFail($ocorrenciaId);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<DevolucaoOcorrencia> */
    private function ocorrenciasDaVenda(int $businessId, int $vendaId)
    {
        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_VENDA)
            ->where('origem_transaction_id', $vendaId);
    }

    private function acumulador(int $businessId, int $vendaId): ?Transaction
    {
        return Transaction::where('business_id', $businessId)
            ->where('type', 'sell_return')
            ->where('return_parent_id', $vendaId)
            ->orderBy('id')
            ->first();
    }

    private function novoNumeroDeDevolucao(int $businessId): string
    {
        $contagem = $this->transactionUtil->setAndGetReferenceCount('sell_return', $businessId);

        return (string) $this->transactionUtil->generateReferenceNumber('sell_return', $contagem, $businessId);
    }

    /** Sub-unidade → unidade base (1 quando a linha não usou sub-unidade). */
    private function multiplicador(int $businessId, TransactionSellLine $linha): float
    {
        if ($linha->sub_unit_id === null) {
            return 1.0;
        }
        // Pelo id, como o addSellReturn (relação `sub_unit`): a linha já é de uma venda da empresa
        // $businessId, conferida antes; sub-unidade inexistente é erro, não "vale 1".
        $multiplicador = DB::table('units')->where('id', $linha->sub_unit_id)->value('base_unit_multiplier');
        if ($multiplicador === null) {
            throw new SellReturnExceedsSold('A unidade da linha da venda não foi encontrada. Fale com o suporte.');
        }

        return (float) $multiplicador;
    }

    /** Preço na unidade da linha, na precisão da moeda — a mesma conta do addSellReturn (onda 0). */
    private function precoNaUnidadeDaLinha(int $businessId, TransactionSellLine $linha, int $precisao): float
    {
        $preco = (float) $linha->unit_price_inc_tax;
        if ($linha->sub_unit_id !== null) {
            /** @var TransactionSellLine $naSubUnidade */
            $naSubUnidade = $this->transactionUtil->recalculateSellLineTotals($businessId, clone $linha);
            $preco = (float) $naSubUnidade->unit_price_inc_tax;
        }

        return round($preco, $precisao);
    }

    private function precisao(int $businessId): int
    {
        return (int) (DB::table('business')->where('id', $businessId)->value('currency_precision') ?? 2);
    }

    private function legivel(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
    }
}
