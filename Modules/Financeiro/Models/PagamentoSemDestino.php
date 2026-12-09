<?php

declare(strict_types=1);

namespace Modules\Financeiro\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Financeiro\Models\Concerns\BusinessScope;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Boleto pago que não virou baixa (US-FIN-089): o dinheiro entrou e o financeiro decide o destino.
 *
 * @property int $id
 * @property int $business_id
 * @property int $cobranca_id
 * @property int|null $titulo_id
 * @property string $motivo
 * @property string $valor_pago
 * @property \Illuminate\Support\Carbon $paga_em
 * @property string $status
 * @property string|null $resolucao
 */
class PagamentoSemDestino extends Model
{
    use BusinessScope, LogsActivity;

    /** O título de origem já estava quitado (ex.: dois boletos do mesmo título pagos). */
    public const MOTIVO_TITULO_QUITADO = 'titulo_quitado';

    /** O título de origem foi cancelado e o boleto seguiu vivo no banco. */
    public const MOTIVO_TITULO_CANCELADO = 'titulo_cancelado';

    /** A cobrança aponta para um título que não existe nesta empresa. */
    public const MOTIVO_TITULO_NAO_ENCONTRADO = 'titulo_nao_encontrado';

    /** O título estava aberto, mas a empresa não tem conta bancária resolvida para a baixa. */
    public const MOTIVO_SEM_CONTA = 'sem_conta';

    public const STATUS_PENDENTE = 'pendente';

    protected $table = 'fin_pagamentos_sem_destino';

    protected $fillable = [
        'business_id', 'cobranca_id', 'titulo_id', 'motivo', 'valor_pago', 'paga_em',
        'status', 'resolucao', 'resolvido_por', 'resolvido_em',
    ];

    protected $casts = [
        'valor_pago' => 'decimal:4',
        'paga_em' => 'date',
        'resolvido_em' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'motivo', 'valor_pago', 'resolucao'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('financeiro.pagamento_sem_destino');
    }
}
