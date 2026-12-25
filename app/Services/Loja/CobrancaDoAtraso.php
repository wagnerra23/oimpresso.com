<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Multa e juros quando a dívida é recebida fora da tela do Financeiro: pela ficha da cliente, pela venda e pela API
 * (chave `juros_no_crediario`, UC-VLOJ-590 a 595).
 *
 * ⚠️ TIER 0 — VALOR. A conta é a do AcrescimoPorAtraso, a mesma do Financeiro, em centavos:
 *   - parcela a parcela, a que vence antes primeiro; em cada uma, multa e juros antes do principal;
 *   - o que não cobre a multa e os juros de uma parcela é recusado com a conta, nunca cortado;
 *   - no pagamento da venda, `amount` é só o principal (é ele que quita a venda); multa e juros vão em colunas próprias, e
 *     delas para as mesmas colunas da baixa do Financeiro. Entrou no caixa: a soma das três.
 */
final class CobrancaDoAtraso
{
    /** A mesma permissão da tela do Financeiro. */
    public const PERMISSAO_DISPENSAR = 'financeiro.juros.dispensar';

    public function __construct(private readonly AcrescimoPorAtraso $acrescimo, private readonly DividaDoCliente $divida) {}

    public function ligada(int $businessId): bool
    {
        return $this->acrescimo->taxas($businessId) !== null;
    }

    /** A pessoa pediu para dispensar a multa e os juros? Sem a permissão, 403. Com a chave desligada não há o que dispensar. */
    public static function dispensa(Request $request, int $businessId): bool
    {
        if (! $request->boolean('dispensar_acrescimo') || ! app(self::class)->ligada($businessId)) {
            return false;
        }
        abort_unless((bool) $request->user()?->can(self::PERMISSAO_DISPENSAR), 403, 'Seu usuário não pode dispensar multa e juros.');

        return true;
    }

    /**
     * O que cada parcela em aberto da cliente deve em `$em`; só as da `$venda`, se informada. Com a chave desligada, multa e
     * juros são zero.
     *
     * @return list<array{venda: Transaction, valor: int, vencimento: string, titulo: int|null, dias: int, multa: int, juros: int}> centavos
     */
    public function parcelas(int $businessId, int $contactId, string $em, ?int $venda = null): array
    {
        $taxas = $this->acrescimo->taxas($businessId);
        $saida = [];
        foreach ($this->divida->parcelas($businessId, $contactId) as $p) {
            if ($venda !== null && (int) $p['venda']->id !== $venda) {
                continue;
            }
            $d = ['dias' => 0, 'multa' => 0, 'juros' => 0];
            if ($taxas !== null) {
                $pagoAte = $p['titulo'] === null ? $this->pagoAteSemTitulo((int) $p['venda']->id) : $p['pago_ate'];
                $d = AcrescimoPorAtraso::calcular($p['valor'], $p['vencimento'], $em, $taxas, $pagoAte);
            }
            $saida[] = ['venda' => $p['venda'], 'valor' => $p['valor'], 'vencimento' => $p['vencimento'], 'titulo' => $p['titulo']] + $d;
        }

        return $saida;
    }

    /**
     * Reparte o recebido pelas parcelas, na ordem. O que passar de tudo volta em `sobra`.
     *
     * @template T of array{valor: int, multa: int, juros: int, dias: int, vencimento: string}
     *
     * @param  list<T>  $parcelas
     * @return array{partes: list<array{parcela: T, principal: int, multa: int, juros: int, dispensado: int}>, sobra: int}
     *
     * @throws LojaException o que resta não cobre a multa e os juros da parcela seguinte
     */
    public static function repartir(array $parcelas, int $recebido, bool $dispensar): array
    {
        $partes = [];
        $resto = $recebido;
        foreach ($parcelas as $p) {
            if ($resto <= 0) {
                break;
            }
            [$multa, $juros] = $dispensar ? [0, 0] : [$p['multa'], $p['juros']];
            if ($resto <= $multa + $juros) {
                $ate = $recebido - $resto;
                throw new LojaException('O valor não cobre a multa e os juros da parcela vencida em '.Carbon::parse($p['vencimento'])->format('d/m/Y').': '
                    .self::conta($p['valor'], $multa, $juros).'. Receba '.($ate > 0 ? self::rs($ate).' (até a parcela anterior) ou ' : '').'mais de '.self::rs($ate + $multa + $juros).'.');
            }
            $principal = min($resto - $multa - $juros, $p['valor']);
            $resto -= $principal + $multa + $juros;
            $partes[] = ['parcela' => $p, 'principal' => $principal, 'multa' => $multa, 'juros' => $juros,
                'dispensado' => $dispensar ? $p['multa'] + $p['juros'] : 0];
        }

        return ['partes' => $partes, 'sobra' => $resto];
    }

    /**
     * O pagamento de uma venda: quanto do recebido é principal, multa e juros. null = nada a cobrar nem a dispensar, e o
     * pagamento segue como sempre.
     *
     * @return array{amount: float, acrescimo_multa: float|null, acrescimo_juros: float|null, acrescimo_detalhe: string, note: string|null}|null
     *
     * @throws LojaException quando o valor não cabe no que é devido
     */
    public function doPagamento(Transaction $venda, float $recebido, string $em, bool $dispensar, ?string $nota): ?array
    {
        $biz = (int) $venda->business_id;
        if ($venda->getRawOriginal('type') !== 'sell' || $venda->getRawOriginal('sub_type') === 'bonificacao' || empty($venda->contact_id) || ! $this->ligada($biz)) {
            return null;
        }
        // Dois envios ao mesmo tempo entram em fila, e o segundo vê o que o primeiro gravou.
        Contact::query()->where('business_id', $biz)->whereKey($venda->contact_id)->lockForUpdate()->first(['id']);
        $parcelas = $this->parcelas($biz, (int) $venda->contact_id, $em, (int) $venda->id);
        if (array_sum(array_column($parcelas, 'multa')) + array_sum(array_column($parcelas, 'juros')) === 0) {
            return null;
        }
        $r = self::repartir($parcelas, (int) round($recebido * 100), $dispensar);
        if ($r['sobra'] > 0) {
            [$multa, $juros] = $dispensar ? [0, 0] : [array_sum(array_column($parcelas, 'multa')), array_sum(array_column($parcelas, 'juros'))];
            throw new LojaException('O valor passa do devido: '.self::conta((int) array_sum(array_column($parcelas, 'valor')), (int) $multa, (int) $juros).'.');
        }

        return self::campos($r['partes'], $em, $nota);
    }

    /**
     * As colunas do pagamento, somando as partes dele.
     *
     * @param  list<array{parcela: array<string, mixed>, principal: int, multa: int, juros: int, dispensado: int}>  $partes
     * @return array{amount: float, acrescimo_multa: float|null, acrescimo_juros: float|null, acrescimo_detalhe: string, note: string|null}|null
     */
    public static function campos(array $partes, string $em, ?string $nota): ?array
    {
        $soma = fn (string $k): int => (int) array_sum(array_column($partes, $k));
        $dispensado = $soma('dispensado');
        if ($soma('multa') + $soma('juros') + $dispensado === 0) {
            return null;
        }
        // Só a parcela que ficou com parte em aberto guarda a data: as quitadas não cobram mais nada.
        $emAberto = array_values(array_filter(array_map(fn (array $p) => $p['parcela']['titulo'] !== null && $p['principal'] < $p['parcela']['valor']
            && $p['multa'] + $p['juros'] + $p['dispensado'] > 0 ? (int) $p['parcela']['titulo'] : null, $partes)));
        $nota = trim((string) $nota);
        if ($dispensado > 0) {
            $nota = mb_substr($nota, 0, 130).($nota === '' ? '' : ' · ').'multa e juros dispensados: '.self::rs($dispensado);
        }

        return ['amount' => $soma('principal') / 100, 'acrescimo_multa' => $soma('multa') / 100, 'acrescimo_juros' => $soma('juros') / 100,
            'acrescimo_detalhe' => (string) json_encode(['em' => $em, 'dispensado' => $dispensado, 'titulos' => $emAberto]), 'note' => $nota === '' ? null : $nota];
    }

    /** Depois de gravar: a parcela paga em parte já pagou multa e juros até o dia; o pagamento guarda a data de antes. */
    public static function marcar(TransactionPayment $pagamento): void
    {
        $d = self::detalhe($pagamento);
        $antes = [];
        foreach ($d['titulos'] ?? [] as $id) {
            $t = DB::table('fin_titulos')->where('business_id', $pagamento->business_id)->where('id', $id)->lockForUpdate()->first(['metadata']);
            if ($t === null) {
                continue;
            }
            $meta = (array) json_decode((string) $t->metadata, true);
            $antes[$id] = $meta[AcrescimoPorAtraso::PAGO_ATE] ?? null;
            $meta[AcrescimoPorAtraso::PAGO_ATE] = $d['em'];
            DB::table('fin_titulos')->where('id', $id)->update(['metadata' => json_encode($meta)]);
        }
        if ($antes !== []) {
            DB::table('transaction_payments')->where('id', $pagamento->id)->update(['acrescimo_detalhe' => json_encode($d + ['antes' => $antes])]);
        }
    }

    /** Pagamento apagado: a parcela volta a dever desde a data de antes, se nada mais foi recebido depois. */
    public static function desmarcar(TransactionPayment $pagamento): void
    {
        $d = self::detalhe($pagamento);
        foreach ($d['antes'] ?? [] as $id => $antes) {
            $t = DB::table('fin_titulos')->where('business_id', $pagamento->business_id)->where('id', $id)->lockForUpdate()->first(['metadata']);
            $meta = (array) json_decode((string) ($t->metadata ?? ''), true);
            if ($t === null || ($meta[AcrescimoPorAtraso::PAGO_ATE] ?? null) !== ($d['em'] ?? '')) {
                continue;
            }
            unset($meta[AcrescimoPorAtraso::PAGO_ATE]);
            DB::table('fin_titulos')->where('id', $id)->update(['metadata' => json_encode($antes === null ? $meta : $meta + [AcrescimoPorAtraso::PAGO_ATE => $antes])]);
        }
    }

    /**
     * O que a tela mostra antes de receber.
     *
     * @param  list<array{valor: int, multa: int, juros: int, dias: int, vencimento: string}>  $parcelas
     * @return array{principal: float, multa: float, juros: float, total: float, parcelas: list<array{vencimento: string, principal: float, dias: int, multa: float, juros: float, total: float}>}
     */
    public static function resumo(array $parcelas): array
    {
        $soma = fn (string $k): int => (int) array_sum(array_column($parcelas, $k));

        return ['principal' => $soma('valor') / 100, 'multa' => $soma('multa') / 100, 'juros' => $soma('juros') / 100,
            'total' => ($soma('valor') + $soma('multa') + $soma('juros')) / 100,
            'parcelas' => array_map(fn (array $p) => ['vencimento' => $p['vencimento'], 'principal' => $p['valor'] / 100, 'dias' => $p['dias'],
                'multa' => $p['multa'] / 100, 'juros' => $p['juros'] / 100, 'total' => ($p['valor'] + $p['multa'] + $p['juros']) / 100], $parcelas)];
    }

    private static function conta(int $principal, int $multa, int $juros): string
    {
        return $multa + $juros === 0 ? self::rs($principal)
            : self::rs($principal).' + '.self::rs($multa).' de multa + '.self::rs($juros).' de juros = '.self::rs($principal + $multa + $juros);
    }

    private static function rs(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }

    /** @return array{em?: string, dispensado?: int, titulos?: list<int>, antes?: array<int, string|null>} */
    private static function detalhe(TransactionPayment $pagamento): array
    {
        return (array) json_decode((string) ($pagamento->getAttributes()['acrescimo_detalhe'] ?? ''), true);
    }

    /** Venda sem título no Financeiro: o dia até quando pagou é o do último pagamento que levou (ou dispensou) acréscimo. */
    private function pagoAteSemTitulo(int $vendaId): ?string
    {
        $ultimo = DB::table('transaction_payments')->where('transaction_id', $vendaId)->whereNotNull('acrescimo_detalhe')->max('paid_on');

        return $ultimo === null ? null : substr((string) $ultimo, 0, 10);
    }
}
