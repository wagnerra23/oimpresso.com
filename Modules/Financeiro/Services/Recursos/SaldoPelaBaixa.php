<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\AccountTransaction;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * A baixa move o saldo da conta escolhida (US-FIN-104). Só o que o núcleo não move: o pagamento da venda, da compra e da
 * despesa já entra na conta por lá, e a fatura recorrente é creditada pelo aviso do banco. Quando o pagamento da fatura
 * vem no arquivo de retorno (CNAB) não há esse aviso, e quem move o saldo é a baixa.
 */
final class SaldoPelaBaixa
{
    public const CHAVE = 'saldo_da_conta';

    /** Marca do movimento: é por ela que o estorno acha o que desfazer e que nada entra duas vezes. */
    private const MARCA = 'FIN-BX-';

    public static function vigiar(): void
    {
        TituloBaixa::created(fn (TituloBaixa $b) => app(self::class)->mover($b));
    }

    public function mover(TituloBaixa $b): void
    {
        $biz = (int) $b->business_id;
        if ($b->estorno_de_id !== null) {
            // O estorno desfaz o que a baixa moveu, mesmo com a função já desligada.
            $antes = AccountTransaction::where('reff_no', self::MARCA.$b->estorno_de_id)
                ->whereIn('account_id', DB::table('accounts')->where('business_id', $biz)->select('id'))->first();
            if ($antes !== null) {
                $this->gravar($b, (int) $antes->account_id, (float) $antes->amount, $antes->type === 'credit' ? 'debit' : 'credit', 'Desfeita');
            }

            return;
        }
        if ($b->conta_bancaria_id === null || $b->transaction_payment_id !== null
            || in_array($b->meio_pagamento, [...TituloBaixa::MEIOS_FORA_DO_CAIXA, 'retencao', 'advance'], true)
            || $this->creditadaPeloAviso($b, $biz)
            || ! app(RecursosDoFinanceiro::class)->ligado($biz, self::CHAVE)) {
            return;
        }
        $conta = DB::table('fin_contas_bancarias as c')->join('accounts as a', 'a.id', '=', 'c.account_id')
            ->where('c.business_id', $biz)->where('a.business_id', $biz)->where('c.id', $b->conta_bancaria_id)->value('a.id');
        $titulo = DB::table('fin_titulos')->where('business_id', $biz)->where('id', $b->titulo_id)->first(['tipo', 'numero']);
        $valor = round((float) $b->valor_baixa + (float) $b->juros + (float) $b->multa - (float) $b->desconto, 2);
        if ($conta !== null && $titulo !== null && $valor > 0) {
            $this->gravar($b, (int) $conta, $valor, $titulo->tipo === 'receber' ? 'credit' : 'debit', $titulo->tipo === 'receber' ? 'Recebida' : 'Paga', (string) $titulo->numero);
        }
    }

    /** O aviso do banco por API (Inter Pix, Asaas) já pôs o dinheiro da fatura na conta; o arquivo de retorno, não. */
    private function creditadaPeloAviso(TituloBaixa $b, int $biz): bool
    {
        if (! str_starts_with((string) $b->observacoes, BaixarTituloDaFaturaRecorrente::OBSERVACAO)) {
            return false;
        }

        $cobranca = $b->getAttribute('cobranca_id');

        return $cobranca === null || ! str_ends_with((string) DB::table('cobrancas as c')
            ->join('payment_gateway_credentials as g', 'g.id', '=', 'c.payment_gateway_credential_id')
            ->where('c.business_id', $biz)->where('g.business_id', $biz)->where('c.id', $cobranca)->value('g.gateway_key'), '_cnab');
    }

    private function gravar(TituloBaixa $b, int $conta, float $valor, string $lado, string $fez, string $numero = ''): void
    {
        /** @var AccountTransaction $mov */
        $mov = AccountTransaction::createAccountTransaction(['amount' => $valor, 'account_id' => $conta, 'type' => $lado, 'sub_type' => 'deposit',
            'operation_date' => $b->data_baixa->toDateString().' 12:00:00', 'created_by' => (int) $b->created_by, 'note' => trim("{$fez} no Financeiro {$numero}")]);
        $mov->forceFill(['reff_no' => self::MARCA.$b->id])->save();
    }
}
