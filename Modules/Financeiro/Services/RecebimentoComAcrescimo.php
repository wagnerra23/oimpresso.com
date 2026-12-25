<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Services\Loja\AcrescimoPorAtraso;
use DomainException;
use Modules\Financeiro\Models\Titulo;

/**
 * Recebimento da parcela com multa e juros (chave `juros_no_crediario`). Decide quanto do valor recebido é
 * principal, multa e juros; quem grava é a baixa da Visão Unificada, nas colunas `juros` e `multa`, as mesmas
 * do boleto (OnCobrancaPagaCreateFinanceiroTitulo). Assim o acréscimo já entra no recebido, nos relatórios, no
 * imposto e na exportação contábil como receita à parte, e não abate o título.
 *
 * Com a chave ligada nada some: valor acima do devido é recusado com a conta na mensagem, em vez de cortado.
 */
final class RecebimentoComAcrescimo
{
    public const PERMISSAO_DISPENSAR = 'financeiro.juros.dispensar';

    /** Guardado no pedaço recebido: até que dia a parcela tinha pago antes dele. O estorno devolve. */
    public const ANTES = 'acrescimo_antes';

    public function __construct(private readonly AcrescimoPorAtraso $acrescimo) {}

    /** @return array{multa_pct: float, juros_mes_pct: float}|null null = regra desligada ou título a pagar */
    public function taxas(Titulo $titulo): ?array
    {
        return $titulo->tipo === 'receber' ? $this->acrescimo->taxas((int) $titulo->business_id) : null;
    }

    /**
     * @param  array{multa_pct: float, juros_mes_pct: float}  $taxas
     * @return array{dias: int, multa: int, juros: int} centavos
     */
    public function devido(Titulo $titulo, string $em, array $taxas): array
    {
        $meta = (array) ($titulo->metadata ?? []);

        return AcrescimoPorAtraso::calcular(self::centavos($titulo->valor_aberto), $titulo->vencimento->toDateString(), $em, $taxas,
            isset($meta[AcrescimoPorAtraso::PAGO_ATE]) ? (string) $meta[AcrescimoPorAtraso::PAGO_ATE] : null);
    }

    /**
     * @param  array{multa_pct: float, juros_mes_pct: float}  $taxas
     * @return array{principal: int, multa: int, juros: int, dispensado: int} centavos
     *
     * @throws DomainException quando o valor não cabe no que é devido
     */
    public function repartir(Titulo $titulo, ?float $informado, string $em, array $taxas, bool $dispensar): array
    {
        $aberto = self::centavos($titulo->valor_aberto);
        $d = $this->devido($titulo, $em, $taxas);
        $acrescimo = $d['multa'] + $d['juros'];
        $rs = fn (int $c) => 'R$ '.number_format($c / 100, 2, ',', '.');
        $conta = $rs($aberto).' + '.$rs($d['multa']).' de multa + '.$rs($d['juros']).' de juros = '.$rs($aberto + $acrescimo);
        [$multa, $juros] = $dispensar ? [0, 0] : [$d['multa'], $d['juros']];

        if ($informado === null) {
            // Sem valor informado não dá para saber se a pessoa cobrou o acréscimo: pergunta em vez de supor.
            if ($multa + $juros > 0) {
                throw new DomainException("Parcela vencida há {$d['dias']} ".($d['dias'] === 1 ? 'dia' : 'dias').". Informe o valor recebido: {$conta}.");
            }

            return ['principal' => $aberto, 'multa' => 0, 'juros' => 0, 'dispensado' => $dispensar ? $acrescimo : 0];
        }

        $recebido = self::centavos($informado);
        $r = AcrescimoPorAtraso::repartir($recebido, $aberto, $multa, $juros);
        if ($r === null) {
            throw new DomainException(match (true) {
                $recebido > $aberto + $multa + $juros && $multa + $juros > 0 => "O valor passa do devido: {$conta}.",
                $recebido > $aberto => 'O valor passa do que falta receber: '.$rs($aberto).'.',
                default => "O valor não cobre a multa e os juros. Devido hoje: {$conta}.",
            });
        }

        return $r + ['dispensado' => $dispensar ? $acrescimo : 0];
    }

    /** Baixa em partes: o que sobra já pagou multa e juros até `$em`; o pedaço recebido guarda como era antes. */
    public static function marcarPagoAte(Titulo $resto, Titulo $pedaco, string $em): void
    {
        $meta = (array) ($resto->metadata ?? []);
        $antes = $meta[AcrescimoPorAtraso::PAGO_ATE] ?? null;
        $meta[AcrescimoPorAtraso::PAGO_ATE] = $em;
        $resto->metadata = $meta;
        $doPedaco = (array) ($pedaco->metadata ?? []);
        unset($doPedaco[AcrescimoPorAtraso::PAGO_ATE]);
        $pedaco->metadata = $doPedaco + [self::ANTES => ['ate' => $antes, 'em' => $em]];
    }

    /** Estorno do pedaço: devolve à parcela de onde ele saiu a data de antes, se nada mais foi recebido depois. */
    public static function desmarcarPagoAte(Titulo $resto, Titulo $pedaco): void
    {
        $antes = ((array) ($pedaco->metadata ?? []))[self::ANTES] ?? null;
        $meta = (array) ($resto->metadata ?? []);
        if (! is_array($antes) || ($meta[AcrescimoPorAtraso::PAGO_ATE] ?? null) !== ($antes['em'] ?? null)) {
            return;
        }
        unset($meta[AcrescimoPorAtraso::PAGO_ATE]);
        if (! empty($antes['ate'])) {
            $meta[AcrescimoPorAtraso::PAGO_ATE] = $antes['ate'];
        }
        $resto->metadata = $meta;
        $resto->save();
    }

    public static function centavos(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }
}
