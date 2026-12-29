<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use App\Contracts\Fiscal\KitsDaNota;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/** A regra do kit na nota ({@see KitNaNota}) para o núcleo, sem o núcleo importar o módulo. */
final class KitsDaNotaNfeBrasil implements KitsDaNota
{
    public function daEmpresa(int $businessId): string
    {
        return FuncoesDoFiscal::ligada($businessId, KitNaNota::FUNCAO) ? KitNaNota::PECAS : KitNaNota::KIT;
    }

    public function emPecas(int $businessId, array $productIds): array
    {
        return array_keys(KitNaNota::modoDeCadaKit($businessId, array_combine($productIds, $productIds)), KitNaNota::PECAS, true);
    }

    public function repartir(array $kit, array $pecas): ?array
    {
        return KitNaNota::repartir($kit, $pecas);
    }
}
