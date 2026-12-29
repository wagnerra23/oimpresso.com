<?php

declare(strict_types=1);

namespace App\Services\Sells;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A gaveta da venda oferece "Criar OS"? Só para a empresa cujo plano tem oficina, produção ou assistência: loja de roupa,
 * clínica e escritório não abrem OS a partir da venda.
 *
 * É o plano da empresa, quem quer que esteja olhando (o superadmin também vê como a empresa vê). Na dúvida, mostra:
 * sem licença lida, ou com OS já criada, a seção fica como era. Só lê.
 */
final class OrdemDeServicoNaVenda
{
    private const PACOTES = ['oficina_auto_module', 'producao_module', 'comunicacao_visual_module', 'repair_module', 'manufacturing_module'];

    public function aparece(int $businessId): bool
    {
        $licencas = \Modules\Superadmin\Services\LicencaDaEmpresa::class;
        if (! class_exists($licencas) || ! Schema::hasTable('subscriptions')) {
            return true; // sem planos nesta instalação, não há por onde restringir
        }
        $plano = $licencas::vigente($businessId)?->getAttribute('package_details');
        if (! is_array($plano) || $plano === []) {
            return true;
        }
        foreach (self::PACOTES as $pacote) {
            if (! empty($plano[$pacote])) {
                return true;
            }
        }

        return Schema::hasTable('service_orders')
            && DB::table('service_orders')->where('business_id', $businessId)->whereNotNull('transaction_id')->exists();
    }
}
