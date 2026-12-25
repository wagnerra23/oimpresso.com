<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\AcrescimoPorAtraso;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A receber / vencido / recebido da venda, lido do Financeiro (US-SELL-084 · UC-SH-15..17).
 *
 * Porte do `RecebimentoDaOs` da Comunicação Visual para a venda. Só LÊ. O título é do Financeiro (o
 * `TransactionObserver` dele cria `fin_titulos` com origem `venda` para a venda a receber) e a baixa
 * também: o botão "Receber" da gaveta chama a baixa que já existe (POST /financeiro/unificado/{id}/baixar),
 * com a permissão de lá. Nada de baixa é reimplementado aqui.
 *
 * Baixa parcial no Financeiro reduz o título da venda para o restante e cria um título filho quitado
 * (`titulo_pai_id`); por isso o aberto é a soma do `valor_aberto` dos títulos vivos da venda, e o recebido
 * é o total da venda menos esse aberto. Venda paga no caixa não vira título (o Financeiro cancela o que
 * houver): sem título vivo e `payment_status = paid`, a venda está recebida. Valores em centavos
 * inteiros para comparar. Tier 0: toda consulta com o `business_id` recebido.
 */
final class RecebimentoDaVenda
{
    /**
     * @return array{situacao: string, texto: string, valor_total: float, valor_recebido: float, valor_aberto: float, vencimento: string|null, recebido_em: string|null, titulo_id: int|null, conta_bancaria: bool}|null
     */
    public function recebivel(int $businessId, int $transactionId): ?array
    {
        $venda = DB::table('transactions')->where('business_id', $businessId)->where('id', $transactionId)
            ->where('type', 'sell')->first(['status', 'payment_status', 'final_total']);
        if ($venda === null) {
            return null;
        }
        $total = (int) round(((float) $venda->final_total) * 100);

        $base = ['valor_total' => self::reais($total), 'valor_recebido' => 0.0, 'valor_aberto' => self::reais($total),
            'vencimento' => null, 'recebido_em' => null, 'titulo_id' => null, 'conta_bancaria' => $this->temContaBancaria($businessId)];

        if ($venda->status !== 'final') {
            return ['situacao' => 'sem_titulo', 'texto' => 'Orçamento ou rascunho: ainda não há conta a receber.'] + $base;
        }
        if (! Schema::hasTable('fin_titulos')) {
            return ['situacao' => 'sem_titulo', 'texto' => 'O módulo Financeiro não está instalado: a venda está no núcleo, sem título a receber.'] + $base;
        }

        $titulos = DB::table('fin_titulos')->where('business_id', $businessId)
            ->where('origem', 'venda')->where('origem_id', $transactionId)->where('tipo', 'receber')
            ->whereNull('deleted_at')->where('status', '!=', 'cancelado')
            ->get(['id', 'status', 'valor_aberto', 'vencimento', 'metadata']);
        if ($titulos->isEmpty()) {
            return $venda->payment_status === 'paid'
                ? ['situacao' => 'recebido', 'texto' => 'Recebido no caixa.', 'valor_recebido' => self::reais($total), 'valor_aberto' => 0.0] + $base
                : ['situacao' => 'sem_titulo', 'texto' => 'A venda existe, mas o Financeiro ainda não criou o título a receber.'] + $base;
        }

        $abertos = $titulos->filter(fn ($t) => (int) round((float) $t->valor_aberto * 100) > 0
            && in_array($t->status, ['aberto', 'parcial'], true))->sortBy('vencimento')->values();
        $aberto = (int) $abertos->sum(fn ($t) => (int) round((float) $t->valor_aberto * 100));
        $recebido = max($total - $aberto, 0);

        $ids = $titulos->pluck('id')->map(fn ($v) => (int) $v)->all();
        $filhos = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('titulo_pai_id', $ids)
            ->whereNull('deleted_at')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $ultimaBaixa = Schema::hasTable('fin_titulo_baixas')
            ? DB::table('fin_titulo_baixas')->where('business_id', $businessId)
                ->whereIn('titulo_id', array_merge($ids, $filhos))->whereNull('estorno_de_id')->max('data_baixa')
            : null;

        $dados = array_merge($base, [
            'valor_recebido' => self::reais($recebido),
            'valor_aberto' => self::reais($aberto),
            'vencimento' => $abertos->isEmpty() ? null : substr((string) $abertos->first()->vencimento, 0, 10),
            'recebido_em' => $ultimaBaixa === null ? null : substr((string) $ultimaBaixa, 0, 10),
            'titulo_id' => $abertos->isEmpty() ? null : (int) $abertos->first()->id,
        ]);

        if ($abertos->isNotEmpty()) {
            $dados += $this->aCobrar($businessId, $abertos->first(), $aberto);
        }

        if ($aberto === 0) {
            return ['situacao' => 'recebido', 'texto' => 'Recebido.'] + $dados;
        }
        $vencido = $dados['vencimento'] !== null && $dados['vencimento'] < now()->toDateString();

        return [
            'situacao' => $vencido ? 'vencido' : 'a_receber',
            'texto' => ($vencido ? 'Vencido' : 'A receber').($recebido > 0 ? ' (recebido em parte)' : '').'.',
        ] + $dados;
    }

    /**
     * O que propor no campo Valor quando não é o aberto inteiro da venda: na venda em parcelas o botão recebe a
     * primeira em aberto (chave `crediario`), e a vencida leva a multa e os juros da loja (chave `juros_no_crediario`).
     *
     * @return array{valor_a_cobrar?: float}
     */
    private function aCobrar(int $businessId, object $titulo, int $abertoDaVenda): array
    {
        $principal = (int) round((float) $titulo->valor_aberto * 100);
        $acrescimo = 0;
        $taxas = app(AcrescimoPorAtraso::class)->taxas($businessId);
        if ($taxas !== null) {
            $meta = (array) json_decode((string) $titulo->metadata, true);
            $d = AcrescimoPorAtraso::calcular($principal, substr((string) $titulo->vencimento, 0, 10), now()->toDateString(), $taxas, $meta[AcrescimoPorAtraso::PAGO_ATE] ?? null);
            $acrescimo = $d['multa'] + $d['juros'];
        } elseif (! app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'crediario')) {
            return [];
        }

        return $principal + $acrescimo === $abertoDaVenda ? [] : ['valor_a_cobrar' => self::reais($principal + $acrescimo)];
    }

    /** Alguma emissão automática do NfeBrasil ligada (as duas nascem desligadas e assim ficam). */
    public static function emissaoLigada(): bool
    {
        return (bool) config('nfebrasil.auto_emission_on_sell_completed', false)
            || (bool) config('nfebrasil.auto_emission_on_invoice_paid', false);
    }

    private static function reais(int $centavos): float
    {
        return round($centavos / 100, 2);
    }

    /** A baixa do Financeiro recusa sem conta bancária; a tela avisa antes. */
    private function temContaBancaria(int $businessId): bool
    {
        return Schema::hasTable('fin_contas_bancarias')
            && DB::table('fin_contas_bancarias')->where('business_id', $businessId)->whereNull('deleted_at')->exists();
    }
}
