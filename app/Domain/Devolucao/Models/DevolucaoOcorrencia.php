<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma ocorrência de devolução (ADR 0465): cada vez que o cliente devolve algo de uma venda.
 *
 * Uma venda pode ter várias ocorrências parciais. O acumulado continua em
 * `transaction_sell_lines.quantity_returned` e no `sell_return` da venda (R2 e R3 da ADR), que
 * passam a ser a soma das ocorrências EFETIVADAS e não canceladas. Só o serviço de ocorrências
 * (onda 1, passo 2) escreve no acumulado. Neste passo o model só existe; nada o usa em produção
 * além do backfill `devolucao:backfill-ocorrencias`.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property string $area
 * @property int $sequencial
 * @property string $numero
 * @property int $origem_transaction_id
 * @property int|null $acumulador_transaction_id
 * @property string|null $modo
 * @property string $estado
 * @property string $canal
 * @property string $total_antes_imposto
 * @property string $imposto
 * @property string $desconto_valor
 * @property string $total
 * @property \Illuminate\Support\Carbon|null $efetivada_em
 * @property \Illuminate\Support\Carbon|null $cancelada_em
 * @property string|null $financeiro_opcao
 * @property array<string, mixed>|null $financeiro_dados
 * @property \Illuminate\Support\Carbon|null $financeiro_aplicado_em
 * @property int|null $financeiro_pagamento_id
 * @property int|null $financeiro_titulo_id
 * @property string $abatimento_total
 * @property string|null $refacao_tipo
 * @property string|null $refacao_motivo
 * @property int|null $refacao_venda_id
 * @property string|null $refacao_os_modulo oficina | reparo: a refação abriu OS no módulo do setor (2026-12-09)
 * @property int|null $refacao_os_id a OS nova no módulo do setor
 * @property string|null $expedicao onda 7 (compra): null = saiu ao concluir (antes da onda 7) | conclusao | nota
 * @property \Illuminate\Support\Carbon|null $expedida_em onda 7 (compra): quando o estoque saiu
 * @property bool|null $frete_volta onda 7 (compra): o frete da compra entra no acerto? Null = sim (não perguntado)
 * @property int|null $consignacao_remessa_id onda 8: o acerto (area consig) é desta remessa
 * @property int|null $consignacao_transferencia_id onda 8: transferência do que voltou para outro depósito
 */
class DevolucaoOcorrencia extends Model
{
    use HasBusinessScope;

    public const AREA_VENDA = 'venda';

    public const AREA_COMPRA = 'compra';

    /**
     * Onda 8: acerto da remessa em consignação (AC-0001…). `origem_transaction_id` é o ajuste de estoque
     * da remessa; `acumulador_transaction_id` é a venda do que o revendedor vendeu (null se nada vendeu).
     */
    /** Onda 8: o acerto da consignação. `area` é varchar(10): por isso `consig`. */
    public const AREA_CONSIGNACAO = 'consig';

    public const MODO_COM_NFE = 'com_nfe';

    public const MODO_SEM_NOTA = 'sem_nota';

    public const MODO_CONSIGNACAO = 'consignacao';

    public const ESTADO_RASCUNHO = 'rascunho';

    public const ESTADO_AGUARDANDO_RECEBIMENTO = 'aguardando_recebimento';

    public const ESTADO_NOTA_AUTORIZADA = 'nota_autorizada';

    public const ESTADO_FINANCEIRO_PENDENTE = 'financeiro_pendente';

    public const ESTADO_EM_PRODUCAO = 'em_producao';

    public const ESTADO_CONCLUIDA = 'concluida';

    public const ESTADO_CANCELADA = 'cancelada';

    /** Só na compra (onda 7): o estoque já saiu (pela NF-e de devolução autorizada ou, sem nota, ao concluir). */
    public const ESTADO_EXPEDIDA = 'expedida';

    // ── Onda 7 · como a mercadoria da devolução de compra sai do estoque (coluna `expedicao`) ──
    // Null = antes da onda 7 ou com a chave desligada: saiu ao concluir, do local da compra.

    /** Compra sem NF-e do fornecedor: o estoque sai ao concluir. */
    public const EXPEDICAO_CONCLUSAO = 'conclusao';

    /** Compra com NF-e: o estoque sai quando a NF-e de devolução é autorizada (decisão do Luiz, 2026-12-11). */
    public const EXPEDICAO_NOTA = 'nota';

    /** Compra com NF-e cuja saída foi registrada à mão: nota emitida fora daqui ou saída sem nota. */
    public const EXPEDICAO_MANUAL = 'manual';

    public const CANAL_TELA = 'tela';

    public const CANAL_API = 'api';

    public const CANAL_LEGADO = 'legado';

    // ── Onda 3 · o que fazer com o valor (financeiro_opcao) ──────────────────────────────────
    // Null = ocorrência de antes da onda 3, da API ou do caminho antigo: o Financeiro abate o que
    // ficar devido, como sempre fez.

    /** Abater das parcelas em aberto da venda, da última para a primeira; a sobra vira crédito. */
    public const FIN_ABATER = 'abater';

    /** Crédito do cliente com validade (meses da empresa, padrão 6). */
    public const FIN_CREDITO = 'credito';

    /** Vale-troca: saldo do cliente que não vence (US-VEST-021). */
    public const FIN_VALE = 'vale';

    /** Parcela a pagar ao cliente no Financeiro, com forma e vencimento. */
    public const FIN_PARCELA = 'parcela';

    /** Estorno feito na adquirente do cartão, registrado com o código da autorização. */
    public const FIN_ESTORNO = 'estorno';

    /** O dinheiro volta à cliente na hora, na forma escolhida, e sai do caixa de quem recebeu (chave `devolver_na_hora`). */
    public const FIN_DEVOLVER = 'devolver';

    /** Cobrar normalmente (só venda sem nota): o retorno não mexe no financeiro. */
    public const FIN_COBRAR = 'cobrar';

    /** Onda 7 (compra): o fornecedor devolve o dinheiro — conta a receber com forma e vencimento. */
    public const FIN_RECEBER = 'receber';

    /**
     * Onda 7 · rótulos do acerto da devolução de COMPRA (decisão do Luiz, 2026-12-11: "vai depender
     * do acordado com o fornecedor"). `abater` e `credito` reusam os códigos da venda.
     */
    public const FIN_OPCOES_COMPRA = [
        self::FIN_ABATER => 'Abater no que falta pagar da compra',
        self::FIN_RECEBER => 'Fornecedor devolve o dinheiro (conta a receber)',
        self::FIN_CREDITO => 'Crédito com o fornecedor',
    ];

    /** Rótulos da tela, na ordem do protótipo. */
    public const FIN_OPCOES = [
        self::FIN_COBRAR => 'Cobrar normalmente',
        // 2026-12-09 (Luiz): não abate mais a parcela; gera a parcela a pagar para o Financeiro agrupar.
        self::FIN_ABATER => 'Abater: parcela a pagar agrupada com a da venda',
        self::FIN_CREDITO => 'Crédito do cliente com validade',
        self::FIN_VALE => 'Vale-troca (não vence)',
        self::FIN_PARCELA => 'Parcela de devolução a pagar',
        self::FIN_ESTORNO => 'Estorno na adquirente do cartão',
        self::FIN_DEVOLVER => 'Devolver o dinheiro agora',
    ];

    // ── Onda 4 · refação (vale para a ocorrência toda, como no protótipo) ───────────────────

    /** Refação em garantia: sem cobrança; o custo da OS é perda de qualidade. */
    public const REFACAO_GARANTIA = 'garantia';

    /** Refação cobrável: a OS nasce e os itens viram uma venda nova em rascunho (decisão 3). */
    public const REFACAO_COBRAVEL = 'cobravel';

    /** Motivos da refação (protótipo Devolução V3.2, MOTIVOS_REFACAO). */
    public const MOTIVOS_REFACAO = [
        'Erro de arte',
        'Defeito de impressão',
        'Medida errada',
        'Avaria na instalação',
        'Cor fora do aprovado',
    ];

    /** Prefixo do número por área: DV-0001 (venda), DC-0001 (compra), AC-0001 (acerto de consignação). */
    public const PREFIXO = [
        self::AREA_VENDA => 'DV',
        self::AREA_COMPRA => 'DC',
        self::AREA_CONSIGNACAO => 'AC',
    ];

    protected $table = 'devolucao_ocorrencias';

    protected $guarded = ['id'];

    protected $casts = [
        'sequencial' => 'integer',
        'total_antes_imposto' => 'decimal:4',
        'imposto' => 'decimal:4',
        'desconto_valor' => 'decimal:4',
        'total' => 'decimal:4',
        'efetivada_em' => 'datetime',
        'cancelada_em' => 'datetime',
        'financeiro_dados' => 'array',
        // Onda 6 · regime e parâmetros da NF-e de devolução de compra (DevolucaoCompraService::parametros).
        'fiscal_parametros' => 'array',
        'financeiro_aplicado_em' => 'datetime',
        'abatimento_total' => 'decimal:4',
        'expedida_em' => 'datetime',
        'saida_manual' => 'array',
        'frete_volta' => 'boolean',
    ];

    /**
     * @return HasMany<DevolucaoOcorrenciaItem, $this>
     */
    public function itens(): HasMany
    {
        return $this->hasMany(DevolucaoOcorrenciaItem::class, 'ocorrencia_id');
    }

    /** Número de exibição: DV-0001 para o sequencial 1 da venda. */
    public static function formatarNumero(string $area, int $sequencial): string
    {
        return sprintf('%s-%04d', self::PREFIXO[$area] ?? 'DV', $sequencial);
    }

    /**
     * Onda 7 (compra): o estoque desta ocorrência já saiu? Antes da onda 7 (`expedicao` null) saía ao
     * concluir; sem nota, também; com a NF-e, só depois de ela ser autorizada (`expedida_em`).
     */
    public function estoqueSaiu(): bool
    {
        if (! $this->contaNoAcumulado()) {
            return false;
        }

        return $this->expedicao !== self::EXPEDICAO_NOTA || $this->expedida_em !== null;
    }

    /**
     * Onda 7 (compra): frete e despesas da compra dentro do total = total − (itens − desconto + imposto).
     * A devolução copiada da tela antiga não tem essa parte (os totais dela vêm como estavam gravados).
     */
    public function acrescimos(): float
    {
        if ($this->area !== self::AREA_COMPRA || $this->canal === self::CANAL_LEGADO) {
            return 0.0;
        }
        $semAcrescimo = (float) $this->total_antes_imposto - (float) $this->desconto_valor + (float) $this->imposto;

        return round(max((float) $this->total - $semAcrescimo, 0.0), 4);
    }

    /** Conta no acumulado (R2 e R3): efetivada e não cancelada. */
    public function contaNoAcumulado(): bool
    {
        return $this->efetivada_em !== null
            && $this->cancelada_em === null
            && $this->estado !== self::ESTADO_CANCELADA;
    }
}
