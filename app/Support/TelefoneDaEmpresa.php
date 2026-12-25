<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * O telefone que a empresa já cadastrou na unidade, para páginas públicas em que a pessoa só tem o link
 * (US-NP-015). É contato da empresa, nunca de quem trabalha nela nem do paciente.
 */
final class TelefoneDaEmpresa
{
    public static function de(int $businessId): ?string
    {
        // SUPERADMIN: rota pública sem sessão; filtra pela empresa do link.
        $u = DB::table('business_locations')->where('business_id', $businessId)->whereNull('deleted_at')->where('is_active', 1)
            ->orderBy('id')->get(['mobile', 'alternate_number']);
        foreach ($u as $l) {
            foreach ([$l->mobile, $l->alternate_number] as $n) {
                if (strlen((string) preg_replace('/\D/', '', (string) $n)) >= 10) {
                    return trim((string) $n);
                }
            }
        }

        return null;
    }
}
