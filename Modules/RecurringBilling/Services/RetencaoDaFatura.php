<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use InvalidArgumentException;
use Modules\NfeBrasil\Services\RetencoesNfseService;

/**
 * Retenção da mensalidade: o cliente que retém IR e/ou PIS/COFINS/CSLL paga o LÍQUIDO.
 *
 * Decisão [W] 2026-12-18 (itens 4 e 5 de memory/sessions/2026-12-18-rb-nfse-retencoes.md):
 * a fatura guarda o BRUTO (é o valor do serviço, o da NFS-e e o do título); o boleto, o Pix e a
 * conferência do pagamento usam o LÍQUIDO; o título no Financeiro mostra bruto / retido / líquido.
 *
 * Onde se marca: `rb_subscriptions.metadata.retencoes`, por assinatura, como o `invoiceSettings`
 * do Asaas. Contrato:
 *   { "ir_percentual": "1.50", "pis_cofins_csll": true }
 * - `ir_percentual`: texto com ponto decimal, até 2 casas, de 0 a 100. Ausente ou "0" = sem IR.
 *   É o percentual que o cliente informa; não há cálculo de lei aqui (confirmar com o contador).
 * - `pis_cofins_csll`: true = a conta da Lei 10.833/2003 do RetencoesNfseService (4,65%, dispensa
 *   até dez reais, prestador do Simples não retém). Fonte única dessa regra; não é duplicada.
 *
 * A retenção é calculada UMA vez, na geração da fatura, e congelada em `rb_invoices.metadata.retencao`
 * (centavos inteiros). Quem cobra lê o congelado via {@see self::aCobrarCentavos()}: mudar a
 * assinatura depois não muda fatura já gerada.
 *
 * REGRA MESTRE — valor: tudo em centavos inteiros, sem float. Arredonda meio centavo para cima.
 */
final class RetencaoDaFatura
{
    /**
     * Retenção de um bruto para a assinatura, ou null quando a assinatura não retém nada.
     *
     * @param  array<string, mixed>  $metadataAssinatura
     * @return array{ir:int, pis:int, cofins:int, csll:int, total:int, liquido:int, aviso:?string}|null
     */
    public function calcular(int $businessId, array $metadataAssinatura, int $brutoCentavos): ?array
    {
        $cfg = $metadataAssinatura['retencoes'] ?? null;
        if (! is_array($cfg) || $brutoCentavos <= 0) {
            return null;
        }

        $irBp = self::pontosBase($cfg['ir_percentual'] ?? null);
        $ir = intdiv($brutoCentavos * $irBp + 5000, 10000);

        $fed = ['pis' => 0, 'cofins' => 0, 'csll' => 0, 'aviso' => null];
        if (($cfg['pis_cofins_csll'] ?? false) === true) {
            // Quem marca a retenção declara que o cliente é PJ e que o serviço é do art. 30.
            $r = app(RetencoesNfseService::class)->calcularParaBusiness($businessId, $brutoCentavos, true, true);
            $fed = ['pis' => $r['pis'], 'cofins' => $r['cofins'], 'csll' => $r['csll'], 'aviso' => $r['aviso']];
        }

        $total = $ir + $fed['pis'] + $fed['cofins'] + $fed['csll'];
        if ($total <= 0) {
            return null;
        }
        if ($total >= $brutoCentavos) {
            throw new InvalidArgumentException('Retenção maior ou igual ao valor da fatura.');
        }

        return [
            'ir' => $ir, 'pis' => $fed['pis'], 'cofins' => $fed['cofins'], 'csll' => $fed['csll'],
            'total' => $total, 'liquido' => $brutoCentavos - $total, 'aviso' => $fed['aviso'],
        ];
    }

    /**
     * O que o cliente paga, em centavos: bruto da fatura menos a retenção congelada nela.
     * Fatura sem retenção (o caso de sempre) = o próprio valor.
     *
     * @param  array<string, mixed>|string|null  $metadataFatura  array (Model) ou JSON (DB::table)
     */
    public static function aCobrarCentavos(string|int|float $valor, array|string|null $metadataFatura): int
    {
        $bruto = Centavos::de(is_float($valor) ? number_format($valor, 2, '.', '') : $valor);

        return $bruto - self::retidoCentavos($metadataFatura, $bruto);
    }

    /** @param  array<string, mixed>|string|null  $metadataFatura */
    public static function retidoCentavos(array|string|null $metadataFatura, int $brutoCentavos): int
    {
        $meta = is_string($metadataFatura) ? (json_decode($metadataFatura, true) ?: []) : ($metadataFatura ?? []);
        $total = $meta['retencao']['total'] ?? 0;

        // Congelado pela própria geração; qualquer coisa fora disso não desconta nada.
        return is_int($total) && $total > 0 && $total < $brutoCentavos ? $total : 0;
    }

    /** "1.50" → 150. Vazio/ausente = 0. Formato fora do contrato lança: não adivinha percentual. */
    private static function pontosBase(mixed $percentual): int
    {
        if ($percentual === null || $percentual === '') {
            return 0;
        }
        $texto = trim((string) $percentual);
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $texto, $m) !== 1) {
            throw new InvalidArgumentException("ir_percentual inválido: '{$texto}'");
        }
        $bp = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        if ($bp > 10000) {
            throw new InvalidArgumentException("ir_percentual acima de 100: '{$texto}'");
        }

        return $bp;
    }
}
