<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Services\Sells\TurnoDoCaixa;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Dinheiro recebido ou pago no Financeiro passa pelo caixa aberto de quem recebeu (US-FIN-117), com `gaveta_completa` ligada.
 * Vale em toda porta que baixa à mão: Lançamentos, aplicativo, entrada de acordo, mensalidade, consulta e honorário.
 *
 * Fica de fora o que já entrou por outro caminho (pagamento da venda, aviso do banco) e o que roda sem ninguém logado: rotina
 * e importação não têm gaveta. Quem não tem caixa aberto recebe normalmente, e a tela diz que o dinheiro não entrou em nenhum.
 */
final class GavetaDaBaixa
{
    private const EM_DINHEIRO = 'dinheiro';

    /** @var array<int, string|null> por empresa, o que aconteceu com a última baixa deste pedido */
    private array $feito = [];

    private bool $parada = false;

    public function __construct(private readonly TurnoDoCaixa $turno, private readonly PagamentoDaVendaPeloFinanceiro $origens) {}

    public static function vigiar(): void
    {
        TituloBaixa::created(fn (TituloBaixa $b) => app(self::class)->passar($b));
    }

    public function passar(TituloBaixa $b): void
    {
        $biz = (int) $b->business_id;
        unset($this->feito[$biz]);
        if ($this->parada) {
            return;
        }
        if ($b->estorno_de_id !== null) {
            // Desfaz o que entrou, mesmo com a função já desligada.
            $this->turno->baixaDesfeita($biz, (int) $b->created_by, (int) $b->estorno_de_id);

            return;
        }
        if ($b->meio_pagamento !== self::EM_DINHEIRO || $b->transaction_payment_id !== null || $b->getAttribute('cobranca_id') !== null
            || (int) auth()->id() !== (int) $b->created_by) {
            return;
        }
        $tipo = DB::table('fin_titulos')->where('business_id', $biz)->where('id', $b->titulo_id)->value('tipo');
        $valor = round((float) $b->valor_baixa + (float) $b->juros + (float) $b->multa - (float) $b->desconto, 2);
        $this->feito[$biz] = $this->turno->daBaixa($biz, (int) $b->created_by, (int) $b->id, $tipo === 'receber', $valor, $b->data_baixa->toDateString(), $this->loja($biz, (int) $b->titulo_id));
    }

    /** O sinal que vira pagamento da venda troca de conta no Financeiro, mas o dinheiro segue na gaveta em que entrou. */
    public function semMexer(callable $gravar): void
    {
        $antes = $this->parada;
        $this->parada = true;
        try {
            $gravar();
        } finally {
            $this->parada = $antes;
        }
    }

    /** A frase para quem acabou de receber ou pagar em dinheiro. Vazia com a função desligada ou em outra forma. */
    public function aviso(int $businessId): string
    {
        return match ($this->feito[$businessId] ?? null) {
            'entrou' => '. Entrou no seu caixa aberto',
            'sem_caixa' => '. Não entrou em nenhum caixa: você não está com o caixa aberto',
            'outro_dia' => '. Não entrou no caixa: a data não é a do caixa aberto',
            default => '',
        };
    }

    /** Só a venda tem loja; com o caixa separado por loja, é no caixa dela que o dinheiro entra. */
    private function loja(int $biz, int $titulo): ?int
    {
        $origens = $this->origens->origensDoTitulo($biz, $titulo);
        $loja = $origens === [] ? null : DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->whereIn('id', $origens)->min('location_id');

        return $loja === null ? null : (int) $loja;
    }
}
