<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use InvalidArgumentException;

/**
 * Chaves por empresa das regras de loja (pedido do [W] em 2026-12-24: função nova nasce desligada).
 *
 * Guardadas em `business.common_settings.regras_da_loja`. Regra ausente = desligada: a empresa que não
 * ligou nada segue exatamente como antes. Liga e desliga com `php artisan loja:regras`.
 * Tier 0: a empresa é sempre explícita.
 */
final class RegrasDaLoja
{
    public const GRUPO = 'regras_da_loja';

    /** Regra => o que muda quando a empresa liga. */
    public const REGRAS = [
        'promocao_no_caixa' => 'A promoção cadastrada em Descontos vale no caixa: a busca traz o preço com desconto.',
        'desconto_do_item_no_limite' => 'O desconto dado no item também conta no limite de desconto da vendedora.',
        'bloqueio_por_atraso' => 'Venda a prazo é recusada para cliente com parcela vencida há mais dias que o permitido (número de dias).',
        'comissao_desconta_devolucao' => 'Na comissão por valor recebido, o que voltou ao cliente sai da base.',
        'transito_fora_do_saldo' => 'Transferência em trânsito já baixa a loja de origem; o destino só soma ao receber.',
        'conferir_loja_ao_gravar' => 'Venda, compra e transferência só gravam em loja que o usuário tem permissão de usar.',
        'tabela_por_loja' => 'Trocar a loja no caixa troca a tabela de preço para a daquela loja.',
        'alerta_por_tamanho' => 'O aviso de estoque baixo olha cada tamanho e cor, e não a soma do produto.',
        'troca_pelo_valor_pago' => 'A troca e a devolução creditam o que a cliente pagou na peça que teve desconto na linha.',
        'aniversario_da_ficha_na_regua' => 'A régua de relacionamento usa o aniversário preenchido na ficha do cliente.',
    ];

    public function ligada(int $businessId, string $regra): bool
    {
        return (bool) $this->valor($businessId, $regra);
    }

    /** Valor cru da regra (número de dias, por exemplo). Nulo = desligada. */
    public function valor(int $businessId, string $regra): mixed
    {
        $this->conhecida($regra);

        return $this->todas($businessId)[$regra] ?? null;
    }

    /** @return array<string, mixed> só o que a empresa gravou */
    public function todas(int $businessId): array
    {
        // value() lê a coluna crua (o cast do model não roda): JSON em texto.
        $bruto = Business::query()->whereKey($businessId)->value('common_settings');
        $config = is_array($bruto) ? $bruto : (array) json_decode((string) $bruto, true);

        return is_array($config[self::GRUPO] ?? null) ? $config[self::GRUPO] : [];
    }

    /** Liga (true ou um número), ou desliga (false/nulo). */
    public function definir(int $businessId, string $regra, bool|int|null $valor): void
    {
        $this->conhecida($regra);
        $business = Business::query()->findOrFail($businessId);
        $config = (array) ($business->common_settings ?? []);
        $regras = is_array($config[self::GRUPO] ?? null) ? $config[self::GRUPO] : [];
        if ($valor === null || $valor === false || $valor === 0) {
            unset($regras[$regra]);
        } else {
            $regras[$regra] = $valor;
        }
        $config[self::GRUPO] = $regras;
        $business->common_settings = $config;
        $business->save();
    }

    private function conhecida(string $regra): void
    {
        if (! array_key_exists($regra, self::REGRAS)) {
            throw new InvalidArgumentException("Regra de loja desconhecida: {$regra}");
        }
    }
}
