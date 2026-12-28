<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Services\Loja\AcrescimoPorAtraso;
use App\Services\Loja\CobrancaDoAtraso;
use App\Services\Loja\LojaException;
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
     * O que o título deve hoje além do principal, em reais; nulo se nada (chave desligada, em dia ou só juros de zero).
     *
     * @return array{dias: int, multa: float, juros: float, total: float}|null
     */
    public function hoje(int $businessId, int $tituloId): ?array
    {
        // SUPERADMIN: também roda na página pública do link, sem sessão; o business_id de quem chama filtra.
        $t = Titulo::withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at')->find($tituloId);
        $taxas = $t === null || ! in_array($t->status, ['aberto', 'parcial'], true) ? null : $this->taxas($t);
        $d = $taxas === null ? null : $this->devido($t, now()->toDateString(), $taxas);

        return $d === null || $d['multa'] + $d['juros'] === 0 ? null
            : ['dias' => $d['dias'], 'multa' => $d['multa'] / 100, 'juros' => $d['juros'] / 100, 'total' => (self::centavos($t->valor_aberto) + $d['multa'] + $d['juros']) / 100];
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

    /**
     * Data anterior a hoje que deixa a multa e os juros menores: pede a permissão de dispensar, como na ficha e na venda
     * (UC-VLOJ-630). Devolve o que escrever na observação da baixa, ou nulo.
     *
     * @param  array{multa_pct: float, juros_mes_pct: float}  $taxas
     *
     * @throws DomainException
     */
    public function pelaData(Titulo $titulo, int $principal, string $em, array $taxas): ?string
    {
        $hoje = now()->toDateString();
        if ($em >= $hoje) {
            return null;
        }
        $soma = fn (array $d): int => $d['multa'] + $d['juros'];
        $tira = max(0, $soma($this->devido($titulo, $hoje, $taxas)) - $soma($this->devido($titulo, $em, $taxas)));
        try {
            return CobrancaDoAtraso::exigirPelaData((int) round($tira * $principal / max(1, self::centavos($titulo->valor_aberto))), $em);
        } catch (LojaException $e) {
            throw new DomainException($e->getMessage());
        }
    }

    /**
     * Trocar o vencimento, ou a parcela por outra, não apaga a multa e os juros que ela já deve (UC-VLOJ-782). null = pode:
     * a pessoa pode dispensar, o vencimento não foi para a frente, ou o acréscimo cobrado cobre o devido.
     *
     * @param  iterable<Titulo>  $titulos
     * @param  int  $cobrado  centavos de acréscimo já postos na parcela nova
     */
    public function recusaDeNovoPrazo(iterable $titulos, string $novo, ?\Illuminate\Contracts\Auth\Access\Authorizable $quem, string $oQue, int $cobrado = 0): ?string
    {
        if ($quem?->can(self::PERMISSAO_DISPENSAR)) {
            return null;
        }
        $some = 0;
        $desde = '';
        foreach ($titulos as $t) {
            $vencia = $t->vencimento->toDateString();
            $hoje = now()->toDateString();
            $taxas = in_array($t->status, ['aberto', 'parcial'], true) && $novo > $vencia && $vencia < $hoje ? $this->taxas($t) : null;
            if ($taxas === null) {
                continue;
            }
            $d = $this->devido($t, $hoje, $taxas);
            if ($d['multa'] + $d['juros'] > 0) {
                $some += $d['multa'] + $d['juros'];
                $desde = $desde === '' ? $vencia : min($desde, $vencia);
            }
        }

        return $some <= $cobrado ? null : CobrancaDoAtraso::textoDoPrazo($oQue, 'R$ '.number_format($some / 100, 2, ',', '.'), $desde);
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
