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
 * @property string|null $valor_restante
 * @property int|null $destino_titulo_id
 * @property int|null $destino_baixa_id
 * @property int|null $resolvido_por
 * @property \Illuminate\Support\Carbon|null $resolvido_em
 */
class PagamentoSemDestino extends Model
{
    use BusinessScope, LogsActivity;

    /**
     * Boleto pago inteiro depois de o cliente já ter pago uma parte, ou de o valor ter caído: o que faltava foi
     * baixado, e a pendência é só a sobra (`valor_restante`).
     */
    public const MOTIVO_PAGO_A_MAIS = 'pago_a_mais';

    /** O título de origem já estava quitado (ex.: dois boletos do mesmo título pagos). */
    public const MOTIVO_TITULO_QUITADO = 'titulo_quitado';

    /** O título de origem foi cancelado e o boleto seguiu vivo no banco. */
    public const MOTIVO_TITULO_CANCELADO = 'titulo_cancelado';

    /** A cobrança aponta para um título que não existe nesta empresa. */
    public const MOTIVO_TITULO_NAO_ENCONTRADO = 'titulo_nao_encontrado';

    /** O título estava aberto, mas a empresa não tem conta bancária resolvida para a baixa. */
    public const MOTIVO_SEM_CONTA = 'sem_conta';

    /** A cobrança estava cancelada aqui e mesmo assim foi paga no banco. */
    public const MOTIVO_COBRANCA_CANCELADA = 'cobranca_cancelada';

    /** A venda foi cancelada, e o aviso de pagamento da cobrança dela chegou depois (US-FIN-116). */
    public const MOTIVO_VENDA_CANCELADA = 'venda_cancelada';

    /** O boleto da mensalidade foi pago por menos que a fatura: ela segue em aberto até alguém decidir. */
    public const MOTIVO_PAGO_A_MENOS = 'pago_a_menos';

    /** O cliente pagou, a conta foi baixada, e depois o banco devolveu o dinheiro: estorno ou contestação do cartão (US-FIN-103). */
    public const MOTIVO_DEVOLVIDO_PELO_BANCO = 'devolvido_pelo_banco';

    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_RESOLVIDO = 'resolvido';

    /** O dinheiro baixou outro título a receber da mesma empresa. */
    public const RESOLUCAO_OUTRO_TITULO = 'baixado_em_outro_titulo';

    /** Vira título a pagar ao cliente; o financeiro paga pelo fluxo normal de contas a pagar. */
    public const RESOLUCAO_DEVOLVER = 'devolver_ao_cliente';

    /** O banco devolveu e o cliente ficou devendo: saída registrada e conta nova a receber. */
    public const RESOLUCAO_COBRAR_DE_NOVO = 'cobrar_de_novo';

    /** O banco devolveu e fica assim: só a saída registrada. */
    public const RESOLUCAO_SO_DEVOLVIDO = 'so_devolvido';

    /** A contestação foi vencida: nada saiu. */
    public const RESOLUCAO_DINHEIRO_FICOU = 'dinheiro_ficou';

    protected $table = 'fin_pagamentos_sem_destino';

    protected $fillable = [
        'business_id', 'cobranca_id', 'titulo_id', 'motivo', 'valor_pago', 'valor_restante', 'paga_em',
        'status', 'resolucao', 'destino_titulo_id', 'destino_baixa_id', 'resolvido_por', 'resolvido_em',
    ];

    protected $casts = [
        'valor_pago' => 'decimal:4',
        'valor_restante' => 'decimal:4',
        'paga_em' => 'date',
        'resolvido_em' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'motivo', 'valor_pago', 'valor_restante', 'resolucao', 'destino_titulo_id', 'destino_baixa_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('financeiro.pagamento_sem_destino');
    }

    /** Quanto ainda falta destinar, em centavos (nulo = nada destinado: vale o pago). */
    public function restanteCentavos(): int
    {
        return (int) round(((float) ($this->valor_restante ?? $this->valor_pago)) * 100);
    }
}
