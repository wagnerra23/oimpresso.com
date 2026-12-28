<?php

namespace Modules\Financeiro\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Financeiro\Models\Concerns\AppendOnlyBuilder;
use Modules\Financeiro\Models\Concerns\BusinessScope;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Baixa (pagamento) de um título.
 * Imutável após criação — estorno cria nova row com estorno_de_id apontando.
 * Idempotência via UNIQUE (business_id, idempotency_key).
 */
class TituloBaixa extends Model
{
    use HasFactory, BusinessScope, LogsActivity;

    /** Encontro de contas (agrupamento, abatimento da devolução): quita sem dinheiro. */
    public const MEIO_COMPENSACAO = 'compensacao';

    /**
     * Baixa por perda (decisão [W] 2026-12-18): título a receber que nunca será pago. Quita o
     * título (entra na soma que zera o valor_aberto), não tem conta bancária e vai para a DRE
     * como despesa "Perdas com clientes" (DreService). Não é oferecida no lançamento manual.
     */
    public const MEIO_PERDA = 'perda';

    /**
     * Fonte única das baixas que NÃO são dinheiro: ficam fora de todo recebido/pago, fluxo
     * realizado, base do DAS e "o cliente pagou". `retencao` fica de fora desta lista de propósito
     * (tem regra própria, US-FIN-072).
     */
    public const MEIOS_SEM_CAIXA = [self::MEIO_COMPENSACAO, self::MEIO_PERDA];

    /**
     * Desconto concedido (decisão [W] 2026-12-22): a parte do título que o cliente não pagou por
     * desconto dado no recebimento (ex.: a sobra de centavos do desconto em % da venda). Quita o
     * título e conta para a situação da venda (o cliente pagou o combinado), mas não é dinheiro:
     * fica fora do caixa, do recebido, do DAS e da exportação contábil. Vai para a DRE como dedução
     * "Descontos concedidos", no mês da baixa. Fora de MEIOS_SEM_CAIXA de propósito: essa lista é
     * espelhada pela venda (PagamentoDaVendaPeloFinanceiro), e o desconto quita a venda.
     */
    public const MEIO_DESCONTO = 'desconto';

    /**
     * Pago com o crédito que nasceu de uma devolução (vale-troca do cliente, ou crédito com o fornecedor). O dinheiro
     * entrou (ou saiu) na venda ou na compra devolvida: contar de novo dobra o recebido (US-FIN-104). Quita o título e a
     * venda. O adiantamento depositado de verdade não é vale: segue `outro`, como sempre.
     */
    public const MEIO_VALE = 'vale';

    /** Baixas que não entram no caixa: as sem dinheiro, o desconto concedido e o vale. */
    public const MEIOS_FORA_DO_CAIXA = [self::MEIO_COMPENSACAO, self::MEIO_PERDA, self::MEIO_DESCONTO, self::MEIO_VALE];

    /** Baixas que não são recebimento: tiradas por semPerda() (perda, desconto concedido e vale). */
    public const MEIOS_NAO_RECEBIDOS = [self::MEIO_PERDA, self::MEIO_DESCONTO, self::MEIO_VALE];

    /**
     * Restringe a consulta às baixas que movimentaram dinheiro (tira MEIOS_FORA_DO_CAIXA). Serve para
     * Eloquent e Query Builder; `$coluna` vai qualificada quando há join/alias ("b.meio_pagamento").
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function somenteComCaixa($query, string $coluna = 'meio_pagamento')
    {
        return $query->where(fn ($q) => $q->whereNull($coluna)->orWhereNotIn($coluna, self::MEIOS_FORA_DO_CAIXA));
    }

    /**
     * Tira a perda e o desconto concedido (MEIOS_NAO_RECEBIDOS). Para as consultas que já contavam a
     * compensação como recebido/pago: a baixa por perda entra sem mudar o que elas mostravam antes (decisão [W] 2026-12-19 — mexer
     * na compensação não foi pedido e muda valor).
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function semPerda($query, string $coluna = 'meio_pagamento')
    {
        return $query->where(fn ($q) => $q->whereNull($coluna)->orWhereNotIn($coluna, self::MEIOS_NAO_RECEBIDOS));
    }

    /**
     * Só as baixas que valem: sem a linha do estorno e sem a baixa que foi estornada. Tirar só a
     * linha do estorno deixa o recebimento desfeito somando para sempre (UC-FUNI-25).
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function semEstornadas($query)
    {
        return $query->whereNull('fin_titulo_baixas.estorno_de_id')
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fin_titulo_baixas as estorno')
                ->whereColumn('estorno.estorno_de_id', 'fin_titulo_baixas.id')
                ->whereColumn('estorno.business_id', 'fin_titulo_baixas.business_id'));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['valor_baixa', 'data_baixa', 'meio_pagamento', 'titulo_id', 'conta_bancaria_id', 'estorno_de_id', 'cobranca_id'])
            ->dontSubmitEmptyLogs()
            ->useLogName('financeiro.baixa');
    }

    protected $table = 'fin_titulo_baixas';

    public $timestamps = false;  // só created_at

    protected $fillable = [
        'business_id', 'titulo_id', 'conta_bancaria_id',
        'valor_baixa', 'juros', 'multa', 'desconto',
        'data_baixa', 'meio_pagamento',
        'idempotency_key', 'transaction_payment_id', 'estorno_de_id',
        // US-FIN-086: cobrança (PaymentGateway) cujo pagamento gerou esta baixa. NULL na baixa manual.
        'cobranca_id',
        'observacoes', 'created_by',
        // Devolução V3.2 onda 4: a ocorrência (DV-xxxx) que causou a baixa de compensação.
        'devolucao_ocorrencia_id',
    ];

    protected $casts = [
        'valor_baixa' => 'decimal:4',
        'juros' => 'decimal:4',
        'multa' => 'decimal:4',
        'desconto' => 'decimal:4',
        'data_baixa' => 'date',
        'created_at' => 'datetime',
    ];

    public function titulo(): BelongsTo
    {
        return $this->belongsTo(Titulo::class, 'titulo_id');
    }

    public function contaBancaria(): BelongsTo
    {
        return $this->belongsTo(ContaBancaria::class, 'conta_bancaria_id');
    }

    public function estornoDe(): BelongsTo
    {
        return $this->belongsTo(TituloBaixa::class, 'estorno_de_id');
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return AppendOnlyBuilder<static>
     */
    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        /** @var AppendOnlyBuilder<static> $builder */
        $builder = new AppendOnlyBuilder($query);

        return $builder;
    }

    public function delete()
    {
        throw new \DomainException(
            'fin_titulo_baixas é append-only. Use estorno (BaixaService::estornar).'
        );
    }
}
