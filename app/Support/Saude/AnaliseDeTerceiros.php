<?php

declare(strict_types=1);

namespace App\Support\Saude;

use App\Services\Espaco\EspacoDaEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Empresa que guarda dado de saúde não carrega análise de terceiros (Microsoft Clarity, ADR 0191):
 * empresa com o pacote Fisio (prontuário de fisioterapia), espaço da associação, clínica do módulo Clinica
 * e empresa com assinatura VivaFibro (PR C1 · ADR 0476).
 * Dado de saúde não vai para session replay de fornecedor, nem mascarado.
 */
final class AnaliseDeTerceiros
{
    /** @var array<int, string|null> */
    private static array $memo = [];

    public static function bloqueada(int $businessId): bool
    {
        return self::motivo($businessId) !== null;
    }

    /** Por que a empresa não carrega análise de terceiros (fisio|espaco|clinica|vivafibro|erro) ou null. */
    public static function motivo(int $businessId): ?string
    {
        if ($businessId <= 0) {
            return null;
        }
        if (! array_key_exists($businessId, self::$memo)) {
            self::$memo[$businessId] = self::calcular($businessId);
        }

        return self::$memo[$businessId];
    }

    public static function esquecer(): void
    {
        self::$memo = [];
    }

    private static function calcular(int $businessId): ?string
    {
        try {
            // Pacote com prontuário (Fisio): lido do package_details da assinatura ativa, como o espaço.
            if (self::pacoteTem($businessId, 'fisio_module')) {
                return 'fisio';
            }
            // Espaço da empresa (ADR 0475): a mesma regra do menu e da rota (pacote ou detector do módulo).
            if (app(EspacoDaEmpresa::class)->chave($businessId) !== null) {
                return 'espaco';
            }
            if (Schema::hasTable('clinica_clinicas') && DB::table('clinica_clinicas')->where('business_id', $businessId)->exists()) {
                return 'clinica';
            }
            if (Schema::hasTable('assoc_associacoes') && Schema::hasColumn('assoc_associacoes', 'assinatura_id')
                && DB::table('assoc_associacoes')->where('empresa_id', $businessId)->whereNotNull('assinatura_id')->exists()) {
                return 'vivafibro';
            }
        } catch (Throwable) {
            return 'erro'; // na dúvida, não manda nada a terceiros
        }

        return null;
    }

    private static function pacoteTem(int $businessId, string $flag): bool
    {
        $classe = \Modules\Superadmin\Entities\Subscription::class;
        if (! class_exists($classe)) {
            return false;
        }
        /** @var \Modules\Superadmin\Entities\Subscription|null $assinatura */
        $assinatura = $classe::active_subscription($businessId);
        $detalhes = $assinatura?->package_details;

        return is_array($detalhes) && ! empty($detalhes[$flag]);
    }
}