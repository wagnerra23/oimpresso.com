<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Exceptions\SellReturnExceedsSold;
use App\Transaction;

/**
 * O desconto da venda na devolução (2026-12-23, caso DV-0005 da Rota Livre).
 *
 * Regra: a devolução devolve o VALOR PAGO. O desconto geral da venda vale para os itens que voltam,
 * proporcional, seja ele lançado em percentual ou em valor fixo (antes, o fixo não vinha: a mesma
 * troca dava valores diferentes conforme o caixa lançou a venda). Quem registra pode devolver mais
 * (ex.: pelo preço da peça, "etiqueta por etiqueta"), mas precisa dizer por quê: o motivo fica na
 * ocorrência (`desconto_motivo`) e quem decidiu é o `created_by` dela.
 *
 * - Percentual da venda fora de 0–100 (gravação com o ponto lido como milhar: 5093 em vez de 5,093)
 *   é ILEGÍVEL: a tela avisa e não sugere nada, e a trava não se aplica (não há referência segura).
 * - Desconto MAIOR que o da venda (devolver menos) não pede motivo.
 *
 * Só conferência: a conta do total continua a do `calculateInvoiceTotal` (OcorrenciaDevolucaoVenda).
 */
final class DescontoDaVendaNaDevolucao
{
    /** Folga de arredondamento, em reais. */
    private const FOLGA = 0.01;

    /**
     * O desconto geral da venda como percentual do subtotal. 0 sem desconto; null quando o número
     * gravado não pode ser um percentual de verdade.
     */
    public function percentual(Transaction $venda): ?float
    {
        $tipo = (string) $venda->getAttribute('discount_type');
        $valor = (float) $venda->getAttribute('discount_amount');
        if ($valor <= 0) {
            return 0.0;
        }
        if ($tipo === 'percentage') {
            return $valor <= 100 ? round($valor, 4) : null;
        }
        $subtotal = (float) $venda->getAttribute('total_before_tax');
        if ($subtotal <= 0) {
            return null;
        }
        $pct = $valor / $subtotal * 100;

        return $pct <= 100 ? round($pct, 4) : null;
    }

    /**
     * O que a tela mostra no aviso e usa como sugestão do campo Desconto.
     *
     * @return array{tem_desconto:bool, legivel:bool, tipo:string, valor:float, percentual:?float}
     */
    public function situacao(Transaction $venda): array
    {
        $pct = $this->percentual($venda);

        return [
            'tem_desconto' => $pct === null || $pct > 0,
            'legivel' => $pct !== null,
            'tipo' => (string) $venda->getAttribute('discount_type') === 'percentage' ? 'percentage' : 'fixed',
            'valor' => round((float) $venda->getAttribute('discount_amount'), 4),
            'percentual' => $pct,
        ];
    }

    /** O desconto que dá o valor pago para um subtotal de itens devolvidos. */
    public function esperado(float $subtotal, float $percentual): float
    {
        return round($subtotal * $percentual / 100, 2);
    }

    /** O subtotal dos itens que voltam: o abatimento soma por fora e não leva desconto. */
    public function subtotal(DevolucaoOcorrencia $ocorrencia): float
    {
        return (float) $ocorrencia->total_antes_imposto - (float) $ocorrencia->abatimento_total;
    }

    /**
     * Como a tela reabre o desconto do rascunho: em % quando ele é o da venda (assim acompanha os
     * itens se a pessoa mudar a quantidade), em valor quando foi mudado à mão.
     *
     * @return array{tipo:string, valor:float}
     */
    public function paraReabrir(Transaction $venda, DevolucaoOcorrencia $ocorrencia): array
    {
        $pct = $this->percentual($venda);
        $dado = round((float) $ocorrencia->desconto_valor, 2);
        if ($pct !== null && $pct > 0 && abs($dado - $this->esperado($this->subtotal($ocorrencia), $pct)) <= self::FOLGA) {
            return ['tipo' => 'percentage', 'valor' => $pct];
        }

        return ['tipo' => 'fixed', 'valor' => $dado];
    }

    /**
     * Devolvendo mais que o valor pago, grava o motivo (e, com `$exigir`, recusa sem ele); senão
     * limpa. O rascunho grava sem exigir; concluir e confirmar exigem.
     *
     * Com o pedido em % (`$pedido`), compara os percentuais: o mesmo da venda nunca pede motivo,
     * qualquer que seja o arredondamento do subtotal. Em valor, compara os reais com 1 centavo de folga.
     *
     * @param  array{desconto_tipo?:string, desconto_valor?:float}|null  $pedido
     *
     * @throws SellReturnExceedsSold sem motivo para devolver mais que o valor pago
     */
    public function conferir(Transaction $venda, DevolucaoOcorrencia $ocorrencia, ?string $motivo, bool $exigir = true, ?array $pedido = null): void
    {
        $motivo = $motivo === null ? '' : trim($motivo);
        $pct = $this->percentual($venda);
        $esperado = $pct === null ? 0.0 : $this->esperado($this->subtotal($ocorrencia), $pct);
        $dado = round((float) $ocorrencia->desconto_valor, 2);
        $emPercentual = ($pedido['desconto_tipo'] ?? null) === 'percentage';
        $aMais = $pct !== null && $pct > 0 && ($emPercentual
            ? (float) ($pedido['desconto_valor'] ?? 0) + 0.00005 < $pct
            : $dado + self::FOLGA + 0.0001 < $esperado);

        if ($exigir && $aMais && $motivo === '') {
            throw new SellReturnExceedsSold(sprintf(
                'A venda teve %s%% de desconto: pelo valor pago, o desconto da devolução é R$ %s. '
                .'Para devolver mais (desconto de R$ %s), informe o motivo.',
                self::br($pct, 2),
                self::br($esperado, 2),
                self::br($dado, 2),
            ));
        }

        $novo = $aMais && $motivo !== '' ? mb_substr($motivo, 0, 255) : null;
        if ($ocorrencia->getAttribute('desconto_motivo') !== $novo) {
            $ocorrencia->setAttribute('desconto_motivo', $novo);
            $ocorrencia->save();
        }
    }

    private static function br(float $n, int $casas): string
    {
        return number_format($n, $casas, ',', '.');
    }
}
