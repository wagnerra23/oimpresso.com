<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item de uma ocorrência de devolução (ADR 0465).
 *
 * Aponta para EXATAMENTE UMA linha de origem: `transaction_sell_line_id` (venda) ou
 * `purchase_line_id` (compra, onda 5). `quantidade` está na unidade base, como o
 * `quantity_returned` da linha, e é sempre maior que zero.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property int $ocorrencia_id
 * @property int|null $transaction_sell_line_id
 * @property int|null $purchase_line_id
 * @property string $quantidade
 * @property int|null $sub_unit_id
 * @property string $preco_unitario
 * @property string $total
 * @property string|null $motivo
 * @property int|null $destino_location_id
 * @property string $destino_tipo
 * @property int|null $movimento_transaction_id
 * @property string $resolucao
 * @property string|null $percentual_abatimento
 * @property string|null $base_abatimento
 * @property int|null $ordem_id
 * @property int $parte
 * @property string|null $causa
 * @property int|null $consignacao_item_id onda 8: o item da remessa acertado
 * @property string $quantidade_vendida onda 8: o que o revendedor vendeu (`quantidade` = o que voltou)
 *
 * Onda 4 — o que cada resolução grava:
 *  - devolver: `quantidade` volta (estoque, acumulado, NF-e de devolução); `total` = valor devolvido.
 *  - refazer:  `quantidade` a refazer; nada volta e nada sai da venda (`total` 0). Gera a OS de
 *              retrabalho (`ordem_id`) na Produção.
 *  - abater:   `quantidade` = o saldo do item que fica com o cliente; `base_abatimento` = quanto ele
 *              ainda valia; `total` = base × percentual. Sai da venda (Nota de Crédito ou só
 *              financeiro, na venda sem NF-e).
 *
 * Partes (revisão do Wagner): o mesmo item da venda pode entrar várias vezes na ocorrência, cada
 * parte com quantidade, resolução, motivo e causa (`parte` = 1, 2, 3... dentro do item). A soma
 * das quantidades a devolver e a refazer não passa do saldo; o abatimento vale sobre o que fica com
 * o cliente (saldo − o que volta nesta ocorrência).
 */
class DevolucaoOcorrenciaItem extends Model
{
    use HasBusinessScope;

    public const DESTINO_ESTOQUE = 'estoque';

    public const DESTINO_PERDA = 'perda';

    /**
     * Motivos do item (protótipo Devolução V3.2) e o destino PADRÃO de cada um (ADR 0465 decisão 6).
     * `perda` = entra no local da venda e sai num ajuste de perda; `estoque` = volta ao estoque.
     * O local do destino `estoque` é o local da venda, a não ser que a empresa aponte outro em
     * `devolucao_motivo_destinos` (por exemplo, "Avarias e retrabalho" para defeito).
     */
    public const MOTIVOS = [
        'defeito' => ['rotulo' => 'Defeito de fabricação', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'fornecedor' => ['rotulo' => 'Defeito do material do fornecedor', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'divergencia' => ['rotulo' => 'Divergência com o pedido', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'personalizado' => ['rotulo' => 'Personalizado sem reaproveitamento', 'destino_tipo' => self::DESTINO_PERDA],
        'desistencia' => ['rotulo' => 'Desistência do cliente', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'recusa' => ['rotulo' => 'Recusa no recebimento', 'destino_tipo' => self::DESTINO_ESTOQUE],
    ];

    /**
     * Causa = o setor responsável, separada do motivo (o que aconteceu). Lista fixa por enquanto
     * (proposta do Luiz, 2026-12-09); vai aos relatórios e ao razão da devolução.
     */
    public const CAUSAS = [
        'producao' => 'Produção',
        'arte' => 'Arte',
        'comercial' => 'Comercial',
        'transporte' => 'Transporte',
        'cliente' => 'Cliente',
        'nao_serviu' => 'Não serviu / trocou o tamanho',
        'arrependimento' => 'Não gostou / arrependimento',
    ];

    /** Causas do balcão da loja de roupa (UC-VLOJ-719): o relatório por causa só as mostra a quem as usa. */
    public const CAUSAS_DA_LOJA = ['nao_serviu', 'arrependimento'];

    public const RESOLUCAO_DEVOLVER = 'devolver';

    /** Onda 4. */
    public const RESOLUCAO_REFAZER = 'refazer';

    /** Onda 4. */
    public const RESOLUCAO_ABATER = 'abater';

    /** Onda 4. Não é gravado: o item fora da ocorrência simplesmente não entra. */
    public const RESOLUCAO_NAO_ENTRA = 'nao_entra';

    /**
     * Onda 8: item do acerto da consignação. Não aponta linha de venda nem de compra: aponta o item da
     * remessa (`consignacao_item_id`); `quantidade` = o que voltou (pode ser 0) e `quantidade_vendida`
     * = o que o revendedor vendeu; `total` = vendido × preço da remessa.
     */
    public const RESOLUCAO_CONSIGNACAO = 'consignacao';

    /** As resoluções que a tela grava (onda 4). */
    public const RESOLUCOES = [self::RESOLUCAO_DEVOLVER, self::RESOLUCAO_REFAZER, self::RESOLUCAO_ABATER];

    protected $table = 'devolucao_ocorrencia_itens';

    protected $guarded = ['id'];

    protected $casts = [
        'quantidade' => 'decimal:4',
        'quantidade_vendida' => 'decimal:4',
        'preco_unitario' => 'decimal:4',
        'total' => 'decimal:4',
        'percentual_abatimento' => 'decimal:2',
        'base_abatimento' => 'decimal:4',
    ];

    /**
     * @return BelongsTo<DevolucaoOcorrencia, $this>
     */
    public function ocorrencia(): BelongsTo
    {
        return $this->belongsTo(DevolucaoOcorrencia::class, 'ocorrencia_id');
    }

    /** O item muda o que a venda vale (entra no "Valor que sai da venda")? */
    public function tiraValorDaVenda(): bool
    {
        return in_array($this->resolucao, [self::RESOLUCAO_DEVOLVER, self::RESOLUCAO_ABATER], true);
    }

    /** Exatamente uma linha de origem (venda OU compra) e quantidade maior que zero. */
    public function linhaDeOrigemValida(): bool
    {
        $temVenda = $this->transaction_sell_line_id !== null;
        $temCompra = $this->purchase_line_id !== null;

        return $temVenda !== $temCompra && (float) $this->quantidade > 0;
    }
}
